<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\RecepcionDocumental;
use App\Services\Coordinacion\ConsultaSolicitudes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class EvaluacionesController extends Controller
{
    public function index(
        Request $request,
        RecepcionDocumental $recepcion,
        ConsultaSolicitudes $consulta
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

        return response()->view(
            'coordinacion.evaluaciones',
            compact('solicitudes', 'resumen', 'datos')
        )->header(
            'Cache-Control',
            'private, no-store, max-age=0'
        );
    }
}
