<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\Tramites;
use App\Services\Anfeca\RequisitosArticulo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EvaluacionNumerica
{
    public const MINIMO = 2000;

    public static function requierePuntuacion(
        \App\Services\Anfeca\SolicitudVista $modelo
    ): bool {
        return $modelo->tipo_tramite === 'inicial'
            || (
                $modelo->tipo_tramite === 'refrendo'
                && $modelo->datosRefrendo !== null
                && !RequisitosArticulo::marcado($modelo)
            );
    }

    public function __construct(
        private readonly RecepcionDocumental $recepcion,
        private readonly ConsultaSolicitudes $consulta,
        private readonly DocumentosAplicables $documentos,
        private readonly Tramites $tramites,
    ) {}

    public static function validar(mixed $valor): int
    {
        $texto = is_string($valor)
            ? $valor
            : (is_int($valor) ? (string) $valor : '');

        if (
            !preg_match('/^(0|[1-9][0-9]{0,9})$/D', $texto)
            || (float) $texto > 2147483647
        ) {
            throw ValidationException::withMessages([
                'puntuacion' => [
                    'Capture una puntuacion entera valida.'
                ],
            ]);
        }

        return (int) $texto;
    }

    public static function resultado(?int $puntos): string
    {
        return match (true) {
            $puntos === null => 'Pendiente',
            $puntos >= self::MINIMO => 'Aprobado',
            default => 'No aprobado',
        };
    }

    public function documentacionElectronicaCompleta(
        int $solicitudId
    ): bool {
        return $this->documentos
            ->integridadElectronica($solicitudId)['completa'];
    }

    public function elegible(
        Cuenta $usuario,
        int $solicitudId
    ): bool {
        $base = $this->consulta->base($usuario)
            ->where('s.id', $solicitudId)
            ->where('s.estado', 'enviado');

        $this->recepcion->filtrarCompletas($base);

        return $base->exists()
            && $this->documentacionElectronicaCompleta($solicitudId);
    }

    public function registrar(
        Cuenta $usuario,
        int $solicitudId,
        mixed $valor
    ): array {
        $this->recepcion->autorizar($usuario);
        $this->recepcion->comprobarCatalogos();



        return DB::transaction(function () use (
            $usuario, $solicitudId, $valor
        ) {
            $fila = DB::table('solicitud')
                ->where('soli_id_solicitud', $solicitudId)
                ->lockForUpdate()
                ->first();

            abort_if(
                $fila === null
                || !$this->consulta->permite(
                    $usuario,
                    $solicitudId
                ),
                404
            );

            $modelo = $this->tramites->porId($solicitudId);

            abort_unless(
                $modelo !== null
                && in_array(
                    $modelo->tipo_tramite,
                    ['inicial', 'refrendo'],
                    true
                ),
                409,
                'La modalidad requiere reglas adicionales.'
            );

            abort_unless(
                $this->elegible($usuario, $solicitudId),
                409,
                'El expediente no cumple los requisitos de evaluacion.'
            );

            abort_if(
                DB::table('evaluacion')
                    ->where('eval_id_solicitud', $solicitudId)
                    ->exists(),
                409,
                'La solicitud ya cuenta con evaluacion.'
            );

            abort_if(
                $modelo->tipo_tramite === 'refrendo'
                && (
                    $modelo->datosRefrendo === null
                    || RequisitosArticulo::incisoPendiente($modelo)
                ),
                409,
                'Los datos de refrendo o articulo estan incompletos.'
            );

            $requierePuntuacion =
                self::requierePuntuacion($modelo);

            abort_if(
                !$requierePuntuacion && $valor !== null,
                422,
                'El refrendo por articulo no requiere puntuacion.'
            );

            $puntos = $requierePuntuacion
                ? self::validar($valor)
                : null;

            $ahora = now('America/Mexico_City');

            DB::table('evaluacion')->insert([
                'eval_id_solicitud' => $solicitudId,
                'eval_puntuacion' => $puntos,
                'eval_fecha_evaluacion' => $ahora->toDateString(),
                'eval_hora_evaluacion' => $ahora->format('H:i:s'),
            ]);

            $guardada = DB::table('evaluacion')
                ->where('eval_id_solicitud', $solicitudId)
                ->first();

            abort_unless($guardada !== null, 500);

            return [
                'puntuacion' => $puntos,
                'resultado' => $requierePuntuacion
                    ? self::resultado($puntos)
                    : 'Pendiente de dictamen',
                'fecha' => $guardada->eval_fecha_evaluacion,
                'hora' => $guardada->eval_hora_evaluacion,
            ];
        });
    }
}
