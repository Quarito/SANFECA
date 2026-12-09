<?php

namespace App\Services\Anfeca\Autenticacion;

use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * F17-01/F17-02 · Diagnóstico de acceso de SOLO LECTURA de una cuenta. Nunca devuelve contraseñas, hashes completos ni tokens:
 * únicamente la CLASE del hash (prefijo del algoritmo) y los hechos que explican por qué una cuenta puede o no ingresar.
 */
final class DiagnosticoAcceso
{
    /** @return array{encontrada:bool,causas:list<array{codigo:string,gravedad:string,mensaje:string}>,datos:array} */
    public function de(string $correo): array
    {
        $correo = trim($correo);
        $cuentas = Cuenta::query()->whereRaw('lower(usua_nombre) = lower(?)', [$correo])->limit(3)->get();
        $causas = [];
        $causa = function (string $c, string $g, string $m) use (&$causas): void { $causas[] = ['codigo' => $c, 'gravedad' => $g, 'mensaje' => $m]; };

        if ($cuentas->isEmpty()) {
            $causa('SIN_CUENTA', 'alta', 'No existe una cuenta con ese correo (USUARIO.USUA_NOMBRE). Revise mayúsculas, espacios y el formato.');

            return ['encontrada' => false, 'causas' => $causas, 'datos' => ['correo_valido' => (bool) filter_var($correo, FILTER_VALIDATE_EMAIL)]];
        }
        if ($cuentas->count() > 1) {
            $causa('CORREO_DUPLICADO', 'alta', 'Hay más de una cuenta con ese correo: el acceso se rechaza por seguridad.');
        }
        /** @var Cuenta $c */
        $c = $cuentas->first();
        $rol = (string) $c->rol;
        $persona = $c->persona;
        $privilegios = $c->privilegios();

        if ($correo !== trim($c->usua_nombre) || $c->usua_nombre !== trim($c->usua_nombre)) {
            $causa('CORREO_CON_ESPACIOS', 'media', 'El correo almacenado tiene espacios al inicio o al final.');
        }
        if (!filter_var(trim($c->usua_nombre), FILTER_VALIDATE_EMAIL)) {
            $causa('CORREO_NO_VALIDO', 'alta', 'USUARIO.USUA_NOMBRE no es un correo válido: el formulario de acceso no lo admite.');
        }
        $hash = (string) $c->usua_contrasenia;
        $claseHash = match (true) {
            $hash === '' => 'vacio',
            str_starts_with($hash, '$2y$') && ProveedorCuentas::esBcryptCompatible($hash) => 'bcrypt_2y',
            ProveedorCuentas::esBcryptCompatible($hash) => 'bcrypt_'.substr($hash, 1, 2),
            default => 'desconocido_o_texto_plano',
        };
        if ($claseHash === 'vacio' || $claseHash === 'desconocido_o_texto_plano') {
            $causa('HASH_NO_ADMITIDO', 'alta', 'La contraseña almacenada no es un hash bcrypt válido (vacía, en texto plano u otro algoritmo): no podrá ingresar hasta restablecerla.');
        } elseif ($claseHash !== 'bcrypt_2y') {
            $causa('HASH_BCRYPT_NO_2Y', 'baja', 'Hash bcrypt con prefijo '.substr($hash, 0, 4).': se acepta y se normaliza a $2y$ en el primer ingreso correcto.');
        }
        if (!in_array((string) $c->usua_estatus, ['ACTIVO', 'INACTIVO', 'DATOS_AUTORIZADOS'], true)) {
            $causa('ESTATUS_FUERA_DE_CATALOGO', 'alta', 'USUARIO.USUA_ESTATUS = «'.addcslashes((string) $c->usua_estatus, "\0..\37").'» no es ACTIVO, INACTIVO ni DATOS_AUTORIZADOS (la comparación es exacta, con mayúsculas).');
        } elseif ((string) $c->usua_estatus === 'INACTIVO') {
            $causa('CUENTA_INACTIVA', 'alta', 'La cuenta está INACTIVA.');
        }
        if ($persona === null) {
            $causa('SIN_PERSONA', 'alta', 'La cuenta no tiene PERSONA asociada.');
        } elseif ($persona->pers_activo === false) {
            $causa('PERSONA_INACTIVA', 'alta', 'La persona asociada está inactiva (PERSONA.PERS_ACTIVO = false).');
        }
        if ($rol === '') {
            $causa('SIN_ROL', 'alta', 'El rol de la cuenta no existe en ROL.');
        } elseif (!in_array($rol, [Cuenta::ROL_COORDINADOR_NACIONAL, Cuenta::ROL_COORDINADOR_REGIONAL, Cuenta::ROL_SOLICITANTE, Cuenta::ROL_ADMIN], true)) {
            $causa('ROL_NO_RECONOCIDO', 'media', "El rol «{$rol}» no es reconocido por la aplicación (roles: superusuario, coordinador, solicitante, admin).");
        }
        if ($c->esCoordinador()) {
            if (!in_array('consultar_solicitudes', $privilegios, true)) {
                $causa('SIN_PRIVILEGIO_CONSULTAR_SOLICITUDES', 'alta', 'El rol no tiene el privilegio consultar_solicitudes en ROL_PRIVILEGIO: Coordinación negará el acceso.');
            }
            if ($c->esCoordinadorNacional() && !in_array('alcance_nacional', $privilegios, true)) {
                $causa('SIN_ALCANCE_NACIONAL', 'media', 'El superusuario no tiene el privilegio alcance_nacional en ROL_PRIVILEGIO.');
            }
            if ($c->esCoordinadorZona() && !$c->esCoordinadorNacional()) {
                $zonas = app(\App\Services\Coordinacion\AlcanceZona::class)->zonasAutorizadas($c);
                if (!is_array($zonas) || count($zonas) !== 1) {
                    $causa('ALCANCE_DE_ZONA_NO_RESUELTO', 'alta', 'No se resuelve exactamente una zona para el coordinador regional (institución/zona de su persona).');
                }
            }
        }
        if (str_starts_with($rol, Cuenta::PREFIJO_COORDINADOR_ZONA)) {
            $causa('ROL_HEREDADO_COORDINADOR_ZONA_N', 'alta', "El rol «{$rol}» (alta por Artisan antigua) no es reconocido como coordinador regional: el rol vigente es «coordinador».");
        }
        $acceso = $c->esCoordinador() ? Gate::forUser($c)->allows('acceder-coordinacion') : null;

        // C03 · Factores que NO son la contraseña: privilegios mínimos por perfil, destino tras el acceso y coherencia sesión/cookie con la URL institucional.
        $faltan = match (true) {
            $c->esAdminTecnico() => array_values(array_diff(['admin_tecnico'], $privilegios)),
            $c->esCoordinador() => array_values(array_diff(['consultar_solicitudes', 'consultar_expedientes'], $privilegios)),
            default => [],
        };
        if ($c->esCoordinador() && !in_array('consultar_expedientes', $privilegios, true) && in_array('consultar_solicitudes', $privilegios, true)) {
            $causa('SIN_PRIVILEGIO_CONSULTAR_EXPEDIENTES', 'media', 'El rol no tiene consultar_expedientes: Coordinación abre pero los expedientes se negarán.');
        }
        if ($c->esAdminTecnico() && $faltan !== []) {
            $causa('SIN_PRIVILEGIO_ADMIN_TECNICO', 'alta', 'El rol admin no tiene el privilegio admin_tecnico en ROL_PRIVILEGIO: el módulo técnico negará el acceso.');
        }
        $config = $this->configuracionSesion();
        foreach ($config['causas'] as [$cod, $grav, $msg]) {
            $causa($cod, $grav, $msg);
        }
        $destino = match (true) {
            $c->esCoordinador() => 'coordinacion.inicio',
            $c->esAdminTecnico() => 'admin.inicio',
            $c->rol === Cuenta::ROL_SOLICITANTE => 'flujo del solicitante (SolicitudActiva::rutaInicio)',
            default => 'sin destino (rol no reconocido: el acceso se rechaza)',
        };

        return [
            'encontrada' => true,
            'causas' => $causas,
            'datos' => [
                'usuario_id' => (int) $c->usua_id_usuario, 'rol' => $rol, 'estatus' => (string) $c->usua_estatus, 'cuenta_habilitada' => $c->cuentaHabilitada(),
                'clase_hash' => $claseHash, 'persona_activa' => $persona?->pers_activo, 'privilegios' => $privilegios,
                'es_coordinador' => $c->esCoordinador(), 'acceso_a_coordinacion' => $acceso, 'cuentas_con_ese_correo' => $cuentas->count(),
                'privilegios_faltantes' => $faltan, 'destino_tras_acceso' => $destino, 'configuracion_sesion' => $config['datos'],
            ],
        ];
    }

    /**
     * Configuración de sesión/cookie y URL institucional (sin secretos). Una cookie «secure» sobre APP_URL http, o un dominio de cookie
     * que no corresponde al host, hace que el inicio de sesión «no se conserve» aunque la credencial sea correcta.
     *
     * @return array{datos: array, causas: list<array{0:string,1:string,2:string}>}
     */
    public function configuracionSesion(): array
    {
        $url = (string) config('app.url');
        $esquema = (string) parse_url($url, PHP_URL_SCHEME);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $secure = config('session.secure');
        $dominio = (string) config('session.domain');
        $causas = [];
        if ($esquema === '' || $host === '') {
            $causas[] = ['APP_URL_NO_CONFIGURADA', 'media', 'APP_URL no tiene esquema y host válidos: los enlaces enviados por correo y las redirecciones pueden apuntar a un destino incorrecto.'];
        }
        if ($secure === true && $esquema === 'http') {
            $causas[] = ['COOKIE_SEGURA_SOBRE_HTTP', 'alta', 'SESSION_SECURE_COOKIE=true con APP_URL http: el navegador no devuelve la cookie y el acceso «no se conserva» (vuelve al login).'];
        }
        if ($secure !== true && $esquema === 'https') {
            $causas[] = ['COOKIE_NO_SEGURA_SOBRE_HTTPS', 'baja', 'APP_URL es https pero la cookie de sesión no está marcada como segura.'];
        }
        if ($dominio !== '' && $host !== '' && !str_ends_with($host, ltrim($dominio, '.'))) {
            $causas[] = ['DOMINIO_DE_COOKIE_AJENO', 'alta', 'SESSION_DOMAIN no corresponde al host de APP_URL: el navegador descarta la cookie de sesión.'];
        }
        if (!in_array((string) config('session.driver'), ['file', 'database', 'redis'], true)) {
            $causas[] = ['DRIVER_DE_SESION_NO_PERSISTENTE', 'alta', 'El driver de sesión no es persistente: el acceso se pierde en cada petición.'];
        }

        return ['causas' => $causas, 'datos' => ['app_url_esquema' => $esquema, 'app_url_host_definido' => $host !== '', 'cookie_segura' => $secure, 'same_site' => (string) config('session.same_site'),
            'dominio_de_cookie_definido' => $dominio !== '', 'driver' => (string) config('session.driver'), 'vigencia_min' => (int) config('session.lifetime')]];
    }
}
