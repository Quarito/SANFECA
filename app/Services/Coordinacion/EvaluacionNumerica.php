<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\Tramites;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Evaluación académica NUMÉRICA (Fase 14 · H-07, H-08, H-09, H-14, H-15).
 *
 * Reglas (confirmadas por la responsable del desarrollo; no se inventan escalas ni folios):
 *   - la puntuación es un ENTERO sin signo; mínimo aprobatorio 2 000 (config anfeca_coordinacion.evaluacion.minimo);
 *   - resultado AUTOMÁTICO: sin puntuación → Pendiente; < 2 000 → No aprobado; ≥ 2 000 → Aprobado (nunca se selecciona);
 *   - máximo 5 000 (referencia documental ANFECA 2026; configurable y pendiente de verificarse contra la convocatoria vigente);
 *   - se persiste ÚNICAMENTE en EVALUACION (eval_puntuacion, fecha y hora); no se crean columnas «aprobado/resultado»,
 *     no se genera folio de evaluación (regla institucional pendiente), ni dictamen (TIPO_DICTAMEN vacío), ni certificado.
 *   - solo expedientes ENVIADOS, con entrega integral (CO + recepción física) y documentación electrónica completa,
 *     dentro del alcance del usuario; se comprueba de nuevo al guardar con la solicitud bloqueada (FOR UPDATE).
 *   - una evaluación registrada NO se modifica en silencio: la corrección requiere un procedimiento autorizado (pendiente).
 */
final class EvaluacionNumerica
{
    public function __construct(
        private readonly RecepcionDocumental $recepcion,
        private readonly ConsultaSolicitudes $consulta,
        private readonly DocumentosAplicables $documentos,
        private readonly Tramites $tramites,
    ) {
    }

    /**
     * Primera vez y refrendo NORMAL requieren puntuación; el refrendo por artículos 13/14 tiene su evaluación con puntuación NULL
     * (sin aprobación ficticia). Un refrendo sin datos de refrendo no puede evaluarse.
     */
    public static function requierePuntuacion(\App\Services\Anfeca\SolicitudVista $modelo): bool
    {
        return $modelo->tipo_tramite === 'inicial'
            || ($modelo->tipo_tramite === 'refrendo' && $modelo->datosRefrendo !== null && !\App\Services\Anfeca\RequisitosArticulo::marcado($modelo));
    }

    public static function minimo(): int
    {
        return (int) config('anfeca_coordinacion.evaluacion.minimo', 2000);
    }

    public static function maximo(): int
    {
        return (int) config('anfeca_coordinacion.evaluacion.maximo', 5000);
    }

    /** Resultado derivado de la puntuación (nunca capturado). */
    public static function resultado(?int $puntuacion): string
    {
        return match (true) {
            $puntuacion === null => 'Pendiente',
            $puntuacion < self::minimo() => 'No aprobado',
            default => 'Aprobado',
        };
    }

    /**
     * Valida la cadena recibida SIN transformarla: solo dígitos (0 o entero sin ceros a la izquierda), dentro del rango.
     *
     * @throws ValidationException
     */
    public static function validar(mixed $valor): int
    {
        $texto = is_string($valor) ? $valor : (is_int($valor) ? (string) $valor : '');
        $error = null;
        if ($texto === '' || trim($texto) !== $texto) {
            $error = 'Capture la puntuación (número entero).';
        } elseif (!preg_match('/^(0|[1-9][0-9]{0,6})$/D', $texto)) {
            $error = 'La puntuación debe ser un número entero, sin signo, decimales, letras, separadores ni notación científica.';
        } elseif ((int) $texto > self::maximo()) {
            $error = 'La puntuación no puede exceder '.number_format(self::maximo()).' puntos.';
        }
        if ($error !== null) {
            throw ValidationException::withMessages(['puntuacion' => [$error]]);
        }

        return (int) $texto;
    }

    /** ¿La documentación ELECTRÓNICA aplicable sigue completa? (no se asume por la sola recepción física). */
    public function documentacionElectronicaCompleta(int $solicitudId): bool
    {
        return $this->documentos->integridadElectronica($solicitudId)['completa'];
    }

    /** Elegibilidad de UN expediente: enviado, entrega integral, sin inconsistencias y dentro del alcance. */
    public function elegible(Cuenta $usuario, int $solicitudId): bool
    {
        $base = $this->consulta->base($usuario)->where('s.id', $solicitudId)->where('s.estado', 'enviado');
        $this->recepcion->filtrarCompletas($base);

        return $base->exists() && $this->documentacionElectronicaCompleta($solicitudId);
    }

    /**
     * Registra la evaluación (una sola por solicitud). Devuelve la fila RECARGADA desde PostgreSQL.
     *
     * @return array{id:int,solicitud:int,puntuacion:int,resultado:string,fecha:string,hora:string}
     */
    public function registrar(Cuenta $usuario, int $solicitudId, mixed $valor): array
    {
        $this->recepcion->autorizar($usuario);

        DB::transaction(function () use ($usuario, $solicitudId, $valor) {
            // Bloquea la solicitud: evita evaluaciones duplicadas por concurrencia y cambios intermedios.
            $fila = DB::table('solicitud')->where('soli_id_solicitud', $solicitudId)->lockForUpdate()->first();
            abort_if($fila === null || !$this->consulta->permite($usuario, $solicitudId), 404);
            abort_unless($this->elegible($usuario, $solicitudId), 409,
                'El expediente no es elegible para evaluación (requiere envío, entrega integral y documentación completa).');
            abort_if(DB::table('evaluacion')->where('eval_id_solicitud', $solicitudId)->exists(), 409,
                'La solicitud ya cuenta con una evaluación registrada. Su corrección requiere un procedimiento autorizado.');

            $modelo = $this->tramites->porId($solicitudId);
            abort_if($modelo === null || ($modelo->tipo_tramite === 'refrendo' && ($modelo->datosRefrendo === null
                || \App\Services\Anfeca\RequisitosArticulo::incisoPendiente($modelo))), 409, 'Los datos de refrendo o artículo están incompletos.');
            $requiere = self::requierePuntuacion($modelo);
            abort_if(!$requiere && $valor !== null && $valor !== '', 422, 'El refrendo por artículo 13/14 no lleva puntuación.');
            $puntuacion = $requiere ? self::validar($valor) : null;

            $ahora = now(Tramites::ZONA);
            DB::table('evaluacion')->insert([
                'eval_id_solicitud' => $solicitudId,
                'eval_puntuacion' => $puntuacion,   // NULL en artículos 13/14 (evaluación sin puntuación)
                'eval_fecha_evaluacion' => $ahora->toDateString(),
                'eval_hora_evaluacion' => $ahora->format('H:i:s'),
            ]);
        });

        return $this->cargar($solicitudId);
    }

    /** @return array{id:int,solicitud:int,puntuacion:?int,resultado:string,fecha:string,hora:string} */
    public function cargar(int $solicitudId): array
    {
        $e = DB::table('evaluacion')->where('eval_id_solicitud', $solicitudId)->orderBy('eval_id_evaluacion')->first();
        abort_if($e === null, 404);

        $puntos = $e->eval_puntuacion === null ? null : (int) $e->eval_puntuacion;

        return [
            'id' => (int) $e->eval_id_evaluacion,
            'solicitud' => $solicitudId,
            'puntuacion' => $puntos,
            // Sin puntuación (artículos 13/14) no se aprueba ni reprueba: queda pendiente de dictamen (que NO se genera aquí).
            'resultado' => $puntos === null ? 'Pendiente de dictamen' : self::resultado($puntos),
            'fecha' => (string) $e->eval_fecha_evaluacion,
            'hora' => substr((string) $e->eval_hora_evaluacion, 0, 5),
        ];
    }
}
