<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use App\Services\Anfeca\DocumentosPdm;
use App\Services\Anfeca\PdfValido;
use App\Services\Anfeca\RequisitosArticulo;
use App\Services\Anfeca\SolicitudVista;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Sustitución administrativa de documentos probatorios.
 *
 * No modifica el servicio original del solicitante.
 * Conserva el documento anterior y su historial.
 * PAGO se actualiza sin generar registros adicionales.
 */
final class SustitucionDocumental
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly DocumentosPdm $documentos,
        private readonly DocumentosAplicables $aplicables,
        private readonly RevisionDocumental $revision,
    ) {
    }

    public function sustituir(
        Cuenta $usuario,
        int $solicitud,
        string $campo,
        UploadedFile $archivo,
        string $motivo,
        string $token,
        int $ultimoEvento
    ): array {
        $this->edicion->autorizarUsuario($usuario);

        abort_unless(
            in_array($campo, DocumentosPdm::PROBATORIOS, true),
            404
        );

        validator(
            ['archivo' => $archivo],
            ['archivo' => PdfValido::reglas(true)]
        )->validate();

        $motivo = trim($motivo);

        abort_if(
            $motivo === '' || mb_strlen($motivo) > 240,
            422,
            'Indique el motivo de la sustitución.'
        );

        $observacion =
            'Documento sustituido por Coordinación nacional. Motivo: '
            .$motivo;

        abort_if(mb_strlen($observacion) > 300, 422);

        $rutaNueva = null;
        $socuNuevo = null;
        $limpiarRuta = false;

        try {
            return $this->edicion->ejecutar(
                $usuario,
                $solicitud,
                'documentos',
                function (SolicitudVista $modelo) use (
                    $usuario,
                    $campo,
                    $archivo,
                    $observacion,
                    $token,
                    $ultimoEvento,
                    &$rutaNueva,
                    &$socuNuevo,
                    &$limpiarRuta
                ) {
                    abort_unless(
                        Gate::forUser($usuario)->allows(
                            'descargarDocumentoComoCoordinacion',
                            $modelo
                        ),
                        404
                    );

                    abort_unless(
                        $this->aplicables->aplica($modelo, $campo),
                        404
                    );

                    $actual = $this->revision->consultar(
                        $usuario,
                        $modelo->id,
                        $campo
                    );

                    abort_unless(
                        hash_equals(
                            $actual['version']['token'],
                            $token
                        )
                        && (int) $actual['ultimo_evento']
                            === $ultimoEvento,
                        409,
                        'El documento cambió. Actualice el expediente.'
                    );

                    $anterior = $this->documentos
                        ->vigentes($modelo->id)[$campo] ?? null;

                    abort_unless(
                        $anterior !== null
                        && (int) $anterior->socu
                            === (int) $actual['documentacion_id'],
                        409
                    );

                    $rutaAnterior = $this->documentos->rutaDe(
                        $modelo->id,
                        (int) $anterior->socu
                    );

                    $disco = $this->documentos->disco();

                    abort_unless(
                        $rutaAnterior !== null
                        && $this->aplicables->rutaSegura($rutaAnterior)
                        && $disco->exists($rutaAnterior),
                        409,
                        'El documento anterior no está disponible.'
                    );

                    $hashAnterior = $this->hashArchivo($rutaAnterior);

                    $hashNuevo = hash_file(
                        'sha256',
                        $archivo->getRealPath()
                    );

                    abort_unless(is_string($hashNuevo), 422);

                    abort_if(
                        hash_equals($hashAnterior, $hashNuevo),
                        422,
                        'El archivo seleccionado es idéntico al vigente.'
                    );

                    // Conservar la liga de evidencias existente.
                    $liga = $anterior->url;

                    if (
                        $campo === 'constancia_antiguedad_archivo'
                        && RequisitosArticulo::pideLink($modelo)
                    ) {
                        $liga = $liga
                            ?? $this->documentos
                                ->probatorios($modelo->id)?->link;

                        abort_unless(
                            is_string($liga)
                            && mb_strlen($liga) <= 300
                            && filter_var(
                                $liga,
                                FILTER_VALIDATE_URL
                            ) !== false
                            && in_array(
                                strtolower((string) parse_url(
                                    $liga,
                                    PHP_URL_SCHEME
                                )),
                                ['http', 'https'],
                                true
                            ),
                            409,
                            'La liga de evidencias requiere revisión.'
                        );
                    }

                    /*
                     * PAGO: identificar el registro existente.
                     *
                     * No insertar comprobantes adicionales.
                     * No elegir arbitrariamente entre varios pagos.
                     */
                    $pagoId = null;

                    if ($campo === 'comprobante_pago_archivo') {
                        $pagos = DB::table('pago')
                            ->where(
                                'pago_id_solicitud',
                                $modelo->id
                            )
                            ->lockForUpdate()
                            ->get();

                        abort_unless(
                            $pagos->count() === 1,
                            409,
                            'La solicitud no tiene un pago único.'
                        );

                        $pago = $pagos->first();

                        abort_unless(
                            $pago->pago_url_comprobante
                                === $rutaAnterior,
                            409,
                            'El pago no coincide con el comprobante vigente.'
                        );

                        $pagoId = (int) $pago->pago_id_pago;
                    }

                    $this->documentos->verificarCatalogo([$campo]);

                    abort_unless(
                        Catalogo::estadoDocumento('CARGADO') === 1,
                        409
                    );

                    $ahora = now('America/Mexico_City');

                    /*
                     * La PK documental determina la ruta física.
                     * La nueva versión necesita su propia identidad
                     * para no heredar validaciones del archivo anterior.
                     */
                    $socuNuevo = (int) DB::table(
                        'solicitud_documento'
                    )->insertGetId([
                        'socu_id_solicitud' => $modelo->id,
                        'socu_id_documento' =>
                            Catalogo::documento($campo),
                        'sodo_url' => $liga,
                        'socu_fecha' => $ahora->toDateString(),
                        'socu_hora' => $ahora->format('H:i:s'),
                    ], 'socu_id_documentacion');

                    $carpeta = trim(
                        (string) config('anfeca_8088.carpeta'),
                        '/'
                    ).'/'.$modelo->id;

                    $rutaNueva = $carpeta.'/'.$socuNuevo.'.pdf';

                    abort_unless(
                        $rutaNueva !== $rutaAnterior
                        && $this->aplicables->rutaSegura($rutaNueva)
                        && $this->documentos->rutaDe(
                            $modelo->id,
                            $socuNuevo
                        ) === null,
                        409,
                        'La nueva ruta documental no es válida.'
                    );

                    abort_if(
                        $pagoId !== null
                        && mb_strlen($rutaNueva) > 255,
                        409
                    );

                    $limpiarRuta = true;

                    $guardada = $disco->putFileAs(
                        $carpeta,
                        $archivo,
                        $socuNuevo.'.pdf'
                    );

                    abort_unless(
                        $guardada === $rutaNueva
                        && $disco->exists($rutaNueva),
                        500,
                        'No fue posible guardar el documento.'
                    );

                    abort_unless(
                        hash_equals(
                            $hashNuevo,
                            $this->hashArchivo($rutaNueva)
                        ),
                        500,
                        'No fue posible verificar el archivo guardado.'
                    );

                    $this->documentos->estado(
                        $socuNuevo,
                        'CARGADO',
                        $observacion,
                        $ahora
                    );

                    /*
                     * UPDATE exclusivamente sobre el pago identificado.
                     * Se conserva la PK y el vínculo con SOLICITUD.
                     */
                    if ($pagoId !== null) {
                        $actualizados = DB::table('pago')
                            ->where('pago_id_pago', $pagoId)
                            ->where(
                                'pago_id_solicitud',
                                $modelo->id
                            )
                            ->where(
                                'pago_url_comprobante',
                                $rutaAnterior
                            )
                            ->update([
                                'pago_url_comprobante' => $rutaNueva,
                            ]);

                        abort_unless(
                            $actualizados === 1,
                            409,
                            'No fue posible actualizar el pago.'
                        );

                        abort_unless(
                            DB::table('pago')
                                ->where(
                                    'pago_id_solicitud',
                                    $modelo->id
                                )
                                ->count() === 1,
                            409,
                            'El número de pagos cambió.'
                        );

                        abort_unless(
                            DB::table('pago')
                                ->where('pago_id_pago', $pagoId)
                                ->value('pago_url_comprobante')
                                    === $rutaNueva,
                            409
                        );
                    }

                    $vigente = $this->documentos
                        ->vigentes($modelo->id)[$campo] ?? null;

                    abort_unless(
                        $vigente !== null
                        && (int) $vigente->socu === $socuNuevo,
                        409
                    );

                    abort_unless(
                        hash_equals(
                            $hashAnterior,
                            $this->hashArchivo($rutaAnterior)
                        ),
                        409,
                        'El documento anterior no se conservó.'
                    );

                    $estado = (int) DB::table(
                        'estado_solicitud_documento'
                    )
                        ->where(
                            'esdo_id_documentacion',
                            $socuNuevo
                        )
                        ->orderByDesc(
                            'esdo_id_estado_solicitud_docume'
                        )
                        ->value('esdo_id_estado_documento');

                    abort_unless($estado === 1, 409);

                    return [
                        'documentacion_id' => $socuNuevo,
                        'estado_id' => $estado,
                        'mensaje' =>
                            'Documento sustituido. Pendiente de revisión.',
                    ];
                }
            );

        } catch (Throwable $e) {
            /*
             * Retirar solo el archivo creado por esta operación.
             * Si la confirmación de la transacción es incierta,
             * conservar el archivo para evitar pérdida documental.
             */
            if (
                $limpiarRuta
                && $rutaNueva !== null
                && $socuNuevo !== null
            ) {
                try {
                    $confirmada = DB::table('solicitud_documento')
                        ->where(
                            'socu_id_documentacion',
                            $socuNuevo
                        )
                        ->exists();

                    if (!$confirmada) {
                        $this->documentos->disco()->delete($rutaNueva);
                    }
                } catch (Throwable $limpieza) {
                    report($limpieza);
                }
            }

            throw $e;
        }
    }

    private function hashArchivo(string $ruta): string
    {
        $flujo = $this->documentos->disco()->readStream($ruta);

        abort_unless(is_resource($flujo), 409);

        try {
            $hash = hash_init('sha256');

            abort_if(
                hash_update_stream($hash, $flujo) === false,
                409
            );

            return hash_final($hash);
        } finally {
            fclose($flujo);
        }
    }
}
