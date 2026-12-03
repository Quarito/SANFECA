<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ACUSE-006.3.
 *
 * Orden obligatorio:
 * 1. Persona.
 * 2. Bloqueo consultivo de la solicitud.
 * 3. Fila de solicitud.
 * 4. Almacenamiento de versiones.
 */
final class BloqueoAcuse
{
    private const ESPACIO = 1062027;

    public static function adquirir(
        int $solicitud
    ): void {

        if (
            $solicitud < 1
            || $solicitud > 2147483647
        ) {

            throw new RuntimeException(
                'Identificador de solicitud no valido.'
            );
        }

        if (DB::transactionLevel() < 1) {

            throw new RuntimeException(
                'El bloqueo requiere una transaccion.'
            );
        }

        DB::selectOne(
            'SELECT pg_advisory_xact_lock(
                CAST(? AS integer),
                CAST(? AS integer)
            )',
            [
                self::ESPACIO,
                $solicitud,
            ]
        );
    }
}
