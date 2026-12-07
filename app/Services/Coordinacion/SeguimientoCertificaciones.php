<?php

namespace App\Services\Coordinacion;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SeguimientoCertificaciones
{
    private function consulta(): Builder
    {
        return DB::table('solicitud as s')
            ->leftJoin(
                'area_certificacion as a',
                's.soli_id_area_certificacion',
                '=',
                'a.area_id_area_certificacion'
            )
            ->select([
                's.soli_id_solicitud as id',
                's.soli_folio_solicitud as folio',
                's.soli_numero_certificado as antecedente',
                's.soli_fecha_registro_solicitud as fecha',
                'a.area_descripcion as area',
            ])
            ->selectRaw("
                CASE
                    WHEN NULLIF(
                        BTRIM(s.soli_numero_certificado),
                        ''
                    ) IS NULL
                    THEN 'inicial'
                    ELSE 'refrendo'
                END AS modalidad
            ")
            ->selectRaw("
                EXISTS (
                    SELECT 1
                    FROM estado_solicitud es
                    WHERE es.esso_id_solicitud =
                        s.soli_id_solicitud
                    AND es.esso_siglas = 'EN'
                ) AS enviada
            ")
            ->selectRaw("
                EXISTS (
                    SELECT 1
                    FROM estado_solicitud ec
                    WHERE ec.esso_id_solicitud =
                        s.soli_id_solicitud
                    AND ec.esso_siglas = 'CO'
                    AND ec.esso_id_c_estado_solicitud = 9
                ) AS completada
            ")
            ->selectRaw("
                EXISTS (
                    SELECT 1
                    FROM evaluacion e
                    WHERE e.eval_id_solicitud =
                        s.soli_id_solicitud
                ) AS evaluada
            ");
    }

    public function resumen(): array
    {
        $r = DB::query()
            ->fromSub($this->consulta(), 't')
            ->selectRaw("
                COUNT(*) AS total,
                COUNT(*) FILTER (
                    WHERE modalidad = 'inicial'
                ) AS iniciales,
                COUNT(*) FILTER (
                    WHERE modalidad = 'refrendo'
                ) AS refrendos,
                COUNT(*) FILTER (
                    WHERE modalidad = 'inicial'
                    AND enviada
                ) AS iniciales_enviadas,
                COUNT(*) FILTER (
                    WHERE modalidad = 'refrendo'
                    AND enviada
                ) AS refrendos_enviados,
                COUNT(*) FILTER (
                    WHERE NOT enviada
                ) AS borradores,
                COUNT(*) FILTER (
                    WHERE enviada
                    AND completada
                    AND NOT evaluada
                ) AS pendientes_evaluacion,
                COUNT(*) FILTER (
                    WHERE enviada
                    AND NOT completada
                    AND NOT evaluada
                ) AS pendientes_entrega_fisica
            ")
            ->first();

        $resumen = array_map(
            fn ($v) => (int) $v,
            (array) $r
        );

        $resumen['certificados_operativos'] =
            DB::table('certificado')->count();

        $resumen['refrendos_operativos'] =
            DB::table('refrendo_certificado')->count();

        return $resumen;
    }

    public function listado(?string $modalidad = null)
    {
        $q = DB::query()
            ->fromSub($this->consulta(), 't');

        if (in_array(
            $modalidad,
            ['inicial', 'refrendo'],
            true
        )) {
            $q->where('modalidad', $modalidad);
        }

        return $q->orderByDesc('id')
            ->paginate(25, ['*'], 'pagina_tramites')
            ->withQueryString();
    }
}
