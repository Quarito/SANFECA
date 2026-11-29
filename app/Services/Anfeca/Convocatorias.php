<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * OBS-027. Disponibilidad de certificaciones y convocatorias determinada por PostgreSQL (fuente única).
 *
 * Modelo físico (sin cambios):
 *   convocatoria.conv_fecha_inicio_registro / conv_fecha_fin_registro  DATE NOT NULL → periodo de registro (inclusivo)
 *   convocatoria.conv_id_tipo_convocatoria → tipo_convocatoria (tico_estado = habilitación, tico_siglas)
 *   convocatoria.conv_id_certificacion → certificacion.certi_nombre (certificación de la convocatoria, si está registrada)
 *   solicitud.soli_id_convocatoria → convocatoria (la convocatoria que corresponde a la solicitud)
 *
 * El modelo NO registra la modalidad (primera vez/refrendo) ni el tipo de personal de una convocatoria. Esas
 * condiciones vienen de config('anfeca_8088.convocatorias_reglas') (asociación aprobada; antes estaba fija en el
 * código). Una convocatoria vigente sin regla, inconsistente, deshabilitada o de una certificación sin soporte
 * funcional NO se ofrece y se reporta en el diagnóstico.
 *
 * La fecha es la del SERVIDOR en la zona institucional (nunca la del navegador). Se compara como fecha (DATE),
 * por lo que el día de inicio y el día de cierre quedan incluidos completos.
 */
final class Convocatorias
{
    public const ZONA = 'America/Mexico_City';

    public const SIN_CONVOCATORIA = 'Actualmente no existe una convocatoria vigente para iniciar su solicitud de certificación. Consulte los periodos de registro establecidos por la ANFECA.';
    public const FUTURA = 'El periodo de registro de esta convocatoria aún no ha iniciado. Consulte las fechas establecidas para realizar su solicitud.';
    public const VENCIDA = 'El periodo de registro de esta convocatoria ha concluido. Por el momento no es posible iniciar una nueva solicitud.';
    public const NO_APLICA = 'No existe una convocatoria vigente aplicable a la modalidad y al tipo de personal académico seleccionados.';
    public const AMBIGUA = 'Existe más de una convocatoria vigente aplicable a su selección. Solicite a la Coordinación la revisión de las convocatorias.';
    public const ENVIO_FUERA_DE_PLAZO = 'El periodo de registro de la convocatoria de su solicitud ha concluido. Su información se conserva, pero no es posible enviarla fuera del plazo.';

    public const PERSONAL = self::NO_APLICA.' Revise el tipo de personal académico.';
    public const MODALIDAD = self::NO_APLICA.' Revise la modalidad del trámite.';
    public const DESHABILITADA = self::SIN_CONVOCATORIA.' La convocatoria está deshabilitada.';

    private ?array $cache = null;

    public function hoy(): string
    {
        return now(self::ZONA)->toDateString();
    }

    /** Todas las convocatorias con su situación calculada para la fecha del servidor. @return list<object> */
    public function todas(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $hoy = $this->hoy();
        $soportadas = array_map('strtoupper', (array) config('anfeca_8088.certificaciones_soportadas', []));
        $conocidas = array_map('strtoupper', array_keys((array) config('anfeca_8088.certificaciones')));
        $reglas = (array) config('anfeca_8088.convocatorias_reglas', []);
        $filas = DB::table('convocatoria as c')
            ->leftJoin('tipo_convocatoria as tc', 'tc.tico_id_tipo_convocatoria', '=', 'c.conv_id_tipo_convocatoria')
            ->leftJoin('certificacion as ce', 'ce.certi_id_certificacion', '=', 'c.conv_id_certificacion')
            ->orderBy('c.conv_fecha_inicio_registro')->orderBy('c.conv_id_convocatoria')
            ->get(['c.conv_id_convocatoria as id', 'c.conv_nombre as nombre', 'c.conv_anio as anio',
                'c.conv_fecha_inicio_registro as inicio', 'c.conv_fecha_fin_registro as fin',
                'tc.tico_id_tipo_convocatoria as tipo', 'tc.tico_siglas as siglas', 'tc.tico_estado as estado',
                'tc.tico_tipo_convocatoria as tipo_descripcion', 'ce.certi_nombre as certificacion_bd']);

        $resultado = [];
        foreach ($filas as $f) {
            $regla = $reglas[(int) $f->id] ?? null;
            // Precedencia: 1) certificacion (conv_id_certificacion), registro institucional explícito; 2) asociación
            // aprobada (regla); 3) tipo_convocatoria.tico_siglas. Una contradicción entre 1 y 2 inhabilita la
            // convocatoria; la de las siglas con la regla solo se reporta (discrepancia_siglas).
            $deBd = self::certificacionDe($f->certificacion_bd, $conocidas);
            $deSiglas = self::certificacionDe($f->siglas, $conocidas);
            $deRegla = isset($regla['certificacion']) ? strtoupper($regla['certificacion']) : null;
            $certificacion = $deBd ?? $deRegla ?? $deSiglas;
            $inicio = $f->inicio !== null ? substr((string) $f->inicio, 0, 10) : null;
            $fin = $f->fin !== null ? substr((string) $f->fin, 0, 10) : null;
            $situacion = match (true) {
                $inicio === null || $fin === null || $inicio > $fin => 'inconsistente',
                $deBd !== null && $deRegla !== null && $deBd !== $deRegla => 'inconsistente',
                strtoupper(trim((string) $f->estado)) !== 'ACT' => 'deshabilitada',
                $certificacion === null => 'sin_certificacion',
                !in_array($certificacion, $soportadas, true) => 'no_soportada',
                $regla === null => 'sin_regla',
                $hoy < $inicio => 'futura',
                $hoy > $fin => 'vencida',
                default => 'vigente',
            };
            $resultado[] = (object) [
                'id' => (int) $f->id, 'nombre' => (string) $f->nombre, 'anio' => $f->anio !== null ? (int) $f->anio : null,
                'inicio' => $inicio, 'fin' => $fin, 'tipo' => $f->tipo !== null ? (int) $f->tipo : null,
                'certificacion' => $certificacion, 'situacion' => $situacion,
                'siglas' => $f->siglas, 'discrepancia_siglas' => $deSiglas !== null && $certificacion !== null && $deSiglas !== $certificacion,
                'tramites' => array_values((array) ($regla['tramites'] ?? [])),
                'tipos_personal' => array_map('intval', (array) ($regla['tipos_personal'] ?? [])),
            ];
        }

        return $this->cache = $resultado;
    }

    public function olvidar(): void
    {
        $this->cache = null;
    }

    private static function certificacionDe(?string $texto, array $conocidas): ?string
    {
        $t = strtoupper(trim((string) $texto));
        if ($t === '') {
            return null;
        }
        foreach ($conocidas as $c) {
            if ($t === $c || preg_match('/\b'.preg_quote($c, '/').'\b/u', $t)) {
                return $c;
            }
        }

        return null;
    }

    /** Certificaciones con al menos una convocatoria vigente y aplicable, en orden de configuración. @return list<string> */
    public function certificacionesDisponibles(): array
    {
        $vigentes = array_unique(array_map(fn ($c) => $c->certificacion, array_filter($this->todas(), fn ($c) => $c->situacion === 'vigente')));

        return array_values(array_filter(array_map('strtoupper', array_keys((array) config('anfeca_8088.certificaciones'))),
            fn ($c) => in_array($c, $vigentes, true)));
    }

    public function aviso(string $mensaje, ?object $convocatoria = null): array
    {
        [$tipo, $titulo] = match ($mensaje) {
            self::FUTURA => ['futura', 'El registro abre próximamente'],
            self::VENCIDA => ['vencida', 'El periodo de registro terminó'],
            self::DESHABILITADA => ['deshabilitada', 'Convocatoria deshabilitada'],
            self::PERSONAL => ['personal', 'Tipo de personal incompatible'],
            self::MODALIDAD => ['modalidad', 'Modalidad de trámite incompatible'],
            self::AMBIGUA => ['ambigua', 'Hay más de una convocatoria aplicable'],
            self::ENVIO_FUERA_DE_PLAZO => ['envio', 'El envío está fuera del periodo autorizado'],
            default => ['sin_vigente', 'Sin convocatoria vigente'],
        };

        if (!$convocatoria && in_array($mensaje, [self::FUTURA, self::VENCIDA, self::DESHABILITADA], true)) {
            $situacion = $mensaje === self::FUTURA ? 'futura' : ($mensaje === self::VENCIDA ? 'vencida' : 'deshabilitada');
            $coincidencias = array_values(array_filter($this->todas(), fn ($fila) => $fila->situacion === $situacion));
            $convocatoria = $situacion === 'vencida' ? end($coincidencias) ?: null : ($coincidencias[0] ?? null);
        }

        return compact('tipo', 'titulo', 'mensaje') + [
            'inicio' => $convocatoria?->inicio,
            'fin' => $convocatoria?->fin,
        ];
    }

    public function avisoBorrador(SolicitudVista $solicitud, bool $paraEnvio = false): ?array
    {
        $convocatoria = collect($this->todas())->firstWhere('id', (int) $solicitud->convocatoria_id);
        $mensaje = match ($convocatoria?->situacion) {
            'vigente' => null,
            'futura' => self::FUTURA,
            'vencida' => $paraEnvio ? self::ENVIO_FUERA_DE_PLAZO : self::VENCIDA,
            'deshabilitada' => self::DESHABILITADA,
            default => self::SIN_CONVOCATORIA,
        };

        return $mensaje === null ? null : $this->aviso($mensaje, $convocatoria);
    }

    /**
     * Estado para la pantalla Certificación: opciones, convocatorias vigentes con sus fechas y, si no hay ninguna,
     * el mensaje institucional (futura, vencida o sin convocatoria) con fechas recuperadas de PostgreSQL.
     */
    public function estadoPantalla(): array
    {
        $soportadas = array_filter($this->todas(), fn ($c) => !in_array($c->situacion, ['inconsistente', 'deshabilitada', 'sin_certificacion', 'no_soportada', 'sin_regla'], true));
        $vigentes = array_values(array_filter($soportadas, fn ($c) => $c->situacion === 'vigente'));
        $futuras = array_values(array_filter($soportadas, fn ($c) => $c->situacion === 'futura'));
        $vencidas = array_values(array_filter($soportadas, fn ($c) => $c->situacion === 'vencida'));
        $mensaje = null;
        $proxima = null;
        if ($vigentes === []) {
            if ($futuras !== []) {
                $mensaje = self::FUTURA;
                $proxima = $futuras[0];
            } elseif ($vencidas !== []) {
                $mensaje = self::VENCIDA;
            } else {
                $mensaje = collect($this->todas())->contains('situacion', 'deshabilitada') ? self::DESHABILITADA : self::SIN_CONVOCATORIA;
            }
        }
        $vista = fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre, 'certificacion' => $c->certificacion,
            'inicio' => $c->inicio, 'fin' => $c->fin, 'tramites' => $c->tramites, 'tipos_personal' => $c->tipos_personal];

        return [
            'certificaciones' => $this->certificacionesDisponibles(),
            'vigentes' => array_map($vista, $vigentes),
            'mensaje' => $mensaje,
            'aviso' => $mensaje ? $this->aviso($mensaje, $proxima) : null,
            'proxima' => $proxima ? $vista($proxima) : null,
            'puede_iniciar' => $vigentes !== [],
        ];
    }

    /**
     * Convocatoria que corresponde a un trámite NUEVO (se determina en el servidor; nunca se recibe del navegador).
     * Lanza ValidationException con el mensaje institucional si no hay una y solo una aplicable y vigente.
     */
    public function aplicable(string $certificacion, int $tipoPersonal, bool $refrendo): int
    {
        $certificacion = strtoupper($certificacion);
        $tramite = $refrendo ? 'refrendo' : 'inicial';
        $deCertificacion = array_filter($this->todas(), fn ($c) => $c->certificacion === $certificacion);
        $aplican = array_filter($deCertificacion, fn ($c) => in_array($tramite, $c->tramites, true) && in_array($tipoPersonal, $c->tipos_personal, true));
        $vigentes = array_values(array_filter($aplican, fn ($c) => $c->situacion === 'vigente'));
        if (count($vigentes) === 1) {
            return $vigentes[0]->id;
        }
        if (count($vigentes) > 1) {
            report(new \RuntimeException('OBS-027: convocatorias vigentes ambiguas '.implode(',', array_map(fn ($c) => $c->id, $vigentes))));
            throw ValidationException::withMessages(['certificacion' => self::AMBIGUA]);
        }
        $situaciones = array_map(fn ($c) => $c->situacion, $aplican);
        $mensaje = match (true) {
            in_array('futura', $situaciones, true) => self::FUTURA,
            in_array('vencida', $situaciones, true) => self::VENCIDA,
            $this->certificacionesDisponibles() === [] => self::SIN_CONVOCATORIA,
            collect($deCertificacion)->contains(fn ($c) => $c->situacion === 'vigente'
                && in_array($tramite, $c->tramites, true)) => self::PERSONAL,
            default => self::MODALIDAD,
        };
        throw ValidationException::withMessages([(in_array($mensaje, [self::PERSONAL, self::MODALIDAD], true) ? 'tipo_personal' : 'certificacion') => $mensaje]);
    }

    /** ¿La convocatoria admite el tipo de personal y la modalidad (para cambios en un borrador)? */
    public function admite(int $convocatoria, int $tipoPersonal, bool $refrendo): bool
    {
        foreach ($this->todas() as $c) {
            if ($c->id === $convocatoria) {
                return in_array($refrendo ? 'refrendo' : 'inicial', $c->tramites, true) && in_array($tipoPersonal, $c->tipos_personal, true);
            }
        }

        return false;
    }

    /** ¿El periodo de registro de la convocatoria sigue abierto hoy? (envío de borradores). */
    public function registroAbierto(?int $convocatoria): bool
    {
        foreach ($this->todas() as $c) {
            if ($c->id === $convocatoria) {
                return $c->situacion === 'vigente';
            }
        }

        return false;
    }

    /** Expresión SQL de la certificación de una convocatoria (alias c = convocatoria, tc = tipo_convocatoria). */
    public function certificacionSql(): string
    {
        $casos = '';
        foreach ($this->todas() as $c) {
            if ($c->certificacion !== null) {
                $casos .= ' WHEN '.(int) $c->id." THEN '".str_replace("'", "''", $c->certificacion)."'";
            }
        }

        return $casos === '' ? 'tc.tico_siglas' : "CASE c.conv_id_convocatoria{$casos} ELSE tc.tico_siglas END";
    }
}
