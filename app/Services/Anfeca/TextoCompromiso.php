<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Carbon;

/**
 * H-026. Texto del «Compromiso de entrega de documentación» (pantalla, consulta y acuse).
 *  - Texto vigente en dos párrafos con la fecha límite FIJA autorizada (AUD-003): 26/02/2027. No se toma de la tabla
 *    convocatoria ni de una variable de entorno.
 *  - El modelo no guarda la versión del texto aceptado (sin tablas ni columnas nuevas). Para no reescribir evidencias,
 *    si se configura anfeca_8088.compromiso.vigente_desde, las aceptaciones anteriores a esa fecha muestran el texto
 *    anterior. Sin esa fecha, todas las consultas muestran el texto vigente (limitación documentada).
 */
final class TextoCompromiso
{
    public const ANTERIOR = 'Para completar su solicitud, deberá entregar las fotografías indicadas en la convocatoria y el comprobante de pago original.';

    public const PARRAFO_VIGENTE = 'Para completar su solicitud, deberá entregar las fotografías y el comprobante de pago conforme a lo estipulado en la convocatoria.';

    /** AUD-003: fecha límite autorizada, texto fijo. */
    public const FECHA_LIMITE = '26/02/2027';

    public static function fechaLimite(): string
    {
        return self::FECHA_LIMITE;
    }

    /** @return array{vigente: bool, parrafos: list<string>, fecha_limite: ?string} */
    public static function para(?Carbon $aceptadoEn = null): array
    {
        $desde = config('anfeca_8088.compromiso.vigente_desde');
        if ($aceptadoEn !== null && filled($desde) && $aceptadoEn->lt(Carbon::parse($desde, Convocatorias::ZONA))) {
            return ['vigente' => false, 'parrafos' => [self::ANTERIOR], 'fecha_limite' => null];
        }

        return ['vigente' => true, 'parrafos' => [self::PARRAFO_VIGENTE], 'fecha_limite' => self::fechaLimite()];
    }
}
