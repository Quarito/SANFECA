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
 *  - perfil                → USUA_ID_ROL → ROL.ROL_NOMBRE: solo los TRES roles institucionales (solicitante, coordinador, superusuario). La zona del coordinador
 *                            regional la da la institución de su persona; el perfil técnico es el rol admin (ID 4) con autorización firmada (AutorizacionTecnica).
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
    /** Prefijo de roles HEREDADOS por zona (ya no existen en el flujo operativo; solo se reconocen para diagnosticarlos). */
    public const PREFIJO_COORDINADOR_ZONA = 'coordinador_zona_';
    /** Rol institucional AUTORIZADO (ID 4) exclusivamente para Administración técnica. La aplicación NUNCA lo crea: su existencia es una operación institucional. */
    public const ROL_ADMIN = 'admin';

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

    /** Superusuario (coordinación NACIONAL): rol institucional superusuario. No obtiene facultades técnicas por serlo (estas pertenecen solo al rol admin con autorización firmada). */
    public function esCoordinadorNacional(): bool
    {
        return $this->rol === self::ROL_COORDINADOR_NACIONAL;
    }

    /** Perfil técnico: rol institucional `admin` + autorización firmada vigente (AutorizacionTecnica), verificada en cada llamada (con caché por solicitud). El rol admin NUNCA tiene facultades académicas. */
    public function esAdminTecnico(): bool
    {
        return $this->rol === self::ROL_ADMIN && \App\Services\Admin\AutorizacionTecnica::vigente($this);
    }

    /**
     * CAPACIDADES por ROL institucional (sin depender de registros de PRIVILEGIO/ROL_PRIVILEGIO, que no forman parte de la referencia institucional):
     *  · coordinador regional y superusuario nacional (académico): consultar solicitudes y expedientes, cada uno dentro de su alcance (AlcanceZona);
     *  · solicitante y rol admin (técnico): ninguna capacidad de coordinación.
     * Exigen cuenta habilitada y persona activa.
     */
    public function puedeConsultarSolicitudes(): bool
    {
        return ($this->esCoordinadorNacional() || $this->esCoordinadorZona()) && $this->cuentaHabilitada()
            && \Illuminate\Support\Facades\DB::table('persona')->where('pers_id_persona', $this->usua_id_persona)->where('pers_activo', true)->exists();
    }

    public function puedeConsultarExpedientes(): bool
    {
        return $this->puedeConsultarSolicitudes();
    }

    /** Alcance nacional: solo el superusuario académico. */
    public function tieneAlcanceNacional(): bool
    {
        return $this->esCoordinadorNacional() && $this->puedeConsultarSolicitudes();
    }

        public function esCoordinadorZona(): bool
    {
        return $this->rol === self::ROL_COORDINADOR_REGIONAL;
    }

    /**
     * Registros de PRIVILEGIO asignados al rol en ROL_PRIVILEGIO: SOLO INFORMATIVO (diagnóstico). Ninguna autorización los consulta.
     * @return list<string>
     */
    public function privilegios(): array
    {
        return \Illuminate\Support\Facades\DB::table('rol_privilegio as rp')
            ->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')
            ->where('rp.ropr_id_rol', $this->usua_id_rol)
            ->pluck('p.priv_nombre')->all();
    }

}
