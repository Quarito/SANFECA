<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\SolicitudVista as SolicitudCertificacion;
use App\Services\Coordinacion\ConsultaSolicitudes;
use App\Services\Coordinacion\DocumentosAplicables;
use Illuminate\Http\Request;
use App\Services\Coordinacion\RecepcionDocumental;
use Illuminate\Support\Facades\Gate;

/**
 * Consulta del expediente desde la coordinación (solo lectura de la solicitud y sus documentos).
 * Fuera de alcance o inexistente → 404 (no revela si el registro existe).
 * Con ANFECA_COORDINACION_REVISION=true añade el estado de revisión documental (fase 6.3.1).
 */
class ExpedienteController extends Controller
{
    /** Documentos permitidos: campo => [origen, etiqueta]. Definición única en DocumentosAplicables. */
    public const DOCUMENTOS = DocumentosAplicables::DOCUMENTOS;

    private const ETIQUETA_CARGA = [
        DocumentosAplicables::CARGADO => 'cargado',
        // Clases CSS existentes de coordinacion.css (sin tocar estilos): no-cargado = pendiente, no-localizado = no disponible.
        DocumentosAplicables::PENDIENTE => 'no-cargado',
        DocumentosAplicables::NO_DISPONIBLE => 'no-localizado',
    ];

    public function __construct(
        private readonly ConsultaSolicitudes $consulta,
        private readonly DocumentosAplicables $documentos,
    ) {
    }

    private function solicitudAutorizada(Request $request, int $id, string $habilidad): SolicitudCertificacion
    {
        $solicitud = app(\App\Services\Anfeca\Tramites::class)->porId($id);

        abort_if(
            $solicitud === null || Gate::forUser($request->user())->denies($habilidad, $solicitud),
            404
        );

        return $solicitud;
    }

    public function show(Request $request, int $solicitud)
    {

        $modelo = $this->solicitudAutorizada($request, $solicitud, 'consultarComoCoordinacion');
        $detalle = $this->consulta->detalle($request->user(), $modelo->id);
        abort_if($detalle === null, 404);

        // REF-14.8.2: revision probatoria sobre el modelo institucional.
        // La autorizacion de escritura se comprueba nuevamente en el servicio.
        $revision = null;

        // H-04: la edición administrativa está disponible también en borrador (la revisión documental formal no).
        $puedeRevisar = in_array($modelo->estado, ['borrador', 'enviado'], true)
            && app(\App\Services\Coordinacion\AlcanceZona::class)
                ->esNacional($request->user())
            && Gate::forUser($request->user())
                ->allows('acceder-coordinacion')
            && Gate::forUser($request->user())
                ->allows('descargarDocumentoComoCoordinacion', $modelo);

        if ($puedeRevisar) {
            $revision = [
                'disponible' => true,
                'evaluada' => \Illuminate\Support\Facades\DB::table('evaluacion')
                    ->where('eval_id_solicitud', $modelo->id)
                    ->exists(),
            ];
        }
        $aplicaArticulo = $this->documentos->aplicaArticulo13o14($modelo);

        // EXP-13/14: un solo estado documental por documento (DocumentosAplicables::estadoDocumental) con las mismas reglas
        // de obligatoriedad del módulo de solicitantes. Los que no aplican se informan aparte, con el motivo.
        $pideLiga = \App\Services\Anfeca\RequisitosArticulo::pideLink($modelo);
        $ligaEvidencias = $pideLiga
            ? $modelo->documentosProbatorios?->link
            : null;

        if (!is_string($ligaEvidencias)
            || mb_strlen($ligaEvidencias) > 300
            || filter_var($ligaEvidencias, FILTER_VALIDATE_URL) === false
            || !in_array(
                strtolower((string) parse_url($ligaEvidencias, PHP_URL_SCHEME)),
                ['http', 'https'],
                true
            )) {
            $ligaEvidencias = null;
        }

        $documentos = [];
        $noAplican = [];

        if ($modelo->tipo_tramite === 'refrendo') {
            $noAplican[] = 'Liga de evidencias';
        }
        $formacionCompartida = \Illuminate\Support\Facades\DB::table('solicitud')
            ->where('soli_id_persona', $modelo->persona_id)
            ->where('soli_id_solicitud', '<>', $modelo->id)
            ->exists();

        foreach (self::DOCUMENTOS as $campo => [, $etiqueta]) {
            $estado = $this->documentos->estadoDocumental($modelo, $campo);

            if ($estado === DocumentosAplicables::NO_APLICA) {
                if ($aplicaArticulo && DocumentosAplicables::esArticulo($campo)) {
                    continue;
                }

                $noAplican[] = $etiqueta.(DocumentosAplicables::esArticulo($campo)
                    ? ($aplicaArticulo ? ' (no se requiere en el inciso '.$modelo->datosRefrendo->inciso_articulo_14.')' : ' (solo refrendos por artículo 13/14)')
                    : ' (solo licenciatura)');
                continue;
            }

            $resultadoRevision = null;

            if (
                $puedeRevisar
                && $estado === DocumentosAplicables::CARGADO
                && in_array(
                    $campo,
                    \App\Services\Anfeca\DocumentosPdm::PROBATORIOS,
                    true
                )
                && $this->documentos->aplica($modelo, $campo)
            ) {
                try {
                    $actual = app(
                        \App\Services\Coordinacion\RevisionDocumental::class
                    )->consultar(
                        $request->user(),
                        $modelo->id,
                        $campo
                    );

                    $resultadoRevision = [
                        'estado' => match ($actual['estado_id']) {
                            1 => 'por_revisar',
                            2 => 'no_valido',
                            3 => 'validado',
                        },
                        'aplica' => true,
                        'editable' => !$revision['evaluada'],
                        'version' => $actual['version'],
                    ];
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                    if (!in_array($e->getStatusCode(), [404, 409], true)) {
                        throw $e;
                    }
                }
            }

            $tokenAcademico = null;

            if (
                $puedeRevisar
                && !($revision['evaluada'] ?? true)
                && !$formacionCompartida
                && $estado === DocumentosAplicables::CARGADO
                && \App\Services\Coordinacion\SustitucionAcademica::admite($campo)
                && $this->documentos->aplica($modelo, $campo)
            ) {
                $tokenAcademico = $this->documentos
                    ->version($modelo, $campo)->token();
            }

            $documentos[] = [
                'token_academico' => $tokenAcademico,
                'campo' => $campo,
                'revision' => $resultadoRevision,
                // EXP-05: el comprobante cargado por el solicitante es el DIGITAL (el original físico es otro documento del catálogo).
                'etiqueta' => match ($campo) {
                    'comprobante_pago_archivo' => 'Comprobante de pago (digital)',
                    'constancia_articulo_14_archivo' => $aplicaArticulo
                        ? 'Documento probatorio: constancia de refrendo por artículo'
                        : $etiqueta,
                    default => $etiqueta,
                },
                'estado' => self::ETIQUETA_CARGA[$estado],
                'liga_aplica' => $campo === 'constancia_antiguedad_archivo' && $pideLiga,
                'liga_evidencias' => $campo === 'constancia_antiguedad_archivo'
                    ? $ligaEvidencias : null,

            ];
        }

        // Resumen de la carga documental (independiente del envío, del acuse y de la revisión administrativa).
        $conteo = collect($documentos)
            ->filter(fn ($d) => $this->documentos->aplica($modelo, $d['campo']))
            ->countBy('estado');
        $cargaDocumental = [
            'completa' => ($conteo['no-cargado'] ?? 0) === 0
                && ($conteo['no-localizado'] ?? 0) === 0
                && \App\Services\Anfeca\RequisitosArticulo::linkCompleto($modelo),
            'pendientes' => (int) ($conteo['no-cargado'] ?? 0),
            'no_disponibles' => (int) ($conteo['no-localizado'] ?? 0),
        ];

        // Principales (formación y probatorios comunes) y adicionales del artículo 13/14.
        [$adicionales, $principales] = collect($documentos)
            ->partition(fn ($d) => DocumentosAplicables::esArticulo($d['campo']))
            ->map(fn ($c) => $c->values()->all())
            ->all();

        // Datos de contacto y domicilio: lectura con el servicio existente del expediente del solicitante (sin duplicar consultas).
        $contacto = app(\App\Services\Anfeca\ExpedienteSolicitante::class)->datos((int) $detalle->user_id);

        $zona = app(\App\Services\Zonas\ZonasAnfeca::class)->deInstitucion($detalle->institucion_id !== null ? (int) $detalle->institucion_id : null);

        $recepcionFisica = null;
        $errorRecepcionFisica = null;
        $puedeConfirmarRecepcion = false;

        $usuario = $request->user();

        if (
            $modelo->estado === 'enviado'
            && $usuario->esCoordinador()
            && $usuario->tienePrivilegio('consultar_expedientes')
            && Gate::forUser($usuario)->allows('acceder-coordinacion')
        ) {
            try {
                $recepcionFisica = app(
                    RecepcionDocumental::class
                )->estado($usuario, (int) $modelo->id);

                $puedeConfirmarRecepcion =
                    !$recepcionFisica['completada']
                    && !\Illuminate\Support\Facades\DB::table('evaluacion')
                        ->where('eval_id_solicitud', $modelo->id)
                        ->exists();

            } catch (
                \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e
            ) {
                if ($e->getStatusCode() !== 409) {
                    throw $e;
                }

                $errorRecepcionFisica =
                    'La recepción documental requiere revisión administrativa.';
            }
        }

        return view('coordinacion.expediente', [
            'recepcionFisica' => $recepcionFisica,
            'errorRecepcionFisica' => $errorRecepcionFisica,
            'puedeConfirmarRecepcion' => $puedeConfirmarRecepcion,
            'edicionCertificacion' =>
                $revision && !($revision['evaluada'] ?? true)
                    ? app(\App\Http\Controllers\Coordinacion\EdicionCertificacionController::class)
                        ->opciones($modelo)
                    : null,
            'edicionFormacion' =>
                $revision && !($revision['evaluada'] ?? true)
                    ? app(\App\Http\Controllers\Coordinacion\EdicionFormacionController::class)
                        ->opciones($modelo)
                    : null,
            'solicitudId' => (int) $modelo->id,
            'detalle' => $detalle,
            'formacionCedulas' => $modelo->formacionAcademica,
            'contacto' => $contacto,
            'zona' => $zona,
            'institucionExpediente' => app(\App\Services\Anfeca\Instituciones::class)
                ->detalleFormacion($detalle->institucion_id !== null ? (int) $detalle->institucion_id : null),
            // Zona HISTÓRICA del certificado (refrendo): dato del certificado previo, distinto de la
            // zona de la institución del trámite actual.
            'refrendo' => $modelo->datosRefrendo,
            'aplicaArticulo' => $aplicaArticulo,
            'principales' => $principales,
            'adicionales' => $adicionales,
            'noAplican' => $noAplican,
            'revision' => $revision,
            'cargaDocumental' => $cargaDocumental,
            'solicitudEnviada' => $modelo->estado === 'enviado',
            'solicitudEditable' => $revision !== null,
        ]);
    }

    /**
     * Acuse de recepción (EXP-02). Autoriza con el mismo Policy que la descarga de documentos y delega la generación
     * en AcuseRecepcionController (sin duplicar su lógica ni modificarla): la solicitud debe estar ENVIADA y el PDF se
     * genera sobre la cuenta del solicitante dueño de la solicitud.
     */

    public function acuse(Request $request, int $solicitud)
    {
        $modelo = $this->solicitudAutorizada(
            $request,
            $solicitud,
            'descargarDocumentoComoCoordinacion'
        );

        abort_unless(
            $modelo->estado === 'enviado',
            403
        );

        // El acuse ACTUALIZADO y su historial son exclusivos del superusuario (el solicitante conserva su acuse original).
        abort_unless(
            app(\App\Services\Coordinacion\AlcanceZona::class)->esNacional($request->user()),
            403
        );

        try {

            $acuse = app(
                \App\Services\Anfeca\PublicacionAcuse::class
            )->vigente((int) $modelo->id);

        } catch (\Throwable $e) {

            report($e);

            abort(503, 'Acuse temporalmente no disponible.');
        }

        return $this->respuestaAcuse(
            $acuse['contenido'],
            'acuse_anfeca_'.$modelo->id.'.pdf',
            $request->boolean('descargar')
        );
    }

    private function autorizarHistorialAcuse(
        Request $request,
        int $solicitud
    ): void {

        abort_unless(
            app(
                \App\Services\Coordinacion\AlcanceZona::class
            )->esNacional($request->user()),
            403
        );

        $modelo = $this->solicitudAutorizada(
            $request,
            $solicitud,
            'descargarDocumentoComoCoordinacion'
        );

        abort_unless(
            $modelo->estado === 'enviado',
            403
        );
    }

    public function historialAcuse(
        Request $request,
        int $solicitud
    ) {

        $this->autorizarHistorialAcuse(
            $request,
            $solicitud
        );

        try {

            $historial = app(
                \App\Services\Anfeca\PublicacionAcuse::class
            )->historial($solicitud);

        } catch (\Throwable $e) {

            report($e);

            abort(
                503,
                'Historial temporalmente no disponible.'
            );
        }

        $versiones = [];

        foreach (
            array_reverse($historial['versiones'])
            as $version
        ) {

            $versiones[] = [
                'version' => $version['version'],
                'fecha' => $version['fecha_generacion'],
                'actor' => $version['actor'],
                'motivo' => $version['motivo'],
                'vigente' =>
                    $historial['vigente']
                    === $version['version'],
                'url' => route(
                    'coordinacion.solicitudes.acuse.version',
                    [
                        'solicitud' => $solicitud,
                        'version' => $version['version'],
                    ]
                ),
            ];
        }

        return response()->json([
            'versiones' => $versiones,
            'pendiente' => $historial['pendiente'],
            'legado' => $historial['legado'] === null
                ? null
                : [
                    'url' => route(
                        'coordinacion.solicitudes.acuse.version',
                        [
                            'solicitud' => $solicitud,
                            'version' => 'legado',
                        ]
                    ),
                ],
        ])->header(
            'Cache-Control',
            'private, no-store, max-age=0'
        );
    }

    public function versionAcuse(
        Request $request,
        int $solicitud,
        string $version
    ) {

        $this->autorizarHistorialAcuse(
            $request,
            $solicitud
        );

        try {

            $acuse = app(
                \App\Services\Anfeca\PublicacionAcuse::class
            )->obtenerHistorico(
                $solicitud,
                $version
            );

        } catch (\Throwable $e) {

            report($e);

            abort(503, 'Versión temporalmente no disponible.');
        }

        abort_if($acuse === null, 404);

        return $this->respuestaAcuse(
            $acuse['contenido'],
            'acuse_'.$solicitud.'_'.$version.'.pdf',
            $request->boolean('descargar')
        );
    }

    private function respuestaAcuse(
        string $contenido,
        string $nombre,
        bool $descargar = false
    ) {

        return response(
            $contenido,
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' =>
                    ($descargar ? 'attachment' : 'inline')
                    .'; filename="'.$nombre.'"',
                'Cache-Control' =>
                    'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
            ]
        );
    }

    public function documento(Request $request, int $solicitud, string $campo)
    {
        abort_unless(DocumentosAplicables::existe($campo), 404);
        $modelo = $this->solicitudAutorizada($request, $solicitud, 'descargarDocumentoComoCoordinacion');

        // H-03: los documentos efectivamente cargados pueden VISUALIZARSE también durante la captura (borrador). La
        // autorización por rol y zona se resolvió arriba; la consulta previa al envío no equivale a revisión formal,
        // recepción física ni evaluación (esas operaciones siguen exigiendo solicitud enviada).

        $ruta = $this->documentos->ruta($modelo, $campo);
        abort_if(
            $ruta === null
            || !$this->documentos->rutaSegura($ruta)
            || !app(\App\Services\Anfeca\DocumentosPdm::class)->disco()->exists($ruta),
            404
        );

        // «Ver» desde la revisión documental lleva ?v=<token de versión>: si el archivo cambió, 409.
        if ($request->filled('v')) {
            $actual = $this->documentos->version($modelo, $campo)->token();
            abort_unless(hash_equals($actual, (string) $request->query('v')), 409,
                'El archivo cambió desde que se abrió el expediente. Actualice la página.');
        }

        // Visualización en línea (visor modal) o descarga opcional; nunca se expone la ruta física.
        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION)) ?: 'pdf';
        $nombre = "solicitud-{$modelo->id}-{$campo}.{$extension}";
        // H-03: el visor no ofrece descarga; el parámetro «descargar» se ignora (siempre en línea, sin exponer la ruta física).
        $disposicion = 'inline';
        $tipo = match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => app(\App\Services\Anfeca\DocumentosPdm::class)->disco()->mimeType($ruta) ?: 'application/octet-stream',
        };

        return app(\App\Services\Anfeca\DocumentosPdm::class)->disco()->response($ruta, $nombre, [
            'Content-Type' => $tipo,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
        ], $disposicion);
    }

    public function confirmarRecepcion(
        Request $request,
        int $solicitud,
        RecepcionDocumental $recepcion
    ) {

        $this->solicitudAutorizada(
            $request,
            $solicitud,
            'consultarComoCoordinacion'
        );

        $recepcion->autorizar($request->user());

        $datos = $request->validate([
            'fotografias' => ['sometimes','boolean'],
            'pago_original' => ['sometimes','boolean'],
            'observacion' => [
                'nullable','string','max:220'
            ],
            'confirmacion' => ['required','accepted'],
        ], [
            'fotografias.boolean' =>
                'La selección de fotografías no es válida.',
            'pago_original.boolean' =>
                'La selección de comprobante no es válida.',
            'confirmacion.accepted' =>
                'Debe confirmar la recepción documental.',
        ]);

        $resultado = $recepcion->confirmar(
            $request->user(),
            $solicitud,
            $request->boolean('fotografias'),
            $request->boolean('pago_original'),
            $datos['observacion'] ?? ''
        );

        $mensaje = $resultado['habilitada_evaluacion']
            ? 'Recepción confirmada. El expediente está completo.'
            : 'Recepción parcial guardada. Aún faltan requisitos físicos.';

        // Interfaz Vue: respuesta JSON con el estado actualizado (la redirección con mensaje flash se conserva sin JS).
        if ($request->expectsJson()) {
            return response()->json([
                'mensaje' => $mensaje,
                'estado' => $resultado,
            ]);
        }

        return redirect()
            ->route('coordinacion.solicitudes.ver', $solicitud)
            ->withFragment('recepcion-fisica')
            ->with(
                'recepcion_correcta',
                $mensaje
            );
    }

}
