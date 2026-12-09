<?php

namespace App\Models;

use App\Models\Pdm\Usuario;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Notifications\Notifiable;

/**
 * Cuenta de acceso sobre public.usuario (modelo oficial). No agrega columnas:
 *  - correo de acceso      → USUA_NOMBRE (también registrado en COMUNICACION tipo «Correo electrónico»)
 *  - contraseña (hash)     → USUA_CONTRASENIA
 *  - perfil                → USUA_ID_ROL → ROL.ROL_NOMBRE (solicitante, coordinador_nacional, coordinador_zona_N)
 *  - habilitación de la cuenta → USUA_ESTATUS = ACTIVO | INACTIVO (DATOS_AUTORIZADOS: valor histórico, cuenta habilitada)
 *  - autorización de datos → AutorizacionDatos (histórica por DATOS_AUTORIZADOS o evidencia JSON privada por persona)
 * Sin «recordarme»: el modelo no tiene columna para el token persistente.
 */
class Cuenta extends Usuario implements AuthenticatableContract
{
    use Authenticatable, Notifiable;

    public const ROL_SOLICITANTE = 'solicitante';
    public const ROL_COORDINADOR_NACIONAL = 'superusuario';

    public const ROL_COORDINADOR_REGIONAL = 'coordinador';
    /** F17-02: perfil técnico independiente (no es coordinador ni superusuario; no adquiere facultades académicas). */
    public const ROL_ADMIN = 'admin';
    public const PREFIJO_COORDINADOR_ZONA = 'coordinador_zona_';

    protected $hidden = ['usua_contrasenia'];

    public function getAuthPasswordName()
    {
        return 'usua_contrasenia';
    }

    public function getRememberTokenName()
    {
        return '';
    }

    /** Compatibilidad con el código existente ($user->id). */
    public function getIdAttribute(): int
    {
        return (int) $this->usua_id_usuario;
    }

    public function getEmailAttribute(): string
    {
        return (string) $this->usua_nombre;
    }


    public function routeNotificationForMail(): string
    {
        return $this->email;
    }

    public function getNameAttribute(): string
    {
        $p = $this->persona;

        return trim(implode(' ', array_filter([$p?->pers_nombre, $p?->pers_apellido_paterno, $p?->pers_apellido_materno])));
    }

    public function getRolAttribute(): ?string
    {
        return $this->rol()->value('rol_nombre');
    }

    /**
     * ¿Están autorizados los datos personales de la persona? (histórica por DATOS_AUTORIZADOS o evidencia JSON confirmada).
     * Es independiente de que la cuenta esté habilitada: el acceso se decide con cuentaHabilitada().
     */
    public function datosAutorizados(): bool
    {
        return app(\App\Services\Anfeca\AutorizacionDatos::class)->vigente($this);
    }

    /** USUA_ESTATUS = ACTIVO o el valor histórico DATOS_AUTORIZADOS (cuenta habilitada). INACTIVO y cualquier otro valor: no. */
    public static function estatusHabilitado(?string $estatus): bool
    {
        return $estatus !== null && in_array($estatus, [
            (string) config('anfeca_8088.estatus_usuario.ACTIVO'),
            (string) config('anfeca_8088.estatus_usuario.AUTORIZADO'),
        ], true) && $estatus !== '';
    }

    /** Cuenta habilitada para ingresar, sin depender de la autorización de datos personales (aplica por igual a coordinadores). */
    public function cuentaHabilitada(): bool
    {
        return self::estatusHabilitado((string) $this->usua_estatus);
    }

    public function esCoordinador(): bool
    {
        return $this->esCoordinadorNacional() || $this->esCoordinadorZona();
    }

    public function esCoordinadorNacional(): bool
    {
        return $this->rol === self::ROL_COORDINADOR_NACIONAL;
    }

    public function esAdminTecnico(): bool
    {
        return $this->rol === self::ROL_ADMIN;
    }

        public function esCoordinadorZona(): bool
    {
        return $this->rol === self::ROL_COORDINADOR_REGIONAL;
    }

    /** Privilegios efectivos (ROL → ROL_PRIVILEGIO → PRIVILEGIO). */
    public function privilegios(): array
    {
        return \Illuminate\Support\Facades\DB::table('rol_privilegio as rp')
            ->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')
            ->where('rp.ropr_id_rol', $this->usua_id_rol)
            ->pluck('p.priv_nombre')->all();
    }

    public function tienePrivilegio(string $privilegio): bool
    {
        return in_array($privilegio, $this->privilegios(), true);
    }
}
