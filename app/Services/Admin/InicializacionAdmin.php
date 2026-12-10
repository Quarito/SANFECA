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
 * del buzón; la facultad técnica la da la autorización FIRMADA (vínculo en el almacén privado) sobre una cuenta con rol `superusuario`, tras el alta transaccional y la verificación efectiva de acceso.
 *
 * Ventana de 24 h: se inicia con la PRIMERA solicitud web tras el despliegue autorizado y se guarda en el almacén privado (persiste a reinicios y a
 * despliegues; solo una autorización firmada DISTINTA —otro id— abre otra ventana: es la recuperación excepcional). Se cierra: al activarse, al vencer,
 * o si existe cualquier autorización técnica vinculada (o una cuenta con el rol heredado `admin`). No se reabre porque el Admin quede inactivo. Un intento fallido no consume la autorización.
 * PERSISTENCIA (Fase 17.2): NO inserta ni modifica catálogos. La cuenta técnica usa el rol institucional EXISTENTE `superusuario` (persona/usuario/comunicación); su
 * autorización técnica (AutorizacionTecnica, vínculo con la autorización firmada) vive en el almacén privado. Si el rol no existe, la activación se niega.
 * Sin tablas, columnas, llaves, índices ni secuencias nuevas; ni roles, privilegios ni asignaciones.
 */
final class InicializacionAdmin
{
    private const MAX_ENLACES_POR_HORA = 5;

    private const SEGUNDOS_ENTRE_ENLACES = 60;

    private ?array $autorizacion = null;

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    private function ruta(string $clave): string
    {
        return (string) config('anfeca_admin.inicializacion.'.$clave);
    }

    /** @return array{ok: bool, motivo: ?string, payload: ?array} */
    /** Documento firmado (incorporado en la configuración o, como respaldo, el archivo del directorio configurado); null si no hay. */
    public static function documentoFirmado(): ?array
    {
        $doc = (new AutorizacionInicialAdmin((string) config('anfeca_admin.inicializacion.directorio'), null))->documento();

        return is_array($doc) && !isset($doc['invalido']) ? $doc : null;
    }

    /** ¿El paquete trae una autorización inicial (incorporada o en archivo)? */
    public static function hayAutorizacion(): bool
    {
        return (new AutorizacionInicialAdmin((string) config('anfeca_admin.inicializacion.directorio'), null))->documento() !== null;
    }

    public function autorizacion(): array
    {
        return $this->autorizacion ??= (new AutorizacionInicialAdmin((string) config('anfeca_admin.inicializacion.directorio'), AutorizacionTecnica::llavePublica()))->cargar();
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
                if (is_array($actual) && isset($actual['autorizacion_id'], $actual['inicio'], $actual['expira'])) {
                    // Autorización RENOVADA: la ventana anterior se ARCHIVA (evidencia para recuperar intentos fallidos de esa autorización); nunca se reinicia la propia.
                    $h = $this->almacen->leer($this->ruta('marca_ventanas_previas')) ?? ['ventanas' => []];
                    $h['ventanas'][] = ['autorizacion_id' => $actual['autorizacion_id'], 'inicio' => (int) $actual['inicio'], 'expira' => (int) $actual['expira'], 'archivada' => now()->getTimestamp()];
                    $this->almacen->escribir($this->ruta('marca_ventanas_previas'), ['ventanas' => array_slice($h['ventanas'], -20)]);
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

    /** @return array{abierta: bool, motivo: ?string, ambiente: ?string, vence: ?int, cerrada: bool, rol_admin: bool, correo_real: bool, autorizacion_id: ?string} */
    public function estado(): array
    {
        $a = $this->autorizacion();
        $p = $a['payload'];
        $cerrada = $this->cerrada();
        // QA-01: Escenario A (existe el rol `admin`: se exige su privilegio `admin_tecnico`; nunca se usa otro rol para eludir su ausencia) o Escenario B (instalación SIN rol
        // `admin`: perfil técnico individual sobre un superusuario con la misma autorización firmada). La aplicación no inserta roles ni asignaciones en ningún caso.
        $rolAdmin = DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->exists();
        $rolB = !$rolAdmin && (bool) config('anfeca_admin.permitir_superusuario_tecnico', true) && DB::table('rol')->where('rol_nombre', Cuenta::ROL_COORDINADOR_NACIONAL)->exists();
        $rol = $rolAdmin || $rolB;
        $priv = $rolB || ($rolAdmin && self::rolAdminConPrivilegio());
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
            !$rol => 'rol_admin_no_existe',
            !$priv => 'rol_admin_sin_privilegio',
            !$real => 'correo_simulado_en_produccion',
            default => null,
        };

        return ['abierta' => $motivo === null, 'motivo' => $motivo, 'ambiente' => $p['ambiente'] ?? null, 'vence' => $v['expira'] ?? null, 'cerrada' => $cerrada !== false,
            'rol_admin' => $rolAdmin, 'escenario' => $rolAdmin ? 'A' : ($rolB ? 'B' : null), 'privilegio_admin' => $priv, 'correo_real' => $real, 'autorizacion_id' => $p['id'] ?? null];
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

        // Cierre derivado de DATOS VÁLIDOS: una cuenta con el rol institucional `admin` (la activación se confirmó en PostgreSQL) o un vínculo técnico cuyo usuario EXISTE.
        // Un vínculo cuyo usuario no existe NO es una activación: puede ser el resto de una transacción revertida; se reconcilia (ver `reconciliar`).
        if (DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', Cuenta::ROL_ADMIN)->exists()) {
            return 'cuenta';
        }
        try {
            $registros = $this->almacen->listar(AutorizacionTecnica::DIRECTORIO, 'cuenta_*.json');
        } catch (\Throwable) {
            return 'almacen';
        }
        if ($registros === []) {
            return false;
        }
        $huerfanos = [];
        foreach ($registros as $ruta) {
            $id = (int) preg_replace('/\D+/', '', basename($ruta));
            if (DB::table('usuario')->where('usua_id_usuario', $id)->exists()) {
                return 'cuenta';
            }
            $huerfanos[] = $ruta;
        }

        return $this->reconciliar($huerfanos) ? false : 'vinculo_sin_resolver';
    }

    /** ¿El rol institucional `admin` tiene asignado el privilegio institucional `admin_tecnico`? (la activación no inserta asignaciones: si falta, se deniega con diagnóstico). */
    public static function rolAdminConPrivilegio(): bool
    {
        return DB::table('rol_privilegio as rp')->join('rol as r', 'r.rol_id_rol', '=', 'rp.ropr_id_rol')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')
            ->where('r.rol_nombre', Cuenta::ROL_ADMIN)->where('p.priv_nombre', Cuenta::PRIV_ADMIN_TECNICO)->exists();
    }

    /** Gancho de falla SOLO para pruebas (local/testing): 'antes_json' | 'despues_json' | 'verificacion' | 'antes_commit' | 'marca_cierre' | 'envio'. */
    public static ?string $fallaPrueba = null;

    private static function falla(string $punto): void
    {
        if (self::$fallaPrueba === $punto && app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('falla_de_prueba:'.$punto);
        }
    }

    /**
     * Reconciliación de vínculos técnicos HUÉRFANOS (archivo sin usuario en PostgreSQL), bajo el mismo bloqueo transaccional de la activación. Solo se recupera con
     * evidencia INEQUÍVOCA; el archivo se RESGUARDA (no se borra) y la evidencia queda en `admin_inicializacion/recuperaciones.json`. Ante cualquier duda se deniega.
     *
     * @param list<string> $registros rutas relativas `admin_tecnico/cuenta_<id>.json`
     * @return bool true si ya no quedan vínculos sin resolver (la activación puede continuar)
     */
    public function reconciliar(array $registros): bool
    {
        $p = $this->autorizacion()['payload'] ?? null;
        $pem = AutorizacionTecnica::llavePublica();
        if ($p === null || $pem === null) {
            return false;
        }
        try {
            return (bool) DB::transaction(function () use ($registros, $p, $pem) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:inicializacion-admin'))");
                $todo = true;
                foreach ($registros as $ruta) {
                    $id = (int) preg_replace('/\D+/', '', basename($ruta));
                    if (DB::table('usuario')->where('usua_id_usuario', $id)->exists()) {
                        return false;   // otra activación se confirmó mientras tanto: ya hay cuenta legítima
                    }
                    $veredicto = $this->evaluarHuerfano($ruta, $id, $p, $pem);
                    if ($veredicto !== null) {
                        $todo = false;
                        $this->registrarRecuperacion(['momento' => now()->toIso8601String(), 'registro' => basename($ruta), 'resultado' => 'denegada', 'motivo' => $veredicto]);
                        Log::warning('admin.inicializacion', ['accion' => 'recuperacion', 'resultado' => 'denegada', 'motivo' => $veredicto]);

                        continue;
                    }
                    $this->resguardar($ruta, $p['id']);
                }

                return $todo;
            });
        } catch (\Throwable $ex) {
            Log::warning('admin.inicializacion', ['accion' => 'recuperacion', 'resultado' => 'fallo', 'motivo' => class_basename($ex), 'detalle' => mb_substr($ex->getMessage(), 0, 160)]);

            return false;
        }
    }

    /** @return ?string null = huérfano INEQUÍVOCO y recuperable; si no, el motivo de la denegación. */
    private function evaluarHuerfano(string $ruta, int $usuarioId, array $p, string $pem): ?string
    {
        try {
            if ($this->almacen->existe($this->ruta('marca_cierre'))) {
                return 'cierre_legitimo_previo';
            }
            $reg = $this->almacen->leer($ruta);
            $rev = $this->almacen->leer(AutorizacionTecnica::REVOCACIONES);
        } catch (\Throwable) {
            return 'almacen_ilegible';
        }
        if (!is_array($reg) || ($reg['tipo'] ?? '') !== 'vinculo') {
            return 'registro_no_es_vinculo_de_activacion';
        }
        $firmado = AutorizacionInicialAdmin::payloadFirmado((array) ($reg['autorizacion'] ?? []), $pem);
        if ($firmado === null) {
            return 'firma_invalida';
        }
        // QA-02: el vínculo puede pertenecer a una autorización ANTERIOR (vencida) de la misma institución: es el caso de una instalación 1.0.9 bloqueada que recibe una
        // autorización renovada. Se exige que la firmó la llave institucional (arriba), que su origen/ambiente siga siendo el de esta instalación y que no haya sido revocada.
        $propia = ($firmado['id'] ?? null) === $p['id'];
        if (!$propia && !AutorizacionInicialAdmin::origenCoincide($firmado, (string) config('app.url'))) {
            return 'autorizacion_anterior_de_otro_origen';
        }
        if (($reg['usuario_id'] ?? null) !== $usuarioId || !hash_equals(AutorizacionTecnica::hmacVinculo($usuarioId, (int) ($reg['persona_id'] ?? 0), (string) $firmado['id'], (array) $firmado['facultades']), (string) ($reg['hmac'] ?? ''))) {
            return 'vinculo_alterado';
        }
        if (isset($rev['cuentas'][(string) $usuarioId]) || isset($rev['autorizaciones'][$firmado['id']])) {
            return 'autorizacion_revocada';
        }
        $vinculado = isset($reg['vinculado']) ? strtotime((string) $reg['vinculado']) : false;
        if ($vinculado === false) {
            return 'sin_fecha_de_vinculo';
        }
        // Ventana en la que se intentó: la vigente (autorización propia) o la ARCHIVADA de la autorización anterior (marca `ventana.json` previa o historial).
        $v = $propia ? $this->ventana() : $this->ventanaDe((string) $firmado['id']);
        if ($v === null || $vinculado < (int) $v['inicio'] - 5 || $vinculado > (int) $v['expira'] + 5) {
            return 'fuera_de_la_ventana';
        }
        // Evidencia de que el alta FALLÓ y no se confirmó. Con testigo de transacción solo vale «aborted»: committed, en curso y DESCONOCIDO/no verificable se deniegan.
        $tieneXid = isset($reg['xid']) && is_string($reg['xid']) && preg_match('/^\d+$/', $reg['xid']);
        if ($tieneXid) {
            $estado = DB::selectOne('select pg_xact_status(?::xid8) as e', [$reg['xid']])->e ?? null;
            if ($estado !== 'aborted') {
                return match ($estado) { 'in progress' => 'transaccion_en_curso', 'committed' => 'transaccion_confirmada_sin_usuario', default => 'transaccion_no_verificable' };
            }
        } elseif (!$this->secuenciaConsumida($usuarioId)) {
            // Vínculo histórico (1.0.9, sin testigo): la ausencia de la cuenta NO basta. Se exige que el identificador YA se haya consumido en la secuencia de USUARIO (el INSERT se
            // intentó y se revirtió) y que el alta no haya dejado una cuenta administrativa ni una persona con usuario.
            return 'sin_evidencia_de_intento_fallido';
        }
        return null;
    }

    /** @return ?array{inicio:int,expira:int} ventana de una autorización ANTERIOR: la marca vigente si aún es suya o el historial archivado al iniciar la nueva. */
    private function ventanaDe(string $autorizacionId): ?array
    {
        try {
            $v = $this->almacen->leer($this->ruta('marca_ventana'));
            if (is_array($v) && ($v['autorizacion_id'] ?? null) === $autorizacionId && isset($v['inicio'], $v['expira'])) {
                return $v;
            }
            foreach ((array) ($this->almacen->leer($this->ruta('marca_ventanas_previas'))['ventanas'] ?? []) as $h) {
                if (is_array($h) && ($h['autorizacion_id'] ?? null) === $autorizacionId && isset($h['inicio'], $h['expira'])) {
                    return $h;
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /** ¿La secuencia de USUARIO ya entregó ese identificador? (un INSERT revertido consume el número; una fila confirmada lo ocuparía). */
    private function secuenciaConsumida(int $usuarioId): bool
    {
        try {
            $seq = DB::selectOne("select pg_get_serial_sequence('usuario', 'usua_id_usuario') as s")->s ?? null;
            if (!is_string($seq) || !preg_match('/^[A-Za-z0-9_."]+$/', $seq)) {
                return false;
            }
            $r = DB::selectOne("select last_value, is_called from {$seq}");

            return $r !== null && (bool) $r->is_called && (int) $r->last_value >= $usuarioId;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Tras un fallo de la activación: resguarda los vínculos sin usuario de ESTA autorización (sin tocar cuentas ni activaciones legítimas). */
    private function compensar(): void
    {
        try {
            $registros = $this->almacen->listar(AutorizacionTecnica::DIRECTORIO, 'cuenta_*.json');
            $huerfanos = array_values(array_filter($registros, fn ($r) => !DB::table('usuario')->where('usua_id_usuario', (int) preg_replace('/\D+/', '', basename($r)))->exists()));
            if ($huerfanos !== []) {
                $this->reconciliar($huerfanos);
            }
        } catch (\Throwable) {
            // La reconciliación perezosa de `cerrada()` lo resolverá en la siguiente consulta.
        }
    }

    private function resguardar(string $ruta, string $autorizacionId): void
    {
        $contenido = $this->almacen->leer($ruta);
        $destino = 'admin_inicializacion/resguardo/'.pathinfo($ruta, PATHINFO_FILENAME).'.'.now()->format('YmdHis').'.json';
        $this->almacen->escribir($destino, ['motivo' => 'vinculo_huerfano_de_activacion_revertida', 'resguardado' => now()->toIso8601String(), 'autorizacion_id' => $autorizacionId, 'original' => $contenido]);
        $this->almacen->eliminar($ruta);   // el original ya está resguardado íntegro; el registro activo se retira para permitir una nueva activación
        AutorizacionTecnica::olvidar();
        $this->registrarRecuperacion(['momento' => now()->toIso8601String(), 'registro' => basename($ruta), 'resultado' => 'recuperada', 'motivo' => 'huerfano_inequivoco', 'autorizacion_id' => $autorizacionId,
            'resguardo' => basename($destino), 'sha256' => hash('sha256', (string) json_encode($contenido))]);
        Log::warning('admin.inicializacion', ['accion' => 'recuperacion', 'resultado' => 'recuperada', 'motivo' => 'huerfano_inequivoco']);
    }

    private function registrarRecuperacion(array $evento): void
    {
        $ruta = $this->ruta('marca_recuperaciones');
        try {
            $this->almacen->bloqueado($ruta, function () use ($ruta, $evento) {
                $r = $this->almacen->leer($ruta) ?? ['eventos' => []];
                $r['eventos'][] = $evento;
                $r['eventos'] = array_slice($r['eventos'], -200);
                $this->almacen->escribir($ruta, $r);
            });
        } catch (\Throwable) {
            // La evidencia también queda en el log (arriba).
        }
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
                self::falla('envio');
                Notification::route('mail', $correo)->notify(new EnlaceActivacionAdmin($enlace, $minutos));
            } catch (\Throwable $ex) {
                Log::warning('admin.inicializacion', ['accion' => 'envio', 'resultado' => 'fallo', 'motivo' => class_basename($ex)]);
                $this->registrarEvento('fallo_correo', class_basename($ex));
                $this->liberarFrecuencia();   // un envío fallido NO consume la cuota de solicitudes: la persona puede pedir otro enlace de inmediato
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
            $idAut = (string) ($this->autorizacion()['payload']['id'] ?? '');
            if (($actual['autorizacion_id'] ?? null) !== $idAut) {
                $actual = [];   // enlaces y cuota de una autorización ANTERIOR (p. ej. 1.0.9) no condicionan a la autorización renovada
            }
            $recientes = array_values(array_filter((array) ($actual['solicitudes'] ?? []), fn ($t) => $t > $ahora - 3600));
            if (count($recientes) >= self::MAX_ENLACES_POR_HORA || ($recientes !== [] && $ahora - max($recientes) < self::SEGUNDOS_ENTRE_ENLACES)) {
                return null;
            }
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $recientes[] = $ahora;
            // Solo HASHES de los enlaces previos (nunca tokens): permiten distinguir «vencido» de «sustituido por uno más reciente». Se acotan a la última hora.
            $anteriores = array_values(array_filter((array) ($actual['anteriores'] ?? []), fn ($a) => is_array($a) && ($a['emitido'] ?? 0) > $ahora - 3600));
            if (isset($actual['hash'], $actual['expira'])) {
                $anteriores[] = ['hash' => $actual['hash'], 'emitido' => (int) ($actual['emitido'] ?? $ahora), 'expira' => (int) $actual['expira']];
            }
            $this->almacen->escribir($this->ruta('marca_enlace'), ['hash' => hash('sha256', $token), 'emitido' => $ahora, 'expira' => $ahora + (int) config('anfeca_admin.inicializacion.minutos_enlace') * 60,
                'solicitudes' => $recientes, 'anteriores' => array_slice($anteriores, -10), 'autorizacion_id' => $idAut]);

            return $token;
        });
    }

    /** Resta la última solicitud de la cuota (el envío falló). El enlace emitido sigue siendo el único vigente hasta que se pida otro. */
    private function liberarFrecuencia(): void
    {
        try {
            $this->almacen->bloqueado($this->ruta('marca_enlace'), function () {
                $m = $this->almacen->leer($this->ruta('marca_enlace'));
                if (is_array($m) && ($m['solicitudes'] ?? []) !== []) {
                    array_pop($m['solicitudes']);
                    $this->almacen->escribir($this->ruta('marca_enlace'), $m);
                }
            });
        } catch (\Throwable) {
        }
    }

    /** Evento operativo SIN datos personales (tipo, motivo técnico, momento) para Diagnóstico: fallos de correo y de almacenamiento. */
    public function registrarEvento(string $tipo, string $motivo): void
    {
        $ruta = $this->ruta('marca_eventos');
        try {
            $this->almacen->bloqueado($ruta, function () use ($ruta, $tipo, $motivo) {
                $r = $this->almacen->leer($ruta) ?? ['eventos' => []];
                $r['eventos'][] = ['momento' => now()->toIso8601String(), 'tipo' => $tipo, 'motivo' => mb_substr($motivo, 0, 80)];
                $r['eventos'] = array_slice($r['eventos'], -100);
                $this->almacen->escribir($ruta, $r);
            });
        } catch (\Throwable) {
        }
    }

    /**
     * Estado DETALLADO del enlace (las dos vigencias son independientes: autorización institucional 24 h; enlace 30 min). Nunca revela si un correo existe.
     *
     * @return array{estado: string, ahora: int, expira: ?int, restante: ?int}
     *   estado: vigente | vencido | sustituido | invalido | autorizacion_vencida | cerrada | almacen | configuracion_incompleta
     */
    public function estadoEnlace(#[\SensitiveParameter] string $token, string $correo): array
    {
        $ahora = now()->getTimestamp();
        $r = fn (string $estado, ?int $expira = null) => ['estado' => $estado, 'ahora' => $ahora, 'expira' => $expira, 'restante' => $expira !== null ? max(0, $expira - $ahora) : null];
        $e = $this->estado();
        if (!$e['abierta']) {
            return $r(match ($e['motivo']) {
                'ventana_vencida' => 'autorizacion_vencida',
                'inicializacion_cerrada' => 'cerrada',
                'almacen_privado_no_disponible' => 'almacen',
                'sin_autorizacion_en_el_paquete', 'sin_llave_publica_institucional', 'autorizacion_invalida', 'rol_admin_no_existe', 'rol_admin_sin_privilegio', 'correo_simulado_en_produccion' => 'configuracion_incompleta',
                default => 'invalido',
            });
        }
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token) || !AutorizacionInicialAdmin::identidadCoincide($this->autorizacion()['payload'], $correo)) {
            return $r('invalido');
        }
        try {
            $m = $this->almacen->leer($this->ruta('marca_enlace'));
        } catch (\Throwable) {
            return $r('almacen');
        }
        $hash = hash('sha256', $token);
        if (is_array($m) && isset($m['hash'], $m['expira']) && hash_equals((string) $m['hash'], $hash)) {
            return (int) $m['expira'] > $ahora ? $r('vigente', (int) $m['expira']) : $r('vencido', (int) $m['expira']);
        }
        foreach ((array) ($m['anteriores'] ?? []) as $a) {
            if (is_array($a) && isset($a['hash']) && hash_equals((string) $a['hash'], $hash)) {
                return $r('sustituido', (int) ($a['expira'] ?? 0));
            }
        }

        return $r('invalido');
    }

    public function enlaceVigente(string $token): bool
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
        $ee = $this->estadoEnlace($token, $correo)['estado'];
        if ($ee !== 'vigente') {
            return match ($ee) { 'vencido' => 'enlace_vencido', 'sustituido' => 'enlace_sustituido', 'almacen' => 'almacen_privado_no_disponible', default => 'enlace_invalido' };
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
                $rolId = DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->value('rol_id_rol');
                if (!$rolId && $e['escenario'] === 'B') {
                    $rolId = DB::table('rol')->where('rol_nombre', Cuenta::ROL_COORDINADOR_NACIONAL)->value('rol_id_rol');   // Escenario B: perfil técnico individual sobre superusuario
                }
                if (!$rolId) {
                    throw new \DomainException('rol_admin_no_existe');   // el rol institucional `admin` (ID 4) debe EXISTIR: la activación no crea roles
                }
                // COEXISTENCIA: la persona (CURP/RFC) se REUTILIZA si ya existe (p. ej. como solicitante) sin modificar sus datos ni su cuenta; se agrega una cuenta nueva.
                // Una cuenta existente nunca se convierte (ni se cambia su rol, credencial o identificador).
                $persona = DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->first();
                if ($persona !== null && (!$persona->pers_activo || mb_strtoupper((string) $persona->pers_rfc) !== $rfc)) {
                    throw new \DomainException('datos_duplicados');   // CURP existente con RFC distinto o persona inactiva: no se toca
                }
                if ($persona === null && (DB::table('persona')->whereRaw('upper(pers_rfc) = ?', [$rfc])->exists())) {
                    throw new \DomainException('datos_duplicados');
                }
                $identificador = CuentasAdmin::identificadorLibre($correo);   // correo completo o, si ya lo usa otra cuenta, su parte local (identificador administrativo)
                if ($identificador === null) {
                    throw new \DomainException('identificador_no_disponible');
                }
                $personaId = $persona !== null ? (int) $persona->pers_id_persona : DB::table('persona')->insertGetId([
                    'pers_nombre' => trim($d['nombre']), 'pers_apellido_paterno' => trim($d['apellido']), 'pers_apellido_materno' => ($d['apellido_materno'] ?? null) ?: null,
                    'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true,
                ], 'pers_id_persona');
                $usuarioId = DB::table('usuario')->insertGetId(['usua_id_persona' => $personaId, 'usua_id_rol' => $rolId, 'usua_nombre' => $identificador,
                    'usua_contrasenia' => Hash::make($d['password']), 'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO')], 'usua_id_usuario');
                if (!DB::table('comunicacion')->where('comu_id_persona', $personaId)->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))->whereRaw('lower(comu_valor) = ?', [$correo])->exists()) {
                    DB::table('comunicacion')->insert(['comu_id_persona' => $personaId, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
                }
                // Autorización técnica (vínculo con la autorización FIRMADA de la institución): se escribe DENTRO de la transacción; si falla, todo se revierte.
                $documento = self::documentoFirmado();
                self::falla('antes_json');
                $operacion = $usuarioId;
                $xid = (string) (DB::selectOne('select pg_current_xact_id()::text as x')->x ?? '');
                AutorizacionTecnica::vincular($usuarioId, $personaId, $documento ?? [], $xid);
                self::falla('despues_json');
                // Verificación efectiva ANTES de confirmar: la cuenta debe poder entrar (credencial, estatus, persona, rol y privilegio).
                $cuenta = Cuenta::query()->where('usua_id_usuario', $usuarioId)->first();
                if (!$cuenta || !(new ProveedorCuentas(app('hash'), Cuenta::class))->validateCredentials($cuenta, ['password' => $d['password']]) || !AutorizacionAdmin::puedeAcceder($cuenta)) {
                    throw new \RuntimeException('verificacion_de_acceso_fallida');
                }
                self::falla('verificacion');
                self::falla('antes_commit');

                return null;
            });
        } catch (\DomainException $rechazo) {
            return $rechazo->getMessage();   // rechazo de negocio: nada se escribió; el enlace y la ventana siguen vigentes
        } catch (\Throwable $ex) {
            // La transacción se revirtió completa (persona, usuario, comunicación y catálogo): el enlace y la ventana siguen vigentes para reintentar.
            // COMPENSACIÓN: el vínculo JSON se escribe dentro de la transacción pero PostgreSQL no lo revierte; se resguarda aquí (y, si el proceso muriera antes, `reconciliar` lo hace).
            $this->compensar();
            Log::warning('admin.inicializacion', ['accion' => 'activacion', 'resultado' => 'fallo', 'motivo' => $ex instanceof \RuntimeException ? $ex->getMessage() : class_basename($ex)]);

            return 'error_de_activacion';
        }
        if ($resultado === null) {
            try {
                self::falla('marca_cierre');
                $this->almacen->escribir($this->ruta('marca_cierre'), ['cerrada' => true, 'momento' => now()->toIso8601String(), 'autorizacion_id' => $this->autorizacion()['payload']['id']]);
                $this->almacen->eliminar($this->ruta('marca_enlace'));
            } catch (\Throwable) {
                // El cierre ya está garantizado por la existencia de la cuenta admin (cierre derivado de la base).
            }
        }
        Log::info('admin.inicializacion', ['accion' => 'activacion', 'resultado' => $resultado ?? 'activada', 'motivo' => $resultado]);

        return $resultado;
    }
}
