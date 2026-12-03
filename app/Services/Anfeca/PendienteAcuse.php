<?php

namespace App\Services\Anfeca;

use RuntimeException;

/**
 * Registro de recuperacion por solicitud.
 * Debe utilizarse bajo el bloqueo PostgreSQL homologado.
 */
final class PendienteAcuse
{
    private function ruta(int $id): string
    {
        if ($id < 1) {
            throw new RuntimeException(
                'Solicitud no valida.'
            );
        }

        $raiz = storage_path(
            'app/private/anfeca/acuses'
        );

        $carpeta = $raiz.'/solicitud_'.$id;

        foreach ([$raiz, $carpeta] as $directorio) {

            if (is_link($directorio)) {
                throw new RuntimeException(
                    'Directorio no permitido.'
                );
            }

            if (!is_dir($directorio)
                && !@mkdir($directorio, 0700, true)
                && !is_dir($directorio)) {

                throw new RuntimeException(
                    'Almacenamiento no disponible.'
                );
            }
        }

        return $carpeta.'/correccion_pendiente.json';
    }

    public function leer(int $id): ?array
    {
        $ruta = $this->ruta($id);

        if (is_link($ruta)) {
            throw new RuntimeException(
                'Registro pendiente no permitido.'
            );
        }

        if (!file_exists($ruta)) {
            return null;
        }

        $json = file_get_contents($ruta);

        if ($json === false) {
            throw new RuntimeException(
                'No se pudo leer el registro pendiente.'
            );
        }

        $datos = json_decode(
            $json, true, 512, JSON_THROW_ON_ERROR
        );

        if (
            ($datos['solicitud'] ?? null) !== $id
            || !is_int($datos['actor'] ?? null)
            || !is_string($datos['seccion'] ?? null)
            || !preg_match(
                '/^[a-f0-9]{64}$/D',
                $datos['antes'] ?? ''
            )
            || !preg_match(
                '/^[a-f0-9]{64}$/D',
                $datos['despues'] ?? ''
            )
            || $datos['antes'] === $datos['despues']
        ) {
            throw new RuntimeException(
                'Registro pendiente inconsistente.'
            );
        }

        return $datos;
    }

    public function guardar(
        int $id,
        int $actor,
        string $seccion,
        string $antes,
        string $despues
    ): void {

        if ($antes === $despues) {
            return;
        }

        if ($this->leer($id) !== null) {
            throw new RuntimeException(
                'Existe una correccion pendiente.'
            );
        }

        $ruta = $this->ruta($id);

        $temporal = $ruta.'.'
            .bin2hex(random_bytes(16)).'.tmp';

        $json = json_encode(
            [
                'solicitud' => $id,
                'actor' => $actor,
                'seccion' => $seccion,
                'antes' => $antes,
                'despues' => $despues,
                'fecha_registro' =>
                    now('America/Mexico_City')->toIso8601String(),
            ],
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_PRETTY_PRINT
        );

        $flujo = @fopen($temporal, 'xb');

        if ($flujo === false) {
            throw new RuntimeException(
                'No se pudo preparar el registro.'
            );
        }

        try {

            try {

                if (!chmod($temporal, 0600)
                    || fwrite($flujo, $json)
                        !== strlen($json)
                    || !fflush($flujo)
                    || !fsync($flujo)) {

                    throw new RuntimeException(
                        'Escritura pendiente incompleta.'
                    );
                }

            } finally {
                fclose($flujo);
            }

            if (file_exists($ruta)
                || is_link($ruta)
                || !rename($temporal, $ruta)) {

                throw new RuntimeException(
                    'No se pudo registrar la correccion.'
                );
            }

        } finally {

            if (is_file($temporal)) {
                @unlink($temporal);
            }
        }
    }

    public function resolver(int $id): void
    {
        $ruta = $this->ruta($id);

        if (is_link($ruta)) {
            throw new RuntimeException(
                'Registro no permitido.'
            );
        }

        if (file_exists($ruta)
            && !unlink($ruta)) {

            throw new RuntimeException(
                'No se pudo finalizar el registro.'
            );
        }
    }
}
