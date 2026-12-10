<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Autorización TÉCNICA de una cuenta con rol institucional `admin` (ID 4, autorizado por el responsable técnico institucional exclusivamente para Administración técnica). El rol por sí solo NO
 * concede nada: se exige una autorización EXPLÍCITA, diferenciada, por cuenta, verificada en el backend en CADA operación protegida. Denegación por defecto.
 *
 * Cadena de confianza:
 *  1. LLAVE PÚBLICA INSTITUCIONAL en el árbol de código (config/institucional/llave_publica_admin.pem; no junto a los datos de autorización). La privada nunca sale de la
 *     institución. Sin llave → nadie es administrador técnico. (Solo en local/testing se admite una llave de laboratorio por configuración.)
 *  2. Registro por cuenta en el ALMACÉN PRIVADO (`admin_tecnico/cuenta_<id>.json`), de dos tipos:
 *     · «vinculo»: la autorización inicial firmada de la institución (la del paquete) + el id de cuenta/persona creados en la activación + HMAC con una clave derivada de APP_KEY
 *       (evita trasladar el vínculo a otra cuenta o servidor).
 *     · «cuenta»: autorización firmada DIRECTAMENTE por la institución para un usuario/persona concretos (herramienta fuera de línea).
 *  3. Identidad inequívoca: id de usuario + id de persona + huella del correo (KDF en el vínculo; SHA-256 en «cuenta»), rol vigente = superusuario, cuenta habilitada, persona activa,
 *     origen (APP_URL) y no revocada. La aplicación NO puede crear ni ampliar autorizaciones (no tiene la llave privada): no hay autoasignación.
 *  4. Revocación efectiva: `admin_tecnico/revocaciones.json` (solo puede QUITAR facultades, por eso no necesita firma) o cualquier cambio de rol/estatus/persona.
 *  5. La cuenta con autorización técnica NO tiene facultades académicas (Cuenta::esCoordinadorNacional() la excluye): la separación es estructural.
 */
final class AutorizacionTecnica
{
    public const DIRECTORIO = 'admin_tecnico';

    public const REVOCACIONES = 'admin_tecnico/revocaciones.json';

    /** @var array<string, array> caché por petición (clave = aplicación + solicitud + cuenta + marcas de tiempo de los archivos) */
    private static array $cache = [];

    public static function olvidar(): void
    {
        self::$cache = [];
    }

    public static function archivoCuenta(int $usuarioId): string
    {
        return self::DIRECTORIO.'/cuenta_'.$usuarioId.'.json';
    }

    public static function llavePublica(): ?string
    {
        $ruta = (string) config('anfeca_admin.llave_publica');
        if (app()->environment(['local', 'testing']) && ($lab = (string) config('anfeca_admin.llave_publica_laboratorio')) !== '') {
            $ruta = $lab;
        }
        $pem = '';
        $incorporada = (string) config('anfeca_institucional.llave_publica_b64');
        if ($ruta === (string) config('anfeca_admin.llave_publica') && $incorporada !== '') {
            // Llave pública incorporada en la configuración (viaja con el código; no depende de un directorio que el despliegue pueda excluir).
            $pem = (string) base64_decode($incorporada, true);
        }
        if ($pem === '' || @openssl_pkey_get_public($pem) === false) {
            $pem = is_file($ruta) ? (string) @file_get_contents($ruta) : '';
        }

        return $pem !== '' && @openssl_pkey_get_public($pem) !== false ? $pem : null;
    }

    /** Huella SHA-256 de la llave pública vigente (sin la llave): permite compararla fuera de banda con la publicada por la institución. */
    public static function huellaLlave(): ?string
    {
        $pem = self::llavePublica();

        return $pem === null ? null : hash('sha256', preg_replace('/\s+/', '', $pem));
    }

    private static function claveVinculo(): string
    {
        $k = (string) config('app.key');

        return hash_hmac('sha256', 'anfeca:vinculo-tecnico', Str::startsWith($k, 'base64:') ? base64_decode(substr($k, 7)) : $k, true);
    }

    public static function hmacVinculo(int $usuario, int $persona, string $autorizacionId, array $facultades): string
    {
        sort($facultades);

        return hash_hmac('sha256', implode('|', ['vinculo', $usuario, $persona, $autorizacionId, implode(',', $facultades)]), self::claveVinculo());
    }

    /** Registra el VÍNCULO de la autorización inicial firmada con la cuenta creada en la activación (la escritura debe ocurrir dentro de la transacción de alta). */
    public static function vincular(int $usuarioId, int $personaId, array $documentoFirmado, ?string $xid = null): void
    {
        $p = $documentoFirmado['payload'];
        app(AlmacenPrivado::class)->escribir(self::archivoCuenta($usuarioId), ['tipo' => 'vinculo', 'usuario_id' => $usuarioId, 'persona_id' => $personaId, 'autorizacion' => $documentoFirmado,
            'vinculado' => now()->toIso8601String(), 'xid' => $xid, 'hmac' => self::hmacVinculo($usuarioId, $personaId, $p['id'], $p['facultades'])]);
        self::olvidar();
    }

    /**
     * ¿La cuenta es del perfil TÉCNICO (tiene o tuvo registro de autorización, vigente o revocado)? Una cuenta técnica nunca adquiere facultades académicas: si su
     * autorización se revoca, queda SIN acceso (no se convierte en coordinación nacional).
     */
    public static function registrada(Cuenta $c, bool $fallaCerrado = true): bool
    {
        try {
            return app(AlmacenPrivado::class)->existe(self::archivoCuenta((int) $c->usua_id_usuario));
        } catch (\Throwable $e) {
            return $fallaCerrado ? true : throw $e;   // sin almacén no se puede descartar: falla cerrado (sin facultades académicas)
        }
    }

    /** ¿Existe algún registro de autorización técnica? (la inicialización queda cerrada de forma persistente). */
    public static function existeAlguna(): bool
    {
        try {
            return app(AlmacenPrivado::class)->listar(self::DIRECTORIO, 'cuenta_*.json') !== [];
        } catch (\Throwable) {
            return true;   // falla cerrado
        }
    }

    /** Revoca de forma efectiva la autorización técnica de una cuenta (solo quita facultades). */
    public static function revocar(int $usuarioId, string $motivo): void
    {
        $a = app(AlmacenPrivado::class);
        $a->bloqueado(self::REVOCACIONES, function () use ($a, $usuarioId, $motivo) {
            $r = $a->leer(self::REVOCACIONES) ?? ['cuentas' => []];
            $r['cuentas'][(string) $usuarioId] = ['momento' => now()->toIso8601String(), 'motivo' => mb_substr($motivo, 0, 120)];
            $a->escribir(self::REVOCACIONES, $r);
        });
        self::olvidar();
    }

    /** @return list<string> facultades vigentes ([] = sin autorización técnica) */
    public static function facultades(?Cuenta $c): array
    {
        return $c === null ? [] : (self::evaluar($c)['facultades']);
    }

    public static function vigente(?Cuenta $c): bool
    {
        return self::facultades($c) !== [];
    }

    /** @return array{ok: bool, motivo: string, facultades: list<string>, id: ?string, tipo: ?string} */
    public static function evaluar(Cuenta $c): array
    {
        $a = app(AlmacenPrivado::class);
        $id = (int) $c->usua_id_usuario;
        try {
            $ruta = $a->ruta(self::archivoCuenta($id));
            // La caché vive SOLO durante una petición (aplicación + solicitud): una revocación o un cambio de estatus surten efecto en la petición siguiente.
            $clave = spl_object_id(app()).'|'.(app()->bound('request') ? spl_object_id(app('request')) : 0).'|'.$id.'|'.$c->usua_id_rol.'|'.$c->usua_estatus.'|'.(is_file($ruta) ? filemtime($ruta).filesize($ruta) : '0').'|'.(is_file($a->ruta(self::REVOCACIONES)) ? filemtime($a->ruta(self::REVOCACIONES)) : '0');
        } catch (\Throwable) {
            return self::res(false, 'almacen_privado_no_disponible');
        }
        if (isset(self::$cache[$clave])) {
            return self::$cache[$clave];
        }

        return self::$cache[$clave] = self::calcular($c, $a);
    }

    private static function res(bool $ok, string $motivo, array $facultades = [], ?string $id = null, ?string $tipo = null): array
    {
        return ['ok' => $ok, 'motivo' => $motivo, 'facultades' => $ok ? $facultades : [], 'id' => $id, 'tipo' => $tipo];
    }

    private static function calcular(Cuenta $c, AlmacenPrivado $a): array
    {
        // Escenario A: rol institucional `admin`. Escenario B (instalación SIN rol admin): una cuenta de superusuario puede ser PERFIL TÉCNICO solo con una autorización
        // INDIVIDUAL firmada (tipo «cuenta»); el vínculo de activación (tipo «vinculo») es exclusivo del rol admin. Cualquier otro rol nunca.
        if ($c->rol !== Cuenta::ROL_ADMIN && $c->rol !== Cuenta::ROL_COORDINADOR_NACIONAL) {
            return self::res(false, 'rol_no_admin');
        }
        try {
            $reg = $a->leer(self::archivoCuenta((int) $c->usua_id_usuario));
            $rev = $a->leer(self::REVOCACIONES);
        } catch (\Throwable) {
            return self::res(false, 'almacen_privado_no_disponible');
        }
        if (!is_array($reg)) {
            return self::res(false, 'sin_autorizacion_tecnica');
        }
        if ($c->rol === Cuenta::ROL_COORDINADOR_NACIONAL && ($reg['tipo'] ?? '') !== 'cuenta') {
            return self::res(false, 'rol_no_admin');
        }
        if (isset($rev['cuentas'][(string) $c->usua_id_usuario])) {
            return self::res(false, 'autorizacion_revocada');
        }
        if (!$c->cuentaHabilitada()) {
            return self::res(false, 'cuenta_no_habilitada');
        }
        if (!DB::table('persona')->where('pers_id_persona', $c->usua_id_persona)->where('pers_activo', true)->exists()) {
            return self::res(false, 'persona_inactiva');
        }
        $pem = self::llavePublica();
        if ($pem === null) {
            return self::res(false, 'sin_llave_publica_institucional');
        }
        $app = (string) config('app.url');
        if (($reg['usuario_id'] ?? null) !== (int) $c->usua_id_usuario || ($reg['persona_id'] ?? null) !== (int) $c->usua_id_persona) {
            return self::res(false, 'registro_de_otra_cuenta');
        }
        if (($reg['tipo'] ?? '') === 'vinculo') {
            $payload = AutorizacionInicialAdmin::payloadFirmado((array) ($reg['autorizacion'] ?? []), $pem);
            if ($payload === null) {
                return self::res(false, 'firma_invalida');
            }
            $f = (array) ($payload['facultades'] ?? []);
            if (($payload['version'] ?? null) !== AutorizacionInicialAdmin::VERSION || array_diff($f, AutorizacionInicialAdmin::FACULTADES) !== [] || $f === []
                || !hash_equals(self::hmacVinculo((int) $c->usua_id_usuario, (int) $c->usua_id_persona, (string) ($payload['id'] ?? ''), $f), (string) ($reg['hmac'] ?? ''))) {
                return self::res(false, 'vinculo_alterado');
            }
            if (!AutorizacionInicialAdmin::origenCoincide($payload, $app)) {
                return self::res(false, 'origen_no_autorizado');
            }
            // Identidad inequívoca: el correo autorizado (KDF) debe ser el de la cuenta O uno de los correos registrados en COMUNICACION de SU persona
            // (la cuenta técnica de una persona que también es solicitante usa su parte local como identificador).
            $correos = DB::table('comunicacion')->where('comu_id_persona', $c->usua_id_persona)->pluck('comu_valor')->all();
            $identidad = AutorizacionInicialAdmin::identidadCoincide($payload, (string) $c->usua_nombre);
            foreach ($correos as $correo) {
                $identidad = $identidad || AutorizacionInicialAdmin::identidadCoincide($payload, (string) $correo);
            }
            if (!$identidad) {
                return self::res(false, 'identidad_no_coincide');
            }
            if (isset($rev['autorizaciones'][$payload['id']])) {
                return self::res(false, 'autorizacion_revocada');
            }

            return self::res(true, 'vigente', array_values($f), (string) $payload['id'], 'vinculo');
        }
        if (($reg['tipo'] ?? '') === 'cuenta') {
            $payload = AutorizacionInicialAdmin::payloadFirmado((array) ($reg['autorizacion'] ?? []), $pem);
            if ($payload === null) {
                return self::res(false, 'firma_invalida');
            }
            $f = (array) ($payload['facultades'] ?? []);
            $vence = isset($payload['vence']) ? strtotime((string) $payload['vence']) : null;
            if (($payload['version'] ?? null) !== AutorizacionInicialAdmin::VERSION || ($payload['tipo'] ?? '') !== 'cuenta' || $f === [] || array_diff($f, AutorizacionInicialAdmin::FACULTADES) !== []
                || ($payload['usuario_id'] ?? null) !== (int) $c->usua_id_usuario || ($payload['persona_id'] ?? null) !== (int) $c->usua_id_persona
                || !hash_equals((string) ($payload['correo_sha256'] ?? ''), hash('sha256', AutorizacionInicialAdmin::normalizarCorreo((string) $c->usua_nombre)))) {
                return self::res(false, 'autorizacion_de_otra_cuenta');
            }
            if ($vence !== null && $vence < now()->getTimestamp()) {
                return self::res(false, 'autorizacion_vencida');
            }
            if (!AutorizacionInicialAdmin::origenCoincide($payload, $app)) {
                return self::res(false, 'origen_no_autorizado');
            }
            if (isset($rev['autorizaciones'][$payload['id']])) {
                return self::res(false, 'autorizacion_revocada');
            }

            return self::res(true, 'vigente', array_values($f), (string) $payload['id'], 'cuenta');
        }

        return self::res(false, 'registro_desconocido');
    }
}
