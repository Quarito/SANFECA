<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\Tramites;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reportes de coordinación (Fase 18 · Bloque B). SOLO LECTURA: reutiliza las consultas de Solicitudes (ConsultaSolicitudes::base, con el alcance por zona resuelto en el
 * servidor por AlcanceZona) y de Seguimiento de registros (SeguimientoRegistros); no escribe en ninguna tabla.
 *
 * Reportes: registros (personas solicitantes y su avance), solicitudes (trámites) y evaluaciones (resultado y situación de la evidencia Excel).
 * Filtros: solo los que tienen soporte real en el modelo (ver FILTROS_POR_TIPO). No existe en el modelo: «consecutivo/folio de evaluación» (queda NULL), filtro por
 * situación de la evidencia Excel y convocatoria en los registros sin solicitud; no se inventan ni se completan.
 * Nunca se exponen contraseñas, tokens, CURP, RFC, identificadores de autorización ni rutas privadas.
 */
final class ReportesCoordinacion
{
    public const TIPOS = ['registros' => 'Registros', 'solicitudes' => 'Solicitudes', 'evaluaciones' => 'Evaluaciones'];

    public const FILTROS_POR_TIPO = [
        'registros' => ['q', 'folio', 'institucion', 'zona', 'tipo_tramite', 'certificacion', 'situacion', 'fecha_desde', 'fecha_hasta'],
        'solicitudes' => ['q', 'folio', 'convocatoria', 'institucion', 'zona', 'area', 'tipo_tramite', 'articulo', 'tipo_personal', 'certificacion', 'estado', 'fecha_desde', 'fecha_hasta'],
        'evaluaciones' => ['q', 'folio', 'convocatoria', 'institucion', 'zona', 'area', 'tipo_tramite', 'articulo', 'tipo_personal', 'estado_evaluacion', 'resultado', 'fecha_desde', 'fecha_hasta'],
    ];

    public const ENCABEZADOS = [
        'registros' => ['Núm.', 'Clave de registro', 'Folio', 'Solicitante', 'Correo electrónico', 'Institución', 'Zona', 'Trámite', 'Organismo de certificación', 'Etapa actual', 'Avance (%)', 'Fecha de registro', 'Último avance', 'Situación del registro', 'Estado general'],
        'solicitudes' => ['Núm.', 'Folio', 'Fecha de envío', 'Solicitante', 'Institución', 'Zona', 'Convocatoria', 'Trámite', 'Artículo', 'Área de conocimiento', 'Tipo de personal académico', 'Organismo de certificación', 'Certificado histórico', 'Estado general'],
        'evaluaciones' => ['Núm.', 'Folio', 'Solicitante', 'Institución', 'Zona', 'Convocatoria', 'Modalidad', 'Artículo', 'Área de conocimiento', 'Estado de la evaluación', 'Puntaje', 'Resultado', 'Fecha de evaluación', 'Evidencia Excel'],
    ];

    public function __construct(
        private readonly ConsultaSolicitudes $consulta,
        private readonly SeguimientoRegistros $seguimiento,
        private readonly AlcanceZona $alcance,
        private readonly ZonasAnfeca $zonas,
        private readonly EvidenciaEvaluacion $evidencia,
    ) {
    }

    /** Acceso: solo coordinación con capacidad de consulta (nacional o regional con zona); cuentas técnicas y solicitantes quedan fuera. */
    public static function puede(Cuenta $u): bool
    {
        return !$u->esPerfilTecnico() && $u->puedeConsultarSolicitudes() && ($u->esCoordinadorNacional() || $u->esCoordinadorZona());
    }

    public function alcanceTexto(Cuenta $u): string
    {
        $z = $this->alcance->zonasAutorizadas($u);

        return $z === null ? 'Nacional (todas las zonas e instituciones, incluidas las «Sin clasificar»)' : 'Regional · zona '.implode(', ', $z);
    }

    // ------------------------------------------------------------------------------------------------ catálogos y validación

    /** Catálogos de los filtros, ya restringidos al alcance de la persona usuaria. */
    public function opciones(Cuenta $u): array
    {
        $nacional = $this->alcance->esNacional($u);
        $z = $this->alcance->zonasAutorizadas($u);
        $claves = $z === null ? null : $this->zonas->clavesDeZonas($z);
        $base = $this->consulta->base($u);

        return [
            'zonas' => $this->zonas->opciones($claves, $nacional),
            'instituciones' => (clone $base)->whereNotNull('i.id')->distinct()->orderBy('i.nombre')->get(['i.id', 'i.nombre'])->map(fn ($i) => ['valor' => (string) $i->id, 'etiqueta' => $i->nombre])->values(),
            'convocatorias' => DB::table('convocatoria')->orderByDesc('conv_id_convocatoria')->get(['conv_id_convocatoria as id', 'conv_nombre as nombre'])->map(fn ($c) => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre])->values(),
            'areas' => DB::table('area_certificacion')->orderBy('area_id_area_certificacion')->get(['area_id_area_certificacion as id', 'area_descripcion as d'])->map(fn ($r) => ['valor' => (string) $r->id, 'etiqueta' => $r->d])->values(),
            'tipos_personal' => DB::table('tipo_personal_academico')->where('tipa_estado', true)->orderBy('tipa_id_tipo_personal_academico')->get(['tipa_id_tipo_personal_academico as id', 'tipa_descripcion as d'])->map(fn ($r) => ['valor' => (string) $r->id, 'etiqueta' => $r->d])->values(),
            'certificaciones' => DB::table('organismo_accede_certificacion')->where('orac_estado', true)->whereNotNull('orac_siglas')->where('orac_siglas', '<>', '')->distinct()->orderBy('orac_siglas')->pluck('orac_siglas')->map(fn ($c) => ['valor' => $c, 'etiqueta' => $c])->values(),
            'tramites' => [['valor' => 'inicial', 'etiqueta' => 'Primera vez'], ['valor' => 'refrendo', 'etiqueta' => 'Refrendo']],
            'articulos' => [['valor' => 'art13', 'etiqueta' => 'Artículo 13'], ['valor' => 'art14', 'etiqueta' => 'Artículo 14'], ['valor' => 'ninguno', 'etiqueta' => 'Sin artículo']],
            'estados' => [['valor' => 'borrador', 'etiqueta' => 'En borrador'], ['valor' => 'enviado', 'etiqueta' => 'Enviada'], ['valor' => 'completado', 'etiqueta' => 'Completada']],
            'situaciones' => collect(SeguimientoRegistros::CLASIFICACIONES)->map(fn ($e, $k) => ['valor' => $k, 'etiqueta' => $e])->values(),
            'estados_evaluacion' => [['valor' => 'evaluada', 'etiqueta' => 'Evaluada'], ['valor' => 'pendiente', 'etiqueta' => 'Pendiente de evaluación'], ['valor' => 'ambigua', 'etiqueta' => 'Evaluaciones históricas múltiples']],
            'resultados' => [['valor' => 'aprobado', 'etiqueta' => 'Aprobado'], ['valor' => 'no_aprobado', 'etiqueta' => 'No aprobado'], ['valor' => 'pendiente_dictamen', 'etiqueta' => 'Pendiente de dictamen'], ['valor' => 'pendiente', 'etiqueta' => 'Pendiente']],
            'filtros_por_tipo' => self::FILTROS_POR_TIPO,
            'tipos' => collect(self::TIPOS)->map(fn ($e, $k) => ['valor' => $k, 'etiqueta' => $e])->values(),
        ];
    }

    /** Reglas de validación de los filtros (las mismas para pantalla y exportación). */
    public function reglas(): array
    {
        $in = fn (string $tabla, string $col) => \Illuminate\Validation\Rule::in(DB::table($tabla)->pluck($col)->map(fn ($v) => (int) $v)->all());

        return [
            'q' => ['nullable', 'string', 'max:100'], 'folio' => ['nullable', 'integer', 'min:1'],
            'convocatoria' => ['nullable', 'integer', $in('convocatoria', 'conv_id_convocatoria')],
            'institucion' => ['nullable', 'integer', 'min:1'],
            'zona' => ['nullable', 'regex:/^(z[1-7]|c\d{1,9}|\d{1,9}|sin_zona)$/'],
            'area' => ['nullable', 'integer', $in('area_certificacion', 'area_id_area_certificacion')],
            'tipo_tramite' => ['nullable', 'in:inicial,refrendo'], 'articulo' => ['nullable', 'in:art13,art14,ninguno'],
            'tipo_personal' => ['nullable', 'integer', $in('tipo_personal_academico', 'tipa_id_tipo_personal_academico')],
            'certificacion' => ['nullable', \Illuminate\Validation\Rule::in(DB::table('organismo_accede_certificacion')->whereNotNull('orac_siglas')->pluck('orac_siglas')->all())],
            'estado' => ['nullable', 'in:borrador,enviado,completado'],
            'situacion' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(SeguimientoRegistros::CLASIFICACIONES))],
            'estado_evaluacion' => ['nullable', 'in:evaluada,pendiente,ambigua'], 'resultado' => ['nullable', 'in:aprobado,no_aprobado,pendiente_dictamen,pendiente'],
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'], 'fecha_hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'pagina' => ['nullable', 'integer', 'min:1'], 'por_pagina' => ['nullable', 'in:10,25,50'],
        ];
    }

    /** Normaliza los filtros del tipo (descarta los que no aplican) y rechaza una zona fuera del alcance (manipulación de parámetros). */
    public function filtros(Cuenta $u, string $tipo, array $f): array
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404);
        $f = array_intersect_key(array_filter($f, fn ($v) => $v !== null && $v !== ''), array_flip(array_merge(self::FILTROS_POR_TIPO[$tipo], ['pagina', 'por_pagina'])));
        if (isset($f['zona'])) {
            if (ctype_digit((string) $f['zona'])) {
                $f['zona'] = $this->zonas->clavesDeZonas([(int) $f['zona']])[0] ?? 'c'.$f['zona'];
            }
            $z = $this->alcance->zonasAutorizadas($u);
            $claves = $z === null ? null : $this->zonas->clavesDeZonas($z);
            abort_unless($f['zona'] === 'sin_zona' ? $this->alcance->esNacional($u) : ($claves === null || in_array($f['zona'], $claves, true)), 403, 'Zona fuera de su alcance.');
        }

        return $f;
    }

    // ------------------------------------------------------------------------------------------------ consultas

    private function filtrarSolicitudes(Builder $q, array $f): Builder
    {
        if (isset($f['q'])) {
            $t = '%'.mb_strtolower(trim($f['q'])).'%';
            $q->where(function (Builder $w) use ($t, $f) {
                $w->whereRaw("lower(coalesce(d.nombres, '') || ' ' || coalesce(d.apellido_paterno, '') || ' ' || coalesce(d.apellido_materno, '')) like ?", [$t])
                    ->orWhereRaw("lower(coalesce(i.nombre, '')) like ?", [$t]);
                if (ctype_digit(trim($f['q']))) {
                    $w->orWhere('s.id', (int) trim($f['q']));
                }
            });
        }
        foreach (['folio' => 's.id', 'convocatoria' => 's.convocatoria_id', 'institucion' => 'i.id', 'area' => 's.area_id', 'tipo_personal' => 's.tipo_personal_id'] as $k => $col) {
            if (isset($f[$k])) {
                $q->where($col, (int) $f[$k]);
            }
        }
        foreach (['tipo_tramite' => 's.tipo_tramite', 'certificacion' => 's.certificacion', 'estado' => 's.estado_admin'] as $k => $col) {
            if (isset($f[$k])) {
                $q->where($col, $f[$k]);
            }
        }
        if (isset($f['articulo'])) {
            match ($f['articulo']) { 'art13' => $q->where('s.art13', true), 'art14' => $q->where('s.art14', true), default => $q->where('s.art13', false)->where('s.art14', false) };
        }
        if (isset($f['zona'])) {
            $ids = $this->zonas->institucionesConClave($f['zona']);
            $f['zona'] === 'sin_zona' ? $q->where(fn (Builder $w) => $w->whereNull('i.id')->orWhereIn('i.id', $ids ?: [0])) : $q->whereIn('i.id', $ids ?: [0]);
        }

        return $q;
    }

    private function fechaSql(string $expr, array $f, Builder $q): void
    {
        if (isset($f['fecha_desde'])) {
            $q->whereRaw("(($expr) at time zone '".Tramites::ZONA."')::date >= ?", [$f['fecha_desde']]);
        }
        if (isset($f['fecha_hasta'])) {
            $q->whereRaw("(($expr) at time zone '".Tramites::ZONA."')::date <= ?", [$f['fecha_hasta']]);
        }
    }

    /** Consulta de solicitudes o evaluaciones (Builder ordenado y filtrado, con alcance). */
    private function constructor(Cuenta $u, string $tipo, array $f, array $situaciones): Builder
    {
        $q = $this->filtrarSolicitudes($this->consulta->base($u), $f);
        if ($tipo === 'solicitudes') {
            $this->fechaSql('coalesce(s.fecha_envio, s.created_at)', $f, $q);

            return $q->select(['s.id as folio', 's.fecha_envio', 's.created_at', 's.estado_admin', 's.tipo_tramite', 's.certificacion', 's.tipo_personal', 's.area_certificacion', 's.convocatoria',
                's.art13', 's.art14', 'i.id as institucion_id', 'i.nombre as institucion', 'd.nombres', 'd.apellido_paterno', 'd.apellido_materno', 'h.numero_certificado as certificado_historico'])
                ->orderByDesc('s.id');
        }
        // Un folio ambiguo se presenta en una sola fila y sin atribuirle una evaluación académica.
        $porFolio = DB::table('evaluacion')->groupBy('eval_id_solicitud')
            ->selectRaw('eval_id_solicitud, count(*) as cantidad, case when count(*) = 1 then min(eval_id_evaluacion) end as id');
        $q->where('s.estado', 'enviado')
            ->leftJoinSub($porFolio, 'ef', 'ef.eval_id_solicitud', '=', 's.id')
            ->leftJoin('evaluacion as ev', 'ev.eval_id_evaluacion', '=', 'ef.id');
        $ids = array_keys(array_filter($situaciones, fn (array $ev) => $ev['concluida']));
        $concluida = fn (Builder $w) => $w->whereNotNull('ev.eval_id_evaluacion')
            ->where(fn (Builder $v) => $v->whereNull('ev.eval_puntuacion')->orWhereIntegerInRaw('ev.eval_id_evaluacion', $ids));
        $pendiente = fn (Builder $w) => $w->where(fn (Builder $v) => $v->whereNull('ef.cantidad')
            ->orWhere(fn (Builder $n) => $n->where('ef.cantidad', 1)->whereNotNull('ev.eval_puntuacion')
                ->whereIntegerNotInRaw('ev.eval_id_evaluacion', $ids)));
        if (isset($f['estado_evaluacion'])) {
            match ($f['estado_evaluacion']) {
                'evaluada' => $q->where($concluida),
                'ambigua' => $q->where('ef.cantidad', '>', 1),
                default => $q->where($pendiente),
            };
        }
        if (isset($f['resultado'])) {
            $min = EvaluacionNumerica::minimo();
            match ($f['resultado']) {
                'aprobado' => $q->where($concluida)->where('ev.eval_puntuacion', '>=', $min),
                'no_aprobado' => $q->where($concluida)->where('ev.eval_puntuacion', '<', $min),
                'pendiente_dictamen' => $q->where($concluida)->whereNull('ev.eval_puntuacion'),
                default => $q->where($pendiente),
            };
        }
        if (isset($f['fecha_desde']) || isset($f['fecha_hasta'])) {
            $q->where(function (Builder $fechas) use ($f) {
                $this->fechaSql('ev.eval_fecha_evaluacion::timestamp', $f, $fechas);
                $fechas->orWhere(function (Builder $multiples) use ($f) {
                    $multiples->where('ef.cantidad', '>', 1)->whereExists(function (Builder $historial) use ($f) {
                        $historial->from('evaluacion as eh')->whereColumn('eh.eval_id_solicitud', 's.id');
                        $this->fechaSql('eh.eval_fecha_evaluacion::timestamp', $f, $historial);
                    });
                });
            });
        }

        return $q->select(['s.id as folio', 's.tipo_tramite', 's.area_certificacion', 's.convocatoria', 's.art13', 's.art14', 'i.nombre as institucion', 'i.id as institucion_id', 'd.nombres', 'd.apellido_paterno', 'd.apellido_materno',
            'ef.cantidad as cantidad_evaluaciones', 'ev.eval_id_evaluacion as evaluacion_id', 'ev.eval_puntuacion as puntaje', 'ev.eval_fecha_evaluacion as fecha_evaluacion', 'ev.eval_hora_evaluacion as hora_evaluacion'])
            ->orderByDesc('s.id');
    }

    private function zonaDe(?int $institucionId): string
    {
        return $this->zonas->deInstitucion($institucionId)->etiqueta;
    }

    private static function nombre(object $r): ?string
    {
        return trim(implode(' ', array_filter([$r->nombres ?? null, $r->apellido_paterno ?? null, $r->apellido_materno ?? null]))) ?: null;
    }

    private static function tramite(object $r): string
    {
        return $r->tipo_tramite === 'refrendo' ? 'Refrendo' : 'Primera vez';
    }

    private static function articulo(object $r): string
    {
        return $r->art13 ? 'Artículo 13' : ($r->art14 ? 'Artículo 14' : 'Sin artículo');
    }

    private static function fecha(?string $v): ?string
    {
        return $v ? Carbon::parse($v)->timezone(Tramites::ZONA)->format('d/m/Y H:i') : null;
    }

    private const ESTADOS = ['borrador' => 'En borrador', 'enviado' => 'Enviada', 'completado' => 'Completada'];

    /** Fila ya presentable (mismos valores en pantalla y en Excel) de un registro de solicitud/evaluación. */
    private function fila(string $tipo, object $r, int $num, array $situaciones): array
    {
        if ($tipo === 'solicitudes') {
            return [$num, (int) $r->folio, self::fecha($r->fecha_envio), self::nombre($r), $r->institucion, $this->zonaDe($r->institucion_id !== null ? (int) $r->institucion_id : null), $r->convocatoria,
                self::tramite($r), self::articulo($r), $r->area_certificacion, $r->tipo_personal, $r->certificacion, $r->tipo_tramite === 'refrendo' ? $r->certificado_historico : null, self::ESTADOS[$r->estado_admin] ?? $r->estado_admin];
        }
        $hayFila = $r->evaluacion_id !== null;
        $ambigua = (int) $r->cantidad_evaluaciones > 1;
        $ev = $hayFila && $r->puntaje !== null
            ? ($situaciones[(int) $r->evaluacion_id] ?? ['concluida' => false, 'etiqueta' => 'Evidencia no disponible'])
            : ['concluida' => $hayFila, 'etiqueta' => $hayFila ? 'No aplica' : 'Pendiente'];
        $evaluada = $ev['concluida'];
        $resultado = match (true) {
            $ambigua => 'Requiere conciliación institucional',
            !$evaluada => 'Pendiente',
            $r->puntaje === null => 'Pendiente de dictamen',
            default => EvaluacionNumerica::resultado((int) $r->puntaje),
        };
        $estado = match (true) {
            $ambigua => 'Evaluaciones históricas múltiples ('.(int) $r->cantidad_evaluaciones.')',
            $evaluada => 'Evaluada',
            $hayFila => 'Pendiente de evidencia',
            default => 'Pendiente de evaluación',
        };

        return [$num, (int) $r->folio, self::nombre($r), $r->institucion, $this->zonaDe($r->institucion_id !== null ? (int) $r->institucion_id : null), $r->convocatoria, self::tramite($r), self::articulo($r), $r->area_certificacion,
            $estado, $evaluada && $r->puntaje !== null ? (int) $r->puntaje : null, $resultado,
            $evaluada ? Carbon::parse($r->fecha_evaluacion.' '.$r->hora_evaluacion, Tramites::ZONA)->format('d/m/Y H:i') : null, $ambigua ? null : $ev['etiqueta']];
    }

    /** Registros (personas): colección en memoria como Seguimiento (misma fuente y alcance), filtrada y ordenada. */
    private function registros(Cuenta $u, array $f): Collection
    {
        $mapa = array_intersect_key($f, array_flip(['q', 'zona', 'institucion', 'tipo_tramite', 'certificacion']));
        isset($f['situacion']) && $mapa['estado'] = $f['situacion'];            // en SeguimientoRegistros «estado» es la clasificación del registro
        isset($f['fecha_desde']) && $mapa['registro_desde'] = $f['fecha_desde'];
        isset($f['fecha_hasta']) && $mapa['registro_hasta'] = $f['fecha_hasta'];
        $filas = $this->seguimiento->filtrar($this->seguimiento->filas($u), $mapa);
        if (isset($f['folio'])) {
            $filas = $filas->filter(fn ($r) => (int) ($r['folio'] ?? 0) === (int) $f['folio']);
        }

        return $filas->sortByDesc(fn ($r) => $r['fecha_registro']?->timestamp ?? 0)->values();
    }

    private static function textoEstado(mixed $e): ?string
    {
        return match (true) { is_array($e) => (string) ($e['etiqueta'] ?? $e['clave'] ?? '') ?: null, is_object($e) => (string) ($e->etiqueta ?? $e->clave ?? '') ?: null, default => $e === null ? null : (string) $e };
    }

    private function filaRegistro(array $r, int $num): array
    {
        $fecha = fn ($c) => $c?->timezone(Tramites::ZONA)->format('d/m/Y H:i');

        return [$num, $r['usuario_id'], $r['folio'] ?? null, $r['solicitante'], $r['correo'], $r['institucion'], $r['zona'], $r['tipo_tramite_etiqueta'], $r['certificacion'], $r['etapa_actual_etiqueta'],
            $r['avance'], $fecha($r['fecha_registro']), $fecha($r['ultimo_avance']), $r['clasificacion_etiqueta'], self::textoEstado($r['estado_general'] ?? null)];
    }

    // ------------------------------------------------------------------------------------------------ resultados

    /** @return array{encabezados:list<string>, filas:list<array>, meta:array} una página */
    public function pagina(Cuenta $u, string $tipo, array $f): array
    {
        $pp = (int) ($f['por_pagina'] ?? 25);
        $pg = (int) ($f['pagina'] ?? 1);
        if ($tipo === 'registros') {
            $todas = $this->registros($u, $f);
            $p = new LengthAwarePaginator($todas->forPage($pg, $pp)->values(), $todas->count(), $pp, $pg);
            $filas = $p->getCollection()->values()->map(fn ($r, $i) => $this->filaRegistro($r, $p->firstItem() + $i))->all();
        } else {
            $situaciones = $tipo === 'evaluaciones' ? $this->evidencia->situacionesNumericas() : [];
            $p = $this->constructor($u, $tipo, $f, $situaciones)->paginate($pp, ['*'], 'pagina', $pg);
            $filas = collect($p->items())->values()->map(fn ($r, $i) => $this->fila($tipo, $r, $p->firstItem() + $i, $situaciones))->all();
        }

        return ['encabezados' => self::ENCABEZADOS[$tipo], 'filas' => $filas, 'meta' => ['total' => $p->total(), 'pagina' => $p->currentPage(), 'ultima_pagina' => $p->lastPage(), 'por_pagina' => $pp,
            'desde' => $p->firstItem(), 'hasta' => $p->lastItem()]];
    }

    /** TODAS las filas filtradas (misma consulta que la pantalla), en lotes para no cargar el resultado completo en memoria. @return \Generator<int,array> */
    public function todas(Cuenta $u, string $tipo, array $f): \Generator
    {
        unset($f['pagina'], $f['por_pagina']);
        $n = 0;
        if ($tipo === 'registros') {
            foreach ($this->registros($u, $f) as $r) {
                yield $this->filaRegistro($r, ++$n);
            }

            return;
        }
        $situaciones = $tipo === 'evaluaciones' ? $this->evidencia->situacionesNumericas() : [];
        $q = $this->constructor($u, $tipo, $f, $situaciones);
        foreach ($q->reorder()->lazyByIdDesc(500, 's.id', 'folio') as $r) {
            yield $this->fila($tipo, $r, ++$n, $situaciones);
        }
    }

    /** Descripción legible de los filtros aplicados (hoja de contexto de la exportación). @return list<array{0:string,1:string}> */
    public function descripcionFiltros(Cuenta $u, string $tipo, array $f): array
    {
        $o = $this->opciones($u);
        $nombre = ['q' => 'Búsqueda', 'folio' => 'Folio', 'convocatoria' => 'Convocatoria', 'institucion' => 'Institución', 'zona' => 'Zona', 'area' => 'Área de conocimiento', 'tipo_tramite' => 'Trámite',
            'articulo' => 'Artículo', 'tipo_personal' => 'Tipo de personal', 'certificacion' => 'Organismo de certificación', 'estado' => 'Estado general', 'situacion' => 'Situación del registro',
            'estado_evaluacion' => 'Estado de la evaluación', 'resultado' => 'Resultado', 'fecha_desde' => 'Fecha desde', 'fecha_hasta' => 'Fecha hasta'];
        $cat = ['convocatoria' => 'convocatorias', 'institucion' => 'instituciones', 'zona' => 'zonas', 'area' => 'areas', 'tipo_tramite' => 'tramites', 'articulo' => 'articulos', 'tipo_personal' => 'tipos_personal',
            'estado' => 'estados', 'situacion' => 'situaciones', 'estado_evaluacion' => 'estados_evaluacion', 'resultado' => 'resultados'];
        $r = [];
        foreach (self::FILTROS_POR_TIPO[$tipo] as $k) {
            if (!isset($f[$k])) {
                continue;
            }
            $v = (string) $f[$k];
            if (isset($cat[$k])) {
                $v = (string) (collect($o[$cat[$k]])->firstWhere('valor', (string) $f[$k])['etiqueta'] ?? $v);
            }
            $r[] = [$nombre[$k], $v];
        }

        return $r;
    }
}
