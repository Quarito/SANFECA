<?php

namespace App\Services\Catalogos;

use Illuminate\Support\Facades\DB;

/**
 * FUENTE ÚNICA de programas académicos: public.estudio_profesional (ya cargada en 8088; no se importa ni se
 * modifica), con su nivel (nivel_profesional) y su área (area_certificacion por espr_id_area_certificacion, relación
 * física de la base real). Consulta directa a PostgreSQL: sin JSON ni catálogos externos.
 *
 * El área del programa es un criterio de BÚSQUEDA; el área de certificación de la SOLICITUD es la que rige la
 * elegibilidad. Programas sin área asignada se ofrecen en todas las áreas (no se les infiere una).
 */
final class ProgramasAnuiesPostgres
{
    public const ESTADO = 'ACT';
    public const PREFIJO_CLAVE = 'EP-';

    public static function estadoActivo(): string
    {
        return self::ESTADO;
    }

    /** Categoría de título de la pantalla para el área de certificación de un programa (null = sin área). */
    public static function categoria(?string $areaDescripcion): ?string
    {
        if ($areaDescripcion === null) {
            return null;
        }
        $interna = \App\Services\Anfeca\Catalogo::areaInterna($areaDescripcion);

        return config("anfeca_catalogos.categoria_por_area.{$interna}");
    }

    /**
     * Programas activos de los niveles indicados, con la forma que consumen las pantallas.
     * @return list<array{clave:string, id:int, titulo:string, nivel:string, area:?string, area_id:?int}>
     */
    public function titulos(array $niveles): array
    {
        return DB::table('estudio_profesional as e')
            ->join('nivel_profesional as n', 'n.nipr_id_nivel_profesional', '=', 'e.espr_id_nivel_profesional')
            ->leftJoin('area_certificacion as a', 'a.area_id_area_certificacion', '=', 'e.espr_id_area_certificacion')
            ->where('e.espr_estado', self::estadoActivo())->whereRaw("btrim(e.espr_nombre) <> ''")
            ->whereIn(DB::raw(self::normalizarSql('n.nipr_nivel_profesional')), array_map(self::normalizar(...), $niveles))
            ->orderBy('e.espr_nombre')->orderBy('e.espr_id_estudio_profesional')
            ->get(['e.espr_id_estudio_profesional as id', 'e.espr_nombre as titulo', 'n.nipr_nivel_profesional as nivel',
                'a.area_id_area_certificacion as area_id', 'a.area_descripcion as area_descripcion'])
            ->map(fn ($f) => ['clave' => self::PREFIJO_CLAVE.$f->id, 'id' => (int) $f->id, 'titulo' => \App\Services\Anfeca\NombreParaMostrar::de($f->titulo),
                'nivel' => self::nivelCanonico($f->nivel), 'area' => self::categoria($f->area_descripcion),
                'area_id' => $f->area_id !== null ? (int) $f->area_id : null])
            ->all();
    }

    /** Nombre del nivel como lo usan las reglas (Licenciatura, Especialidad, Maestría, Doctorado). */
    public static function nivelCanonico(string $nivel): string
    {
        foreach (['Licenciatura', 'Especialidad', 'Maestría', 'Doctorado'] as $canonico) {
            if (self::normalizar($canonico) === self::normalizar($nivel)) {
                return $canonico;
            }
        }

        return $nivel;
    }
    private const DE = 'ÁÀÄÂÉÈËÊÍÌÏÎÓÒÖÔÚÙÜÛÑáàäâéèëêíìïîóòöôúùüûñ';
    private const A = 'AAAAEEEEIIIIOOOOUUUUNaaaaeeeeiiiioooouuuun';

    public static function normalizarSql(string $expr): string
    {
        return "lower(translate({$expr}, '".self::DE."', '".self::A."'))";
    }

    public static function normalizar(string $texto): string
    {
        $mapa = array_combine(mb_str_split(self::DE), str_split(self::A));

        return trim(preg_replace('/\s+/u', ' ', mb_strtolower(strtr($texto, $mapa))));
    }

    /**
     * @param list<string> $niveles  descripciones de NIVEL_PROFESIONAL (p. ej. ['Licenciatura'] o ['Maestría'])
     * @return array{total:int, programas:list<array{id:int, nombre:string, nivel:string}>}
     */
    public function buscar(array $niveles, string $texto, int $limite = 60): array
    {
        $palabras = array_values(array_filter(explode(' ', self::normalizar($texto)), fn ($p) => mb_strlen($p) >= 2));
        $nivelesNorm = array_map(self::normalizar(...), $niveles);
        $q = DB::table('estudio_profesional as e')
            ->join('nivel_profesional as n', 'n.nipr_id_nivel_profesional', '=', 'e.espr_id_nivel_profesional')
            ->where('e.espr_estado', self::estadoActivo())->whereRaw("btrim(e.espr_nombre) <> ''")
            ->whereIn(DB::raw(self::normalizarSql('n.nipr_nivel_profesional')), $nivelesNorm);
        foreach ($palabras as $p) {
            $q->whereRaw(self::normalizarSql('e.espr_nombre')." like ?", ['%'.addcslashes($p, '%_\\').'%']);
        }
        $total = (clone $q)->count();
        $filas = $q->orderBy('e.espr_nombre')->orderBy('e.espr_id_estudio_profesional')->limit($limite)
            ->get(['e.espr_id_estudio_profesional as id', 'e.espr_nombre as nombre', 'n.nipr_nivel_profesional as nivel']);

        return ['total' => $total, 'programas' => $filas->map(fn ($f) => ['id' => (int) $f->id, 'nombre' => \App\Services\Anfeca\NombreParaMostrar::de($f->nombre), 'nivel' => $f->nivel])->all()];
    }

    /** Validación del servidor: el ID elegido existe, es ANUIES (ACT) y pertenece a uno de los niveles permitidos. */
    public function validar(int $id, array $niveles): ?array
    {
        if ($id < 1 || $id > 2147483647) {
            return null;
        }

        $f = DB::table('estudio_profesional as e')
            ->join('nivel_profesional as n', 'n.nipr_id_nivel_profesional', '=', 'e.espr_id_nivel_profesional')
            ->where('e.espr_id_estudio_profesional', $id)->where('e.espr_estado', self::estadoActivo())->whereRaw("btrim(e.espr_nombre) <> ''")
            ->first(['e.espr_id_estudio_profesional as id', 'e.espr_nombre as nombre', 'n.nipr_nivel_profesional as nivel']);
        if (!$f || !in_array(self::normalizar($f->nivel), array_map(self::normalizar(...), $niveles), true)) {
            return null;
        }

        return ['id' => (int) $f->id, 'nombre' => $f->nombre, 'nivel' => $f->nivel];
    }
}
