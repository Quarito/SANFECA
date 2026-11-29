<?php

namespace App\Services\Anfeca;

final class NombreParaMostrar
{
    /** Capitaliza nombres uniformes en altas o en mayúsculas. Conserva grafías mixtas registradas. */
    public static function persona(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $valor = trim($valor);

        return self::de($valor === mb_strtolower($valor) ? mb_strtoupper($valor) : $valor);
    }

    /** La transformación se limita a textos íntegramente en mayúsculas. */
    public static function de(?string $valor): ?string
    {
        if ($valor === null || $valor !== mb_strtoupper($valor)) {
            return $valor;
        }

        $siglas = ['ANFECA', 'CACECA', 'CACSLA', 'ANUIES', 'UNAM', 'IPN', 'UAM', 'UANL', 'UAEM', 'UVM', 'UADY', 'UACJ', 'UABC', 'ITESM', 'ITAM', 'PAES', 'PTC', 'PMT', 'MBA', 'TI', 'TIC', 'TICS', 'CDMX', 'UNESCO', 'OCDE'];
        $nexos = ['a', 'al', 'con', 'de', 'del', 'e', 'el', 'en', 'la', 'las', 'los', 'o', 'para', 'por', 'u', 'y'];
        $primera = true;

        return preg_replace_callback('/[\p{L}\p{M}\p{N}]+(?:[.-][\p{L}\p{M}\p{N}]+)*/u', function ($coincidencia) use (&$primera, $siglas, $nexos) {
            $palabra = $coincidencia[0];
            $inicial = $primera;
            $primera = false;
            if (in_array($palabra, $siglas, true) || preg_match('/[0-9]|^[IVXLCDM]{1,5}$|^(?:\p{L}\.)+\p{L}$/u', $palabra)) {
                return $palabra;
            }

            $minuscula = mb_strtolower($palabra);

            return !$inicial && in_array($minuscula, $nexos, true) ? $minuscula : mb_convert_case($minuscula, MB_CASE_TITLE);
        }, $valor);
    }
}
