<?php

namespace App\Services\Anfeca;

/**
 * OBS-028. Normalización de nombres y apellidos de NUEVOS solicitantes al formato de nombre propio.
 *  - Unicode/UTF-8: conserva acentos, diéresis y Ñ.
 *  - Quita espacios al inicio y al final y reduce los repetidos a uno.
 *  - Partículas en minúscula salvo al inicio del campo: de, del, la, las, los, y, e, da, das, do, dos, van, von, der.
 *    «DE LA CRUZ» → «De la Cruz»; «DEL RÍO» → «Del Río»; «MARÍA DE LOS ÁNGELES» → «María de los Ángeles».
 *  - Guiones y apóstrofos legítimos: «PÉREZ-GARCÍA» → «Pérez-García», «O'BRIEN» → «O'Brien», «D'ARTAGNAN» → «D'Artagnan».
 *  - Rechaza números y caracteres que no forman parte de un nombre propio (validación con PATRON).
 * No redistribuye información entre nombre(s), primer y segundo apellido. No se aplica al histórico ni a personas ya
 * registradas: solo a la captura nueva.
 */
final class NombrePropio
{
    /** Letras Unicode (con marcas combinantes), separadas por un espacio, guion o apóstrofo; sin dígitos ni símbolos. */
    public const PATRON = "/^\\p{L}[\\p{L}\\p{M}]*(?:(?: |-|'|’)\\p{L}[\\p{L}\\p{M}]*)*$/u";

    private const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'y', 'e', 'da', 'das', 'do', 'dos', 'van', 'von', 'der', 'di'];

    public static function espacios(?string $valor): string
    {
        $valor = (string) $valor;
        $valor = preg_replace('/[\h\v]+/u', ' ', $valor) ?? $valor;
        $valor = preg_replace("/\\s*([-'’])\\s*/u", '$1', trim($valor)) ?? $valor;

        // Forma compuesta (NFC) si la extensión intl está disponible: «é» capturada como e + acento combinante.
        return class_exists(\Normalizer::class) && !\Normalizer::isNormalized($valor)
            ? (\Normalizer::normalize($valor, \Normalizer::FORM_C) ?: $valor) : $valor;
    }

    public const PATRON_CAPTURA = "~^(?=.*\p{L})[\p{L}\p{M}\p{N} .,'’()/&–—-]+$~uD";

    public static function normalizarCaptura(string $valor): string
    {
        $siglas = 'ANFECA|UNAM|IPN|UAM|UACM|UANL|UABC|BUAP|SEP|CONAHCYT|IMSS|ISSSTE|TIC|TI|IA|MBA|ISO';

        $texto = preg_replace_callback('~ (?:(?:En|Para|Con|Por))(?= |$)~u', fn ($m) => mb_strtolower($m[0]), self::normalizar($valor));

        return preg_replace_callback("~(?<![\p{L}\p{N}])(?:$siglas)(?![\p{L}\p{N}])~iu",
            fn ($m) => mb_strtoupper($m[0]), $texto);
    }

    public static function normalizar(?string $valor): string
    {
        $valor = self::espacios($valor);
        if ($valor === '') {
            return '';
        }
        $palabras = explode(' ', mb_strtolower($valor, 'UTF-8'));
        foreach ($palabras as $i => $palabra) {
            if ($i > 0 && in_array($palabra, self::PARTICULAS, true)) {
                continue;
            }
            // Cada segmento separado por guion o apóstrofo inicia con mayúscula (Pérez-García, O'Brien).
            $palabras[$i] = preg_replace_callback("/(^|[-'’])(\\p{L})/u",
                fn ($m) => $m[1].mb_strtoupper($m[2], 'UTF-8'), $palabra) ?? $palabra;
        }

        return implode(' ', $palabras);
    }

    public static function valido(?string $valor): bool
    {
        $valor = self::espacios($valor);

        return $valor !== '' && preg_match(self::PATRON, $valor) === 1;
    }
}
