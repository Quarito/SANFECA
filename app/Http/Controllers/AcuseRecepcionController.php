<?php

namespace App\Http\Controllers;

use App\Services\Anfeca\DocumentosPdm;
use App\Services\Anfeca\ExpedienteSolicitante;
use App\Services\Anfeca\Instituciones;
use App\Services\Anfeca\Tramites;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class AcuseRecepcionController extends Controller
{
    public function descargar(Request $request, int $solicitudId)
    {
        // Solo la solicitud ENVIADA propia (misma persona) genera acuse.
        $solicitud = app(Tramites::class)->porId($solicitudId);
        abort_unless($solicitud && $solicitud->persona_id === (int) $request->user()->usua_id_persona
            && $solicitud->estado === 'enviado', 404);

        $datos = app(ExpedienteSolicitante::class)->datos($request->user());

        $formacion = $solicitud->formacionAcademica;
        $institucion = app(Instituciones::class)->detalleFormacion($formacion?->institucion_afiliada_id);
        $documentos = $solicitud->documentosProbatorios;

        $archivos = [
            'Título de origen' => $formacion?->titulo_origen_archivo,
            'Cédula de origen' => $formacion?->cedula_origen_archivo,
            'Título del último grado' => $formacion?->titulo_ultimo_grado_archivo,
            'Cédula del último grado' => $formacion?->cedula_ultimo_grado_archivo,
            'Constancia de antigüedad' => $documentos?->constancia_antiguedad_archivo,
            'Comprobante de pago' => $documentos?->comprobante_pago_archivo,
        ];

        // Solo licenciatura: el último grado es la licenciatura; no se listan documentos de posgrado.
        if (\App\Services\Formacion\RequisitosFormacion::soloLicenciatura($formacion)) {
            unset($archivos['Título del último grado'], $archivos['Cédula del último grado']);
        }

        // OBS-023: documentos del inciso con el nombre del catálogo DOCUMENTO; solo se listan los comprobados.
        $documentosArticulo = [];
        foreach (\App\Services\Anfeca\RequisitosArticulo::documentos($solicitud) as $campo => $nombre) {
            $archivos[$nombre] = $documentos?->{$campo};
            $documentosArticulo[] = $nombre;
        }

        $documentosRecibidos = [];

        foreach ($archivos as $nombre => $ruta) {
            if ($ruta && app(DocumentosPdm::class)->disco()->exists($ruta)) {
                $documentosRecibidos[] = $nombre;
            }
        }

        $fechaRecepcion = $solicitud->fecha_envio
            ? $solicitud->fecha_envio
                ->copy()
                ->timezone('America/Mexico_City')
                ->format('d/m/Y H:i:s')
            : 'No registrada';

        try {
            $temporal = storage_path('framework/cache/dompdf');

            if (!is_dir($temporal)
                && !mkdir($temporal, 0770, true)
                && !is_dir($temporal)) {
                throw new \RuntimeException(
                    'Directorio PDF no disponible.'
                );
            }

            config([
                'dompdf.options.temp_dir' => $temporal,
                'dompdf.options.font_dir' => $temporal,
                'dompdf.options.font_cache' => $temporal,
            ]);

            $pdf = Pdf::loadView('registro.acuse-recepcion', [
                'solicitud' => $solicitud,
                'datos' => $datos,
                'formacion' => $formacion,
                'institucion' => $institucion,
                'documentosRecibidos' => $documentosRecibidos,
                'documentosArticulo' => $documentosArticulo,
                'fechaRecepcion' => $fechaRecepcion,
            ])->setPaper('letter', 'portrait')
              ->setOption('tempDir', $temporal)
              ->setOption('fontDir', $temporal)
              ->setOption('fontCache', $temporal)
              ->setOption('isRemoteEnabled', false);

            $contenido = $pdf->output();

            if (!str_starts_with($contenido, '%PDF-')) {
                throw new \RuntimeException('PDF invalido.');
            }

            return response($contenido, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' =>
                    'attachment; filename="acuse_anfeca_'
                    .$solicitud->id.'.pdf"',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);

        } catch (\Throwable $e) {
            report($e);

            return response(
                'Su solicitud fue enviada. No fue posible generar el acuse.',
                503
            );
        }
    }
}
