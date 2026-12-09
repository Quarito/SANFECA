<?php

namespace App\Services\Anfeca;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Catálogos del modelo oficial (36 tablas). Resuelve identificadores por descripción y conserva en
 * memoria lo ya consultado durante la petición. El personal académico se consulta directamente en PostgreSQL.
 *
 * Los catálogos son INSTITUCIONALES: la aplicación los consulta y no los completa. «php artisan anfeca:catalogos» solo VERIFICA (solo lectura).
 */
final class Catalogo
{
    /** @var array<string, mixed> */
    private static array $cache = [];

    public static function olvidar(): void
    {
        self::$cache = [];
    }

    private static function recordar(string $clave, callable $consulta): mixed
    {
        if (!array_key_exists($clave, self::$cache)) {
            self::$cache[$clave] = $consulta();
        }

        return self::$cache[$clave];
    }

    private static function obligatorio(?int $id, string $catalogo, string $valor): int
    {
        if ($id === null) {
            throw new RuntimeException("Catálogo {$catalogo} sin el valor «{$valor}». El catálogo es institucional y la aplicación no lo completa: verifique con php artisan anfeca:catalogos (solo lectura) y solicite su registro a la institución.");
        }

        return $id;
    }

    // ---------------------------------------------------------------- comunicaciones y domicilio

    /** @return list<string> descripción vigente seguida de sus equivalentes aceptados */
    public static function descripcionesComunicacion(string $clave): array
    {
        $vigente = config("anfeca_8088.tipos_comunicacion.{$clave}");
        if ($vigente === null) {
            throw new RuntimeException("Medio de contacto desconocido: {$clave}.");
        }

        return array_values(array_unique(array_merge([(string) $vigente], (array) config("anfeca_8088.tipos_comunicacion_equivalentes.{$clave}", []))));
    }

    /** @return list<int> TICO_ID existentes para la clave, el de la descripción vigente primero */
    public static function tiposComunicacion(string $clave): array
    {
        return self::recordar("tico*:{$clave}", function () use ($clave) {
            $ids = [];
            foreach (self::descripcionesComunicacion($clave) as $descripcion) {
                foreach (DB::table('tipo_comunicacion')->where('tico_tipo_comunicacion', $descripcion)->orderBy('tico_id_tipo_comunicacion')
                    ->pluck('tico_id_tipo_comunicacion') as $id) {
                    $ids[] = (int) $id;
                }
            }

            return array_values(array_unique($ids));
        });
    }

    /** Clave interna de medio de contacto (CORREO, TEL_PARTICULAR, TEL_CELULAR) → TICO_ID existente (vigente o equivalente). */
    public static function tipoComunicacion(string $clave): int
    {
        return self::obligatorio(self::tiposComunicacion($clave)[0] ?? null, 'TIPO_COMUNICACION', implode(' / ', self::descripcionesComunicacion($clave)));
    }

    /** @return array<int, string> TICO_ID → clave interna (incluye las descripciones equivalentes) */
    public static function tiposComunicacionPorId(): array
    {
        return self::recordar('tico:todos', function () {
            $mapa = [];
            foreach (array_keys((array) config('anfeca_8088.tipos_comunicacion')) as $clave) {
                foreach (self::tiposComunicacion($clave) as $id) {
                    $mapa[$id] = $clave;
                }
            }

            return $mapa;
        });
    }

    /** Normaliza para comparar: minúsculas, sin acentos ni signos, un espacio. */
    public static function clave(?string $texto): string
    {
        return \Illuminate\Support\Str::of((string) $texto)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->value();
    }

    // ---------------------------------------------------------------- solicitud

    /** Nombre interno → AREA_ID existente (descripción exacta o equivalente). Acepta también la descripción de la base. */
    public static function area(string $descripcion): ?int
    {
        return self::recordar("area:{$descripcion}", function () use ($descripcion) {
            $interna = self::areaInterna($descripcion);
            $claves = array_map(self::clave(...), array_merge([$interna], (array) config("anfeca_8088.areas_certificacion_equivalentes.{$interna}", [])));
            $ids = DB::table('area_certificacion')->orderBy('area_id_area_certificacion')->get()
                ->filter(fn ($a) => in_array(self::clave($a->area_descripcion), $claves, true))->pluck('area_id_area_certificacion');

            return $ids->isEmpty() ? null : (int) $ids->first();
        });
    }

    /** Descripción de la base (o texto histórico) → nombre interno de config/anfeca_8088.php; si no hay equivalencia, el mismo texto. */
    public static function areaInterna(?string $descripcion): string
    {
        $clave = self::clave($descripcion);
        foreach ((array) config('anfeca_8088.areas_certificacion') as $interna) {
            $equivalentes = array_merge([$interna], (array) config("anfeca_8088.areas_certificacion_equivalentes.{$interna}", []));
            if (in_array($clave, array_map(self::clave(...), $equivalentes), true)) {
                return $interna;
            }
        }

        return trim((string) $descripcion);
    }

    /**
     * OBS-018. Área del histórico (HICE_AREA_CERTIFICACION, texto libre) → fila de AREA_CERTIFICACION:
     *   1) descripción exacta o equivalente configurada (sin distinguir acentos, mayúsculas ni signos);
     *   2) si no, la única área cuya descripción comienza con las mismas palabras («Contaduría» → «Contaduría Pública»).
     * Sin equivalencia, o con más de una posible, devuelve null: la pantalla lo informa y no se elige un área.
     *
     * @return object{id:int, descripcion:string}|null
     */
    public static function areaHistorica(?string $texto): ?object
    {
        $clave = self::clave($texto);
        if ($clave === '') {
            return null;
        }

        return self::recordar("area-historica:{$clave}", function () use ($texto, $clave) {
            $areas = DB::table('area_certificacion')->orderBy('area_id_area_certificacion')->get();
            $id = self::area((string) $texto);
            if ($id === null) {
                $posibles = $areas->filter(fn ($a) => str_starts_with(self::clave($a->area_descripcion).' ', $clave.' '));
                $id = $posibles->count() === 1 ? (int) $posibles->first()->area_id_area_certificacion : null;
            }
            $fila = $id === null ? null : $areas->firstWhere('area_id_area_certificacion', $id);

            return $fila ? (object) ['id' => (int) $fila->area_id_area_certificacion, 'descripcion' => (string) $fila->area_descripcion] : null;
        });
    }

    /** Nombre interno o descripción → descripción exacta de AREA_CERTIFICACION (la que muestra el formulario). */
    public static function descripcionArea(?string $area): ?string
    {
        $id = $area === null || $area === '' ? null : self::area($area);

        return $id === null ? null : DB::table('area_certificacion')->where('area_id_area_certificacion', $id)->value('area_descripcion');
    }

    public static function mismaArea(?string $a, ?string $b): bool
    {
        return self::clave(self::areaInterna($a)) === self::clave(self::areaInterna($b));
    }

    /**
     * H-023. Organismo al que pertenece la persona: public.organismo_accede_certificacion (siglas y estado desde
     * PostgreSQL). Independiente de convocatorias, tipo de personal y área. La habilitación depende solo de
     * orac_estado (BOOLEAN en el modelo institucional de 38 tablas; NULL se trata como inactivo).
     *
     * @return list<object{id:int, siglas:string, organismo:string, activo:bool}>
     */
    public static function organismos(): array
    {
        return self::recordar('orac:todos', fn () => DB::table('organismo_accede_certificacion')
            ->orderBy('orac_id_organismo_accede_certificacion')
            ->get(['orac_id_organismo_accede_certificacion as id', 'orac_siglas as siglas', 'orac_organismo as organismo',
                DB::raw('coalesce(orac_estado, false) as activo')])
            ->map(fn ($o) => (object) ['id' => (int) $o->id, 'siglas' => trim((string) $o->siglas),
                'organismo' => trim((string) $o->organismo), 'activo' => (bool) $o->activo])->all());
    }

    public static function organismosParaSeleccion(?int $seleccionado = null): array
    {
        $unicos = [];

        foreach (self::organismos() as $o) {
            $clave = mb_strtoupper(trim($o->siglas), 'UTF-8');

            if ($clave === '') {
                $clave = 'ID:'.$o->id;
            }

            $actual = $unicos[$clave] ?? null;

            if ($actual === null
                || ($o->activo && !$actual->activo)
                || ($o->activo === $actual->activo
                    && $o->id === $seleccionado)) {
                $unicos[$clave] = $o;
            }
        }

        return array_values($unicos);
    }

    public static function organismoActivo(int $id): bool
    {
        foreach (self::organismos() as $o) {
            if ($o->id === $id) {
                return $o->activo;
            }
        }

        return false;
    }

    public static function organismoDePersona(int $persona): ?int
    {
        $id = DB::table('persona')->where('pers_id_persona', $persona)->value('pers_id_organismo_accede_certificacion');

        return $id === null ? null : (int) $id;
    }

    public const TIPOS_PERSONAL_ADMITIDOS = [1, 2, 3];

    public static function personalAcademicoActivo(): Builder
    {
        return DB::table('tipo_personal_academico')
            ->whereIn('tipa_id_tipo_personal_academico', self::TIPOS_PERSONAL_ADMITIDOS)
            ->where('tipa_estado', true);
    }

    public static function tipoPersonal(string $descripcion): ?int
    {
        return self::recordar("tipa:{$descripcion}", fn () => self::personalAcademicoActivo()
            ->where('tipa_descripcion', $descripcion)->value('tipa_id_tipo_personal_academico'));
    }

    /**
     * OBS-023. Inciso aprobado (13.1, 14, 14.1, 14.2, 14.3) → ARCE_ID_ARTICULO existente.
     * El catálogo institucional puede registrar el subíndice con otra grafía («14.1», «Art. 14.1», «14 inciso 1»,
     * «14-1», «14,1») o solo en la descripción. Se reconoce el número del subíndice y, si no lo tiene, el de la
     * descripción. Nunca se inserta ni se modifica el catálogo. Devuelve null si no existe o si es ambiguo.
     */
    public static function articulo(string $subindice): ?int
    {
        $ids = array_keys(self::articulosPorId(), self::incisoNormalizado($subindice), true);

        return count($ids) === 1 ? $ids[0] : null;
    }

    /** ARCE_ID_ARTICULO → inciso aprobado; null si la fila no corresponde a un inciso aprobado. */
    public static function incisoPorId(?int $id): ?string
    {
        return $id === null ? null : (self::articulosPorId()[$id] ?? null);
    }

    /** @return list<string> incisos aprobados (config) presentes sin ambigüedad en ARTICULO_SUBINDICE, en orden. */
    public static function incisosDisponibles(): array
    {
        return array_values(array_filter(array_map('strval', array_keys((array) config('anfeca_8088.articulos_subindice'))),
            fn ($inciso) => self::articulo($inciso) !== null));
    }

    /** @return array<int, string> ARCE_ID_ARTICULO → inciso aprobado reconocido */
    public static function articulosPorId(): array
    {
        return self::recordar('arce:todos', function () {
            $aprobados = array_map('strval', array_keys((array) config('anfeca_8088.articulos_subindice')));
            $mapa = [];
            foreach (DB::table('articulo_subindice')->orderBy('arce_id_articulo')->get() as $fila) {
                $inciso = self::incisoNormalizado((string) $fila->arce_subindice);
                if (!in_array($inciso, $aprobados, true)) {
                    $inciso = self::incisoNormalizado((string) $fila->arce_descripcion, true);
                }
                if (in_array($inciso, $aprobados, true)) {
                    $mapa[(int) $fila->arce_id_articulo] = $inciso;
                }
            }

            return $mapa;
        });
    }

    /**
     * Clave aprobada de un subíndice: «14.1», «Art. 14.1», «14-1», «14,1», «14 inciso 1» → 14.1; «Artículo 14» → 14.
     * Solo cifras arábigas. En una descripción («Artículo 14, inciso 14.1») se toma el último número compuesto o,
     * si no lo hay, el único número presente.
     */
    public static function incisoNormalizado(?string $texto, bool $descripcion = false): ?string
    {
        if (preg_match_all('/\d+(?:\s*[.,\-]\s*\d+)?/', trim((string) $texto), $m) === 0) {
            return null;
        }
        $numeros = array_map(fn ($n) => (string) preg_replace('/\s*[.,\-]\s*/', '.', $n), $m[0]);
        $compuestos = array_values(array_filter($numeros, fn ($n) => str_contains($n, '.')));
        $unicos = array_values(array_unique($numeros));
        if ($descripcion) {
            return $compuestos !== [] ? end($compuestos) : (count($unicos) === 1 ? $unicos[0] : null);
        }
        if (count($unicos) === 1) {
            return $unicos[0];
        }
        if (count($compuestos) === 1) {
            return $compuestos[0];
        }

        return count($numeros) === 2 && $compuestos === [] ? $numeros[0].'.'.$numeros[1] : null;
    }

    /**
     * OBS-027: la certificación de cada convocatoria se determina en PostgreSQL (Convocatorias::certificacionSql).
     * Proyección compartida para consultas con los alias c (convocatoria) y tc (tipo).
     */
    public static function certificacionConvocatoriaSql(): string
    {
        return app(Convocatorias::class)->certificacionSql();
    }

    /** OBS-027: convocatoria vigente y aplicable a un trámite NUEVO, determinada en el servidor. */
    public static function convocatoria(string $certificacion, int $tipoPersonal = 0, bool $refrendo = false): int
    {
        return app(Convocatorias::class)->aplicable($certificacion, $tipoPersonal, $refrendo);
    }

    /**
     * Siglas → [id de C_ESTADO_SOLICITUD, descripción]. BO/EN/CO resuelven a los estados generales 7/8/9 (H-20), verificando
     * que el catálogo institucional los contenga; RF/FA/DP/CA solo en modo de compatibilidad (etapas JSON desactivadas).
     */
    public static function estadoSolicitud(string $siglas): array
    {
        $general = config("anfeca_8088.estados_generales.{$siglas}");
        if (is_array($general)) {
            [$id, $texto] = $general;

            return self::recordar("ceso:{$siglas}", function () use ($id, $texto) {
                $existe = DB::table('c_estado_solicitud')->where('ceso_id_c_estado_solicitud', $id)->where('ceso_estado_solicitud', $texto)->exists();

                if (!$existe) {
                    // H-20: nunca se inserta; el catálogo institucional debe contener el estado general.
                    throw new RuntimeException("Catálogo C_ESTADO_SOLICITUD sin el estado general {$id} «{$texto}». La aplicación no crea registros de catálogo.");
                }

                return [$id, $texto];
            });
        }

        $descripcion = (string) config("anfeca_8088.estados_solicitud.{$siglas}");

        return self::recordar("ceso:{$siglas}", fn () => [self::obligatorio(
            DB::table('c_estado_solicitud')->where('ceso_estado_solicitud', $descripcion)->value('ceso_id_c_estado_solicitud'),
            'C_ESTADO_SOLICITUD', $descripcion
        ), $descripcion]);
    }

    // ---------------------------------------------------------------- documentos

    /** Campo de la aplicación (p. ej. constancia_antiguedad_archivo) → DOCU_ID. */
    public static function documento(string $campo): int
    {
        $descripcion = (string) config("anfeca_8088.documentos.{$campo}");

        return self::recordar("docu:{$campo}", fn () => self::documentalActivo(
            'documento', 'docu_id_documento', 'docu_descripcion', 'docu_estatus', $descripcion
        ));
    }

    private static function documentalActivo(string $tabla, string $id, string $campo, string $estado, string $descripcion): int
    {
        $ids = DB::table($tabla)->where($campo, $descripcion)->where($estado, 'ACT')->limit(2)->pluck($id);
        if ($ids->count() > 1) {
            throw new RuntimeException("Catálogo {$tabla} con más de una fila activa para «{$descripcion}».");
        }

        return self::obligatorio($ids->first(), strtoupper($tabla), $descripcion);
    }

    /** @return array<int, string> DOCU_ID → campo */
    public static function documentosPorId(): array
    {
        return self::recordar('docu:todos', function () {
            $campos = array_flip((array) config('anfeca_8088.documentos'));

            return DB::table('documento')->get()->mapWithKeys(fn ($d) => [
                (int) $d->docu_id_documento => $campos[$d->docu_descripcion] ?? null,
            ])->filter()->all();
        });
    }

    /** Clave (CARGADO, SUSTITUIDO, VALIDADO, CON_OBSERVACIONES, NO_VALIDO) → ESDO_ID. */
    public static function estadoDocumento(string $clave): int
    {
        $descripcion = (string) config("anfeca_8088.estados_documento.{$clave}");

        return self::recordar("esdo:{$clave}", fn () => self::documentalActivo(
            'estado_documento', 'esdo_id_estado_documento', 'esdo_estado_documento', 'esdo_estado', $descripcion
        ));
    }

    /** @return array<int, string> ESDO_ID → clave */
    public static function estadosDocumentoPorId(): array
    {
        return self::recordar('esdo:todos', function () {
            $claves = array_flip((array) config('anfeca_8088.estados_documento'));

            return DB::table('estado_documento')->get()->mapWithKeys(fn ($d) => [
                (int) $d->esdo_id_estado_documento => $claves[$d->esdo_estado_documento] ?? null,
            ])->filter()->all();
        });
    }

    // ---------------------------------------------------------------- formación

    public static function nivel(string $nivel): int
    {
        return self::recordar("nipr:{$nivel}", fn () => self::obligatorio(
            DB::table('nivel_profesional')->where('nipr_nivel_profesional', $nivel)->value('nipr_id_nivel_profesional'),
            'NIVEL_PROFESIONAL', $nivel
        ));
    }

    // ---------------------------------------------------------------- roles

    public static function rol(string $nombre): int
    {
        return self::recordar("rol:{$nombre}", fn () => self::obligatorio(
            DB::table('rol')->where('rol_nombre', $nombre)->value('rol_id_rol'),
            'ROL', $nombre
        ));
    }
}
