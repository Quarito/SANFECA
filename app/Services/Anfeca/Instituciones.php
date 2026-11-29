<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Instituciones afiliadas sobre la estructura REAL de 8088 (INSTITUCION y SEDE), con los nombres de la pantalla:
 * numero_afiliacion = INST_NUMERO_AFILIACION, nombre = INST_NOMBRE, escuela_facultad = INST_FACULTAD,
 * zona_anfeca = INST_ZONA, coordinacion_regional = INST_COORD_REGIONAL_CERT_ACADEMICA (C-01),
 * campus = INST_CAMPUS, sede = INST_SEDE o, si está vacía, las descripciones de SEDE de la institución.
 * Consulta directa a PostgreSQL (sin JSON). Los atributos vacíos se devuelven como null para no mostrarlos.
 */
final class Instituciones
{
    public function consulta(): \Illuminate\Database\Query\Builder
    {
        return DB::table('institucion as i')->select([
            'i.inst_id_institucion as id', 'i.inst_numero_afiliacion as numero_afiliacion', 'i.inst_nombre as nombre',
            'i.inst_facultad as escuela_facultad', 'i.inst_zona as zona_anfeca',
            'i.inst_coord_regional_cert_academica as coordinacion_regional',
        ])->selectRaw("nullif(btrim(i.inst_campus), '') as campus")
            ->selectRaw("coalesce(nullif(btrim(i.inst_sede), ''), (select s.sede_descripcion from sede s where s.inst_id_institucion = i.inst_id_institucion order by s.sede_id_sede limit 1)) as sede");
    }

    /** Hasta dos resultados para distinguir una afiliación inexistente de una ambigua. */
    public function porAfiliacion(string $numero): Collection
    {
        return DB::table('institucion')->where('inst_numero_afiliacion', $numero)->limit(2)->pluck('inst_id_institucion');
    }

    public function detalleFormacion(?int $id): ?object
    {
        $institucion = $this->porId($id);
        if ($institucion === null) {
            return null;
        }

        if (blank(DB::table('institucion')->where('inst_id_institucion', $id)->value('inst_sede'))) {
            $institucion->sede = DB::table('sede')->where('inst_id_institucion', $id)
                ->orderBy('sede_id_sede')->pluck('sede_descripcion')
                ->map(fn ($sede) => trim((string) $sede))->filter(fn ($sede) => $sede !== '')->unique()->implode(' · ') ?: null;
        }

        foreach (['nombre', 'escuela_facultad', 'campus', 'sede'] as $campo) {
            $institucion->{$campo} = NombreParaMostrar::de($institucion->{$campo});
        }

        return $institucion;
    }

    public function lista(): Collection
    {
        return $this->consulta()->orderBy('i.inst_numero_afiliacion')->get();
    }

    public function porId(?int $id): ?object
    {
        return $id ? $this->consulta()->where('i.inst_id_institucion', $id)->first() : null;
    }
}
