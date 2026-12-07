<?php

namespace App\Http\Controllers;

use App\Services\Anfeca\PublicacionAcuse;
use App\Services\Anfeca\Tramites;
use Illuminate\Http\Request;

class AcuseRecepcionController extends Controller
{
    public function descargar(
        Request $request,
        int $solicitudId
    ) {

        $solicitud = app(Tramites::class)
            ->porId($solicitudId);

        abort_unless(
            $request->user()
            && $solicitud
            && (int) $solicitud->persona_id
                === (int) $request->user()->usua_id_persona
            && $solicitud->estado === 'enviado',
            404
        );

        try {

            // El solicitante recibe SIEMPRE su acuse original; el acuse actualizado y su historial son exclusivos del
            // superusuario. Solo si todavía no existe un original (primera emisión) se genera, y esa emisión pasa a ser
            // la original.
            $publicacion = app(PublicacionAcuse::class);
            $acuse = $publicacion->original($solicitudId)
                ?? $publicacion->vigente($solicitudId, null, 'Confirmacion inicial de envio');

        } catch (\Throwable $e) {

            report($e);

            abort(
                503,
                'El acuse no está disponible temporalmente. '
                .'Intente nuevamente.'
            );
        }

        return response(
            $acuse['contenido'],
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' =>
                    'attachment; filename="acuse_anfeca_'
                    .$solicitudId.'.pdf"',
                'Cache-Control' =>
                    'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
            ]
        );
    }
}
