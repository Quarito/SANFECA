<?php

namespace App\Services\Anfeca;

use RuntimeException;

/**
 * Almacenamiento privado auxiliar PROVISIONAL (fuera de public).
 *
 * Servicio desacoplado y sustituible: quien lo use solo conoce leer/escribir/bloquear/listar sobre rutas relativas
 * validadas. Escritura atómica (archivo temporal + fsync + rename) y bloqueo por archivo (flock). No guarda
 * credenciales ni CURP/RFC; los llamadores son responsables de no incluirlos.
 */
final class AlmacenPrivado
{
    private function base(): string
    {
        $base = rtrim((string) config('anfeca_8088.almacen_privado'), '/');

        if ($base === '') {
            throw new RuntimeException('ALMACEN PRIVADO NO CONFIGURADO');
        }

        return $base;
    }

    public function ruta(string $relativa): string
    {
        if (
            !preg_match('#^[a-z0-9][a-z0-9._-]*(/[a-z0-9][a-z0-9._-]*)*$#D', $relativa)
            || str_contains($relativa, '..')
        ) {
            throw new RuntimeException('RUTA PRIVADA INVALIDA');
        }

        return $this->base().'/'.$relativa;
    }

    private function asegurarDirectorio(string $directorio): void
    {
        if (!is_dir($directorio) && !@mkdir($directorio, 0750, true) && !is_dir($directorio)) {
            throw new RuntimeException('NO SE PUDO CREAR EL ALMACEN PRIVADO');
        }
    }

    public function existe(string $relativa): bool
    {
        return is_file($this->ruta($relativa));
    }

    public function leer(string $relativa): ?array
    {
        $ruta = $this->ruta($relativa);

        if (!is_file($ruta)) {
            return null;
        }

        $contenido = @file_get_contents($ruta);

        if ($contenido === false) {
            throw new RuntimeException('NO SE PUDO LEER EL ALMACEN PRIVADO');
        }

        try {
            $datos = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Datos corruptos: nunca se interpretan ni se sobrescriben en silencio; el llamador decide (conservador).
            throw new RuntimeException('DATOS PRIVADOS CORRUPTOS: '.$relativa);
        }

        return is_array($datos) ? $datos : null;
    }

    /** Escritura atómica: o queda el contenido anterior o el nuevo completo, nunca uno parcial. */
    public function escribir(string $relativa, array $datos): void
    {
        $ruta = $this->ruta($relativa);
        $this->asegurarDirectorio(dirname($ruta));

        $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $temporal = $ruta.'.'.bin2hex(random_bytes(6)).'.tmp';

        $f = @fopen($temporal, 'xb');

        if ($f === false) {
            throw new RuntimeException('NO SE PUDO ESCRIBIR EN EL ALMACEN PRIVADO');
        }

        try {
            if (fwrite($f, $json) !== strlen($json) || !fflush($f)) {
                throw new RuntimeException('ESCRITURA PRIVADA INCOMPLETA');
            }

            // H-20: la durabilidad se VERIFICA (antes el resultado de fsync se ignoraba). Sin fsync exitoso no se publica el archivo.
            if (!function_exists('fsync') || !fsync($f)) {
                throw new RuntimeException('NO SE PUDO GARANTIZAR LA DURABILIDAD DE LA ESCRITURA PRIVADA');
            }
        } catch (\Throwable $e) {
            fclose($f);
            @unlink($temporal);
            throw $e;
        }

        fclose($f);
        @chmod($temporal, 0640);

        if (!@rename($temporal, $ruta)) {
            @unlink($temporal);
            throw new RuntimeException('NO SE PUDO CONFIRMAR LA ESCRITURA PRIVADA');
        }

        $this->sincronizarDirectorio(dirname($ruta));
    }

    /** fsync del directorio para que el rename sea durable ante un corte de energía (si el sistema lo permite). */
    private function sincronizarDirectorio(string $directorio): void
    {
        $d = @fopen($directorio, 'rb');

        if ($d !== false) {
            if (function_exists('fsync')) {
                @fsync($d);
            }
            fclose($d);
        }
    }

    /** Ejecuta $accion con bloqueo exclusivo asociado a la ruta (serializa lectura-modificación-escritura). */
    public function bloqueado(string $relativa, callable $accion): mixed
    {
        $ruta = $this->ruta($relativa).'.lock';
        $this->asegurarDirectorio(dirname($ruta));

        $f = @fopen($ruta, 'c');

        if ($f === false || !flock($f, LOCK_EX)) {
            throw new RuntimeException('NO SE PUDO BLOQUEAR EL ALMACEN PRIVADO');
        }

        try {
            return $accion();
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
    }

    /** Renombra de forma atómica dentro del almacén (misma partición). */
    public function renombrar(string $desde, string $hasta): void
    {
        if (!@rename($this->ruta($desde), $this->ruta($hasta))) {
            throw new RuntimeException('NO SE PUDO RENOMBRAR EN EL ALMACEN PRIVADO');
        }
    }

    public function eliminar(string $relativa): void
    {
        $ruta = $this->ruta($relativa);

        if (is_file($ruta) && !@unlink($ruta)) {
            throw new RuntimeException('NO SE PUDO ELIMINAR DEL ALMACEN PRIVADO');
        }
    }

    /** @return list<string> rutas relativas bajo $directorio cuyo nombre cumple $patron (fnmatch). */
    public function listar(string $directorio, string $patron = '*'): array
    {
        $absoluta = $this->ruta($directorio);

        if (!is_dir($absoluta)) {
            return [];
        }

        $resultado = [];

        foreach (scandir($absoluta) ?: [] as $nombre) {
            if ($nombre[0] !== '.' && is_file($absoluta.'/'.$nombre) && fnmatch($patron, $nombre)) {
                $resultado[] = $directorio.'/'.$nombre;
            }
        }

        sort($resultado);

        return $resultado;
    }
}
