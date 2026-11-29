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

    /**
     * H-016. Texto libre de captura (títulos manuales y calle del domicilio): letras Unicode con acentos, diéresis y Ñ,
     * dígitos y los signos propios de un título o de una dirección. Debe contener al menos una letra.
     * Espejo exacto en resources/js/utilidades/nombrePropio.js (PATRON_CAPTURA).
     */
    public const PATRON_CAPTURA = "~^(?=.*\p{L})[\p{L}\p{M}\p{N} .,;:'’()/&#°ºª\"“”–—-]+$~uD";

    /** Siglas institucionales que conservan sus mayúsculas (espejo en nombrePropio.js). */
    public const SIGLAS = ['ANFECA', 'ANUIES', 'CACECA', 'CACSLA', 'UNAM', 'IPN', 'UAM', 'UACM', 'UANL', 'UABC', 'BUAP',
        'UAEM', 'UADY', 'UACJ', 'UVM', 'ITESM', 'ITAM', 'TECNM', 'SEP', 'CONAHCYT', 'CONACYT', 'IMSS', 'ISSSTE', 'CDMX',
        'UNESCO', 'OCDE', 'PAES', 'PTC', 'PMT', 'TIC', 'TICS', 'TI', 'IA', 'MBA', 'ISO', 'SAT', 'INEGI', 'PYME', 'PYMES'];

    /**
     * Preposiciones y conjunciones en minúscula salvo al inicio o al final; los artículos (el, la, los, las) solo después
     * de una preposición: «Maestría en Administración de las Organizaciones», pero «Calle La Paz». Espejo en nombrePropio.js.
     */
    private const ENLACES = ['de', 'del', 'al', 'en', 'para', 'con', 'por', 'sin', 'sobre', 'entre', 'ante', 'bajo',
        'desde', 'hacia', 'hasta', 'según', 'tras', 'y', 'e'];

    private const ARTICULOS = ['el', 'la', 'los', 'las'];

    /** Números romanos de uso común en títulos y domicilios (I a XXXIX). */
    private const ROMANO = '~^X{0,3}(?:IX|IV|V?I{0,3})$~u';

    /** Espacios de captura: un solo espacio, sin espacios al inicio ni al final, forma compuesta NFC. */
    public static function espaciosCaptura(?string $valor): string
    {
        $valor = trim(preg_replace('/[\h\v\x{FEFF}]+/u', ' ', (string) $valor) ?? (string) $valor);

        return class_exists(\Normalizer::class) && !\Normalizer::isNormalized($valor)
            ? (\Normalizer::normalize($valor, \Normalizer::FORM_C) ?: $valor) : $valor;
    }

    /**
     * H-016. «IngeNIERía En Computación» → «Ingeniería en Computación»; «AVENIDA UNIVERSIDAD» → «Avenida Universidad»;
     * «maestría en tic» → «Maestría en TIC»; «sección iii» → «Sección III». No agrega ni quita acentos ni signos.
     */
    public static function normalizarCaptura(?string $valor): string
    {
        $valor = self::espaciosCaptura($valor);
        if ($valor === '') {
            return '';
        }
        $palabras = explode(' ', $valor);
        $ultima = count($palabras) - 1;
        $minusculas = array_map(fn ($p) => mb_strtolower($p, 'UTF-8'), $palabras);
        foreach ($palabras as $i => $palabra) {
            $enlace = $i > 0 && $i < $ultima && (in_array($minusculas[$i], self::ENLACES, true)
                || (in_array($minusculas[$i], self::ARTICULOS, true) && in_array($minusculas[$i - 1], self::ENLACES, true)));
            $palabras[$i] = $enlace ? $minusculas[$i] : (preg_replace_callback('~[\p{L}\p{M}\p{N}]+~u', function ($m) {
                $mayusculas = mb_strtoupper($m[0], 'UTF-8');
                if (in_array($mayusculas, self::SIGLAS, true) || preg_match(self::ROMANO, $mayusculas) === 1) {
                    return $mayusculas;
                }
                $texto = mb_strtolower($m[0], 'UTF-8');

                return mb_strtoupper(mb_substr($texto, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($texto, 1, null, 'UTF-8');
            }, $palabra) ?? $palabra);
        }

        return implode(' ', $palabras);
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
