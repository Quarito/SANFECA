<?php

namespace App\Services\Anfeca;

use RuntimeException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * ACUSE-005.
 * Almacenamiento privado de versiones inmutables.
 * No requiere tablas adicionales ni Dompdf.
 */
final class VersionesAcuse
{
    // ACU-04: revision independiente del formato PDF.
    public const FORMATO_VIGENTE = 'ANFECA-ACU-2027-R02';

    private string $raiz;

    public function __construct(?string $raiz = null)
    {
        $this->raiz = $raiz
            ?? storage_path('app/private/anfeca/acuses');
    }

    private function directorio(string $ruta): void
    {
        if (is_link($ruta)) {
            throw new RuntimeException(
                'Directorio de acuses no permitido.'
            );
        }

        if (!is_dir($ruta)
            && !@mkdir($ruta, 0700, true)
            && !is_dir($ruta)) {

            throw new RuntimeException(
                'Almacenamiento de acuses no disponible.'
            );
        }
    }

    private function carpeta(int $solicitud): string
    {
        if ($solicitud < 1) {
            throw new RuntimeException(
                'Solicitud no valida.'
            );
        }

        return $this->raiz.'/solicitud_'.$solicitud;
    }

    private function validarHuella(string $huella): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $huella)) {
            throw new RuntimeException(
                'Huella de expediente no valida.'
            );
        }
    }

    private function validarPdf(string $pdf): void
    {
        if (!str_starts_with($pdf, '%PDF-')
            || !str_ends_with(rtrim($pdf), '%%EOF')) {

            throw new RuntimeException(
                'El contenido PDF no es valido.'
            );
        }
    }

    private function leerVersion(
        string $ruta,
        int $solicitud,
        int $version
    ): array {

        $meta = $ruta.'/metadatos.json';
        $archivo = $ruta.'/acuse.pdf';

        if (is_link($ruta)
            || is_link($meta)
            || is_link($archivo)
            || !is_file($meta)
            || !is_file($archivo)) {

            throw new RuntimeException(
                'Version de acuse incompleta.'
            );
        }

        $json = file_get_contents($meta);

        if ($json === false) {
            throw new RuntimeException(
                'Metadatos no disponibles.'
            );
        }

        $datos = json_decode(
            $json,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (($datos['solicitud'] ?? null) !== $solicitud
            || ($datos['version'] ?? null) !== $version
            || !is_string($datos['huella_pdf'] ?? null)
            || !is_string(
                $datos['huella_expediente'] ?? null
            )) {

            throw new RuntimeException(
                'Metadatos inconsistentes.'
            );
        }

        $this->validarHuella(
            $datos['huella_expediente']
        );

        $pdf = file_get_contents($archivo);

        if ($pdf === false) {
            throw new RuntimeException(
                'PDF no disponible.'
            );
        }

        $this->validarPdf($pdf);

        if (!hash_equals(
            $datos['huella_pdf'],
            hash('sha256', $pdf)
        ) || ($datos['bytes'] ?? null) !== strlen($pdf)) {

            throw new RuntimeException(
                'Integridad del acuse comprometida.'
            );
        }

        return [
            'metadatos' => $datos,
            'contenido' => $pdf,
        ];
    }

    private function historialInterno(
        int $solicitud
    ): array {

        $carpeta = $this->carpeta($solicitud);

        if (!is_dir($carpeta)) {
            return [];
        }

        $entradas = scandir($carpeta);

        if ($entradas === false) {
            throw new RuntimeException(
                'No se pudo consultar el historial.'
            );
        }

        $versiones = [];

        foreach ($entradas as $entrada) {

            if (!preg_match(
                '/^v([0-9]{6})$/D',
                $entrada,
                $m
            )) {
                continue;
            }

            $numero = (int) $m[1];

            $versiones[$numero] = $this->leerVersion(
                $carpeta.'/'.$entrada,
                $solicitud,
                $numero
            )['metadatos'];
        }

        ksort($versiones, SORT_NUMERIC);

        if ($versiones !== []
            && array_keys($versiones)
                !== range(1, count($versiones))) {

            throw new RuntimeException(
                'Secuencia de versiones inconsistente.'
            );
        }


        $anterior = null;

        foreach ($versiones as $version) {

            if (
                !array_key_exists(
                    'version_anterior',
                    $version
                )
                || !array_key_exists(
                    'huella_pdf_anterior',
                    $version
                )
                || $version['version_anterior']
                    !== ($anterior['version'] ?? null)
                || $version['huella_pdf_anterior']
                    !== ($anterior['huella_pdf'] ?? null)
            ) {

                throw new RuntimeException(
                    'Cadena de versiones inconsistente.'
                );
            }

            $anterior = $version;
        }

        return array_values($versiones);
    }


    /**
     * Conserva un PDF anterior al mecanismo de versionado.
     * No presupone que sea el primer acuse emitido.
     */
    public function importarLegado(
        int $solicitud,
        string $origen
    ): ?array {

        if (is_link($origen)) {
            throw new RuntimeException(
                'Origen de acuse no permitido.'
            );
        }

        if (!is_file($origen)) {
            return null;
        }

        $pdf = file_get_contents($origen);

        if ($pdf === false) {
            throw new RuntimeException(
                'No se pudo leer el acuse anterior.'
            );
        }

        $this->validarPdf($pdf);

        $huella = hash('sha256', $pdf);

        $this->directorio($this->raiz);

        $carpeta = $this->carpeta($solicitud);

        $this->directorio($carpeta);

        $lock = $this->bloquear($carpeta, LOCK_EX);

        $temporal = null;

        try {

            $destino = $carpeta.'/legado';

            if (file_exists($destino)
                || is_link($destino)) {

                $existente = $this->leerLegadoInterno(
                    $solicitud
                );

                if ($existente === null
                    || !hash_equals(
                        $existente['metadatos']['huella_pdf'],
                        $huella
                    )) {

                    throw new RuntimeException(
                        'Existe otro acuse legado. '
                        .'No se permite sobrescribirlo.'
                    );
                }

                return $existente + ['nuevo' => false];
            }

            $ahora = new DateTimeImmutable(
                'now',
                new DateTimeZone('America/Mexico_City')
            );

            $meta = [
                'solicitud' => $solicitud,
                'version' => null,
                'tipo' => 'previo_al_versionado',
                'fecha_importacion' =>
                    $ahora->format(DATE_ATOM),
                'fecha_generacion' => null,
                'actor' => null,
                'motivo' =>
                    'Conservacion de acuse existente',
                'huella_pdf' => $huella,
                'huella_expediente' => null,
                'bytes' => strlen($pdf),
                'archivo_original' => basename($origen),
            ];

            $temporal = $carpeta.'/.pendiente_legado_'
                .bin2hex(random_bytes(16));

            $this->directorio($temporal);

            $this->escribir(
                $temporal.'/acuse.pdf',
                $pdf
            );

            $this->escribir(
                $temporal.'/metadatos.json',
                json_encode(
                    $meta,
                    JSON_THROW_ON_ERROR
                    | JSON_UNESCAPED_UNICODE
                    | JSON_PRETTY_PRINT
                )
            );

            if (
                hash_file(
                    'sha256',
                    $temporal.'/acuse.pdf'
                ) !== $huella
            ) {

                throw new RuntimeException(
                    'Copia del acuse inconsistente.'
                );
            }

            if (file_exists($destino)
                || is_link($destino)
                || !rename($temporal, $destino)) {

                throw new RuntimeException(
                    'No se pudo conservar el acuse.'
                );
            }

            $temporal = null;

            return $this->leerLegadoInterno(
                $solicitud
            ) + ['nuevo' => true];

        } finally {

            if ($temporal !== null
                && is_dir($temporal)) {

                foreach (
                    ['acuse.pdf', 'metadatos.json']
                    as $archivo
                ) {

                    if (is_file(
                        $temporal.'/'.$archivo
                    )) {

                        @unlink(
                            $temporal.'/'.$archivo
                        );
                    }
                }

                @rmdir($temporal);
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function leerLegadoInterno(
        int $solicitud
    ): ?array {

        $ruta = $this->carpeta($solicitud).'/legado';

        if (is_link($ruta)) {

            throw new RuntimeException(
                'Acuse legado no permitido.'
            );
        }

        if (!file_exists($ruta)) {
            return null;
        }

        $archivo = $ruta.'/acuse.pdf';

        $metadata = $ruta.'/metadatos.json';

        if (is_link($archivo)
            || is_link($metadata)
            || !is_file($archivo)
            || !is_file($metadata)) {

            throw new RuntimeException(
                'Acuse legado incompleto.'
            );
        }

        $pdf = file_get_contents($archivo);

        $json = file_get_contents($metadata);

        if ($pdf === false || $json === false) {

            throw new RuntimeException(
                'Acuse legado no disponible.'
            );
        }

        $meta = json_decode(
            $json,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->validarPdf($pdf);

        if (
            ($meta['solicitud'] ?? null) !== $solicitud
            || ($meta['tipo'] ?? null)
                !== 'previo_al_versionado'
            || ($meta['bytes'] ?? null) !== strlen($pdf)
            || !is_string($meta['huella_pdf'] ?? null)
            || !hash_equals(
                $meta['huella_pdf'],
                hash('sha256', $pdf)
            )
        ) {

            throw new RuntimeException(
                'Integridad del acuse legado comprometida.'
            );
        }

        return [
            'metadatos' => $meta,
            'contenido' => $pdf,
        ];
    }

    public function legado(int $solicitud): ?array
    {
        $this->directorio($this->raiz);

        $carpeta = $this->carpeta($solicitud);

        $this->directorio($carpeta);

        $lock = $this->bloquear($carpeta, LOCK_SH);

        try {

            return $this->leerLegadoInterno(
                $solicitud
            );

        } finally {

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function historial(int $solicitud): array
    {
        $this->directorio($this->raiz);
        $carpeta = $this->carpeta($solicitud);
        $this->directorio($carpeta);

        $lock = $this->bloquear($carpeta, LOCK_SH);

        try {
            return $this->historialInterno($solicitud);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }


    /**
     * Recupera una version inmutable y comprueba
     * la integridad de la cadena antes de entregarla.
     */
    public function obtenerVersion(
        int $solicitud,
        int $version
    ): ?array {

        if ($version < 1 || $version > 999999) {
            return null;
        }

        $this->directorio($this->raiz);

        $carpeta = $this->carpeta($solicitud);

        $this->directorio($carpeta);

        $lock = $this->bloquear($carpeta, LOCK_SH);

        try {

            $historial = $this->historialInterno(
                $solicitud
            );

            if (!isset($historial[$version - 1])) {
                return null;
            }

            return $this->leerVersion(
                $carpeta.'/'.sprintf('v%06d', $version),
                $solicitud,
                $version
            );

        } finally {

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function bloquear(
        string $carpeta,
        int $modo
    ) {
        $ruta = $carpeta.'/.lock';

        if (is_link($ruta)) {
            throw new RuntimeException(
                'Bloqueo de acuses no permitido.'
            );
        }

        $lock = @fopen($ruta, 'c+b');

        if ($lock === false) {
            throw new RuntimeException(
                'No se pudo abrir el bloqueo.'
            );
        }

        if (!@chmod($ruta, 0600)
            || !flock($lock, $modo)) {

            fclose($lock);

            throw new RuntimeException(
                'No se pudo bloquear el expediente.'
            );
        }

        return $lock;
    }

    private function escribir(
        string $archivo,
        string $contenido
    ): void {

        $flujo = @fopen($archivo, 'xb');

        if ($flujo === false) {
            throw new RuntimeException(
                'No se pudo preparar la version.'
            );
        }

        try {

            if (!@chmod($archivo, 0600)) {
                throw new RuntimeException(
                    'No se pudieron proteger los datos.'
                );
            }

            $longitud = strlen($contenido);
            $posicion = 0;

            while ($posicion < $longitud) {

                $bytes = fwrite(
                    $flujo,
                    substr($contenido, $posicion)
                );

                if ($bytes === false || $bytes === 0) {
                    throw new RuntimeException(
                        'Escritura incompleta.'
                    );
                }

                $posicion += $bytes;
            }

            if (!fflush($flujo) || !fsync($flujo)) {
                throw new RuntimeException(
                    'No se pudo confirmar la escritura.'
                );
            }

        } finally {
            fclose($flujo);
        }
    }

    /**
     * Reutiliza la ultima version si la huella coincide.
     * El generador recibe numero y fecha de generacion.
     *
     * No debe invocarse sobre cambios de BD sin confirmar.
     */
    public function publicar(
        int $solicitud,
        string $huellaExpediente,
        ?int $actor,
        string $motivo,
        callable $generar
    ): array {

        $this->validarHuella($huellaExpediente);

        $motivo = trim($motivo);

        if ($motivo === '' || mb_strlen($motivo) > 240) {
            throw new RuntimeException(
                'Motivo de version no valido.'
            );
        }

        $this->directorio($this->raiz);

        $carpeta = $this->carpeta($solicitud);

        $this->directorio($carpeta);

        $lock = $this->bloquear($carpeta, LOCK_EX);

        $temporal = null;

        try {

            $historial = $this->historialInterno(
                $solicitud
            );

            $ultima = $historial === []
                ? null
                : $historial[count($historial) - 1];

            if ($ultima !== null
                && ($ultima['formato_pdf'] ?? null) === self::FORMATO_VIGENTE
                && hash_equals(
                    $ultima['huella_expediente'],
                    $huellaExpediente
                )) {

                $ruta = $carpeta.'/'.sprintf(
                    'v%06d',
                    $ultima['version']
                );

                return $this->leerVersion(
                    $ruta,
                    $solicitud,
                    $ultima['version']
                ) + ['nueva' => false];
            }

            $version = ($ultima['version'] ?? 0) + 1;

            if ($version > 999999) {
                throw new RuntimeException(
                    'Limite de versiones alcanzado.'
                );
            }

            $ahora = new DateTimeImmutable(
                'now',
                new DateTimeZone('America/Mexico_City')
            );

            $fecha = $ahora->format('d/m/Y H:i:s');

            $pdf = $generar($version, $fecha);

            if (!is_string($pdf)) {
                throw new RuntimeException(
                    'Generador de acuse invalido.'
                );
            }

            $this->validarPdf($pdf);

            $metadatos = [
                'solicitud' => $solicitud,
                'version' => $version,
                'fecha_generacion' => $ahora->format(DATE_ATOM),
                'actor' => $actor,
                'motivo' => $motivo,
                'huella_expediente' => $huellaExpediente,
                'formato_pdf' => self::FORMATO_VIGENTE,
                'huella_pdf' => hash('sha256', $pdf),
                'bytes' => strlen($pdf),
                'version_anterior' =>
                    $ultima['version'] ?? null,
                'huella_pdf_anterior' =>
                    $ultima['huella_pdf'] ?? null,
            ];

            $temporal = $carpeta.'/.pendiente_'
                .bin2hex(random_bytes(16));

            $this->directorio($temporal);

            $this->escribir(
                $temporal.'/acuse.pdf',
                $pdf
            );

            $this->escribir(
                $temporal.'/metadatos.json',
                json_encode(
                    $metadatos,
                    JSON_THROW_ON_ERROR
                    | JSON_UNESCAPED_UNICODE
                    | JSON_PRETTY_PRINT
                )
            );

            $this->leerVersion(
                $temporal,
                $solicitud,
                $version
            );

            $destino = $carpeta.'/'.sprintf(
                'v%06d',
                $version
            );

            if (file_exists($destino)
                || is_link($destino)
                || !rename($temporal, $destino)) {

                throw new RuntimeException(
                    'No se pudo publicar la version.'
                );
            }

            $temporal = null;

            return [
                'metadatos' => $metadatos,
                'contenido' => $pdf,
                'nueva' => true,
            ];

        } finally {

            if ($temporal !== null
                && is_dir($temporal)) {

                foreach (
                    ['acuse.pdf', 'metadatos.json']
                    as $archivo
                ) {

                    $ruta = $temporal.'/'.$archivo;

                    if (is_file($ruta)) {
                        @unlink($ruta);
                    }
                }

                @rmdir($temporal);
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
