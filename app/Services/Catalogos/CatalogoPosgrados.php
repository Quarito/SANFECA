<?php

namespace App\Services\Catalogos;

use App\Exceptions\Catalogos\CatalogoNoDisponible;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Posgrados (Especialidad, Maestría, Doctorado) para «Último grado»: consulta directa de public.estudio_profesional
 * con su área (espr_id_area_certificacion). Sin JSON ni catálogos externos ANUIES. La clasificación por área facilita
 * la captura; no es equivalencia académica ni elegibilidad (esa la rige el área de la solicitud).
 */
class CatalogoPosgrados
{
    public const NIVELES = ['Especialidad', 'Maestría', 'Doctorado'];
    public const AREAS = ['Administración', 'Contaduría', 'Informática', 'Negocios Internacionales', 'Otro'];

    private ?array $datos = null;
    private ?array $porClave = null;

    /** Especialidades, maestrías y doctorados activos de ESTUDIO_PROFESIONAL (fuente única). @throws CatalogoNoDisponible */
    public function datos(): array
    {
        if ($this->datos !== null) {
            return $this->datos;
        }
        $titulos = app(ProgramasAnuiesPostgres::class)->titulos(self::NIVELES);
        if ($titulos === []) {
            throw new CatalogoNoDisponible('ESTUDIO_PROFESIONAL no tiene posgrados activos.');
        }
        $this->porClave = array_column($titulos, null, 'clave');

        return $this->datos = ['titulos' => $titulos];
    }

    public function estado(): array
    {
        try {
            $this->datos();
        } catch (CatalogoNoDisponible $e) {
            Log::error('Catálogo de posgrados no disponible: '.$e->getMessage());

            return ['estado' => 'error', 'motivo' => 'catalogo'];
        }

        return ['estado' => 'activo', 'motivo' => null];
    }

    public function activo(): bool
    {
        return $this->estado()['estado'] === 'activo';
    }

    /** Título por clave, o null. */
    public function porClave(string $clave): ?array
    {
        try {
            $this->datos();
        } catch (CatalogoNoDisponible) {
            return null;
        }

        return $this->porClave[$clave] ?? null;
    }

    /** Valida que la clave exista y corresponda al nivel y al área. Devuelve el registro o null. */
    public function validar(?string $clave, ?string $nivel, ?string $area): ?array
    {
        $t = is_string($clave) ? $this->porClave($clave) : null;

        return $t !== null && $t['nivel'] === $nivel && ($t['area'] === $area || $t['area'] === null) ? $t : null;
    }

    /** Títulos por nivel y área, en orden alfabético; búsqueda opcional sin acentos ni mayúsculas, por palabras. */
    public function buscar(string $nivel, string $area, ?string $busqueda = null, ?int $limite = null): array
    {
        $palabras = array_filter(explode(' ', self::normalizar((string) $busqueda)));
        $resultado = collect($this->datos()['titulos'])
            ->filter(fn ($t) => $t['nivel'] === $nivel && ($t['area'] === $area || $t['area'] === null))   // sin área: en todas
            ->filter(function ($t) use ($palabras) {
                $n = self::normalizar($t['titulo']);

                return collect($palabras)->every(fn ($p) => str_contains($n, $p));
            })
            ->sortBy(fn ($t) => self::normalizar($t['titulo']))
            ->values()
            ->map(fn ($t) => ['clave' => $t['clave'], 'titulo' => $t['titulo']]);

        return [
            'total' => $resultado->count(),
            'titulos' => $resultado->take($limite ?? (int) config('anfeca_catalogos.posgrados.maximo_resultados', 400))->all(),
        ];
    }

    public static function normalizar(string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($texto)))));
    }
}
