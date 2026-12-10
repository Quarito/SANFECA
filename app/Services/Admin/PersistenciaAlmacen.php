<?php

namespace App\Services\Admin;

/**
 * UBICACIÓN REAL del almacén privado (OBS-17.2-04, ajuste complementario 1.0.9). Solo lectura.
 *
 * La ruta LÓGICA del almacén puede estar dentro del directorio de la versión (storage/app/private/anfeca) y aun así ser PERSISTENTE: un enlace simbólico a un volumen externo o,
 * como en 8097, un BIND MOUNT de un directorio externo (p. ej. /var/lib/anfeca/8097/private → <versión>/storage/app/private). Por eso no se decide solo por la ruta: se consulta
 * la tabla de montajes del propio proceso (/proc/self/mountinfo, la vista que realmente tiene PHP-FPM) y se distingue:
 *   enlace              el almacén (o un directorio padre dentro de storage) es un enlace simbólico a una ruta externa;
 *   montaje_externo     existe un montaje dedicado cuyo punto de montaje cae dentro del árbol de la versión y contiene al almacén (bind mount o volumen);
 *   fuera_de_version    la ruta física real está fuera del directorio de la versión;
 *   dentro_de_version   sin enlace ni montaje dedicado: una actualización que sustituya el directorio lo perdería;
 *   no_verificable      no se pudo leer la tabla de montajes (no se afirma persistencia ni pérdida).
 */
final class PersistenciaAlmacen
{
    /** @return array{tipo:string,persistente:?bool,detalle:string,montaje:?array{punto:string,raiz:string,sistema:string,fuente:string}} */
    public static function analizar(?string $almacen = null, ?string $base = null, ?string $mountinfo = null): array
    {
        $almacen ??= (string) config('anfeca_8088.almacen_privado');
        $base = rtrim((string) realpath($base ?? base_path()), '/');
        $real = $almacen !== '' ? realpath($almacen) : false;
        if ($real === false) {
            return ['tipo' => 'no_verificable', 'persistente' => null, 'detalle' => 'El almacén privado no existe o no es accesible.', 'montaje' => null];
        }
        $real = rtrim($real, '/');
        // ¿Algún componente de la ruta lógica (dentro de la versión) es un enlace simbólico?
        $acum = rtrim($almacen, '/');
        for ($i = 0; $i < 12 && $acum !== '' && $acum !== '/'; $i++, $acum = dirname($acum)) {
            if (is_link($acum)) {
                return ['tipo' => 'enlace', 'persistente' => true, 'detalle' => 'La ruta lógica es un enlace simbólico hacia un volumen externo.', 'montaje' => null];
            }
        }
        if (!str_starts_with($real.'/', $base.'/')) {
            return ['tipo' => 'fuera_de_version', 'persistente' => true, 'detalle' => 'La ruta física real ('.$real.') está fuera del directorio de la versión.', 'montaje' => null];
        }
        $texto = $mountinfo ?? (is_readable('/proc/self/mountinfo') ? (string) @file_get_contents('/proc/self/mountinfo') : '');
        if (trim($texto) === '') {
            return ['tipo' => 'no_verificable', 'persistente' => null, 'detalle' => 'No se pudo leer /proc/self/mountinfo: no es posible comprobar si el almacén es un montaje externo.', 'montaje' => null];
        }
        $mejor = null;
        foreach (preg_split('/\R/', $texto) as $linea) {
            $partes = explode(' - ', $linea, 2);
            if (count($partes) !== 2) {
                continue;
            }
            $izq = explode(' ', $partes[0]); $der = explode(' ', $partes[1]);
            if (count($izq) < 5 || count($der) < 2) {
                continue;
            }
            $punto = rtrim(self::desescapar($izq[4]), '/');
            if ($punto === '' || !($real === $punto || str_starts_with($real.'/', $punto.'/'))) {
                continue;
            }
            if ($mejor === null || strlen($punto) > strlen($mejor['punto'])) {
                $mejor = ['punto' => $punto, 'raiz' => self::desescapar($izq[3]), 'sistema' => $der[0], 'fuente' => $der[1]];
            }
        }
        // Montaje DEDICADO: su punto de montaje cae estrictamente dentro del árbol de la versión (no es el sistema de archivos que contiene toda la versión).
        if ($mejor !== null && str_starts_with($mejor['punto'].'/', $base.'/') && $mejor['punto'] !== $base) {
            return ['tipo' => 'montaje_externo', 'persistente' => true, 'montaje' => $mejor,
                'detalle' => "El almacén reside en un montaje dedicado ({$mejor['punto']}; origen {$mejor['fuente']}:{$mejor['raiz']}; {$mejor['sistema']}): persiste aunque se sustituya el directorio de la versión mientras el montaje esté activo."];
        }

        return ['tipo' => 'dentro_de_version', 'persistente' => false, 'detalle' => 'El almacén está dentro del directorio de la versión, sin enlace ni montaje dedicado.', 'montaje' => null];
    }

    private static function desescapar(string $s): string
    {
        return preg_replace_callback('/\\\\([0-7]{3})/', fn ($m) => chr(octdec($m[1])), $s) ?? $s;
    }
}
