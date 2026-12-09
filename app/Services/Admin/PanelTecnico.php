<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Services\Anfeca\Autenticacion\DiagnosticoAcceso;
use App\Services\Anfeca\AutorizacionDatos;
use App\Services\Anfeca\EtapasSolicitud;
use App\Services\Anfeca\PublicacionAcuse;
use App\Services\Coordinacion\SeguimientoRegistros;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * F17-02 · Consultas TÉCNICAS de SOLO LECTURA del módulo `admin`: indicadores, seguimiento, diagnóstico, estado del sistema e incidencias.
 * Reutiliza los servicios existentes (SeguimientoRegistros, EtapasSolicitud, AutorizacionDatos, DiagnosticoAcceso, anfeca:verificar-esquema,
 * PublicacionAcuse). No escribe en PostgreSQL ni en el almacén privado, no abre archivos de usuarios y nunca expone contraseñas, hashes,
 * tokens, CURP ni RFC. Las «incidencias» se CALCULAN a partir de los diagnósticos: no hay tabla ni almacén de tickets.
 */
final class PanelTecnico
{
    public function __construct(private readonly SeguimientoRegistros $seguimiento)
    {
    }

    private function seguro(callable $f, mixed $porDefecto = null): mixed
    {
        try {
            return $f();
        } catch (Throwable $e) {
            report($e);

            return $porDefecto;
        }
    }

    // ------------------------------------------------------------------------------------------------ Inicio

    public function inicio(Cuenta $admin): array
    {
        AutorizacionAdmin::exigir($admin);
        $usuarios = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->selectRaw('r.rol_nombre as rol, u.usua_estatus as estatus, count(*) as n')
            ->groupBy('r.rol_nombre', 'u.usua_estatus')->orderBy('r.rol_nombre')->orderBy('u.usua_estatus')->get()->map(fn ($f) => ['rol' => $f->rol, 'estatus' => $f->estatus, 'cuentas' => (int) $f->n])->all();
        $seg = $this->seguimiento($admin);
        $inc = $this->incidencias($admin);
        $sis = $this->sistema($admin);

        return [
            'usuarios' => $usuarios,
            'solicitudes_por_estado' => $seg['por_estado'],
            'solicitudes_por_zona' => $seg['por_zona'],
            'incidencias_por_gravedad' => $inc['resumen'],
            'servicios' => array_map(fn ($s) => ['etiqueta' => $s['etiqueta'], 'estado' => $s['estado']], array_filter($sis['grupos'][0]['filas'] ?? [], fn ($s) => in_array($s['etiqueta'], ['PostgreSQL', 'Almacenamiento privado', 'Recursos Vue/Vite'], true))),
        ];
    }

    // ------------------------------------------------------------------------------------------------ Seguimiento

    public function seguimiento(Cuenta $admin): array
    {
        AutorizacionAdmin::exigir($admin);
        $filas = $this->seguimiento->filasTecnicas($admin);
        $porEstado = ['BO' => 0, 'EN' => 0, 'CO' => 0, 'SIN_SOLICITUD' => 0];
        $porZona = []; $etapas = array_fill_keys(array_keys(SeguimientoRegistros::ETAPAS), 0);
        $enviadas = [];
        foreach ($filas as $f) {
            $g = $f['estado_general']['clave'] ?? null;
            $porEstado[match ($g) { 'borrador' => 'BO', 'enviado' => 'EN', 'completado' => 'CO', default => 'SIN_SOLICITUD' }]++;
            $z = (string) ($f['zona'] ?? 'Sin zona'); $porZona[$z] = ($porZona[$z] ?? 0) + 1;
            foreach ($f['etapas'] as $k => $e) {
                if ($e === SeguimientoRegistros::COMPLETADA) {
                    $etapas[$k]++;
                }
            }
            if (in_array($g, ['enviado', 'completado'], true) && $f['folio']) {
                $enviadas[] = (int) $f['folio'];
            }
        }
        ksort($porZona);
        $acuses = $this->seguro(function () use ($enviadas) {
            $pub = app(PublicacionAcuse::class); $con = 0;
            foreach ($enviadas as $id) {
                $con += $pub->original($id) !== null ? 1 : 0;
            }

            return ['enviadas' => count($enviadas), 'con_acuse' => $con, 'sin_acuse' => count($enviadas) - $con];
        }, ['enviadas' => count($enviadas), 'con_acuse' => null, 'sin_acuse' => null]);
        $documentos = DB::table('solicitud_documento')->count();
        $recibidos = DB::table('estado_solicitud_documento')->count();

        return [
            'total_registros' => $filas->count(),
            'por_estado' => $porEstado, 'por_zona' => $porZona,
            'etapas' => collect(SeguimientoRegistros::ETAPAS)->map(fn ($etq, $k) => ['clave' => $k, 'etapa' => $etq, 'completadas' => $etapas[$k]])->values()->all(),
            'documentos' => ['registrados' => $documentos, 'movimientos_de_estado' => $recibidos],
            'acuses' => $acuses,
            'filas' => $filas->take(300)->map(fn ($f) => [
                'folio' => $f['folio'], 'usuario_id' => $f['usuario_id'], 'zona' => $f['zona'], 'tipo' => $f['tipo_tramite_etiqueta'], 'estado' => $f['estado_general']['etiqueta'] ?? 'Sin solicitud',
                'etapa_actual' => $f['etapa_actual_etiqueta'], 'avance' => $f['avance'], 'completadas' => $f['completadas'], 'total' => $f['total'],
            ])->values()->all(),
            'nota' => 'Solo lectura. Se muestran hasta 300 registros; no se exponen nombres, correos, CURP ni RFC.',
        ];
    }

    // ------------------------------------------------------------------------------------------------ Diagnóstico

    public function diagnostico(Cuenta $admin): array
    {
        AutorizacionAdmin::exigir($admin);
        $cuentas = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')
            ->where('r.rol_nombre', '<>', Cuenta::ROL_SOLICITANTE)->orderBy('u.usua_id_usuario')->get(['u.usua_id_usuario as id', 'u.usua_nombre as correo', 'r.rol_nombre as rol', 'u.usua_estatus as estatus', 'p.pers_activo as persona_activa']);
        $diag = new DiagnosticoAcceso;
        $filasCuentas = [];
        foreach ($cuentas as $c) {
            $d = $diag->de($c->correo);
            $filasCuentas[] = ['etiqueta' => "#{$c->id} · {$c->rol}", 'valor' => "estatus {$c->estatus}; persona ".($c->persona_activa === false ? 'inactiva' : 'activa').'; clase de hash '.($d['datos']['clase_hash'] ?? '—'),
                'estado' => collect($d['causas'])->where('gravedad', 'alta')->isNotEmpty() ? 'error' : (collect($d['causas'])->isNotEmpty() ? 'aviso' : 'ok'), 'detalle' => collect($d['causas'])->pluck('codigo')->implode(', ')];
        }
        $roles = DB::table('rol as r')->leftJoin('rol_privilegio as rp', 'rp.ropr_id_rol', '=', 'r.rol_id_rol')->leftJoin('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')
            ->orderBy('r.rol_nombre')->get(['r.rol_nombre as rol', 'p.priv_nombre as privilegio'])->groupBy('rol')
            ->map(fn ($g, $rol) => ['etiqueta' => $rol, 'valor' => $g->pluck('privilegio')->filter()->implode(', ') ?: '(sin privilegios)', 'estado' => $g->pluck('privilegio')->filter()->isEmpty() ? 'aviso' : 'ok'])->values()->all();
        $estatus = DB::table('usuario')->selectRaw('usua_estatus as e, count(*) as n')->groupBy('usua_estatus')->orderBy('usua_estatus')->get()
            ->map(fn ($f) => ['etiqueta' => (string) $f->e, 'valor' => (int) $f->n.' cuenta(s)', 'estado' => in_array($f->e, ['ACTIVO', 'INACTIVO', 'DATOS_AUTORIZADOS'], true) ? 'ok' : 'error'])->all();
        $personasInactivas = DB::table('persona')->where('pers_activo', false)->count();
        $autenticacion = [
            ['etiqueta' => 'Hashing (driver)', 'valor' => (string) config('hashing.driver'), 'estado' => config('hashing.driver') === 'bcrypt' ? 'ok' : 'aviso'],
            ['etiqueta' => 'Cookie de sesión segura (SESSION_SECURE_COOKIE)', 'valor' => var_export(config('session.secure'), true), 'estado' => config('session.secure') === null ? 'aviso' : 'ok', 'detalle' => 'Con HTTPS en producción debe ser true'],
            ['etiqueta' => 'SameSite / HttpOnly', 'valor' => config('session.same_site').' / '.var_export(config('session.http_only'), true), 'estado' => 'ok'],
            ['etiqueta' => 'Vigencia de la sesión (min)', 'valor' => (string) config('session.lifetime'), 'estado' => 'ok'],
            ['etiqueta' => 'Driver de sesión', 'valor' => (string) config('session.driver'), 'estado' => 'ok'],
            ['etiqueta' => 'Límite de intentos de acceso', 'valor' => '5 por minuto por IP y 15 por hora por correo', 'estado' => 'ok'],
        ];
        $persistencia = [];
        foreach ([['Etapas JSON (H-20)', app(EtapasSolicitud::class)->diagnosticar()], ['Autorización de datos', app(AutorizacionDatos::class)->diagnosticar()]] as [$etq, $d]) {
            $persistencia[] = ['etiqueta' => $etq, 'valor' => count($d['graves']).' hallazgo(s) grave(s); '.count($d['avisos']).' aviso(s)', 'estado' => $d['graves'] ? 'error' : ($d['avisos'] ? 'aviso' : 'ok'), 'detalle' => json_encode($d['resumen'], JSON_UNESCAPED_UNICODE)];
        }

        return ['grupos' => [
            ['titulo' => 'Cuentas administrativas y su acceso', 'filas' => $filasCuentas],
            ['titulo' => 'Cuentas por estatus', 'filas' => $estatus],
            ['titulo' => 'Roles y privilegios efectivos (ROL → ROL_PRIVILEGIO)', 'filas' => $roles],
            ['titulo' => 'Configuración relacionada con la autenticación', 'filas' => $autenticacion],
            ['titulo' => 'Estatus de personas', 'filas' => [['etiqueta' => 'Personas inactivas', 'valor' => (string) $personasInactivas, 'estado' => 'ok']]],
            ['titulo' => 'Inconsistencias de persistencia (JSON)', 'filas' => $persistencia],
        ]];
    }

    // ------------------------------------------------------------------------------------------------ Estado del sistema

    public function sistema(Cuenta $admin): array
    {
        AutorizacionAdmin::exigir($admin);
        $version = $this->seguro(fn () => is_file(base_path('VERSION_CANDIDATO.json')) ? (json_decode((string) file_get_contents(base_path('VERSION_CANDIDATO.json')), true)['version'] ?? 'desconocida') : 'sin VERSION_CANDIDATO.json');
        $pg = $this->seguro(fn () => (string) DB::selectOne('select version() as v')->v, 'sin conexión');
        $almacen = (string) config('anfeca_8088.almacen_privado'); $real = $almacen !== '' ? realpath($almacen) : false;
        $dentroPublic = $real !== false && str_starts_with($real.'/', rtrim((string) realpath(public_path()), '/').'/');
        $perm = fn (string $ruta) => is_dir($ruta) || is_file($ruta) ? substr(sprintf('%o', fileperms($ruta)), -4) : 'no existe';
        $manifest = public_path('build/manifest.json'); $faltan = []; $n = 0;
        if (is_file($manifest)) {
            $m = json_decode((string) file_get_contents($manifest), true) ?: [];
            foreach ($m as $v) {
                foreach (array_merge([$v['file'] ?? null], $v['css'] ?? [], $v['assets'] ?? []) as $f) {
                    if ($f === null) {
                        continue;
                    }
                    $n++;
                    $ruta = public_path('build/'.$f);
                    if (!is_file($ruta) || !is_readable($ruta) || (fileperms($ruta) & 0004) === 0) {
                        $faltan[] = $f;
                    }
                }
            }
        }
        $esq = $this->seguro(function () {
            Artisan::call('anfeca:verificar-esquema', ['--referencia' => 'fisica', '--json' => true]);
            $d = json_decode(Artisan::output(), true);

            return ['estado' => $d['estado'] ?? 'desconocido', 'dif' => count($d['diferencias'] ?? [])];
        }, ['estado' => 'no disponible', 'dif' => null]);
        $esqOf = $this->seguro(function () {
            Artisan::call('anfeca:verificar-esquema', ['--referencia' => 'oficial', '--json' => true]);
            $d = json_decode(Artisan::output(), true);

            return count($d['diferencias'] ?? []);
        });
        $ec = (bool) config('anfeca_8088.etapas_json.activa'); $ee = EtapasSolicitud::activa();
        $ac = (bool) config('anfeca_8088.autorizacion_datos_json.activa'); $ae = AutorizacionDatos::activa();
        $j = $this->contadoresJson();

        return ['grupos' => [
            ['titulo' => 'Plataforma', 'filas' => [
                ['etiqueta' => 'Versión de la aplicación', 'valor' => (string) $version, 'estado' => 'ok'],
                ['etiqueta' => 'Laravel', 'valor' => app()->version(), 'estado' => 'ok'],
                ['etiqueta' => 'PHP', 'valor' => PHP_VERSION, 'estado' => version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'error'],
                ['etiqueta' => 'PostgreSQL', 'valor' => $pg, 'estado' => str_contains($pg, 'sin conexión') ? 'error' : 'ok'],
                ['etiqueta' => 'Modo de depuración (APP_DEBUG)', 'valor' => var_export((bool) config('app.debug'), true), 'estado' => config('app.debug') ? 'aviso' : 'ok', 'detalle' => 'Debe ser false en producción'],
            ]],
            ['titulo' => 'Almacenamiento y permisos efectivos', 'filas' => [
                ['etiqueta' => 'Almacenamiento privado', 'valor' => $real === false ? 'no existe o no es accesible' : 'existe', 'estado' => $real !== false && !$dentroPublic && is_writable($real) ? 'ok' : 'error', 'detalle' => 'Fuera de public: '.var_export(!$dentroPublic, true).'; escribible: '.var_export($real !== false && is_writable($real), true).'; modo '.($real !== false ? $perm($real) : '—')],
                ['etiqueta' => 'storage/ escribible', 'valor' => var_export(is_writable(storage_path()), true), 'estado' => is_writable(storage_path()) ? 'ok' : 'error'],
                ['etiqueta' => 'bootstrap/cache escribible', 'valor' => var_export(is_writable(base_path('bootstrap/cache')), true), 'estado' => is_writable(base_path('bootstrap/cache')) ? 'ok' : 'error'],
                ['etiqueta' => 'Usuario del proceso web', 'valor' => function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '—') : '—', 'estado' => 'ok'],
            ]],
            ['titulo' => 'Recursos Vue/Vite', 'filas' => [
                ['etiqueta' => 'Recursos Vue/Vite', 'valor' => is_file($manifest) ? "$n referenciados; ".count($faltan).' ausentes o no legibles' : 'sin manifiesto', 'estado' => is_file($manifest) && $faltan === [] ? 'ok' : 'error', 'detalle' => implode(', ', $faltan)],
            ]],
            ['titulo' => 'Funcionalidades: incluida, configurada, efectiva', 'filas' => [
                ['etiqueta' => 'Etapas JSON (H-20): configurada → efectiva', 'valor' => ($ec ? 'activa' : 'apagada').' → '.($ee ? 'ACTIVA' : 'inactiva'), 'estado' => $ec === $ee ? 'ok' : 'aviso', 'detalle' => 'ANFECA_ETAPAS_JSON; efectiva solo si hay testigo de commit'],
                ['etiqueta' => 'Autorización de datos en JSON: configurada → efectiva', 'valor' => ($ac ? 'activa' : 'apagada').' → '.($ae ? 'ACTIVA' : 'inactiva'), 'estado' => $ac === $ae ? 'ok' : 'aviso', 'detalle' => 'ANFECA_AUTORIZACION_JSON'],
                ['etiqueta' => 'Dictámenes demostrativos', 'valor' => config('anfeca_dictamenes.demo') === true ? 'activos' : 'apagados', 'estado' => 'ok'],
                ['etiqueta' => 'PDM', 'valor' => 'apagado (restricción institucional)', 'estado' => 'ok'],
            ]],
            ['titulo' => 'JSON privados: pendientes, ambiguos, corruptos', 'filas' => [
                ['etiqueta' => 'Etapas JSON', 'valor' => json_encode($j['etapas'], JSON_UNESCAPED_UNICODE), 'estado' => ($j['etapas']['corruptos'] + $j['etapas']['ambiguas']) > 0 ? 'error' : ($j['etapas']['pendientes'] > 0 ? 'aviso' : 'ok')],
                ['etiqueta' => 'Autorización de datos JSON', 'valor' => json_encode($j['autorizacion'], JSON_UNESCAPED_UNICODE), 'estado' => ($j['autorizacion']['corruptos'] + $j['autorizacion']['ambiguas']) > 0 ? 'error' : ($j['autorizacion']['pendientes'] > 0 ? 'aviso' : 'ok')],
            ]],
            ['titulo' => 'Correspondencia con el modelo institucional', 'filas' => [
                ['etiqueta' => 'Modelo físico de 38 tablas', 'valor' => $esq['estado'].' ('.($esq['dif'] ?? '—').' diferencias)', 'estado' => $esq['estado'] === 'sin_diferencias' ? 'ok' : 'aviso', 'detalle' => 'Compatibilidad física; NO es autorización institucional'],
                ['etiqueta' => 'PowerDesigner de 36 tablas (autorizado)', 'valor' => ($esqOf ?? '—').' diferencias documentadas (ampliaciones pendientes de autorización)', 'estado' => $esqOf === 0 ? 'ok' : 'aviso'],
            ]],
        ]];
    }

    private function contadoresJson(): array
    {
        $c = fn (array $d) => ['archivos' => $d['resumen']['archivos'], 'pendientes' => $d['resumen']['pendientes'], 'ambiguas' => $d['resumen']['ambiguas'], 'corruptos' => $d['resumen']['corruptos']];

        return ['etapas' => $this->seguro(fn () => $c(app(EtapasSolicitud::class)->diagnosticar()), ['archivos' => 0, 'pendientes' => 0, 'ambiguas' => 0, 'corruptos' => 1]),
            'autorizacion' => $this->seguro(fn () => $c(app(AutorizacionDatos::class)->diagnosticar()), ['archivos' => 0, 'pendientes' => 0, 'ambiguas' => 0, 'corruptos' => 1])];
    }

    // ------------------------------------------------------------------------------------------------ Incidencias

    /** @return array{resumen:array,datos:list<array>} incidencias CALCULADAS (gravedad, estado, evidencia, seguimiento) */
    public function incidencias(Cuenta $admin): array
    {
        AutorizacionAdmin::exigir($admin);
        $inc = [];
        $agregar = function (string $codigo, string $gravedad, string $titulo, string $evidencia, string $seguimiento) use (&$inc) {
            $inc[] = ['codigo' => $codigo, 'gravedad' => $gravedad, 'estado' => 'abierta', 'titulo' => $titulo, 'evidencia' => $evidencia, 'seguimiento' => $seguimiento];
        };
        foreach (DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', '<>', Cuenta::ROL_SOLICITANTE)->get(['u.usua_nombre as correo', 'u.usua_id_usuario as id']) as $c) {
            foreach ((new DiagnosticoAcceso)->de($c->correo)['causas'] as $causa) {
                if ($causa['gravedad'] === 'alta') {
                    $agregar('ACCESO_'.$causa['codigo'], 'alta', 'Cuenta administrativa #'.$c->id.' sin acceso efectivo', $causa['mensaje'], 'Diagnóstico → Usuarios; restablecer o corregir el dato indicado.');
                }
            }
        }
        foreach ([['ETAPAS', 'Etapas JSON', app(EtapasSolicitud::class)], ['AUTORIZACION', 'Autorización de datos', app(AutorizacionDatos::class)]] as [$k, $etq, $svc]) {
            $d = $this->seguro(fn () => $svc->diagnosticar(), null);
            if ($d === null) {
                $agregar("JSON_{$k}_ILEGIBLE", 'alta', "$etq: no se pudo diagnosticar", 'El diagnóstico lanzó una excepción (ver registros de la aplicación).', 'Revisar permisos y existencia del almacén privado.');
                continue;
            }
            foreach ($d['graves'] as $g) {
                $agregar("JSON_{$k}_GRAVE", 'alta', "$etq: hallazgo grave", $g, 'No reconstruir ni editar el JSON; restaurar respaldo coordinado o regularizar por escrito.');
            }
            foreach ($d['avisos'] as $a) {
                $agregar("JSON_{$k}_AVISO", 'media', "$etq: aviso", $a, 'Ejecutar el comando de recuperación correspondiente.');
            }
        }
        $cuentasHist = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('u.usua_estatus', config('anfeca_8088.estatus_usuario.AUTORIZADO'))->where('r.rol_nombre', 'coordinador')->count();
        if ($cuentasHist > 0) {
            $agregar('CUENTA_REGIONAL_VALOR_HISTORICO', 'media', 'Coordinadores regionales con el valor histórico DATOS_AUTORIZADOS', "$cuentasHist cuenta(s): cambió su efecto de acceso en la Fase 17.", 'Decisión institucional (docs/fase17/DECISION_CUENTAS_ADMINISTRATIVAS_HISTORICAS.md).');
        }
        $sinPriv = DB::table('rol as r')->whereIn('r.rol_nombre', [Cuenta::ROL_COORDINADOR_REGIONAL])->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rol_privilegio as rp')->whereColumn('rp.ropr_id_rol', 'r.rol_id_rol'))->exists();
        if ($sinPriv) {
            $agregar('ROL_COORDINADOR_SIN_PRIVILEGIOS', 'alta', 'El rol «coordinador» no tiene privilegios en ROL_PRIVILEGIO', 'Las cuentas regionales creadas por la interfaz no podrán operar.', 'Autorizar la propuesta de privilegios (docs/fase17/PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md).');
        }
        $resumen = ['alta' => 0, 'media' => 0, 'baja' => 0];
        foreach ($inc as $i) {
            $resumen[$i['gravedad']]++;
        }

        return ['resumen' => $resumen, 'datos' => $inc];
    }
}
