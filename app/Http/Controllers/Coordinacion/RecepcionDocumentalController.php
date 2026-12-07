<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\RecepcionDocumental;
use Illuminate\Http\Request;

/**
 * Recepción documental física (documentos 6 «Fotografías físicas» y 7 «Comprobante de pago original») integrada en el
 * expediente. Registra la entrega y el estado «Completado»; no evalúa ni crea evaluaciones.
 */
final class RecepcionDocumentalController extends Controller
{
    public function confirmar(Request $request, RecepcionDocumental $recepcion, int $solicitud)
    {
        $datos = $request->validate([
            'fotografias' => ['accepted'],
            'pago' => ['accepted'],
            'observacion' => ['nullable', 'string', 'max:200'],
        ], [
            'fotografias.accepted' => 'Confirme la recepción de las fotografías físicas.',
            'pago.accepted' => 'Confirme la recepción del comprobante de pago original.',
            'observacion.max' => 'La observación no puede exceder 200 caracteres.',
        ]);

        $recepcion->confirmar($request->user(), $solicitud, true, true, (string) ($datos['observacion'] ?? ''));

        return redirect()->route('coordinacion.solicitudes.ver', $solicitud)
            ->with('recepcion_fisica', 'Recepción documental física registrada.');
    }
}
