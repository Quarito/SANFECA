<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Autorización del perfil técnico (backend). Rol institucional `admin` + privilegio institucional `admin_tecnico` (ROL_PRIVILEGIO, vía Cuenta::tienePrivilegio)
 * + AUTORIZACIÓN FIRMADA por cuenta (AutorizacionTecnica); nunca por correos escritos en el código. No concede facultades académicas.
 * Facultades de la autorización firmada (único origen; el privilegio `admin_usuarios` NO interviene):
 *   tecnico  → acceso al módulo y a las consultas técnicas (solo lectura).
 *   usuarios → gestión de cuentas administrativas (superusuario y coordinador regional).
 * La aplicación NO crea roles, privilegios ni asignaciones.
 */
final class AutorizacionAdmin
{
    /** Facultades (autorización FIRMADA por cuenta, no registros de PRIVILEGIO): `tecnico` = módulo técnico; `usuarios` = gestión de cuentas administrativas. */
    public const PRIVILEGIO_TECNICO = 'tecnico';

    public const PRIVILEGIO_USUARIOS = 'usuarios';

    /** Minutos de validez de la reautenticación para operaciones sensibles. */
    public const MINUTOS_REAUTENTICACION = 10;

    public const SESION_REAUTENTICACION = 'anfeca_admin_reautenticado_hasta';

    public const SESION_CREDENCIAL = 'anfeca_admin_credencial';

    public static function puedeAcceder(?Cuenta $u): bool
    {
        return $u !== null && $u->esAdminTecnico() && in_array(AutorizacionInicialAdmin::FACULTADES[0], AutorizacionTecnica::facultades($u), true)
            && $u->cuentaHabilitada() && DB::table('persona')->where('pers_id_persona', $u->usua_id_persona)->where('pers_activo', true)->exists();
    }

    public static function administraUsuarios(?Cuenta $u): bool
    {
        return self::puedeAcceder($u) && in_array(AutorizacionInicialAdmin::FACULTADES[1], AutorizacionTecnica::facultades($u), true);
    }

    public static function exigir(?Cuenta $u, string $privilegio = self::PRIVILEGIO_TECNICO): void
    {
        abort_unless(
            $privilegio === self::PRIVILEGIO_USUARIOS ? self::administraUsuarios($u) : self::puedeAcceder($u),
            403,
            'Esta operación es exclusiva del perfil técnico autorizado.'
        );
    }

    public static function huellaCredencial(Cuenta $u): string
    {
        return hash_hmac('sha256', (string) $u->getAuthPassword(), (string) config('app.key'));
    }

    // ------------------------------------------------------------------------------------------------ reautenticación

    public static function reautenticado(Request $r): bool
    {
        return (int) $r->session()->get(self::SESION_REAUTENTICACION, 0) >= time();
    }

    /** Verifica la contraseña vigente del propio administrador y abre una ventana corta de operaciones sensibles. */
    public static function reautenticar(Request $r, #[\SensitiveParameter] string $contrasena): bool
    {
        $u = $r->user();
        $hash = (string) $u?->getAuthPassword();
        $ok = $u !== null && $contrasena !== '' && ($hash !== '') && (\App\Services\Anfeca\Autenticacion\ProveedorCuentas::esBcryptCompatible($hash)
            ? password_verify($contrasena, $hash) : false);
        if ($ok) {
            $r->session()->put(self::SESION_REAUTENTICACION, time() + self::MINUTOS_REAUTENTICACION * 60);
        }
        self::auditar($r, 'reautenticacion', null, $ok ? 'correcta' : 'rechazada');

        return $ok;
    }

    // ------------------------------------------------------------------------------------------------ trazabilidad

    /**
     * Registro de auditoría OPERATIVA (AuditoriaAdmin: almacén privado con cadena de huellas) y, además, el registro de aplicación. SIN secretos.
     * Si la evidencia no puede conservarse, se lanza una excepción: las operaciones sensibles se detienen (la verificación previa AuditoriaAdmin::exigirDisponible() las deniega
     * antes de ejecutarse).
     */
    public static function auditar(Request $r, string $accion, ?int $objetivo, string $resultado, array $extra = []): void
    {
        $permitidos = array_intersect_key($extra, array_flip(['rol', 'perfil', 'zona', 'operacion', 'estatus_anterior', 'estatus_nuevo', 'motivo', 'codigo']));
        Log::info('admin.auditoria', ['actor' => (int) ($r->user()?->usua_id_usuario ?? 0), 'accion' => $accion, 'objetivo' => $objetivo,
            'resultado' => $resultado, 'ip' => $r->ip(), 'momento' => now()->toIso8601String()] + $permitidos);
        AuditoriaAdmin::registrar($r, $accion, $objetivo, $resultado, $permitidos);
    }
}
