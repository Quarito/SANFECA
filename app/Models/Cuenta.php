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

    /** Valor HISTÓRICO DATOS_AUTORIZADOS (hallazgo de 8097, no dominio institucional): solo se lee; ninguna operación lo escribe ni lo sobrescribe. */
    public static function estatusHistorico(?string $estatus): bool
    {
        return $estatus !== null && $estatus === (string) config('anfeca_8088.estatus_usuario.AUTORIZADO');
    }

    /**
     * ESTADO EFECTIVO de la cuenta: exclusivamente ACTIVO o INACTIVO (dominio institucional de USUA_ESTATUS). El valor histórico DATOS_AUTORIZADOS cuenta como ACTIVO
     * (cuenta habilitada) y se informa APARTE como antecedente de autorización de datos; cualquier otro valor no habilita la cuenta y se presenta como INACTIVO (fail-closed;
     * el diagnóstico señala el valor anómalo). El valor almacenado en PostgreSQL no se modifica.
     */
    public static function estadoEfectivoDe(?string $estatus): string
    {
        return self::estatusHabilitado($estatus) ? (string) config('anfeca_8088.estatus_usuario.ACTIVO') : (string) config('anfeca_8088.estatus_usuario.INACTIVO');
    }

    public function estadoEfectivo(): string
    {
        return self::estadoEfectivoDe((string) $this->usua_estatus);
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
        // Un superusuario con registro de autorización técnica (vigente o revocada) es PERFIL TÉCNICO (Escenario B): nunca coordinación nacional, ni siquiera revocado.
        return $this->rol === self::ROL_COORDINADOR_NACIONAL && !$this->tieneRegistroTecnico();
    }

    /** ¿Esta cuenta tiene (o tuvo) registro de autorización técnica? Si el almacén no responde se asume que NO (disponibilidad de la coordinación): el acceso técnico sigue exigiendo la firma. */
    public function tieneRegistroTecnico(): bool
    {
        if ($this->rol !== self::ROL_COORDINADOR_NACIONAL) {
            return false;
        }
        try {
            if ($this->registroTecnicoCache !== null) {
                return $this->registroTecnicoCache;
            }
            // Solo un registro AUTÉNTICO de esta cuenta la hace perfil técnico (vigente, revocado, vencido o no verificable por falta de llave); un archivo copiado, de otra cuenta o
            // alterado NO le quita sus facultades académicas ni le concede las técnicas.
            $registrada = \App\Services\Admin\AutorizacionTecnica::registrada($this, false);

            return $this->registroTecnicoCache = $registrada && in_array(\App\Services\Admin\AutorizacionTecnica::evaluar($this)['motivo'], [
                'vigente', 'autorizacion_revocada', 'autorizacion_vencida', 'cuenta_no_habilitada', 'persona_inactiva', 'origen_no_autorizado', 'sin_llave_publica_institucional',
            ], true);
        } catch (\Throwable) {
            return false;
        }
    }

    private ?bool $registroTecnicoCache = null;

    /** Perfil técnico (Escenario A: rol admin; Escenario B: superusuario con autorización técnica individual). Excluye toda facultad académica. */
    public function esPerfilTecnico(): bool
    {
        return $this->rol === self::ROL_ADMIN || $this->tieneRegistroTecnico();
    }

    /** Perfil técnico: rol `admin` + privilegio institucional `admin_tecnico` (ROL_PRIVILEGIO) + autorización firmada vigente (AutorizacionTecnica, por cuenta). El rol admin NUNCA tiene facultades académicas. Sin los tres requisitos: denegado. */
    public function esAdminTecnico(): bool
    {
        if ($this->rol === self::ROL_COORDINADOR_NACIONAL) {
            return $this->tieneRegistroTecnico() && \App\Services\Admin\AutorizacionTecnica::vigente($this);   // Escenario B: la firma individual es la única fuente
        }

        return $this->rol === self::ROL_ADMIN && $this->tienePrivilegio(self::PRIV_ADMIN_TECNICO) && \App\Services\Admin\AutorizacionTecnica::vigente($this);
    }

    /** Privilegios institucionales (catálogo PRIVILEGIO / asignación ROL_PRIVILEGIO) que alimentan la autorización efectiva. `admin_usuarios` NO interviene: la gestión de cuentas depende de la facultad `usuarios` de la autorización técnica firmada. */
    public const PRIV_CONSULTAR_SOLICITUDES = 'consultar_solicitudes';

    public const PRIV_CONSULTAR_EXPEDIENTES = 'consultar_expedientes';

    public const PRIV_ALCANCE_NACIONAL = 'alcance_nacional';

    public const PRIV_ADMIN_TECNICO = 'admin_tecnico';

    /** @var list<string>|null privilegios del rol, leídos una vez por instancia (la asignación es institucional y no cambia dentro de la solicitud) */
    private ?array $privilegiosCache = null;

    /**
     * ¿El rol de la cuenta tiene asignado el privilegio institucional? DENEGADO por defecto (sin asignación → false). El solicitante NO depende de
     * privilegios: su acceso se rige por su titularidad (solo sus propios registros) y por la habilitación de la cuenta.
     */
    public function tienePrivilegio(string $nombre): bool
    {
        $this->privilegiosCache ??= $this->privilegios();

        return in_array($nombre, $this->privilegiosCache, true);
    }

    /**
     * CAPACIDADES efectivas = rol institucional + privilegio institucional asignado (ROL_PRIVILEGIO):
     *  · superusuario: consultar_solicitudes, consultar_expedientes, alcance_nacional; coordinador regional: consultar_solicitudes, consultar_expedientes (cada uno dentro de su alcance, AlcanceZona);
     *  · rol admin: solo admin_tecnico (Administración técnica); solicitante: sin capacidades de coordinación.
     * Exigen cuenta habilitada y persona activa (pers_activo = true; NULL o false deniegan).
     */
    public function puedeConsultarSolicitudes(): bool
    {
        return ($this->esCoordinadorNacional() || $this->esCoordinadorZona()) && $this->tienePrivilegio(self::PRIV_CONSULTAR_SOLICITUDES)
            && $this->cuentaHabilitada() && $this->personaActiva();
    }

    public function puedeConsultarExpedientes(): bool
    {
        return ($this->esCoordinadorNacional() || $this->esCoordinadorZona()) && $this->tienePrivilegio(self::PRIV_CONSULTAR_EXPEDIENTES)
            && $this->cuentaHabilitada() && $this->personaActiva();
    }

    /** Alcance nacional: solo el superusuario académico con el privilegio alcance_nacional. */
    public function tieneAlcanceNacional(): bool
    {
        return $this->esCoordinadorNacional() && $this->tienePrivilegio(self::PRIV_ALCANCE_NACIONAL) && $this->puedeConsultarSolicitudes();
    }

    /** Persona asociada con PERS_ACTIVO = true. NULL, false o ausencia de persona: no activa (fail-closed). */
    public function personaActiva(): bool
    {
        return \Illuminate\Support\Facades\DB::table('persona')->where('pers_id_persona', $this->usua_id_persona)->where('pers_activo', true)->exists();
    }

        public function esCoordinadorZona(): bool
    {
        return $this->rol === self::ROL_COORDINADOR_REGIONAL;
    }

    /**
     * Registros de PRIVILEGIO asignados al rol en ROL_PRIVILEGIO. Alimentan la autorización efectiva mediante tienePrivilegio().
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
