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
            'incidencias' => $this->incidenciasOperativas($acuses),
            'nota' => 'Solo lectura. Se muestran hasta 300 registros; no se exponen nombres, correos, CURP ni RFC.',
        ];
    }

    // ------------------------------------------------------------------------------------------------ Diagnóstico (solo lectura)

    /** Estado técnico de la aplicación: aplicación, autenticación, sesiones, PostgreSQL, recursos Vue/Vite, almacenamiento privado, documentos y acuses. */
    public function diagnostico(Cuenta $admin): array
    {
        AutorizacionAdmin::exigir($admin);
        $ver = $this->seguro(fn () => VersionCandidato::estado(), ['estado' => 'no_identificable', 'version' => null, 'commit' => null, 'detalle' => 'No se pudo calcular la huella del código.', 'ajustes' => [], 'cambios' => [], 'referencia_esquema' => [], 'referencia_catalogos' => [], 'corresponde_exactamente_al_commit' => null]);
        $version = in_array($ver['estado'], ['identificada', 'identificada_con_ajustes'], true) ? $ver['version'] : null;
        $perm = fn (string $ruta) => is_dir($ruta) || is_file($ruta) ? substr(sprintf('%o', fileperms($ruta)), -4) : 'no existe';
        $fila = fn (string $e, string $v, string $estado = 'ok', ?string $d = null) => ['etiqueta' => $e, 'valor' => $v, 'estado' => $estado] + ($d !== null ? ['detalle' => $d] : []);

        // Autenticación: cuentas administrativas y su acceso efectivo
        $cuentas = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')
            ->where('r.rol_nombre', '<>', Cuenta::ROL_SOLICITANTE)->orderBy('u.usua_id_usuario')->get(['u.usua_id_usuario as id', 'u.usua_nombre as correo', 'r.rol_nombre as rol', 'u.usua_estatus as estatus', 'p.pers_activo as persona_activa']);
        $diag = new DiagnosticoAcceso; $acceso = [];
        foreach ($cuentas as $c) {
            $d = $diag->de($c->correo);
            $graves = collect($d['causas'])->where('gravedad', 'alta')->isNotEmpty();
            $avisos = collect($d['causas'])->whereIn('gravedad', ['media'])->isNotEmpty();
            $informativas = collect($d['causas'])->where('gravedad', 'info')->pluck('codigo')->implode(', ');
            // Las causas INFORMATIVAS (p. ej. cuenta administrativa inactiva por decisión, coexistencia de perfiles) NO son errores técnicos.
            $acceso[] = $fila("#{$c->id} · {$c->rol}", "estado ".Cuenta::estadoEfectivoDe((string) $c->estatus).(Cuenta::estatusHistorico((string) $c->estatus) ? ' (datos autorizados: antecedente histórico)' : '').'; persona '.($c->persona_activa === false ? 'inactiva' : 'activa').'; hash '.($d['datos']['clase_hash'] ?? '—').'; destino '.($d['datos']['destino_tras_acceso'] ?? '—'),
                $graves ? 'error' : ($avisos ? 'aviso' : 'ok'), collect($d['causas'])->whereIn('gravedad', ['alta', 'media'])->pluck('codigo')->implode(', ') ?: ($informativas !== '' ? 'informativo: '.$informativas : null));
        }
        $autenticacion = array_merge([
            $fila('Hashing (driver)', (string) config('hashing.driver'), config('hashing.driver') === 'bcrypt' ? 'ok' : 'aviso'),
            $fila('Límite de intentos de acceso', '5 por minuto por IP y 15 por hora por correo'),
        ], $acceso);

        // Sesiones
        $dirSes = config('session.driver') === 'file' ? (string) config('session.files') : null;
        $sesiones = [
            $fila('Driver de sesión', (string) config('session.driver')),
            $fila('Vigencia de la sesión (min)', (string) config('session.lifetime')),
            $fila('Cookie segura (SESSION_SECURE_COOKIE)', var_export(config('session.secure'), true), config('session.secure') === null ? 'aviso' : 'ok', 'Con HTTPS en producción debe ser true'),
            $fila('SameSite / HttpOnly', config('session.same_site').' / '.var_export(config('session.http_only'), true)),
        ];
        // Activación inicial del Admin: estado y ventana (sin identidad ni secretos)
        $ini = $this->seguro(fn () => app(\App\Services\Admin\InicializacionAdmin::class)->estado());
        $sesiones[] = $fila('Activación inicial del Admin', $ini === null ? 'no disponible' : ($ini['abierta'] ? 'ABIERTA hasta '.date('d/m/Y H:i', (int) $ini['vence']) : 'cerrada/no disponible · '.$ini['motivo']).($ini && $ini['ambiente'] ? ' · ambiente '.$ini['ambiente'] : ''),
            $ini !== null && $ini['abierta'] ? 'aviso' : 'ok', 'La ventana de 24 h solo rige la inicialización, no la vigencia de la cuenta Admin');
        // C07: transporte de correo SIMULADO (log/array) frente a efectivo: con el simulado no se entrega ningún correo real
        $mailer = (string) config('mail.default'); $simulado = in_array($mailer, ['log', 'array'], true);
        $sesiones[] = $fila('Transporte de correo (recuperación y activación)', $mailer.($simulado ? ' · SIMULADO: no se entrega correo real' : ' · efectivo (la entrega real debe verificarse con un buzón institucional)'),
            $simulado ? (app()->environment('production') ? 'error' : 'aviso') : 'ok', $simulado ? 'En producción los enlaces no se escriben en el registro (se enmascaran), pero la persona no los recibe' : null);
        // C03: coherencia entre cookie de sesión y URL institucional (causa frecuente de «inicia sesión pero regresa al login»)
        $cs = $diag->configuracionSesion();
        $sesiones[] = $fila('APP_URL (esquema) y coherencia de la cookie', ($cs['datos']['app_url_esquema'] ?: 'sin configurar').' · '.($cs['causas'] === [] ? 'coherente' : collect($cs['causas'])->pluck(0)->implode(', ')),
            collect($cs['causas'])->contains(fn ($x) => $x[1] === 'alta') ? 'error' : ($cs['causas'] === [] ? 'ok' : 'aviso'), 'Sin mostrar la URL ni secretos');
        if ($dirSes !== null) {
            $sesiones[] = $fila('Directorio de sesiones escribible', var_export(is_dir($dirSes) && is_writable($dirSes), true), is_dir($dirSes) && is_writable($dirSes) ? 'ok' : 'error', 'modo '.$perm($dirSes));
            $sesiones[] = $fila('Sesiones almacenadas', (string) count(glob($dirSes.'/*') ?: []));
        }

        // PostgreSQL
        $t0 = microtime(true);
        $pg = $this->seguro(fn () => (string) DB::selectOne('select version() as v')->v, null);
        $ms = round((microtime(true) - $t0) * 1000, 1);
        $conex = $this->seguro(fn () => DB::selectOne('select count(*) as n, current_setting(\'max_connections\')::int as m from pg_stat_activity where datname = current_database()'));
        $postgres = [
            $fila('Conexión y versión', $pg ?? 'sin conexión', $pg === null ? 'error' : 'ok'),
            $fila('Tiempo de respuesta (ms)', (string) $ms, $ms > 500 ? 'aviso' : 'ok'),
            $fila('Conexiones a esta base / máximo', $conex ? "{$conex->n} / {$conex->m}" : '—', $conex && $conex->n > 0.8 * $conex->m ? 'aviso' : 'ok'),
        ];

        // Recursos Vue/Vite
        $manifest = public_path('build/manifest.json'); $faltan = []; $n = 0;
        if (is_file($manifest)) {
            foreach (json_decode((string) file_get_contents($manifest), true) ?: [] as $v) {
                foreach (array_merge([$v['file'] ?? null], $v['css'] ?? [], $v['assets'] ?? []) as $f) {
                    if ($f === null) {
                        continue;
                    }
                    $n++; $ruta = public_path('build/'.$f);
                    if (!is_file($ruta) || !is_readable($ruta) || (fileperms($ruta) & 0004) === 0) {
                        $faltan[] = $f;
                    }
                }
            }
        }
        $vite = [$fila('Recursos Vue/Vite', is_file($manifest) ? "$n referenciados; ".count($faltan).' ausentes o no legibles por el servidor web' : 'sin manifiesto', is_file($manifest) && $faltan === [] ? 'ok' : 'error', implode(', ', $faltan) ?: null)];

        // Almacenamiento privado
        $almacen = (string) config('anfeca_8088.almacen_privado'); $real = $almacen !== '' ? realpath($almacen) : false;
        $dentroPublic = $real !== false && str_starts_with($real.'/', rtrim((string) realpath(public_path()), '/').'/');
        $privado = [
            $fila('Almacenamiento privado', $real === false ? 'no existe o no es accesible' : 'existe', $real !== false && !$dentroPublic && is_writable($real) ? 'ok' : 'error', 'Fuera de public: '.var_export(!$dentroPublic, true).'; escribible: '.var_export($real !== false && is_writable($real), true).'; modo '.($real !== false ? $perm($real) : '—')),
            $this->filaPersistencia($fila),
            $fila('storage/ y bootstrap/cache escribibles', var_export(is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')), true), is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')) ? 'ok' : 'error'),
            $fila('Usuario del proceso web', function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '—') : '—'),
        ];

        // Documentos y acuses
        $discoRaiz = config('filesystems.disks.'.config('anfeca_8088.disco').'.root');
        $acuses = storage_path('app/private/anfeca/acuses');
        $seg = $this->seguimiento($admin)['acuses'];
        $docs = [
            $fila('Disco de expedientes escribible', $discoRaiz ? var_export(is_dir((string) $discoRaiz) && is_writable((string) $discoRaiz), true) : 'no configurado', $discoRaiz && is_dir((string) $discoRaiz) && is_writable((string) $discoRaiz) ? 'ok' : 'error'),
            $fila('Documentos registrados (SOLICITUD_DOCUMENTO)', (string) DB::table('solicitud_documento')->count()),
            $fila('Carpeta de acuses', is_dir($acuses) ? count(glob($acuses.'/*') ?: []).' elemento(s)' : 'no existe', is_dir($acuses) ? 'ok' : 'aviso', 'ruta fija (DT-002 #7/#8)'),
            $fila('Solicitudes enviadas con acuse original', ($seg['con_acuse'] ?? '—').' de '.$seg['enviadas'], ($seg['sin_acuse'] ?? 0) > 0 ? 'error' : 'ok', ($seg['sin_acuse'] ?? 0) > 0 ? $seg['sin_acuse'].' sin acuse' : null),
        ];

        // Fase 18 · activación administrativa, autorización técnica y evidencias de evaluación (sin exponer secretos, tokens, ids de autorización ni rutas)
        $activacion = $this->seguro(function () use ($fila) {
            $i = app(InicializacionAdmin::class);
            $e = $i->estado();
            $alm = app(\App\Services\Anfeca\AlmacenPrivado::class);
            $ev = fn (string $ruta, string $clave) => collect($alm->leer($ruta)['eventos'] ?? []);
            $recup = $ev('admin_inicializacion/recuperaciones.json', 'eventos');
            $fallos = $ev('admin_inicializacion/eventos.json', 'eventos');
            $reciente = fn ($c) => $c->filter(fn ($x) => strtotime((string) ($x['momento'] ?? '')) > now()->subDay()->getTimestamp());
            $registros = $alm->listar(\App\Services\Admin\AutorizacionTecnica::DIRECTORIO, 'cuenta_*.json');
            $sinCuenta = array_filter($registros, fn ($r) => !DB::table('usuario')->where('usua_id_usuario', (int) preg_replace('/\D+/', '', basename($r)))->exists());

            return [
                $fila('Estado de la activación administrativa', $e['abierta'] ? 'ABIERTA' : 'No disponible: '.($e['motivo'] ?? '—'), $e['abierta'] || in_array($e['motivo'], ['inicializacion_cerrada'], true) ? 'ok' : 'aviso', $e['vence'] ? 'La autorización institucional vence '.date('d/m/Y H:i', (int) $e['vence']) : null),
                $fila('Autorización incorporada en la configuración', InicializacionAdmin::hayAutorizacion() ? 'presente' : 'ausente', InicializacionAdmin::hayAutorizacion() ? 'ok' : 'aviso', 'Huella de la llave pública: '.(\App\Services\Admin\AutorizacionTecnica::huellaLlave() ? substr((string) \App\Services\Admin\AutorizacionTecnica::huellaLlave(), 0, 16).'…' : 'sin llave')),
                $fila('Rol admin y privilegio admin_tecnico (asignación institucional)', ($e['rol_admin'] ? 'rol presente' : 'rol AUSENTE').' · '.(($e['privilegio_admin'] ?? false) ? 'privilegio asignado' : 'privilegio NO asignado'), $e['rol_admin'] && ($e['privilegio_admin'] ?? false) ? 'ok' : 'aviso', 'La aplicación nunca inserta roles ni asignaciones'),
                $fila('Cuentas con autorización técnica registrada', (string) count($registros), 'ok', count($sinCuenta) ? count($sinCuenta).' vínculo(s) sin usuario en PostgreSQL (se reconcilian al consultar la activación)' : null),
                $fila('Intentos de activación recuperados (24 h)', (string) $reciente($recup)->where('resultado', 'recuperada')->count(), 'ok', 'Denegados por duda: '.$reciente($recup)->where('resultado', 'denegada')->count().' · el archivo original se resguarda, nunca se borra'),
                $fila('Fallos de envío de correo de activación (24 h)', (string) $reciente($fallos)->where('tipo', 'fallo_correo')->count(), $reciente($fallos)->where('tipo', 'fallo_correo')->count() > 0 ? 'aviso' : 'ok', 'No consumen la cuota de solicitudes de enlace'),
            ];
        }, [$fila('Estado de la activación administrativa', 'no se pudo consultar (almacén privado)', 'error')]);
        $evidencias = $this->seguro(function () use ($fila) {
            $base = app(\App\Services\Anfeca\AlmacenPrivado::class)->ruta('evaluaciones');
            $meta = glob($base.'/solicitud_*/evidencias/ev_*.json') ?: [];
            $estados = ['confirmada' => 0, 'pendiente' => 0];
            foreach ($meta as $m) { $d = json_decode((string) @file_get_contents($m), true); $estados[$d['estado'] ?? 'pendiente'] = ($estados[$d['estado'] ?? 'pendiente'] ?? 0) + 1; }
            $temporales = count(glob($base.'/solicitud_*/evidencias/tmp_*.xlsx') ?: []);

            return [
                $fila('Evidencias Excel confirmadas', (string) $estados['confirmada']),
                $fila('Evidencias pendientes de confirmar', (string) $estados['pendiente'], $estados['pendiente'] > 0 ? 'aviso' : 'ok', 'Se reconcilian al consultar la evaluación'),
                $fila('Archivos temporales sin evaluación', (string) $temporales, $temporales > 20 ? 'aviso' : 'ok', 'Caducan a las 2 horas'),
            ];
        }, []);

        return ['grupos' => [
            ['titulo' => 'Aplicación', 'filas' => [
                $fila('Versión del candidato instalado', match ($ver['estado']) {
                    'identificada' => $ver['version'].' · commit '.substr((string) $ver['commit'], 0, 12).($ver['corresponde_exactamente_al_commit'] === true ? ' · idéntico al commit' : ' · correspondencia exacta con el commit NO demostrada'),
                    'identificada_con_ajustes' => $ver['version'].' · commit de origen '.substr((string) $ver['commit'], 0, 12).' · CON AJUSTES institucionales declarados',
                    'modificada' => 'MODIFICADA respecto del paquete',
                    default => 'NO IDENTIFICABLE',
                }, match ($ver['estado']) { 'identificada' => 'ok', 'identificada_con_ajustes', 'modificada' => 'aviso', default => 'error' }, $ver['detalle']),
                $fila('Modelo SQL de referencia (SHA-256)', ($ver['referencia_esquema']['instalada'] ?? null) ? substr((string) $ver['referencia_esquema']['instalada'], 0, 16).'…' : 'no presente',
                    ($ver['referencia_esquema']['coincide'] ?? null) === false ? 'error' : (($ver['referencia_esquema']['coincide'] ?? null) === true ? 'ok' : 'aviso'),
                    ($ver['referencia_esquema']['coincide'] ?? null) === true ? 'Coincide con la huella declarada por el manifiesto del paquete.' : (($ver['referencia_esquema']['coincide'] ?? null) === false ? 'DIFIERE de la huella declarada por el manifiesto.' : 'El manifiesto no declara huella del modelo SQL o el archivo no está instalado: verificar con anfeca:version.')),
                $fila('Referencia de catálogos (SHA-256)', ($ver['referencia_catalogos']['instalada'] ?? null) ? substr((string) $ver['referencia_catalogos']['instalada'], 0, 16).'…' : 'no presente',
                    ($ver['referencia_catalogos']['instalada'] ?? null) ? 'ok' : 'error',
                    ($ver['referencia_catalogos']['es_la_empaquetada'] ?? null) === false ? 'Difiere de la empaquetada: se interpreta como la referencia institucional consolidada integrada por la institución (no se sustituye al actualizar).' : (($ver['referencia_catalogos']['es_la_empaquetada'] ?? null) === true ? 'Es la referencia incluida en el paquete.' : 'El manifiesto no declara su huella.')),
                $fila('Laravel', app()->version()),
                $fila('PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'error'),
                $fila('Modo de depuración (APP_DEBUG)', var_export((bool) config('app.debug'), true), config('app.debug') ? 'aviso' : 'ok', 'Debe ser false en producción'),
                $fila('Ambiente (APP_ENV)', (string) config('app.env')),
            ]],
            ['titulo' => 'Autenticación', 'filas' => $autenticacion],
            ['titulo' => 'Sesiones', 'filas' => $sesiones],
            ['titulo' => 'PostgreSQL', 'filas' => $postgres],
            ['titulo' => 'Recursos Vue/Vite', 'filas' => $vite],
            ['titulo' => 'Almacenamiento privado', 'filas' => $privado],
            ['titulo' => 'Documentos y acuses', 'filas' => $docs],
            ['titulo' => 'Activación y autorización técnica', 'filas' => $activacion],
            ['titulo' => 'Evidencias Excel de evaluación', 'filas' => $evidencias],
        ]];
    }

    // ------------------------------------------------------------------------------------------------ Auditoría (solo lectura)

    /** Correspondencia con el modelo, integridad, estados de usuario y de solicitud, H-20, autorización de datos y JSON. */
    public function auditoria(Cuenta $admin): array
    {
        AutorizacionAdmin::exigir($admin);
        $fila = fn (string $e, string $v, string $estado = 'ok', ?string $d = null) => ['etiqueta' => $e, 'valor' => $v, 'estado' => $estado] + ($d !== null ? ['detalle' => $d] : []);
        $esq = $this->seguro(function () {
            Artisan::call('anfeca:verificar-esquema', ['--referencia' => 'vigente', '--json' => true]);
            $d = json_decode(Artisan::output(), true);

            return ['estado' => $d['estado'] ?? 'desconocido', 'dif' => count($d['diferencias'] ?? [])];
        }, ['estado' => 'no disponible', 'dif' => null]);
        $esqOf = $this->seguro(function () {
            Artisan::call('anfeca:verificar-esquema', ['--referencia' => 'oficial', '--json' => true]);

            return count((json_decode(Artisan::output(), true)['diferencias'] ?? []));
        });
        $modelo = [
            $fila('Modelo institucional vigente de 38 tablas (referencia principal)', $esq['estado'].' ('.($esq['dif'] ?? '—').' diferencias)', $esq['estado'] === 'sin_diferencias' ? 'ok' : 'aviso', 'Base conectada frente al modelo vigente; la correspondencia del SQL con el .pdm está pendiente de confirmación institucional'),
            $fila('Antecedente histórico de 36 tablas (solo trazabilidad)', ($esqOf ?? '—').' diferencias con el antecedente', 'ok', 'Son elementos incorporados al modelo vigente; no se evalúan como ampliaciones no autorizadas'),
        ];

        // Integridad de datos
        $c = fn (string $sql) => (int) DB::selectOne($sql)->n;
        $anulableCert = DB::selectOne("select is_nullable as n from information_schema.columns where table_schema='public' and table_name='certificado' and column_name='cert_id_evaluacion'")->n ?? '?';
        $integridad = [
            $fila('Cuentas sin persona asociada', (string) ($x = $c('select count(*) as n from usuario u where not exists (select 1 from persona p where p.pers_id_persona = u.usua_id_persona)')), $x ? 'error' : 'ok'),
            $fila('Cuentas con correo duplicado (sin distinguir mayúsculas)', (string) ($x = $c('select count(*) as n from (select lower(usua_nombre) from usuario group by 1 having count(*) > 1) d')), $x ? 'error' : 'ok'),
            $fila('Cuentas administrativas sin fila de correo en COMUNICACION', (string) ($x = $c("select count(*) as n from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where r.rol_nombre<>'solicitante' and not exists (select 1 from comunicacion c where c.comu_id_persona=u.usua_id_persona and lower(c.comu_valor)=lower(u.usua_nombre))")), $x ? 'aviso' : 'ok', 'Sin esa fila no pueden recuperar la contraseña'),
            $fila('certificado.cert_id_evaluacion admite NULL (modelo institucional N-01)', $anulableCert === 'YES' ? 'sí (conforme)' : 'no', $anulableCert === 'YES' ? 'ok' : 'error', 'La referencia institucional vigente define cert_id_evaluacion como integer NULL (SHA-256 ec95c06f…1774); si aquí aparece NOT NULL la base difiere del modelo y la transferencia de antecedentes se detiene'),
            $fila('Certificados históricos sin evaluación (informativo)', (string) ($x = $c('select count(*) as n from certificado where cert_id_evaluacion is null')), 'ok', 'Conservados sin modificar ni crear evaluaciones ficticias; toda certificación nueva exige su evaluación conforme a las reglas de negocio'),
            $fila('Solicitudes sin persona o sin convocatoria', (string) ($x = $c('select count(*) as n from solicitud s where not exists (select 1 from persona p where p.pers_id_persona = s.soli_id_persona) or s.soli_id_convocatoria is null')), $x ? 'error' : 'ok'),
            $fila('Evaluaciones sin solicitud', (string) ($x = $c('select count(*) as n from evaluacion e where not exists (select 1 from solicitud s where s.soli_id_solicitud = e.eval_id_solicitud)')), $x ? 'error' : 'ok'),
        ];

        // Estados de usuario
        $estUsu = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->selectRaw('r.rol_nombre as rol, u.usua_estatus as e, count(*) as n')->groupBy('r.rol_nombre', 'u.usua_estatus')->orderBy('r.rol_nombre')->get();
        // Auditoría y trazabilidad: ÚNICO lugar donde el valor almacenado se expone como antecedente técnico (el estado efectivo de la cuenta es ACTIVO/INACTIVO).
        $usuarios = $estUsu->map(fn ($f) => $fila("{$f->rol} · ".($f->e === 'DATOS_AUTORIZADOS' ? 'ACTIVO + antecedente técnico DATOS_AUTORIZADOS' : $f->e), $f->n.' cuenta(s)', in_array($f->e, ['ACTIVO', 'INACTIVO', 'DATOS_AUTORIZADOS'], true) ? 'ok' : 'error', $f->e === 'DATOS_AUTORIZADOS' ? 'antecedente histórico de autorización de datos (ADR-003): se conserva en PostgreSQL; el estado efectivo es ACTIVO' : null))->all();
        $usuarios[] = $fila('Cuentas administrativas con el valor histórico DATOS_AUTORIZADOS', (string) ($x = $c("select count(*) as n from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_estatus='DATOS_AUTORIZADOS' and r.rol_nombre<>'solicitante'")), $x ? 'aviso' : 'ok', 'Decisión pendiente (DECISION_CUENTAS_ADMINISTRATIVAS_HISTORICAS.md)');
        $usuarios[] = $fila('Cuentas administrativas con solicitudes', (string) ($x = $c("select count(*) as n from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where r.rol_nombre<>'solicitante' and exists (select 1 from solicitud s where s.soli_id_persona=u.usua_id_persona)")), $x ? 'error' : 'ok', 'Una cuenta administrativa no debe tener solicitudes');

        // Estados de solicitud
        $ev = fn (string $w) => $c("select count(distinct esso_id_solicitud) as n from estado_solicitud where $w");
        $estSol = [
            $fila('Solicitudes en total', (string) $c('select count(*) as n from solicitud')),
            $fila('Con evento BO / EN / CO', $ev("esso_siglas='BO'").' / '.$ev("esso_siglas='EN'").' / '.$ev("esso_siglas='CO'")),
            $fila('Enviadas (EN) sin borrador (BO)', (string) ($x = $c("select count(*) as n from (select distinct esso_id_solicitud from estado_solicitud where esso_siglas='EN') e where not exists (select 1 from estado_solicitud b where b.esso_id_solicitud=e.esso_id_solicitud and b.esso_siglas='BO')")), $x ? 'aviso' : 'ok', 'Puede ser histórico (BO no siempre se registró)'),
            $fila('Completadas (CO) sin envío (EN)', (string) ($x = $c("select count(*) as n from (select distinct esso_id_solicitud from estado_solicitud where esso_siglas='CO') e where not exists (select 1 from estado_solicitud b where b.esso_id_solicitud=e.esso_id_solicitud and b.esso_siglas='EN')")), $x ? 'error' : 'ok'),
            $fila('Estados generales 7/8/9 en el catálogo', (string) ($x = $c('select count(*) as n from c_estado_solicitud where ceso_id_c_estado_solicitud in (7, 8, 9)')).' de 3', $x === 3 ? 'ok' : 'error', 'La aplicación no crea estos registros'),
            $fila('Eventos de etapa con los IDs 1–6 (histórico / H-20 apagada)', (string) $c('select count(*) as n from estado_solicitud where esso_id_c_estado_solicitud between 1 and 6'), 'ok', 'Con H-20 efectiva las etapas nuevas van a JSON'),
        ];

        // H-20 y autorización de datos: configurado vs efectivo
        $ec = (bool) config('anfeca_8088.etapas_json.activa'); $ee = EtapasSolicitud::activa();
        $ac = (bool) config('anfeca_8088.autorizacion_datos_json.activa'); $ae = AutorizacionDatos::activa();
        $j = $this->contadoresJson();
        $dEt = $this->seguro(fn () => app(EtapasSolicitud::class)->diagnosticar(), null);
        $dAu = $this->seguro(fn () => app(AutorizacionDatos::class)->diagnosticar(), null);
        $h20 = [
            $fila('Etapas JSON (H-20): configurada → efectiva', ($ec ? 'activa' : 'apagada').' → '.($ee ? 'ACTIVA' : 'inactiva'), $ec === $ee ? 'ok' : 'aviso', 'ANFECA_ETAPAS_JSON; efectiva solo con testigo de commit (pg_xact_status)'),
            $fila('Evidencias de etapas', json_encode($j['etapas'], JSON_UNESCAPED_UNICODE), ($j['etapas']['corruptos'] + $j['etapas']['ambiguas']) > 0 ? 'error' : ($j['etapas']['pendientes'] > 0 ? 'aviso' : 'ok')),
            $fila('Hallazgos graves de etapas', $dEt === null ? 'no se pudo diagnosticar' : (string) count($dEt['graves']), $dEt === null || $dEt['graves'] ? 'error' : 'ok', $dEt ? implode(' | ', array_slice($dEt['graves'], 0, 3)) : null),
        ];
        $aut = [
            $fila('Autorización de datos en JSON: configurada → efectiva', ($ac ? 'activa' : 'apagada').' → '.($ae ? 'ACTIVA' : 'inactiva'), $ae ? 'ok' : 'error', 'ANFECA_AUTORIZACION_JSON debe estar activa para registrar nuevas autorizaciones; sin ella se rechazan (no se escribe DATOS_AUTORIZADOS)'),
            $fila('Autorizaciones históricas (valor DATOS_AUTORIZADOS)', (string) $c("select count(*) as n from usuario where usua_estatus='DATOS_AUTORIZADOS'")),
            $fila('Evidencias de autorización (JSON)', json_encode($j['autorizacion'], JSON_UNESCAPED_UNICODE), ($j['autorizacion']['corruptos'] + $j['autorizacion']['ambiguas']) > 0 ? 'error' : ($j['autorizacion']['pendientes'] > 0 ? 'aviso' : 'ok')),
            $fila('Hallazgos graves de autorización', $dAu === null ? 'no se pudo diagnosticar' : (string) count($dAu['graves']), $dAu === null || $dAu['graves'] ? 'error' : 'ok', $dAu ? implode(' | ', array_slice($dAu['graves'], 0, 3)) : null),
        ];

        // Auditoría OPERATIVA (acciones de usuarios; cadena de huellas en el almacén privado) — distinta de la auditoría técnica de PostgreSQL
        $v = $this->seguro(fn () => AuditoriaAdmin::verificar(), ['ok' => false, 'registros' => 0, 'archivos' => 0, 'error' => 'no se pudo verificar']);
        $op = [$fila('Cadena de huellas de la auditoría operativa', $v['ok'] ? $v['registros'].' registro(s) íntegros en '.$v['archivos'].' archivo(s)' : 'INTEGRIDAD ROTA: '.$v['error'], $v['ok'] ? 'ok' : 'error', 'Evidencia en el almacén privado (sin tablas); no contiene contraseñas, hashes ni tokens'),
            $fila('Evidencia disponible para operaciones sensibles', AuditoriaAdmin::disponible() ? 'sí' : 'NO: las operaciones sensibles se deniegan', AuditoriaAdmin::disponible() ? 'ok' : 'error')];
        foreach ($this->seguro(fn () => AuditoriaAdmin::recientes(12), []) as $r) {
            $op[] = $fila(date('d/m/Y H:i', strtotime((string) $r['momento'])).' · '.$r['accion'], 'actor #'.$r['actor'].($r['objetivo'] ? ' → cuenta #'.$r['objetivo'] : '').' · '.$r['resultado'], in_array($r['resultado'], ['rechazada', 'denegada'], true) ? 'aviso' : 'ok',
                collect($r)->only(['rol', 'perfil', 'zona', 'estatus_anterior', 'estatus_nuevo', 'motivo', 'codigo'])->map(fn ($x, $k) => "$k=$x")->implode('; ') ?: null);
        }

        return ['grupos' => [
            ['titulo' => 'Correspondencia con el modelo institucional', 'filas' => $modelo],
            ['titulo' => 'Integridad de datos', 'filas' => $integridad],
            ['titulo' => 'Estados de usuario', 'filas' => $usuarios],
            ['titulo' => 'Estados de solicitud', 'filas' => $estSol],
            ['titulo' => 'Funcionamiento efectivo de H-20 (etapas)', 'filas' => $h20],
            ['titulo' => 'Autorización de datos personales', 'filas' => $aut],
            ['titulo' => 'Auditoría operativa del módulo técnico (acciones de usuarios)', 'filas' => $op],
        ]];
    }

    /** Incidencias OPERATIVAS (que impiden o ponen en riesgo concluir trámites), calculadas en cada consulta; sin tickets ni almacenamiento propio. */
    private function incidenciasOperativas(array $acuses): array
    {
        $inc = [];
        $agregar = function (string $codigo, string $gravedad, string $titulo, string $evidencia, string $seguimiento) use (&$inc) {
            $inc[] = ['codigo' => $codigo, 'gravedad' => $gravedad, 'estado' => 'abierta', 'titulo' => $titulo, 'evidencia' => $evidencia, 'seguimiento' => $seguimiento];
        };
        if (($acuses['sin_acuse'] ?? 0) > 0) {
            $agregar('ENVIADAS_SIN_ACUSE', 'alta', 'Solicitudes enviadas sin acuse original', $acuses['sin_acuse'].' de '.$acuses['enviadas'].' solicitudes enviadas', 'Revisar la carpeta de acuses y el respaldo; no regenerar sin autorización.');
        }
        $d = $this->seguro(fn () => app(EtapasSolicitud::class)->diagnosticar(), null);
        if ($d === null) {
            $agregar('JSON_ETAPAS_ILEGIBLE', 'alta', 'No se pudo diagnosticar la evidencia de etapas', 'El diagnóstico lanzó una excepción (ver registros).', 'Revisar permisos y existencia del almacén privado.');
        } else {
            foreach (array_merge($d['graves'], $d['avisos']) as $m) {
                if ($this->avisoUbicacionResuelto((string) $m)) {
                    continue;   // el almacén es persistente (enlace o montaje externo): no es una incidencia
                }
                [$cod, $grav, $tit, $seg] = $this->clasificarHallazgoJson((string) $m, 'ETAPAS', 'etapas');
                $agregar($cod, $grav, $tit, (string) $m, $seg);
            }
        }
        $a = $this->seguro(fn () => app(AutorizacionDatos::class)->diagnosticar(), null);
        foreach (array_merge($a['graves'] ?? [], $a['avisos'] ?? []) as $m) {
            if ($this->avisoUbicacionResuelto((string) $m)) {
                continue;
            }
            [$cod, $grav, $tit, $seg] = $this->clasificarHallazgoJson((string) $m, 'AUTORIZACION', 'autorizacion');
            $agregar($cod, $grav, $tit, (string) $m, $seg);
        }
        $resumen = ['alta' => 0, 'media' => 0, 'baja' => 0];
        foreach ($inc as $i) {
            $resumen[$i['gravedad']]++;
        }

        return ['resumen' => $resumen, 'datos' => $inc];
    }

    /**
     * CLASIFICA un hallazgo del diagnóstico de evidencias JSON por su NATURALEZA (no por el cubo grave/aviso): configuración del almacén, persistencia (ubicación), evidencia
     * pendiente, ambigua, corrupción o desalineación con PostgreSQL. Cada clase lleva su propia recomendación; `recuperar` solo corresponde a evidencias PENDIENTES.
     *
     * @return array{0:string,1:string,2:string,3:string} código, gravedad, título, seguimiento
     */
    private function clasificarHallazgoJson(string $m, string $dominio, string $comando): array
    {
        $cmd = $dominio === 'ETAPAS' ? 'anfeca:etapas' : 'anfeca:autorizacion';
        $d = $dominio === 'ETAPAS' ? 'de etapas' : 'de autorización de datos';

        return match (true) {
            str_contains($m, 'dentro del directorio de la versión') => ['PERSISTENCIA_ALMACEN_EN_VERSION', 'media', 'Persistencia: el almacén privado reside dentro del directorio de la versión instalada',
                'Es un asunto de CONFIGURACIÓN y persistencia, no una evidencia pendiente: NO ejecutar recuperar. Trasladar el almacén a un volumen persistente enlazado siguiendo docs/fase17_2/20_ESTRATEGIA_PERSISTENCIA_PRIVADA.md (procedimiento verificable a cargo de la institución).'],
            preg_match('/no existe o no es accesible|no es escribible|dentro de public|Permisos demasiado abiertos/', $m) === 1 => ['CONFIGURACION_ALMACEN_'.$dominio, 'alta', 'Configuración del almacén privado ('.$d.')',
                'Corregir ruta, propietario o permisos (0750) del almacén; no es un problema de evidencias y recuperar no lo resuelve.'],
            str_contains($m, 'pendiente desde hace') => ['JSON_'.$dominio.'_PENDIENTE', 'media', 'Evidencia '.$d.' pendiente de confirmar',
                'Ejecutar '.$cmd.' recuperar (resuelve la evidencia pendiente por el testigo de commit de PostgreSQL).'],
            str_contains($m, 'ambigua') => ['JSON_'.$dominio.'_AMBIGUA', 'alta', 'Evidencia '.$d.' ambigua',
                'No ejecutar recuperar: requiere revisión administrativa por escrito (la evidencia no se reconstruye ni se infiere).'],
            preg_match('/corrupto|ilegible|alterada|huella/', $m) === 1 => ['JSON_'.$dominio.'_CORRUPCION', 'alta', 'Evidencia '.$d.' corrupta o alterada',
                'No reconstruir ni editar el JSON; restaurar el respaldo coordinado o regularizar por escrito.'],
            preg_match('/sin solicitud en PostgreSQL|sin cuenta en PostgreSQL|desalineada|sin evidencia de|ninguna evidencia|no corresponde/', $m) === 1 => ['JSON_'.$dominio.'_DESALINEADA', 'alta', 'Evidencia '.$d.' desalineada con PostgreSQL',
                'Probable pérdida de archivos o restauración incompleta: restaurar el respaldo coordinado de archivos y base; no reconstruir autorizaciones ni fechas.'],
            default => ['JSON_'.$dominio.'_INCONSISTENCIA', 'alta', 'Inconsistencia en la evidencia '.$d, 'Revisar el detalle y regularizar por escrito; no editar el JSON.'],
        };
    }

    /**
     * El diagnóstico de H-20 (protegido, no se modifica) avisa «el almacén está dentro del directorio de la versión» por la ruta LÓGICA. Si la ubicación real es persistente
     * (bind mount externo, enlace o ruta fuera de la versión) ese aviso ya no es una incidencia. Si no se puede verificar, se conserva (no se afirma persistencia).
     */
    private function avisoUbicacionResuelto(string $m): bool
    {
        if (!str_contains($m, 'dentro del directorio de la versión')) {
            return false;
        }
        $p = $this->seguro(fn () => PersistenciaAlmacen::analizar(), null);

        return $p !== null && $p['persistente'] === true;
    }

    /** Fila «Persistencia del almacén»: reconoce enlace, bind mount externo y ubicación fuera de la versión (OBS-17.2-04). */
    private function filaPersistencia(callable $fila): array
    {
        $p = $this->seguro(fn () => PersistenciaAlmacen::analizar(), ['tipo' => 'no_verificable', 'persistente' => null, 'detalle' => 'No se pudo analizar la ubicación del almacén.', 'montaje' => null]);
        $valor = match ($p['tipo']) {
            'montaje_externo' => 'Montaje externo (bind mount) · '.($p['montaje']['punto'] ?? ''),
            'enlace' => 'Enlace a volumen externo',
            'fuera_de_version' => 'Fuera del directorio de la versión',
            'dentro_de_version' => 'DENTRO del directorio de la versión',
            default => 'No verificable',
        };

        return $fila('Persistencia del almacén privado', $valor, match (true) { $p['persistente'] === true => 'ok', $p['persistente'] === false => 'aviso', default => 'aviso' },
            $p['detalle'].($p['tipo'] === 'montaje_externo' ? ' Dependencia: el servicio PHP-FPM debe iniciarse DESPUÉS de que el montaje esté activo (ver docs/fase17_2/20_ESTRATEGIA_PERSISTENCIA_PRIVADA.md).' : ''));
    }

    private function contadoresJson(): array
    {
        $c = fn (array $d) => ['archivos' => $d['resumen']['archivos'], 'pendientes' => $d['resumen']['pendientes'], 'ambiguas' => $d['resumen']['ambiguas'], 'corruptos' => $d['resumen']['corruptos']];

        return ['etapas' => $this->seguro(fn () => $c(app(EtapasSolicitud::class)->diagnosticar()), ['archivos' => 0, 'pendientes' => 0, 'ambiguas' => 0, 'corruptos' => 1]),
            'autorizacion' => $this->seguro(fn () => $c(app(AutorizacionDatos::class)->diagnosticar()), ['archivos' => 0, 'pendientes' => 0, 'ambiguas' => 0, 'corruptos' => 1])];
    }
}
