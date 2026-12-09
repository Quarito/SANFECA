<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Notifications\EnlaceActivacionAdmin;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * C01 · Inicialización segura del primer Admin técnico desde el navegador (opción D de PROPUESTA_INICIALIZACION_ADMIN.md).
 *
 * Autorización = (1) identidad institucional previamente autorizada en el DESPLIEGUE (ANFECA_ADMIN_INICIAL_CORREO), (2) titularidad
 * demostrada del buzón (enlace firmado de un solo uso enviado a ese correo) y (3) validación en el backend. La coincidencia de correo
 * por sí sola NO concede nada: solo permite que se envíe el enlace. El privilegio lo da el rol `admin` de ROL_PRIVILEGIO.
 *
 * Cierre PERSISTENTE: la inicialización queda cerrada si existe la marca privada de cierre O si existe cualquier cuenta con rol `admin`
 * (cualquier estatus). No se reabre porque no haya un Admin activo; la recuperación del acceso es otro procedimiento (anfeca:admin-alta
 * --restablecer, o el Admin/superusuario). Si el almacén privado no está disponible, falla cerrado.
 *
 * Catálogo: si faltan el rol/privilegios, la activación se NIEGA salvo autorización expresa (ANFECA_ADMIN_INICIAL_CATALOGO), caso en el
 * que registra exactamente cinco filas (rol admin; admin_tecnico; admin_usuarios; dos asignaciones) en una sola transacción.
 * El Admin nunca tiene solicitudes académicas. Sin DDL; sin tablas, columnas, llaves, índices ni secuencias nuevas.
 */
final class InicializacionAdmin
{
    public const FILAS_CATALOGO = [
        'rol' => ['rol_nombre' => Cuenta::ROL_ADMIN],
        'privilegio' => [
            [AutorizacionAdmin::PRIVILEGIO_TECNICO, 'Acceso al módulo técnico (consultas de solo lectura)'],
            [AutorizacionAdmin::PRIVILEGIO_USUARIOS, 'Gestión de cuentas administrativas (superusuario y coordinador regional)'],
        ],
    ];

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    /** @return array{abierta: bool, motivo: ?string, configurada: bool, cerrada: bool, catalogo: bool, registra_catalogo: bool, correo_real: bool} */
    public function estado(): array
    {
        $configurada = $this->autorizado() !== '';
        $cerrada = $this->cerrada();
        $catalogo = $this->catalogoCompleto();
        $registra = (bool) config('anfeca_admin.inicializacion.registrar_catalogo');
        $real = $this->correoEfectivo();
        $motivo = match (true) {
            !$configurada => 'identidad_no_autorizada_en_el_despliegue',
            $cerrada => 'inicializacion_cerrada',
            !$catalogo && !$registra => 'catalogo_admin_no_registrado',
            !$real => 'correo_simulado_en_produccion',
            default => null,
        };

        return ['abierta' => $motivo === null, 'motivo' => $motivo, 'configurada' => $configurada, 'cerrada' => $cerrada, 'catalogo' => $catalogo,
            'registra_catalogo' => $registra, 'correo_real' => $real];
    }

    /** Cierre persistente: marca privada o cualquier cuenta con rol admin. Falla cerrado si el almacén no responde. */
    public function cerrada(): bool
    {
        try {
            $marca = $this->almacen->existe((string) config('anfeca_admin.inicializacion.marca_cierre'));
        } catch (\Throwable) {
            return true;
        }

        return $marca || DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', Cuenta::ROL_ADMIN)->exists();
    }

    public function catalogoCompleto(): bool
    {
        $rol = DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->value('rol_id_rol');
        if (!$rol) {
            return false;
        }
        $tiene = DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')
            ->where('rp.ropr_id_rol', $rol)->pluck('p.priv_nombre')->all();

        return array_diff([AutorizacionAdmin::PRIVILEGIO_TECNICO, AutorizacionAdmin::PRIVILEGIO_USUARIOS], $tiene) === [];
    }

    /** En producción el enlace nunca se «envía» a un transporte simulado (log/array): el token quedaría en un archivo. */
    public function correoEfectivo(): bool
    {
        return !app()->environment('production') || !in_array((string) config('mail.default'), ['log', 'array'], true);
    }

    /** Solicita el enlace. Respuesta pública idéntica en todos los casos; el motivo interno se registra sin secretos. */
    public function solicitar(string $correo): void
    {
        $correo = mb_strtolower(trim($correo));
        $e = $this->estado();
        if (!$e['abierta']) {
            Log::info('admin.inicializacion', ['accion' => 'solicitud', 'resultado' => 'rechazada', 'motivo' => $e['motivo']]);

            return;
        }
        if (!hash_equals($this->autorizado(), $correo)) {
            Log::info('admin.inicializacion', ['accion' => 'solicitud', 'resultado' => 'rechazada', 'motivo' => 'identidad_no_autorizada']);

            return;
        }
        $enlace = route('admin.activacion.completar').'#'.http_build_query(['t' => $this->emitir($correo), 'e' => $correo], '', '&', PHP_QUERY_RFC3986);
        $minutos = (int) config('anfeca_admin.inicializacion.minutos_enlace');
        \Illuminate\Support\defer(function () use ($correo, $enlace, $minutos) {
            try {
                Notification::route('mail', $correo)->notify(new EnlaceActivacionAdmin($enlace, $minutos));
            } catch (\Throwable $ex) {
                Log::warning('admin.inicializacion', ['accion' => 'envio', 'resultado' => 'fallo', 'motivo' => class_basename($ex)]);
            }
        });
        Log::info('admin.inicializacion', ['accion' => 'solicitud', 'resultado' => 'enlace_emitido']);
    }

    public function enlaceValido(#[\SensitiveParameter] string $token, string $correo): bool
    {
        $correo = mb_strtolower(trim($correo));

        return $this->estado()['abierta'] && $this->firmaCorrecta($token, $correo);
    }

    /**
     * Completa la activación. Devuelve null si se activó, o el código del rechazo (sin datos personales).
     *
     * @param array{nombre: string, apellido: string, apellido_materno?: ?string, curp: string, rfc: string, password: string} $d
     */
    public function completar(#[\SensitiveParameter] string $token, string $correo, #[\SensitiveParameter] array $d): ?string
    {
        $correo = mb_strtolower(trim($correo));
        if (!$this->firmaCorrecta($token, $correo)) {
            return 'enlace_invalido';
        }
        try {
            $resultado = DB::transaction(function () use ($correo, $d) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:inicializacion-admin'))");   // serializa activaciones simultáneas
                $e = $this->estado();                                                                     // se revalida YA con el bloqueo
                if (!$e['abierta']) {
                    return $e['motivo'];
                }
                $rolId = $this->asegurarCatalogo();
                $curp = mb_strtoupper(trim($d['curp']));
                $rfc = mb_strtoupper(trim($d['rfc']));
                $existente = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$correo])->first();
                if ($existente) {
                    $personaId = (int) $existente->usua_id_persona;
                    // Reutilización SOLO si es una cuenta de solicitante sin trámite alguno y la CURP coincide con la persona.
                    $persona = DB::table('persona')->where('pers_id_persona', $personaId)->first();
                    if ($existente->rol !== Cuenta::ROL_SOLICITANTE || !$persona || mb_strtoupper((string) $persona->pers_curp) !== $curp
                        || DB::table('solicitud')->where('soli_id_persona', $personaId)->exists()) {
                        return 'cuenta_existente_no_reutilizable';
                    }
                    DB::table('usuario')->where('usua_id_usuario', $existente->usua_id_usuario)
                        ->update(['usua_id_rol' => $rolId, 'usua_contrasenia' => Hash::make($d['password']), 'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO')]);
                } else {
                    if (DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->exists() || DB::table('persona')->whereRaw('upper(pers_rfc) = ?', [$rfc])->exists()
                        || DB::table('comunicacion')->whereRaw('lower(comu_valor) = ?', [$correo])->exists()) {
                        return 'datos_duplicados';
                    }
                    $personaId = DB::table('persona')->insertGetId([
                        'pers_nombre' => trim($d['nombre']), 'pers_apellido_paterno' => trim($d['apellido']), 'pers_apellido_materno' => ($d['apellido_materno'] ?? null) ?: null,
                        'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true,
                    ], 'pers_id_persona');
                    DB::table('usuario')->insert(['usua_id_persona' => $personaId, 'usua_id_rol' => $rolId, 'usua_nombre' => $correo,
                        'usua_contrasenia' => Hash::make($d['password']), 'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO')]);
                    DB::table('comunicacion')->insert(['comu_id_persona' => $personaId, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'),
                        'comu_valor' => $correo, 'comu_visible' => true]);
                }
                // Verificación efectiva ANTES de confirmar: la cuenta debe poder entrar (credencial, estatus, persona, rol y privilegio).
                $cuenta = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$correo])->first();
                if (!$cuenta || !(new ProveedorCuentas(app('hash'), Cuenta::class))->validateCredentials($cuenta, ['password' => $d['password']]) || !AutorizacionAdmin::puedeAcceder($cuenta)) {
                    throw new \RuntimeException('verificacion_de_acceso_fallida');
                }
                if (DB::table('solicitud')->where('soli_id_persona', $cuenta->usua_id_persona)->exists()) {
                    throw new \RuntimeException('el_admin_no_puede_tener_solicitudes');
                }

                return null;
            });
        } catch (\Throwable $ex) {
            Log::warning('admin.inicializacion', ['accion' => 'activacion', 'resultado' => 'fallo', 'motivo' => $ex instanceof \RuntimeException ? $ex->getMessage() : class_basename($ex)]);

            return 'error_de_activacion';
        }
        if ($resultado === null) {
            try {
                $this->almacen->escribir((string) config('anfeca_admin.inicializacion.marca_cierre'), ['cerrada' => true, 'momento' => now()->toIso8601String()]);
            } catch (\Throwable) {
                // El cierre ya está garantizado por la existencia de la cuenta admin (cierre derivado de la base).
            }
        }
        Log::info('admin.inicializacion', ['accion' => 'activacion', 'resultado' => $resultado ?? 'activada', 'motivo' => $resultado]);

        return $resultado;
    }

    /** Devuelve el id del rol admin; registra las cinco filas SOLO con autorización expresa (dentro de la transacción de la activación). */
    private function asegurarCatalogo(): int
    {
        if (!$this->catalogoCompleto()) {
            if (!config('anfeca_admin.inicializacion.registrar_catalogo')) {
                throw new \RuntimeException('catalogo_admin_no_registrado');
            }
            $rol = DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->value('rol_id_rol')
                ?? DB::table('rol')->insertGetId(self::FILAS_CATALOGO['rol'], 'rol_id_rol');
            foreach (self::FILAS_CATALOGO['privilegio'] as [$nombre, $descripcion]) {
                $priv = DB::table('privilegio')->where('priv_nombre', $nombre)->value('priv_id_privilegio')
                    ?? DB::table('privilegio')->insertGetId(['priv_nombre' => $nombre, 'priv_descripcion' => $descripcion], 'priv_id_privilegio');
                if (!DB::table('rol_privilegio')->where('ropr_id_rol', $rol)->where('ropr_id_privilegio', $priv)->exists()) {
                    DB::table('rol_privilegio')->insert(['ropr_id_rol' => $rol, 'ropr_id_privilegio' => $priv]);
                }
            }
        }

        return (int) DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->value('rol_id_rol');
    }

    private function autorizado(): string
    {
        return mb_strtolower(trim((string) config('anfeca_admin.inicializacion.correo_autorizado')));
    }

    /** Token = base64url(expiración) . HMAC(APP_KEY derivada; expiración | correo autorizado). No se guarda; el uso único lo da el cierre. */
    private function emitir(string $correo): string
    {
        $exp = now()->addMinutes((int) config('anfeca_admin.inicializacion.minutos_enlace'))->getTimestamp();

        return rtrim(strtr(base64_encode((string) $exp), '+/', '-_'), '=').'.'.$this->firma($exp, $correo);
    }

    private function firmaCorrecta(string $token, string $correo): bool
    {
        if ($correo === '' || !hash_equals($this->autorizado(), $correo) || !preg_match('/^([A-Za-z0-9_-]{4,20})\.([A-Za-z0-9_-]{43})$/', $token, $m)) {
            return false;
        }
        $exp = base64_decode(strtr($m[1], '-_', '+/'), true);
        if ($exp === false || !preg_match('/^\d{10}$/', $exp) || (int) $exp < now()->getTimestamp()) {
            return false;
        }

        return hash_equals($this->firma((int) $exp, $correo), $m[2]);
    }

    private function firma(int $exp, string $correo): string
    {
        $k = (string) config('app.key');
        $k = Str::startsWith($k, 'base64:') ? base64_decode(substr($k, 7)) : $k;

        return rtrim(strtr(base64_encode(hash_hmac('sha256', "admin-inicial|{$exp}|{$correo}", hash_hmac('sha256', 'anfeca:inicializacion-admin', $k, true), true)), '+/', '-_'), '=');
    }
}
