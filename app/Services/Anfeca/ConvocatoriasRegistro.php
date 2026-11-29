<?php

namespace App\Services\Anfeca;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConvocatoriasRegistro
{
    private function consulta(): Builder
    {
        return DB::table('convocatoria as c')
            ->join('tipo_convocatoria as tc', 'tc.tico_id_tipo_convocatoria', '=', 'c.conv_id_tipo_convocatoria')
            ->where('tc.tico_estado', 'ACT')
            ->select('c.*', 'tc.tico_tipo_convocatoria')
            ->selectRaw(Catalogo::certificacionConvocatoriaSql().' as certificacion');
    }

    private function abiertas(): Builder
    {
        $hoy = now(Tramites::ZONA)->toDateString();

        return $this->consulta()->where('c.conv_fecha_inicio_registro', '<=', $hoy)
            ->where('c.conv_fecha_fin_registro', '>=', $hoy);
    }

    /** El esquema expresa la modalidad y el personal en las descripciones, salvo el mapa institucional 2027. */
    private function alcance(object $fila): ?array
    {
        if ((int) $fila->conv_anio === 2027 && $fila->certificacion === 'ANFECA') {
            $aprobado = match ((int) $fila->conv_id_convocatoria) {
                1 => [false, [1, 2]],
                2 => [true, [1, 2]],
                3 => [false, [3, 4]],
                default => null,
            };
            if ($aprobado !== null) {
                return $aprobado;
            }
        }
        $descripcion = Catalogo::clave($fila->conv_nombre.' '.$fila->tico_tipo_convocatoria);
        $inicial = (bool) preg_match('/\b(primera vez|nuevo ingreso|inicial)\b/', $descripcion);
        $refrendo = (bool) preg_match('/\brefrendo\b/', $descripcion);
        $personal = [];
        if (preg_match('/\b(ptc|tiempo completo)\b/', $descripcion)) {
            $personal[] = 1;
        }
        if (preg_match('/\b(pmt|medio tiempo)\b/', $descripcion)) {
            $personal[] = 2;
        }
        if (preg_match('/\b(paes|asignatura)\b/', $descripcion)) {
            array_push($personal, 3, 4);
        }

        return $inicial !== $refrendo && $personal !== [] ? [$refrendo, $personal] : null;
    }

    /** @return list<string> */
    public function certificaciones(): array
    {
        return $this->abiertas()->get()
            ->filter(fn ($fila) => isset(config('anfeca_8088.certificaciones')[$fila->certificacion]) && $this->alcance($fila))
            ->pluck('certificacion')->unique()->sort()->values()->all();
    }

    public function seleccionar(string $certificacion, int $personal, bool $refrendo, ?int $actual = null): int
    {
        $validas = $this->abiertas()->get()->filter(function ($fila) use ($certificacion, $personal, $refrendo) {
            $alcance = $this->alcance($fila);

            return $fila->certificacion === $certificacion && $alcance !== null
                && $alcance[0] === $refrendo && in_array($personal, $alcance[1], true);
        });
        if ($actual !== null && $validas->contains(fn ($fila) => (int) $fila->conv_id_convocatoria === $actual)) {
            return $actual;
        }
        if ($validas->count() !== 1) {
            throw ValidationException::withMessages([
                'certificacion' => $validas->isEmpty()
                    ? 'No hay una convocatoria con registro abierto para esta certificación, modalidad y tipo de personal.'
                    : 'Hay más de una convocatoria aplicable. Solicite a la institución que confirme cuál corresponde.',
            ]);
        }

        return (int) $validas->first()->conv_id_convocatoria;
    }
}
