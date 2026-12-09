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

/**
 * Inicialización segura del primer Admin técnico desde el navegador (C01, consolidada en la Fase 17.1 final).
 *
 * Confianza = paquete aprobado institucionalmente: la autorización inicial (identidad con KDF, origen, ventana, catálogo) viene FIRMADA en el TAR
 * (AutorizacionInicialAdmin); quien despliega no ejecuta Artisan ni SQL, no edita el .env ni genera credenciales. La coincidencia de correo
 * NO concede nada: habilita el envío de un enlace de un solo uso (30 min; uno nuevo invalida el anterior) cuya apertura demuestra la titularidad
 * del buzón; el privilegio lo da el rol `admin` de ROL_PRIVILEGIO tras el alta transaccional y la verificación efectiva de acceso.
 *
 * Ventana de 24 h: se inicia con la PRIMERA solicitud web tras el despliegue autorizado y se guarda en el almacén privado (persiste a reinicios y a
 * despliegues; solo una autorización firmada DISTINTA —otro id— abre otra ventana: es la recuperación excepcional). Se cierra: al activarse, al vencer,
 * o si existe cualquier cuenta con rol `admin`. No se reabre porque el Admin quede inactivo. Un intento fallido no consume la autorización.
 * Catálogo: si faltan el rol/privilegios solo se registran con autorización EXPRESA FIRMADA y exactamente las cinco filas aprobadas.
 * Sin tablas, columnas, llaves, índices ni secuencias nuevas.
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

    private const MAX_ENLACES_POR_HORA = 5;

    private const SEGUNDOS_ENTRE_ENLACES = 60;

    private ?array $autorizacion = null;

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    /** Huella de las cinco filas de catálogo que la institución puede autorizar (va dentro de la autorización firmada). */
    public static function catalogoSha256(): string
    {
        return hash('sha256', AutorizacionInicialAdmin::canonico(self::FILAS_CATALOGO));
    }

    private function ruta(string $clave): string
    {
        return (string) config('anfeca_admin.inicializacion.'.$clave);
    }

    /** @return array{ok: bool, motivo: ?string, payload: ?array} */
    public function autorizacion(): array
    {
        return $this->autorizacion ??= (new AutorizacionInicialAdmin((string) config('anfeca_admin.inicializacion.directorio')))->cargar();
    }

    // ------------------------------------------------------------------------------------------------ ventana de 24 h

    /** @return ?array{autorizacion_id: string, inicio: int, expira: int} */
    public function ventana(): ?array
    {
        $p = $this->autorizacion()['payload'] ?? null;
        try {
            $v = $this->almacen->leer($this->ruta('marca_ventana'));
        } catch (\Throwable) {
            return null;
        }

        return $p !== null && is_array($v) && ($v['autorizacion_id'] ?? null) === $p['id'] && isset($v['inicio'], $v['expira']) ? $v : null;
    }

    /** Se llama en cada petición web: la ventana comienza con la PRIMERA tras el despliegue autorizado y nunca se reinicia con la misma autorización. */
    public function registrarPrimeraOperacion(): void
    {
        try {
            $a = $this->autorizacion();
            $p = $a['payload'];
            if (!$a['ok'] || !AutorizacionInicialAdmin::origenCoincide($p, (string) config('app.url')) || $this->ventana() !== null) {
                return;
            }
            $this->almacen->bloqueado($this->ruta('marca_ventana'), function () use ($p) {
                $actual = $this->almacen->leer($this->ruta('marca_ventana'));
                if (is_array($actual) && ($actual['autorizacion_id'] ?? null) === $p['id']) {
                    return;
                }
                $inicio = now()->getTimestamp();
                $expira = $inicio + (int) $p['ventana_horas'] * 3600;
                if (isset($p['no_despues']) && ($limite = strtotime((string) $p['no_despues'])) !== false) {
                    $expira = min($expira, $limite);
                }
                $this->almacen->escribir($this->ruta('marca_ventana'), ['autorizacion_id' => $p['id'], 'inicio' => $inicio, 'expira' => $expira]);
            });
        } catch (\Throwable) {
            // Sin almacén privado la ventana no se inicia (falla cerrado: estado() lo informa).
        }
    }

    /** @return array{abierta: bool, motivo: ?string, ambiente: ?string, vence: ?int, cerrada: bool, catalogo: bool, catalogo_autorizado: bool, correo_real: bool, autorizacion_id: ?string} */
    public function estado(): array
    {
        $a = $this->autorizacion();
        $p = $a['payload'];
        $cerrada = $this->cerrada();
        $catalogo = $this->catalogoCompleto();
        $autorizaCatalogo = $p !== null && ($p['catalogo']['autoriza'] ?? false) === true && ($p['catalogo']['sha256'] ?? '') === self::catalogoSha256();
        $real = $this->correoEfectivo();
        $v = $p !== null ? $this->ventana() : null;
        $ahora = now()->getTimestamp();
        $motivo = match (true) {
            !$a['ok'] => $a['motivo'],
            !AutorizacionInicialAdmin::origenCoincide($p, (string) config('app.url')) => 'origen_no_autorizado',
            $cerrada === 'almacen' => 'almacen_privado_no_disponible',
            $cerrada !== false => 'inicializacion_cerrada',
            $v === null => 'ventana_no_iniciada',
            $ahora >= (int) $v['expira'] => 'ventana_vencida',
            !$catalogo && !$autorizaCatalogo => 'catalogo_admin_no_registrado',
            !$real => 'correo_simulado_en_produccion',
            default => null,
        };

        return ['abierta' => $motivo === null, 'motivo' => $motivo, 'ambiente' => $p['ambiente'] ?? null, 'vence' => $v['expira'] ?? null, 'cerrada' => $cerrada !== false,
            'catalogo' => $catalogo, 'catalogo_autorizado' => $autorizaCatalogo, 'correo_real' => $real, 'autorizacion_id' => $p['id'] ?? null];
    }

    /** Cierre persistente: marca privada o cualquier cuenta con rol admin (cualquier estatus). @return false|string false = abierta; 'cierre'|'cuenta'; 'almacen' si no responde (falla cerrado) */
    public function cerrada(): false|string
    {
        try {
            if ($this->almacen->existe($this->ruta('marca_cierre'))) {
                return 'cierre';
            }
        } catch (\Throwable) {
            return 'almacen';
        }

        return DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', Cuenta::ROL_ADMIN)->exists() ? 'cuenta' : false;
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

    // ------------------------------------------------------------------------------------------------ enlaces

    /** Solicita el enlace. Respuesta pública idéntica en todos los casos; el motivo interno se registra sin secretos. */
    public function solicitar(string $correo): void
    {
        $e = $this->estado();
        if (!$e['abierta']) {
            Log::info('admin.inicializacion', ['accion' => 'solicitud', 'resultado' => 'rechazada', 'motivo' => $e['motivo']]);

            return;
        }
        if (!AutorizacionInicialAdmin::identidadCoincide($this->autorizacion()['payload'], $correo)) {
            Log::info('admin.inicializacion', ['accion' => 'solicitud', 'resultado' => 'rechazada', 'motivo' => 'identidad_no_autorizada']);

            return;
        }
        $correo = AutorizacionInicialAdmin::normalizarCorreo($correo);
        $token = $this->emitirEnlace();
        if ($token === null) {
            Log::info('admin.inicializacion', ['accion' => 'solicitud', 'resultado' => 'limitada', 'motivo' => 'frecuencia']);

            return;
        }
        $enlace = route('admin.activacion.completar').'#'.http_build_query(['t' => $token, 'e' => $correo], '', '&', PHP_QUERY_RFC3986);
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

    /** Un enlace nuevo INVALIDA el anterior. Solo se guarda el hash del token. null si se excede la frecuencia (1/min y 5/h). */
    private function emitirEnlace(): ?string
    {
        return $this->almacen->bloqueado($this->ruta('marca_enlace'), function () {
            $ahora = now()->getTimestamp();
            $actual = $this->almacen->leer($this->ruta('marca_enlace')) ?? [];
            $recientes = array_values(array_filter((array) ($actual['solicitudes'] ?? []), fn ($t) => $t > $ahora - 3600));
            if (count($recientes) >= self::MAX_ENLACES_POR_HORA || ($recientes !== [] && $ahora - max($recientes) < self::SEGUNDOS_ENTRE_ENLACES)) {
                return null;
            }
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $recientes[] = $ahora;
            $this->almacen->escribir($this->ruta('marca_enlace'), ['hash' => hash('sha256', $token), 'expira' => $ahora + (int) config('anfeca_admin.inicializacion.minutos_enlace') * 60, 'solicitudes' => $recientes]);

            return $token;
        });
    }

    private function enlaceVigente(string $token): bool
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return false;
        }
        try {
            $e = $this->almacen->leer($this->ruta('marca_enlace'));
        } catch (\Throwable) {
            return false;
        }

        return is_array($e) && isset($e['hash'], $e['expira']) && (int) $e['expira'] > now()->getTimestamp() && hash_equals((string) $e['hash'], hash('sha256', $token));
    }

    public function enlaceValido(#[\SensitiveParameter] string $token, string $correo): bool
    {
        return $this->estado()['abierta'] && $this->enlaceVigente($token) && AutorizacionInicialAdmin::identidadCoincide($this->autorizacion()['payload'], $correo);
    }

    // ------------------------------------------------------------------------------------------------ alta

    /**
     * Completa la activación. Devuelve null si se activó, o el código del rechazo (sin datos personales). Un rechazo NO consume el enlace ni la autorización.
     *
     * @param array{nombre: string, apellido: string, apellido_materno?: ?string, curp: string, rfc: string, password: string} $d
     */
    public function completar(#[\SensitiveParameter] string $token, string $correo, #[\SensitiveParameter] array $d): ?string
    {
        $correo = AutorizacionInicialAdmin::normalizarCorreo($correo);
        $e0 = $this->estado();
        if (!$e0['abierta']) {
            return $e0['motivo'];
        }
        if (!$this->enlaceVigente($token) || !AutorizacionInicialAdmin::identidadCoincide($this->autorizacion()['payload'], $correo)) {
            return 'enlace_invalido';
        }
        try {
            $resultado = DB::transaction(function () use ($token, $correo, $d) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:inicializacion-admin'))");   // serializa activaciones simultáneas
                $e = $this->estado();                                                                     // se revalida YA con el bloqueo
                if (!$e['abierta']) {
                    throw new \DomainException((string) $e['motivo']);
                }
                if (!$this->enlaceVigente($token)) {
                    throw new \DomainException('enlace_invalido');
                }
                $curp = mb_strtoupper(trim($d['curp']));
                $rfc = mb_strtoupper(trim($d['rfc']));
                $existente = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$correo])->first();
                // Primero TODAS las validaciones; cualquier rechazo lanza DomainException y la transacción se revierte completa (catálogo incluido).
                if ($existente) {
                    $persona = DB::table('persona')->where('pers_id_persona', $existente->usua_id_persona)->first();
                    if ($existente->rol !== Cuenta::ROL_SOLICITANTE || !$persona || mb_strtoupper((string) $persona->pers_curp) !== $curp
                        || DB::table('solicitud')->where('soli_id_persona', $existente->usua_id_persona)->exists()) {
                        throw new \DomainException('cuenta_existente_no_reutilizable');
                    }
                } elseif (DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->exists() || DB::table('persona')->whereRaw('upper(pers_rfc) = ?', [$rfc])->exists()
                    || DB::table('comunicacion')->whereRaw('lower(comu_valor) = ?', [$correo])->exists()) {
                    throw new \DomainException('datos_duplicados');
                }
                $rolId = $this->asegurarCatalogo();
                if ($existente) {
                    // Reutilización SOLO si es una cuenta de solicitante sin trámite alguno y la CURP coincide con la persona.
                    DB::table('usuario')->where('usua_id_usuario', $existente->usua_id_usuario)
                        ->update(['usua_id_rol' => $rolId, 'usua_contrasenia' => Hash::make($d['password']), 'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO')]);
                } else {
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
        } catch (\DomainException $rechazo) {
            return $rechazo->getMessage();   // rechazo de negocio: nada se escribió; el enlace y la ventana siguen vigentes
        } catch (\Throwable $ex) {
            // La transacción se revirtió completa (persona, usuario, comunicación y catálogo): el enlace y la ventana siguen vigentes para reintentar.
            Log::warning('admin.inicializacion', ['accion' => 'activacion', 'resultado' => 'fallo', 'motivo' => $ex instanceof \RuntimeException ? $ex->getMessage() : class_basename($ex)]);

            return 'error_de_activacion';
        }
        if ($resultado === null) {
            try {
                $this->almacen->escribir($this->ruta('marca_cierre'), ['cerrada' => true, 'momento' => now()->toIso8601String(), 'autorizacion_id' => $this->autorizacion()['payload']['id']]);
                $this->almacen->eliminar($this->ruta('marca_enlace'));
            } catch (\Throwable) {
                // El cierre ya está garantizado por la existencia de la cuenta admin (cierre derivado de la base).
            }
        }
        Log::info('admin.inicializacion', ['accion' => 'activacion', 'resultado' => $resultado ?? 'activada', 'motivo' => $resultado]);

        return $resultado;
    }

    /** Devuelve el id del rol admin; registra las cinco filas SOLO con autorización EXPRESA FIRMADA y exactamente esas filas (dentro de la transacción). */
    private function asegurarCatalogo(): int
    {
        if (!$this->catalogoCompleto()) {
            if (!$this->estado()['catalogo_autorizado']) {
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
}
