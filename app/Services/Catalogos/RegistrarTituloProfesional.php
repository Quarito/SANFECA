<?php

namespace App\Services\Catalogos;

use App\Services\Anfeca\Catalogo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegistrarTituloProfesional
{
    /** Debe llamarse en la misma transacción que guarda la formación. */
    public function resolver(string $titulo, string $nivel, string $categoria, string $campo): string
    {
        $titulo = \App\Services\Anfeca\NombrePropio::normalizarCaptura($titulo);
        $nivelId = Catalogo::nivel($nivel);
        $areaInterna = array_search($categoria, config('anfeca_catalogos.categoria_por_area'), true);
        $area = $areaInterna === false ? null : Catalogo::area($areaInterna);
        if (!$area) {
            throw ValidationException::withMessages([$campo => 'Seleccione un área válida para el estudio.']);
        }

        $normalizado = mb_strtolower($titulo);
        DB::selectOne('select pg_advisory_xact_lock(?, hashtext(?))', [$nivelId, $normalizado]);
        $coincidencias = DB::table('estudio_profesional')->where('espr_id_nivel_profesional', $nivelId)
            ->whereRaw("lower(regexp_replace(btrim(espr_nombre), '[[:space:]]+', ' ', 'g')) = ?", [$normalizado])
            ->limit(2)->get();
        $programa = $coincidencias->first();
        if ($programa !== null) {
            if ($coincidencias->count() === 1 && $programa->espr_estado === ProgramasAnuiesPostgres::ESTADO
                && (int) $programa->espr_id_area_certificacion === $area) {
                return ProgramasAnuiesPostgres::PREFIJO_CLAVE.$programa->espr_id_estudio_profesional;
            }

            throw ValidationException::withMessages([$campo => 'El nombre ya existe con otra clasificación o estado. Consulte a la institución.']);
        }

        try {
            $id = DB::table('estudio_profesional')->insertGetId([
                'espr_id_nivel_profesional' => $nivelId,
                'espr_nombre' => $titulo,
                'espr_estado' => ProgramasAnuiesPostgres::ESTADO,
                'espr_id_area_certificacion' => $area,
            ], 'espr_id_estudio_profesional');
        } catch (QueryException $e) {
            if ($e->getCode() !== '42501') {
                throw $e;
            }
            throw ValidationException::withMessages([$campo => 'El ambiente aún no tiene habilitado el alta de títulos. Consulte a la institución.']);
        }

        return ProgramasAnuiesPostgres::PREFIJO_CLAVE.$id;
    }
}
