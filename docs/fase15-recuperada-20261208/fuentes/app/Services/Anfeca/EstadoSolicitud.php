<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Facades\DB;

final class EstadoSolicitud
{
    public const BORRADOR = 7;
    public const ENVIADO = 8;
    public const COMPLETADO = 9;

    public const ETIQUETAS = [
        self::BORRADOR => 'En borrador',
        self::ENVIADO => 'Enviado',
        self::COMPLETADO => 'Completado',
    ];

    /**
     * Estado general de la solicitud en todo ANFECA.
     *
     * No modifica registros, autorizaciones ni eventos.
     */
    public static function resolver(
        bool $enviada,
        bool $integridadElectronica = false,
        bool $recepcionFisica = false,
        bool $eventoCompletado = false
    ): array {

        $id = match (true) {
            !$enviada => self::BORRADOR,

            $integridadElectronica
                && $recepcionFisica
                && $eventoCompletado => self::COMPLETADO,

            default => self::ENVIADO,
        };

        return [
            'id' => $id,
            'clave' => match ($id) {
                self::BORRADOR => 'borrador',
                self::ENVIADO => 'enviado',
                self::COMPLETADO => 'completado',
            },
            'etiqueta' => self::ETIQUETAS[$id],
        ];
    }

    /**
     * Reconoce el envio historico por su evento EN.
     * No depende exclusivamente de los IDs 3 u 8.
     */
    public function enviada(int $solicitud): bool
    {
        return DB::table('estado_solicitud')
            ->where('esso_id_solicitud', $solicitud)
            ->where('esso_siglas', 'EN')
            ->exists();
    }

    public function eventoCompletado(
        int $solicitud
    ): bool {

        return DB::table('estado_solicitud')
            ->where('esso_id_solicitud', $solicitud)
            ->where('esso_siglas', 'CO')
            ->where('esso_id_c_estado_solicitud', 9)
            ->exists();
    }

    /**
     * Recepcion fisica: un registro por documento,
     * cuyo ultimo estado sea Entregado o Validado.
     */
    public function recepcionFisicaCompleta(
        int $solicitud
    ): bool {

        foreach ([6, 7] as $tipo) {

            $registros = DB::table('solicitud_documento')
                ->where('socu_id_solicitud', $solicitud)
                ->where('socu_id_documento', $tipo)
                ->pluck('socu_id_documentacion');

            if ($registros->count() !== 1) {
                return false;
            }

            $estado = DB::table(
                'estado_solicitud_documento'
            )
                ->where(
                    'esdo_id_documentacion',
                    $registros->first()
                )
                ->orderByDesc('esdo_fecha')
                ->orderByDesc('esdo_hora')
                ->orderByDesc(
                    'esdo_id_estado_solicitud_docume'
                )
                ->value('esdo_id_estado_documento');

            if (!in_array((int) $estado, [1, 3], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Consulta del estado general.
     *
     * El llamador debe comprobar previamente
     * la titularidad o el alcance autorizado.
     */
    public function deSolicitud(int $solicitud): array
    {
        abort_unless(
            DB::table('solicitud')
                ->where('soli_id_solicitud', $solicitud)
                ->exists(),
            404
        );

        if (!$this->enviada($solicitud)) {
            return self::resolver(false);
        }

        $co = $this->eventoCompletado($solicitud);
        $fisica = $this->recepcionFisicaCompleta($solicitud);

        $electronica = $co && $fisica
            && app(
                \App\Services\Coordinacion\DocumentosAplicables::class
            )->integridadElectronica($solicitud)['completa'];

        return self::resolver(
            true,
            $electronica,
            $fisica,
            $co
        );
    }
}
