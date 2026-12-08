<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ACUSE-006.
 *
 * Publicacion centralizada de acuses.
 * No utiliza Dompdf ni modifica registros de negocio.
 *
 * Los controladores son responsables de autorizar
 * al solicitante o al superusuario.
 */
final class PublicacionAcuse
{
    public function __construct(
        private DatosAcuse $datos,
        private GeneradorAcuse $generador,
        private VersionesAcuse $versiones
    ) {
    }

    /**
     * No publicar desde una transaccion administrativa
     * que todavia no ha confirmado sus cambios.
     */
    private function exigirConfirmacion(): void
    {
        if (DB::transactionLevel() !== 0) {

            throw new RuntimeException(
                'No se puede publicar un acuse '
                .'sobre cambios sin confirmar.'
            );
        }
    }

    /**
     * Serializa las publicaciones de una misma solicitud.
     *
     * Las operaciones administrativas deberan adoptar
     * este mismo protocolo de bloqueo.
     */
    private function conBloqueo(
        int $solicitud,
        callable $operacion
    ): mixed {

        if ($solicitud < 1
            || $solicitud > 2147483647) {

            throw new RuntimeException(
                'Identificador de solicitud no valido.'
            );
        }

        $this->exigirConfirmacion();

        return DB::transaction(
            function () use (
                $solicitud,
                $operacion
            ) {

                DB::statement(
                    "SET LOCAL lock_timeout = '10s'"
                );

                // Identificar primero a la persona.
                $referencia = DB::table('solicitud')
                    ->where(
                        'soli_id_solicitud',
                        $solicitud
                    )
                    ->first();

                if ($referencia === null) {

                    throw new RuntimeException(
                        'Solicitud no disponible.'
                    );
                }

                // Mantener el orden de EdicionAdministrativa.
                $persona = DB::table('persona')
                    ->where(
                        'pers_id_persona',
                        $referencia->soli_id_persona
                    )
                    ->lockForUpdate()
                    ->first();

                if ($persona === null) {

                    throw new RuntimeException(
                        'Persona no disponible.'
                    );
                }

                BloqueoAcuse::adquirir($solicitud);

                $fila = DB::table('solicitud')
                    ->where(
                        'soli_id_solicitud',
                        $solicitud
                    )
                    ->lockForUpdate()
                    ->first();

                if ($fila === null) {

                    throw new RuntimeException(
                        'Solicitud no disponible.'
                    );
                }

                if (
                    (int) $fila->soli_id_persona
                    !== (int) $referencia->soli_id_persona
                ) {

                    throw new RuntimeException(
                        'La identidad del expediente cambio.'
                    );
                }

                return $operacion();

            },
            1
        );
    }

    /**
     * Recupera o genera el acuse correspondiente
     * al expediente confirmado.
     */

    public function recuperarBajoBloqueo(
        int $solicitud,
        array $expediente
    ): void {

        if (DB::transactionLevel() < 1) {
            throw new RuntimeException(
                'Se requiere el bloqueo del expediente.'
            );
        }

        $pendiente = app(PendienteAcuse::class);

        $registro = $pendiente->leer($solicitud);

        if ($registro === null) {
            return;
        }

        if (hash_equals(
            $registro['antes'],
            $expediente['huella']
        )) {

            // La transaccion anterior fue revertida.
            $pendiente->resolver($solicitud);
            return;
        }

        if (!hash_equals(
            $registro['despues'],
            $expediente['huella']
        )) {

            throw new RuntimeException(
                'Publicacion pendiente inconsistente. '
                .'Se requiere revision administrativa.'
            );
        }

        $this->publicarExpediente(
            $solicitud,
            $expediente,
            $registro['actor'],
            'Correccion administrativa: '
                .$registro['seccion']
        );

        $pendiente->resolver($solicitud);
    }

    private function publicarExpediente(
        int $solicitud,
        array $expediente,
        ?int $actor,
        string $motivo
    ): array {

        return $this->versiones->publicar(
            $solicitud,
            $expediente['huella'],
            $actor,
            $motivo,
            fn ($numero, $fecha) =>
                $this->generador->generar(
                    $expediente['entrada'],
                    $numero,
                    $fecha
                )
        );
    }

    public function prepararCorreccion(
        int $solicitud
    ): array {

        if (DB::transactionLevel() < 1) {
            throw new RuntimeException(
                'Se requiere transaccion administrativa.'
            );
        }

        $expediente = $this->datos->cargar(
            $solicitud
        );

        $this->recuperarBajoBloqueo(
            $solicitud,
            $expediente
        );

        $origen = storage_path(
            'app/private/anfeca/acuses/'
            .'acuse_anfeca_'.$solicitud.'.pdf'
        );

        $this->versiones->importarLegado(
            $solicitud, $origen
        );

        $this->publicarExpediente(
            $solicitud,
            $expediente,
            null,
            'Acuse base previo a correccion'
        );

        return $expediente;
    }

    /**
     * ACUSE ORIGINAL del solicitante (compatible con producción 1.0.5): el archivo previo al versionado si existe o, en su
     * defecto, la versión 1. NO genera ni sustituye nada: las correcciones administrativas no lo alteran. Devuelve null si
     * todavía no existe un acuse original.
     *
     * @return array{contenido:string,origen:string}|null
     */
    public function original(int $solicitud): ?array
    {
        return $this->conBloqueo($solicitud, function () use ($solicitud) {
            $this->datos->cargar($solicitud);   // comprueba que la solicitud está enviada

            // El acuse de producción 1.0.5 es un archivo previo al versionado: se conserva (copia verificada, el original no se
            // elimina ni se modifica) y es el acuse original del solicitante.
            $this->versiones->importarLegado(
                $solicitud,
                storage_path('app/private/anfeca/acuses/acuse_anfeca_'.$solicitud.'.pdf')
            );

            $legado = $this->versiones->legado($solicitud);
            if ($legado !== null && isset($legado['contenido']) && $legado['contenido'] !== '') {
                return ['contenido' => $legado['contenido'], 'origen' => 'legado'];
            }

            $primera = $this->versiones->obtenerVersion($solicitud, 1);
            if ($primera !== null && isset($primera['contenido'])) {
                return ['contenido' => $primera['contenido'], 'origen' => 'version_1'];
            }

            return null;
        });
    }

    public function vigente(
        int $solicitud,
        ?int $actor = null,
        string $motivo = 'Generacion de acuse vigente'
    ): array {

        return $this->conBloqueo(
            $solicitud,
            function () use (
                $solicitud,
                $actor,
                $motivo
            ) {

                $expediente = $this->datos
                    ->cargar($solicitud);

                $origen = storage_path(
                    'app/private/anfeca/acuses/'
                    .'acuse_anfeca_'.$solicitud.'.pdf'
                );

                $this->recuperarBajoBloqueo(
                    $solicitud,
                    $expediente
                );

                // Conserva el archivo anterior.
                // No lo elimina ni lo reemplaza.
                $this->versiones->importarLegado(
                    $solicitud,
                    $origen
                );

                return $this->versiones->publicar(
                    $solicitud,
                    $expediente['huella'],
                    $actor,
                    $motivo,
                    function (
                        int $numero,
                        string $fecha
                    ) use ($expediente) {

                        return $this->generador
                            ->generar(
                                $expediente['entrada'],
                                $numero,
                                $fecha
                            );
                    }
                );
            }
        );
    }

    /**
     * Compara la ultima version con el expediente actual.
     * No genera ni publica archivos.
     */
    public function estado(int $solicitud): array
    {
        return $this->conBloqueo(
            $solicitud,
            function () use ($solicitud) {

                $expediente = $this->datos
                    ->cargar($solicitud);

                $historial = $this->versiones
                    ->historial($solicitud);

                $ultima = $historial === []
                    ? null
                    : $historial[count($historial) - 1];

                return [
                    'solicitud' => $solicitud,
                    'version' =>
                        $ultima['version'] ?? null,
                    'actualizado' =>
                        $ultima !== null
                        && ($ultima['formato_pdf'] ?? null)
                            === VersionesAcuse::FORMATO_VIGENTE
                        && hash_equals(
                            $ultima['huella_expediente'],
                            $expediente['huella']
                        ),
                    'versiones' => count($historial),
                ];
            }
        );
    }

    /**
     * Metadatos para el historial administrativo.
     * Su acceso debera restringirse al superusuario.
     */

    public function obtenerHistorico(
        int $solicitud,
        string $version
    ): ?array {

        return $this->conBloqueo(
            $solicitud,
            function () use ($solicitud, $version) {

                $this->datos->cargar($solicitud);

                if ($version === 'legado') {

                    return $this->versiones
                        ->legado($solicitud);
                }

                if (!preg_match(
                    '/^[1-9][0-9]{0,5}$/D',
                    $version
                )) {

                    return null;
                }

                return $this->versiones->obtenerVersion(
                    $solicitud,
                    (int) $version
                );
            }
        );
    }

    public function historial(int $solicitud): array
    {
        return $this->conBloqueo(
            $solicitud,
            function () use ($solicitud) {

                // Comprueba que existe un expediente
                // enviado antes de consultar archivos.
                $expediente = $this->datos->cargar($solicitud);

                $versiones = $this->versiones
                    ->historial($solicitud);

                $ultima = $versiones === []
                    ? null
                    : $versiones[count($versiones) - 1];

                $pendiente = app(PendienteAcuse::class)
                    ->leer($solicitud);

                $legado = $this->versiones
                    ->legado($solicitud);

                return [
                    'legado' =>
                        $legado['metadatos'] ?? null,
                    'versiones' => $versiones,
                    'vigente' => $ultima !== null
                        && $pendiente === null
                        && ($ultima['formato_pdf'] ?? null)
                            === VersionesAcuse::FORMATO_VIGENTE
                        && hash_equals(
                            $ultima['huella_expediente'],
                            $expediente['huella']
                        )
                        ? $ultima['version']
                        : null,
                    'pendiente' => $pendiente !== null,
                ];
            }
        );
    }
}
