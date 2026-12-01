<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\SolicitudVista as SolicitudCertificacion;
use App\Services\Coordinacion\ConsultaSolicitudes;
use App\Services\Coordinacion\DocumentosAplicables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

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

        // Revisión documental desactivada (DEF-02): ver RevisionDocumentalController.
        $revision = null;
        $aplicaArticulo = $this->documentos->aplicaArticulo13o14($modelo);

        // EXP-13/14: un solo estado documental por documento (DocumentosAplicables::estadoDocumental) con las mismas reglas
        // de obligatoriedad del módulo de solicitantes. Los que no aplican se informan aparte, con el motivo.
        $documentos = [];
        $noAplican = [];
        foreach (self::DOCUMENTOS as $campo => [, $etiqueta]) {
            $estado = $this->documentos->estadoDocumental($modelo, $campo);

            if ($estado === DocumentosAplicables::NO_APLICA) {
                $noAplican[] = $etiqueta.(DocumentosAplicables::esArticulo($campo)
                    ? ($aplicaArticulo ? ' (no se requiere en el inciso '.$modelo->datosRefrendo->inciso_articulo_14.')' : ' (solo refrendos por artículo 13/14)')
                    : ' (solo licenciatura)');
                continue;
            }

            $documentos[] = [
                'campo' => $campo,
                // EXP-05: el comprobante cargado por el solicitante es el DIGITAL (el original físico es otro documento del catálogo).
                'etiqueta' => $campo === 'comprobante_pago_archivo' ? 'Comprobante de pago (digital)' : $etiqueta,
                'estado' => self::ETIQUETA_CARGA[$estado],
            ];
        }

        // Resumen de la carga documental (independiente del envío, del acuse y de la revisión administrativa).
        $conteo = collect($documentos)->countBy('estado');
        $cargaDocumental = [
            'completa' => ($conteo['no-cargado'] ?? 0) === 0 && ($conteo['no-localizado'] ?? 0) === 0,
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

        return view('coordinacion.expediente', [
            'detalle' => $detalle,
            'contacto' => $contacto,
            'zona' => $zona,
            // Zona HISTÓRICA del certificado (refrendo): dato del certificado previo, distinto de la
            // zona de la institución del trámite actual.
            'zonaHistorica' => $modelo->tipo_tramite === 'refrendo' ? ($modelo->certificadoHistorico?->zona ?: null) : null,
            'refrendo' => $modelo->datosRefrendo,
            'aplicaArticulo' => $aplicaArticulo,
            'principales' => $principales,
            'adicionales' => $adicionales,
            'noAplican' => $noAplican,
            'revision' => $revision,
            'cargaDocumental' => $cargaDocumental,
            'solicitudEnviada' => $modelo->estado === 'enviado',
        ]);
    }

    /**
     * Acuse de recepción (EXP-02). Autoriza con el mismo Policy que la descarga de documentos y delega la generación
     * en AcuseRecepcionController (sin duplicar su lógica ni modificarla): la solicitud debe estar ENVIADA y el PDF se
     * genera sobre la cuenta del solicitante dueño de la solicitud.
     */
    public function acuse(Request $request, int $solicitud)
    {
        $modelo = $this->solicitudAutorizada($request, $solicitud, 'descargarDocumentoComoCoordinacion');
        abort_unless($modelo->estado === 'enviado', 403, 'Solo las solicitudes enviadas tienen acuse.');

        $detalle = $this->consulta->detalle($request->user(), $modelo->id);
        abort_if($detalle === null, 404);
        $cuenta = \App\Models\Cuenta::find((int) $detalle->user_id);
        abort_if($cuenta === null, 404);

        $delegada = Request::create($request->getRequestUri(), 'GET');
        $delegada->setUserResolver(fn () => $cuenta);

        return app(\App\Http\Controllers\AcuseRecepcionController::class)->descargar($delegada, $modelo->id);
    }

    public function documento(Request $request, int $solicitud, string $campo)
    {
        abort_unless(DocumentosAplicables::existe($campo), 404);
        $modelo = $this->solicitudAutorizada($request, $solicitud, 'descargarDocumentoComoCoordinacion');

        // Seguimiento previo al envío: la coordinación NO consulta ni descarga documentos de borradores.
        abort_unless($modelo->estado === 'enviado', 403, 'Los documentos de solicitudes no enviadas no pueden consultarse.');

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
        $disposicion = $request->boolean('descargar') ? 'attachment' : 'inline';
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
}
