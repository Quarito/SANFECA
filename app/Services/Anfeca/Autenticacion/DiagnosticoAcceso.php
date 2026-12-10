<?php

namespace App\Services\Anfeca\Autenticacion;

use App\Models\Cuenta;
use App\Services\Admin\AutorizacionTecnica;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * F17-01/F17-02 · Diagnóstico de acceso de SOLO LECTURA de una cuenta. Nunca devuelve contraseñas, hashes completos ni tokens:
 * únicamente la CLASE del hash (prefijo del algoritmo) y los hechos que explican por qué una cuenta puede o no ingresar.
 */
final class DiagnosticoAcceso
{
    /**
     * @param string $identificador correo completo o identificador local (misma resolución que el acceso)
     * @return array{encontrada:bool,causas:list<array{codigo:string,gravedad:string,mensaje:string}>,datos:array}
     */
    public function de(string $identificador): array
    {
        $identificador = trim($identificador);
        $coincidencias = ResolucionIdentificador::candidatas($identificador);
        $causas = [];
        $causa = function (string $c, string $g, string $m) use (&$causas): void { $causas[] = ['codigo' => $c, 'gravedad' => $g, 'mensaje' => $m]; };

        if ($coincidencias->isEmpty()) {
            $causa('SIN_CUENTA', 'alta', 'No existe una cuenta que coincida con ese identificador (USUARIO.USUA_NOMBRE: correo completo o, en perfiles administrativos, identificador local). Revise mayúsculas, espacios y el formato.');

            return ['encontrada' => false, 'causas' => $causas, 'datos' => ['formato_valido' => ResolucionIdentificador::esFormatoValido($identificador)]];
        }
        $habilitadas = ResolucionIdentificador::habilitadas($coincidencias);
        if ($coincidencias->count() > 1) {
            $causa('IDENTIFICADOR_AMBIGUO', $habilitadas->count() > 1 ? 'alta' : 'media', 'Hay '.$coincidencias->count().' cuentas que coinciden con ese identificador ('.$habilitadas->count().' habilitadas): el acceso no elige una cuenta arbitrariamente; solo ingresa si exactamente una verifica la contraseña. Use el correo completo o corrija la duplicidad.');
        }
        /** @var Cuenta $c */
        $c = $habilitadas->count() === 1 ? $habilitadas->first() : $coincidencias->first();
        $rol = (string) $c->rol;
        $persona = $c->persona;
        $esAdministrativa = in_array($rol, [Cuenta::ROL_COORDINADOR_NACIONAL, Cuenta::ROL_COORDINADOR_REGIONAL, Cuenta::ROL_ADMIN], true);

        if ($rol === Cuenta::ROL_SOLICITANTE && !filter_var(trim((string) $c->usua_nombre), FILTER_VALIDATE_EMAIL)) {
            $causa('CORREO_NO_VALIDO', 'alta', 'USUARIO.USUA_NOMBRE de un solicitante no es un correo válido: el solicitante ingresa con su correo completo.');
        }
        if ($c->usua_nombre !== trim((string) $c->usua_nombre)) {
            $causa('IDENTIFICADOR_CON_ESPACIOS', 'media', 'El identificador almacenado tiene espacios al inicio o al final.');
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
            $causa('ESTATUS_FUERA_DE_CATALOGO', 'alta', 'USUARIO.USUA_ESTATUS = «'.addcslashes((string) $c->usua_estatus, "\0..\37").'» no es ACTIVO ni INACTIVO (dominio institucional) ni el valor histórico DATOS_AUTORIZADOS, que solo se lee (la comparación es exacta, con mayúsculas).');
        } elseif ((string) $c->usua_estatus === 'DATOS_AUTORIZADOS') {
            $causa('AUTORIZACION_DATOS_HISTORICA', 'info', 'Antecedente histórico de autorización de datos personales: la cuenta se considera ACTIVA y sus datos permanecen autorizados y bloqueados. Es un concepto independiente del estado de la cuenta; el valor almacenado no se modifica ni se convierte, y no se fabrican fechas ni evidencia JSON.');
        } elseif ((string) $c->usua_estatus === 'INACTIVO') {
            // Una cuenta administrativa INACTIVA suele ser una decisión deliberada: se informa, NO es un error técnico.
            $causa('CUENTA_INACTIVA', 'info', 'La cuenta está INACTIVA (decisión administrativa; no es una falla técnica).');
        }
        if ($persona === null) {
            $causa('SIN_PERSONA', 'alta', 'La cuenta no tiene PERSONA asociada.');
        } elseif ($persona->pers_activo === false) {
            $causa('PERSONA_INACTIVA', 'media', 'La persona asociada está inactiva (PERSONA.PERS_ACTIVO = false).');
        }
        if ($rol === '') {
            $causa('SIN_ROL', 'alta', 'El rol de la cuenta no existe en ROL.');
        } elseif (str_starts_with($rol, Cuenta::PREFIJO_COORDINADOR_ZONA)) {
            $causa('ROL_HEREDADO_COORDINADOR_ZONA_N', 'alta', "El rol «{$rol}» (alta antigua) no es institucional: el regional es el rol «coordinador» y su zona la da la institución de su persona.");
        } elseif (!in_array($rol, [Cuenta::ROL_COORDINADOR_NACIONAL, Cuenta::ROL_COORDINADOR_REGIONAL, Cuenta::ROL_SOLICITANTE, Cuenta::ROL_ADMIN], true)) {
            $causa('ROL_NO_RECONOCIDO', 'media', "El rol «{$rol}» no es reconocido por la aplicación (roles institucionales: solicitante, coordinador, superusuario, admin).");
        }
        if ($c->esCoordinadorZona()) {
            // Se distingue: (1) cuenta ACTIVA con zona no resuelta = inconsistencia real de asignación territorial (alta); (2) cuenta INACTIVA por decisión administrativa =
            // acceso bloqueado deliberadamente, no un defecto (info; la inconsistencia, si existe, sigue visible y se exigirá corregir al reactivarla).
            $res = app(\App\Services\Coordinacion\AlcanceZona::class)->resolucionDePersona((int) $c->usua_id_persona);
            if ($res['zona'] === null) {
                if ($c->cuentaHabilitada()) {
                    $causa('ALCANCE_DE_ZONA_NO_RESUELTO', 'alta', 'Cuenta activa con alcance territorial no resuelto: '.$res['motivo'].' No se resuelve exactamente una zona para el coordinador regional (institución/zona de su persona).');
                } else {
                    $causa('CUENTA_INACTIVA_ZONA_NO_RESUELTA', 'info', 'Cuenta INACTIVA por decisión administrativa (acceso bloqueado deliberadamente; no es una falla). Además su asignación territorial no está resuelta: '.$res['motivo'].' Debe corregirse antes de reactivarla.');
                }
            }
        }
        $tecnica = null;
        if ($esAdministrativa) {
            $requeridos = match ($rol) {
                Cuenta::ROL_COORDINADOR_NACIONAL => [Cuenta::PRIV_CONSULTAR_SOLICITUDES, Cuenta::PRIV_CONSULTAR_EXPEDIENTES, Cuenta::PRIV_ALCANCE_NACIONAL],
                Cuenta::ROL_COORDINADOR_REGIONAL => [Cuenta::PRIV_CONSULTAR_SOLICITUDES, Cuenta::PRIV_CONSULTAR_EXPEDIENTES],
                default => [Cuenta::PRIV_ADMIN_TECNICO],
            };
            $faltan = array_values(array_filter($requeridos, fn ($p) => !$c->tienePrivilegio($p)));
            if ($faltan !== []) {
                $causa('SIN_PRIVILEGIO_ASIGNADO', 'alta', 'El rol «'.$rol.'» no tiene asignado en ROL_PRIVILEGIO: '.implode(', ', $faltan).'. Sin la asignación institucional el acceso se deniega (la aplicación no crea asignaciones).');
            }
        }
        if ($rol === Cuenta::ROL_ADMIN) {
            $tecnica = AutorizacionTecnica::evaluar($c);
            if (!$tecnica['ok']) {
                $causa('AUTORIZACION_TECNICA_NO_VIGENTE', 'media', 'El rol admin no tiene autorización técnica vigente ('.$tecnica['motivo'].'): sin acceso técnico y, en ningún caso, con facultades académicas.');
            }
        }
        // Coexistencia y cuentas administrativas ligadas a personas solicitantes
        if ($persona !== null) {
            $cuentasPersona = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('u.usua_id_persona', $persona->pers_id_persona)->get(['u.usua_id_usuario as id', 'r.rol_nombre as rol']);
            if ($cuentasPersona->count() > 1) {
                $causa('PERSONA_CON_VARIAS_CUENTAS', 'info', 'La persona tiene '.$cuentasPersona->count().' cuentas ('.$cuentasPersona->pluck('rol')->implode(', ').'): coexistencia de perfiles. Cada cuenta conserva su propio identificador, credencial y facultades.');
            }
            if ($esAdministrativa && ($cuentasPersona->contains('rol', Cuenta::ROL_SOLICITANTE) || DB::table('solicitud')->where('soli_id_persona', $persona->pers_id_persona)->exists())) {
                $causa('CUENTA_ADMINISTRATIVA_DE_PERSONA_SOLICITANTE', 'info', 'La persona también es solicitante o tiene solicitudes: la cuenta administrativa es independiente y no opera sobre esos expedientes.');
            }
        }
        $config = $this->configuracionSesion();
        foreach ($config['causas'] as [$cod, $grav, $msg]) {
            $causa($cod, $grav, $msg);
        }
        $destino = match (true) {
            $c->esAdminTecnico() => 'admin.inicio',
            $c->esCoordinador() => 'coordinacion.inicio',
            $rol === Cuenta::ROL_SOLICITANTE => 'flujo del solicitante (SolicitudActiva::rutaInicio)',
            default => 'sin destino (el acceso se rechaza con el mensaje genérico)',
        };
        $acceso = $c->esCoordinador() ? Gate::forUser($c)->allows('acceder-coordinacion') : null;

        return [
            'encontrada' => true,
            'causas' => $causas,
            'datos' => [
                'usuario_id' => (int) $c->usua_id_usuario, 'rol' => $rol, 'estatus' => $c->estadoEfectivo(), 'estatus_almacenado' => (string) $c->usua_estatus, 'cuenta_habilitada' => $c->cuentaHabilitada(),
                'clase_hash' => $claseHash, 'persona_activa' => $persona?->pers_activo, 'es_coordinador' => $c->esCoordinador(), 'acceso_a_coordinacion' => $acceso,
                'es_admin_tecnico' => $c->esAdminTecnico(), 'autorizacion_tecnica' => $tecnica === null ? null : ['vigente' => $tecnica['ok'], 'motivo' => $tecnica['motivo'], 'facultades' => $tecnica['facultades']],
                'coincidencias' => $coincidencias->map(fn (Cuenta $x) => ['usuario_id' => (int) $x->usua_id_usuario, 'rol' => (string) $x->rol, 'habilitada' => $x->cuentaHabilitada()])->all(),
                // PRIVILEGIO/ROL_PRIVILEGIO: alimentan la autorización efectiva (Cuenta::tienePrivilegio). Sin asignación para un rol administrativo: denegado.
                'privilegios_institucionales' => $c->privilegios(),
                'capacidades_efectivas' => ['consultar_solicitudes' => $c->puedeConsultarSolicitudes(), 'consultar_expedientes' => $c->puedeConsultarExpedientes(), 'alcance_nacional' => $c->tieneAlcanceNacional()],
                'destino_tras_acceso' => $destino, 'configuracion_sesion' => $config['datos'],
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
