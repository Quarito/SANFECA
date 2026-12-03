<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\Instituciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Consulta de una institución por su clave (número de afiliación) para el módulo de coordinación. Reutiliza el servicio
 * Instituciones y devuelve el MISMO contrato JSON que consume el componente InstitucionProcedencia del solicitante
 * (institución, escuela o facultad, campus, sede y zona ANFECA); no duplica catálogos ni consultas.
 */
class InstitucionAfiliacionController extends Controller
{
    public function __construct(private readonly Instituciones $instituciones)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $datos = $request->validate(['numero_afiliacion' => ['required', 'string', 'max:7']], [
            'numero_afiliacion.required' => 'Capture el número de afiliación.',
            'numero_afiliacion.max' => 'El número de afiliación debe tener como máximo 7 caracteres.',
        ]);

        $ids = $this->instituciones->porAfiliacion(trim($datos['numero_afiliacion']));
        if ($ids->count() !== 1) {
            return response()->json(['message' => $ids->isEmpty()
                ? 'No se encontró una institución con ese número de afiliación.'
                : 'El número de afiliación coincide con más de una institución.'], $ids->isEmpty() ? 404 : 409);
        }

        $institucion = $this->instituciones->detalleFormacion((int) $ids->first());
        abort_if($institucion === null, 404, 'No se encontró una institución con ese número de afiliación.');

        return response()->json($institucion)->header('Cache-Control', 'private, no-store');
    }
}
