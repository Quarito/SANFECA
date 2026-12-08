<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\AlcanceZona;
use App\Services\Coordinacion\ConsultaSolicitudes;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Bandeja de solicitudes (solo lectura). Búsqueda, filtros combinables, orden y
 * paginación en el servidor sobre la consulta con alcance por zona.
 * Un filtro de zona fuera del alcance responde 403 (manipulación de parámetros).
 */
class SolicitudesController extends Controller
{
    /** Ordenamientos permitidos: clave pública => expresión SQL. */
    private const ORDEN = [
        'folio' => 's.id',
        'fecha' => 'coalesce(s.fecha_envio, s.created_at)',
        'nombre' => 'd.apellido_paterno',
        'institucion' => 'i.nombre',
        'zona' => 'coalesce(z.siglas, i.zona_anfeca)',
        'estado' => 's.estado_admin',
        'tramite' => 's.tipo_tramite',
        'certificacion' => 's.certificacion',
    ];

    public function __construct(
        private readonly ConsultaSolicitudes $consulta,
        private readonly AlcanceZona $alcance,
        private readonly \App\Services\Zonas\ZonasAnfeca $zonasAnfeca,
    ) {
    }

    /**
     * Claves de zona que el usuario puede usar como FILTRO (null = todas). Las claves solo filtran
     * dentro del alcance ya restringido por zona_id; nunca lo amplían.
     */
    private function clavesPermitidas($usuario): ?array
    {
        $zonas = $this->alcance->zonasAutorizadas($usuario);

        return $zonas === null ? null : $this->zonasAnfeca->clavesDeZonas($zonas);
    }

    /** Áreas de certificación (catálogo AREA_CERTIFICACION). */
    private function catalogoAreas()
    {
        return DB::table('area_certificacion')->orderBy('area_id_area_certificacion')
            ->get(['area_id_area_certificacion as id', 'area_descripcion as descripcion']);
    }

    /** Tipos de personal académico activos (catálogo TIPO_PERSONAL_ACADEMICO). */
    private function catalogoTiposPersonal()
    {
        return DB::table('tipo_personal_academico')->where('tipa_estado', true)->orderBy('tipa_id_tipo_personal_academico')
            ->get(['tipa_id_tipo_personal_academico as id', 'tipa_descripcion as descripcion']);
    }

    /** Siglas para la tabla, deducidas de la descripción del catálogo; si no se reconoce, se muestra la descripción. */
    public static function abreviaturaPersonal(?string $descripcion): ?string
    {
        if ($descripcion === null) {
            return null;
        }
        $d = mb_strtolower($descripcion);

        return match (true) {
            str_contains($d, '(paes)') || str_contains($d, 'asignatura') => 'PAES',
            str_contains($d, 'medio tiempo') => 'PMT',
            str_contains($d, 'tiempo completo') => 'PTC',
            default => $descripcion,
        };
    }

    public function index(Request $request)
    {
        $usuario = $request->user();
        $nacional = $this->alcance->esNacional($usuario);
        $zonas = $this->alcance->zonasAutorizadas($usuario);

        $opciones = [
            // Zonas oficiales (o catálogo autorizado); «Sin clasificar» solo para la coordinación nacional.
            'zonas' => $this->zonasAnfeca->opciones($this->clavesPermitidas($usuario), $nacional),
            'instituciones' => $this->consulta->base($usuario)
                ->whereNotNull('i.id')->distinct()->orderBy('i.nombre')
                ->get(['i.id', 'i.nombre'])
                ->map(fn ($i) => ['valor' => (string) $i->id, 'etiqueta' => $i->nombre])->values(),
            'certificaciones' => \Illuminate\Support\Facades\DB::table('organismo_accede_certificacion')
                ->where('orac_estado', true)
                ->whereNotNull('orac_siglas')
                ->where('orac_siglas', '<>', '')
                ->distinct()
                ->orderBy('orac_siglas')
                ->pluck('orac_siglas')->map(fn ($c) => ['valor' => $c, 'etiqueta' => $c]),
            // COORD-014/015: catálogos reales (ids y descripciones de la base); nada fijo en el frontend.
            'areas' => $this->catalogoAreas()->map(fn ($r) => ['valor' => (string) $r->id, 'etiqueta' => $r->descripcion])->values(),
            'tipos_personal' => $this->catalogoTiposPersonal()->map(fn ($r) => ['valor' => (string) $r->id, 'etiqueta' => $r->descripcion])->values(),
            // H-12: tres estados administrativos (En borrador / Enviada / Completada); no se crean estados adicionales.
            'estados' => [['valor' => 'borrador', 'etiqueta' => 'En borrador'], ['valor' => 'enviado', 'etiqueta' => 'Enviada'], ['valor' => 'completado', 'etiqueta' => 'Completada']],
            'tramites' => [['valor' => 'inicial', 'etiqueta' => 'Primera vez'], ['valor' => 'refrendo', 'etiqueta' => 'Refrendo']],
        ];

        return view('coordinacion.solicitudes', ['opciones' => $opciones]);
    }

    public function api(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in(['borrador', 'enviado', 'completado'])],
            'tipo_tramite' => ['nullable', Rule::in(['inicial', 'refrendo'])],
            'certificacion' => ['nullable', Rule::in(\Illuminate\Support\Facades\DB::table('organismo_accede_certificacion')
                ->where('orac_estado', true)
                ->whereNotNull('orac_siglas')
                ->where('orac_siglas', '<>', '')
                ->distinct()
                ->orderBy('orac_siglas')
                ->pluck('orac_siglas')->all())],
            'zona' => ['nullable', 'regex:/^(z[1-7]|c\d{1,9}|\d{1,9}|sin_zona)$/'],
            'institucion' => ['nullable', 'integer', 'min:1'],
            'area' => ['nullable', 'integer', Rule::in($this->catalogoAreas()->pluck('id')->all())],
            'tipo_personal' => ['nullable', 'integer', Rule::in($this->catalogoTiposPersonal()->pluck('id')->all())],
            'orden' => ['nullable', Rule::in(array_keys(self::ORDEN))],
            'direccion' => ['nullable', Rule::in(['asc', 'desc'])],
            'pagina' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', Rule::in(['10', '25', '50', 10, 25, 50])],
        ]);

        // Manipulación de parámetros: una zona fuera del alcance se rechaza.
        if (filled($f['zona'] ?? null)) {
            if (ctype_digit($f['zona'])) {                       // compatibilidad: id de catálogo
                $f['zona'] = $this->zonasAnfeca->clavesDeZonas([(int) $f['zona']])[0] ?? 'c'.$f['zona'];
            }
            $permitidas = $this->clavesPermitidas($usuario);
            $permitida = $f['zona'] === 'sin_zona' ? $this->alcance->esNacional($usuario) : ($permitidas === null || in_array($f['zona'], $permitidas, true));
            abort_unless($permitida, 403, 'Zona fuera de su alcance.');
        }

        $filtrada = function (bool $conEstado = true) use ($usuario, $f): Builder {
            $q = $this->consulta->base($usuario);
            if (filled($f['q'] ?? null)) {
                $texto = '%'.mb_strtolower(trim($f['q'])).'%';
                $q->where(function (Builder $w) use ($texto, $f) {
                    $w->whereRaw("lower(coalesce(d.nombres, '') || ' ' || coalesce(d.apellido_paterno, '') || ' ' || coalesce(d.apellido_materno, '')) like ?", [$texto])
                        ->orWhereRaw("lower(coalesce(i.nombre, '')) like ?", [$texto])
                        ->orWhereRaw("lower(coalesce(h.numero_certificado, '')) like ?", [$texto]);
                    if (ctype_digit(trim($f['q']))) {
                        $w->orWhere('s.id', (int) trim($f['q']));
                    }
                });
            }
            if ($conEstado && filled($f['estado'] ?? null)) {
                $q->where('s.estado_admin', $f['estado']);
            }
            foreach (['tipo_tramite' => 's.tipo_tramite', 'certificacion' => 's.certificacion'] as $campo => $columna) {
                if (filled($f[$campo] ?? null)) {
                    $q->where($columna, $f[$campo]);
                }
            }
            if (filled($f['institucion'] ?? null)) {
                $q->where('i.id', (int) $f['institucion']);
            }
            // Se aplican sobre la consulta ya restringida por zona: nunca amplían el alcance autorizado.
            if (filled($f['area'] ?? null)) {
                $q->where('s.area_id', (int) $f['area']);
            }
            if (filled($f['tipo_personal'] ?? null)) {
                $q->where('s.tipo_personal_id', (int) $f['tipo_personal']);
            }
            if (filled($f['zona'] ?? null)) {
                // Clasificación resuelta por ZonasAnfeca (zona_id normalizada o dato institucional).
                $ids = $this->zonasAnfeca->institucionesConClave($f['zona']);
                $f['zona'] === 'sin_zona'
                    ? $q->where(fn (Builder $w) => $w->whereNull('i.id')->orWhereIn('i.id', $ids ?: [0]))
                    : $q->whereIn('i.id', $ids ?: [0]);
            }

            return $q;
        };

        $orden = self::ORDEN[$f['orden'] ?? 'fecha'];
        $direccion = $f['direccion'] ?? 'desc';
        $porPagina = (int) ($f['por_pagina'] ?? 25);

        $pagina = $filtrada()
            ->select(ConsultaSolicitudes::columnas())
            ->orderByRaw("{$orden} {$direccion} nulls last")
            ->orderBy('s.id', $direccion)
            ->paginate($porPagina, ['*'], 'pagina', (int) ($f['pagina'] ?? 1));

        // Contadores por estado con los mismos filtros (salvo el propio estado).
        $porEstado = $filtrada(false)
            ->select('s.estado_admin')->selectRaw('count(*) as total')->groupBy('s.estado_admin')
            ->pluck('total', 's.estado_admin');

        return response()->json([
            // «num»: consecutivo VISUAL (no es folio ni id). Continúa entre páginas y se
            // recalcula con filtros, búsqueda y orden porque se deriva de la posición en el resultado.
            'datos' => collect($pagina->items())->values()->map(fn ($r, $i) => [
                'num' => $pagina->firstItem() + $i,
                'folio' => $r->folio,
                'zona' => $this->zonasAnfeca->deInstitucion($r->institucion_id !== null ? (int) $r->institucion_id : null)->etiqueta,
                'zona_clasificada' => $this->zonasAnfeca->deInstitucion($r->institucion_id !== null ? (int) $r->institucion_id : null)->clasificada(),
                'nombre' => trim(implode(' ', array_filter([$r->nombres, $r->apellido_paterno, $r->apellido_materno]))) ?: null,
                'institucion' => $r->institucion,
                'facultad' => $r->facultad,
                'tramite' => $r->tipo_tramite === 'refrendo' ? 'Refrendo' : 'Primera vez',
                'certificacion' => $r->certificacion,
                'tipo_personal' => self::abreviaturaPersonal($r->tipo_personal),
                'tipo_personal_descripcion' => $r->tipo_personal,
                'area' => $r->area_certificacion,
                'certificado_historico' => $r->tipo_tramite === 'refrendo' ? $r->certificado_historico : null,
                'fecha_envio' => $r->fecha_envio ? Carbon::parse($r->fecha_envio)->timezone('America/Mexico_City')->format('d/m/Y H:i') : null,
                'estado' => $r->estado_admin,
            ]),
            'meta' => [
                'total' => $pagina->total(),
                'pagina' => $pagina->currentPage(),
                'ultima_pagina' => $pagina->lastPage(),
                'por_pagina' => $pagina->perPage(),
                'desde' => $pagina->firstItem(),
                'hasta' => $pagina->lastItem(),
                'por_estado' => [
                    'enviado' => (int) ($porEstado['enviado'] ?? 0),
                    'borrador' => (int) ($porEstado['borrador'] ?? 0),
                    'completado' => (int) ($porEstado['completado'] ?? 0),
                ],
            ],
        ]);
    }
}
