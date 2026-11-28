<?php

namespace App\Services\Catalogos;

use App\Exceptions\Catalogos\CatalogoNoDisponible;
use Illuminate\Support\Facades\Log;

/**
 * Licenciaturas para «Formación Académica de Origen»: consulta directa de public.estudio_profesional (activos de nivel
 * Licenciatura) con su área (espr_id_area_certificacion). Sin JSON ni catálogos externos ANUIES.
 * El navegador nunca recibe el catálogo completo: solo resultados de búsqueda acotados.
 */
class CatalogoLicenciaturas
{
    public const AREAS = CatalogoPosgrados::AREAS;
    public const PATRON_CLAVE = '/^EP-[1-9][0-9]{0,9}$/';   // EP-<espr_id_estudio_profesional>
    public const VERSION = 'estudio_profesional';
    public const COLUMNAS = ['titulo_origen_especifico', 'origen_titulo_origen', 'clave_licenciatura_catalogo', 'version_catalogo_licenciaturas'];

    private ?array $datos = null;
    private ?array $porClave = null;
    /** [[normalizado, clave, titulo], …] ordenado alfabéticamente. */
    private ?array $indice = null;
    private static ?bool $persistencia = null;

    /** Licenciaturas activas de ESTUDIO_PROFESIONAL (fuente única). @throws CatalogoNoDisponible */
    public function datos(): array
    {
        if ($this->datos !== null) {
            return $this->datos;
        }
        $titulos = app(ProgramasAnuiesPostgres::class)->titulos(['Licenciatura']);
        if ($titulos === []) {
            throw new CatalogoNoDisponible('ESTUDIO_PROFESIONAL no tiene licenciaturas activas.');
        }
        $claves = [];
        $indice = [];
        foreach ($titulos as $t) {
            $claves[$t['clave']] = $t;
            $indice[] = [CatalogoPosgrados::normalizar($t['titulo']), $t['clave'], $t['titulo']];
        }
        usort($indice, fn ($a, $b) => strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]));
        $this->porClave = $claves;
        $this->indice = $indice;

        return $this->datos = ['version' => self::VERSION, 'titulos' => $titulos];
    }

    public function version(): string
    {
        return (string) $this->datos()['version'];
    }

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

    /** 'desactivado' | 'activo' | 'error' (nunca una lista vacía silenciosa). */
    public function estado(): array
    {
        if (config('anfeca_catalogos.licenciaturas.activo') !== true) {
            return ['estado' => 'desactivado', 'motivo' => null];
        }
        if (!self::persistenciaDisponible()) {
            Log::warning('Catálogo de licenciaturas activado sin la migración aditiva aplicada; se usa el formulario anterior.');

            return ['estado' => 'error', 'motivo' => 'persistencia'];
        }
        try {
            $this->datos();
        } catch (CatalogoNoDisponible $e) {
            Log::error('Catálogo de licenciaturas no disponible: '.$e->getMessage());

            return ['estado' => 'error', 'motivo' => 'catalogo'];
        }

        return ['estado' => 'activo', 'motivo' => null, 'version' => $this->version()];
    }

    public function activo(): bool
    {
        return $this->estado()['estado'] === 'activo';
    }

    public function porClave(?string $clave): ?array
    {
        if (!is_string($clave) || !preg_match(self::PATRON_CLAVE, $clave)) {
            return null;
        }
        $this->datos();

        return $this->porClave[$clave] ?? null;
    }

    /**
     * Búsqueda en todas las áreas o en un área específica, parcial, por palabras, sin acentos ni mayúsculas, en
     * orden alfabético. Devuelve el total de coincidencias para que la interfaz pida afinar la búsqueda cuando se
     * supera el límite: ningún título queda inaccesible (basta escribir más palabras).
     */
    public function buscar(string $busqueda, ?int $limite = null, ?string $area = null): array
    {
        $this->datos();
        $palabras = array_values(array_filter(explode(' ', CatalogoPosgrados::normalizar($busqueda))));
        $limite ??= (int) config('anfeca_catalogos.licenciaturas.maximo_resultados', 60);
        $total = 0;
        $titulos = [];
        foreach ($this->indice as [$n, $clave, $titulo]) {
            $areaTitulo = $this->porClave[$clave]['area'] ?? null;
            if ($area !== null && $areaTitulo !== null && $areaTitulo !== $area) {   // sin área: se ofrece en todas
                continue;
            }
            foreach ($palabras as $p) {
                if (!str_contains($n, $p)) {
                    continue 2;
                }
            }
            $total++;
            if (count($titulos) < $limite) {
                $titulos[] = ['clave' => $clave, 'titulo' => $titulo];
            }
        }

        return ['total' => $total, 'titulos' => $titulos];
    }
}
