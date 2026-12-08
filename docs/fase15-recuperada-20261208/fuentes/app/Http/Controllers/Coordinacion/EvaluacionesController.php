<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\RecepcionDocumental;
use App\Services\Coordinacion\EvaluacionNumerica;
use App\Services\Coordinacion\ConsultaSolicitudes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class EvaluacionesController extends Controller
{
    public function index(
        Request $request,
        RecepcionDocumental $recepcion,
        ConsultaSolicitudes $consulta,
        EvaluacionNumerica $evaluacion
    ) {

        $usuario = $request->user();

        $recepcion->autorizar($usuario);
        $recepcion->comprobarCatalogos();

        $datos = $request->validate([
            'folio' => ['nullable', 'integer', 'min:1'],
            'estado' => [
                'nullable',
                'in:completadas,evaluadas'
            ],
        ]);

        $base = $consulta->base($usuario)
            ->where('s.estado', 'enviado')
            ->select([
                's.id',
                's.tipo_tramite',
                's.area_certificacion',
                's.fecha_envio',
                'd.nombres',
                'd.apellido_paterno',
                'd.apellido_materno',
                'i.nombre as institucion',
            ])
            ->distinct();

        $recepcion->filtrarCompletas($base);

        $base->selectRaw("
            EXISTS (
                SELECT 1
                FROM evaluacion ev
                WHERE ev.eval_id_solicitud = s.id
            ) AS evaluada
        ");

        $base->selectRaw("
            (
                SELECT ev.eval_puntuacion
                FROM evaluacion ev
                WHERE ev.eval_id_solicitud = s.id
                ORDER BY ev.eval_id_evaluacion
                LIMIT 1
            ) AS puntuacion
        ");

        $q = DB::query()->fromSub($base, 't');

        $resumen = (clone $q)
            ->selectRaw("
                COUNT(*) AS total,
                COUNT(*) FILTER (
                    WHERE NOT evaluada
                ) AS completadas,
                COUNT(*) FILTER (
                    WHERE evaluada
                ) AS evaluadas
            ")
            ->first();

        if (!empty($datos['folio'])) {
            $q->where('id', $datos['folio']);
        }

        switch ($datos['estado'] ?? '') {

            case 'completadas':
                $q->where('evaluada', false);
                break;

            case 'evaluadas':
                $q->where('evaluada', true);
                break;
        }

        $solicitudes = $q
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $primero = (int) ($solicitudes->firstItem() ?? 1);

        $filas = $solicitudes->getCollection()
            ->values()
            ->map(function ($s, $i) use (
                $primero, $evaluacion
            ) {
                $modelo = app(
                    \App\Services\Anfeca\Tramites::class
                )->porId((int) $s->id);

                $inciso = \App\Services\Anfeca\RequisitosArticulo::inciso(
                    $modelo
                );

                $articuloPendiente =
                    \App\Services\Anfeca\RequisitosArticulo::incisoPendiente(
                        $modelo
                    );

                $tramiteTexto = match (true) {
                    $s->tipo_tramite === 'inicial' => 'Primera vez',
                    $articuloPendiente => 'Refrendo por artículo',
                    $inciso !== null => 'Refrendo por artículo '.$inciso,
                    default => 'Refrendo',
                };

                return [
                    'num' => $primero + $i,
                    'folio' => (int) $s->id,
                    'solicitante' => trim(implode(' ', array_filter([
                        $s->nombres,
                        $s->apellido_paterno,
                        $s->apellido_materno,
                    ]))),
                    'institucion' => $s->institucion,
                    'tipo_tramite' => $s->tipo_tramite,
                    'tramite_texto' => $tramiteTexto,
                    'articulo_pendiente' => $articuloPendiente,
                    'requiere_puntuacion' => $modelo !== null
                        && EvaluacionNumerica::requierePuntuacion($modelo),
                    'area' => $s->area_certificacion,
                    'evaluada' => (bool) $s->evaluada,
                    'puntuacion' => $s->puntuacion === null
                        ? null : (int) $s->puntuacion,
                    'inconsistente' => !$s->evaluada
                        && !$evaluacion->documentacionElectronicaCompleta(
                            (int) $s->id
                        ),
                    'urlExpediente' => route(
                        'coordinacion.solicitudes.ver',
                        $s->id
                    ),
                    'urlGuardar' => route(
                        'coordinacion.evaluaciones.registrar',
                        $s->id
                    ),
                ];
            })->all();

        return response()->view(
            'coordinacion.evaluaciones',
            compact('solicitudes', 'resumen', 'datos', 'filas')
        )->header(
            'Cache-Control',
            'private, no-store, max-age=0'
        );
    }

    public function registrar(
        Request $request,
        int $solicitud,
        EvaluacionNumerica $evaluacion
    ) {
        $request->validate([
            'confirmacion' => ['required', 'accepted'],
        ]);

        $resultado = $evaluacion->registrar(
            $request->user(),
            $solicitud,
            $request->input('puntuacion')
        );

        return response()->json([
            'mensaje' => 'Evaluacion registrada correctamente.',
            'evaluacion' => $resultado,
        ]);
    }
}
