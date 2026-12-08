<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\SolicitudVista;
use App\Services\Anfeca\Tramites;
use App\Services\Anfeca\BloqueoAcuse;
use App\Services\Anfeca\DatosAcuse;
use App\Services\Anfeca\PendienteAcuse;
use App\Services\Anfeca\PublicacionAcuse;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Autorización central de las correcciones administrativas.
 *
 * No habilita la edición al solicitante ni cambia el estado
 * de envío. No utiliza permisos temporales ni nuevos catálogos.
 *
 * Las operaciones de escritura se ejecutan bajo bloqueo
 * de la solicitud para impedir cambios simultáneos.
 */
final class EdicionAdministrativa
{
    private static array $correccionesAcuse = [];

    public const SECCIONES = [
        'datos_personales',
        'certificacion',
        'formacion_academica',
        'documentos',
    ];

    public function __construct(
        private readonly Tramites $tramites,
        private readonly AlcanceZona $alcance,
    ) {
    }

    /**
     * Comprueba el perfil institucional y el alcance nacional.
     */
    public function autorizarUsuario(?Cuenta $usuario): void
    {
        abort_unless(
            $usuario !== null
            && $this->alcance->esNacional($usuario)
            && Gate::forUser($usuario)
                ->allows('acceder-coordinacion'),
            403,
            'La edición administrativa es exclusiva del superusuario.'
        );
    }

    /**
     * Comprueba el alcance sobre el expediente y su estado.
     */
    public function autorizarSolicitud(
        Cuenta $usuario,
        SolicitudVista $solicitud
    ): void {
        $this->autorizarUsuario($usuario);

        abort_unless(
            Gate::forUser($usuario)
                ->allows('consultarComoCoordinacion', $solicitud),
            404
        );

        // H-04: se corrige durante la captura (borrador), enviada o completada; nunca con evaluación.
        abort_unless(
            in_array($solicitud->estado, ['borrador', 'enviado'], true),
            409,
            'La solicitud no admite correcciones administrativas en su estado actual.'
        );

        abort_if(
            DB::table('evaluacion')
                ->where('eval_id_solicitud', $solicitud->id)
                ->exists(),
            409,
            'La solicitud ya cuenta con evaluación y no admite correcciones.'
        );
    }

    /**
     * Ejecuta una operación administrativa dentro de una
     * transacción, comprobando nuevamente sus restricciones.
     */
    public function ejecutar(
        ?Cuenta $usuario,
        int $solicitudId,
        string $seccion,
        Closure $operacion
    ): mixed {
        $this->autorizarUsuario($usuario);

        abort_unless(
            in_array($seccion, self::SECCIONES, true),
            404
        );

        return DB::transaction(function () use (
            $usuario,
            $solicitudId,
            $seccion,
            $operacion
        ) {
            // Primero se bloquea la persona. Este orden también
            // debe utilizarse en las futuras operaciones compartidas.
            $referencia = $this->tramites->porId($solicitudId);

            abort_unless(
                $referencia instanceof SolicitudVista,
                404
            );

            abort_unless(
                Gate::forUser($usuario)
                    ->allows('consultarComoCoordinacion', $referencia),
                404
            );

            $persona = DB::table('persona')
                ->where('pers_id_persona', $referencia->persona_id)
                ->lockForUpdate()
                ->first();

            abort_if($persona === null, 404);

            // ACUSE-006.3: mismo protocolo de publicacion.
            BloqueoAcuse::adquirir($solicitudId);

            $solicitud = $this->tramites->bloquear($solicitudId);

            abort_unless(
                $solicitud instanceof SolicitudVista,
                404
            );

            abort_unless(
                (int) $solicitud->persona_id
                    === (int) $referencia->persona_id,
                409
            );

            $this->autorizarSolicitud($usuario, $solicitud);

            // Las operaciones internas se consolidan
            // en la correccion administrativa exterior.
            if (isset(
                self::$correccionesAcuse[$solicitudId]
            )) {
                return $operacion($solicitud);
            }

            // H-05: una solicitud en BORRADOR no tiene acuse: no se genera, no se versiona y no se registran pendientes.
            if ($solicitud->estado === 'borrador') {
                return $operacion($solicitud);
            }

            self::$correccionesAcuse[$solicitudId] = true;

            try {

                $publicacion = app(
                    PublicacionAcuse::class
                );

                $antes = $publicacion
                    ->prepararCorreccion($solicitudId);

                $resultado = $operacion($solicitud);

                $despues = app(DatosAcuse::class)
                    ->cargar($solicitudId);

                if (!hash_equals(
                    $antes['huella'],
                    $despues['huella']
                )) {

                    app(PendienteAcuse::class)->guardar(
                        $solicitudId,
                        (int) $usuario->id,
                        $seccion,
                        $antes['huella'],
                        $despues['huella']
                    );

                    DB::afterCommit(
                        static function () use (
                            $solicitudId
                        ): void {

                            try {

                                app(PublicacionAcuse::class)
                                    ->vigente($solicitudId);

                            } catch (\Throwable $e) {

                                // La correccion ya fue confirmada.
                                // No provocar rollback ficticio
                                // ni eliminar sus documentos.
                                report($e);
                            }
                        }
                    );
                }

                return $resultado;

            } finally {

                unset(
                    self::$correccionesAcuse[$solicitudId]
                );
            }
        });
    }

    /**
     * Los datos personales y académicos pertenecen a la persona,
     * no únicamente a la solicitud seleccionada.
     *
     * Evita modificar información que ya sostiene otro expediente.
     */
    public function protegerDatosCompartidos(
        SolicitudVista $solicitud
    ): void {
        $otrasSolicitudes = DB::table('solicitud')
            ->where('soli_id_persona', $solicitud->persona_id)
            ->where('soli_id_solicitud', '<>', $solicitud->id)
            ->exists();

        abort_if(
            $otrasSolicitudes,
            409,
            'La persona cuenta con otros trámites. '
            .'Se requiere verificar el impacto antes de corregir datos compartidos.'
        );
    }
}
