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
    /** Columnas aditivas (migración propuesta 2026_11_27_000000). */
    public const COLUMNAS = ['titulo_ultimo_grado_especifico', 'origen_titulo_ultimo_grado', 'clave_posgrado_catalogo', 'version_catalogo_posgrados'];

    private ?array $datos = null;
    private ?array $porClave = null;
    private static ?bool $persistencia = null;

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

        return $this->datos = ['version' => CatalogoLicenciaturas::VERSION, 'titulos' => $titulos];
    }

    public function version(): string
    {
        return (string) $this->datos()['version'];
    }

    public function disponible(): bool
    {
        try {
            $this->datos();

            return true;
        } catch (CatalogoNoDisponible $e) {
            return false;
        }
    }

    /** ¿Existen las columnas aditivas? (la aplicación funciona sin ellas con la bandera desactivada). */
    public static function persistenciaDisponible(): bool
    {
        // La formación se persiste en ESTUDIO_PROFESIONAL/PERSONA_ESTUDIO_PROFESIONAL (App\Services\Anfeca\FormacionPdm),
        // que conserva título específico, origen y declaración de posgrado sin columnas adicionales.
        return self::$persistencia ??= true;
    }

    public static function olvidarPersistencia(): void
    {
        self::$persistencia = null;
    }

    /**
     * Estado efectivo: 'desactivado' | 'activo' | 'error'. Con la bandera activa y algún requisito ausente
     * se registra el motivo y se usa el formulario anterior con aviso (nunca un catálogo vacío silencioso).
     */
    public function estado(): array
    {
        if (config('anfeca_catalogos.posgrados.activo') !== true) {
            return ['estado' => 'desactivado', 'motivo' => null];
        }
        if (!self::persistenciaDisponible()) {
            Log::warning('Catálogo de posgrados activado sin la migración aditiva aplicada; se usa el formulario anterior.');

            return ['estado' => 'error', 'motivo' => 'persistencia'];
        }
        try {
            $this->datos();
        } catch (CatalogoNoDisponible $e) {
            Log::error('Catálogo de posgrados no disponible: '.$e->getMessage());

            return ['estado' => 'error', 'motivo' => 'catalogo'];
        }

        return ['estado' => 'activo', 'motivo' => null, 'version' => $this->version()];
    }

    public function activo(): bool
    {
        return $this->estado()['estado'] === 'activo';
    }

    /** Título por clave, o null. */
    public function porClave(string $clave): ?array
    {
        $this->datos();

        return $this->porClave[$clave] ?? null;
    }

    /** Valida que la clave exista y corresponda al nivel y al área. Devuelve el registro o null. */
    public function validar(?string $clave, ?string $nivel, ?string $area): ?array
    {
        $t = is_string($clave) ? $this->porClave($clave) : null;

        return $t !== null && $t['nivel'] === $nivel && ($t['area'] === $area || $t['area'] === null) ? $t : null;
    }

    /** Títulos por nivel y área, en orden alfabético; búsqueda opcional sin acentos ni mayúsculas, por palabras. */
    public function titulos(string $nivel, string $area, ?string $busqueda = null, ?int $limite = null): array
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

        return $resultado->take($limite ?? (int) config('anfeca_catalogos.posgrados.maximo_resultados', 400))->all();
    }

    public static function normalizar(string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($texto)))));
    }
}
