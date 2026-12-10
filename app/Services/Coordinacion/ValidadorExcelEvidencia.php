<?php

namespace App\Services\Coordinacion;

use PhpOffice\PhpSpreadsheet\Reader\Xlsx as LectorXlsx;

/**
 * Validación en SERVIDOR de la evidencia Excel de una evaluación (Fase 18 · Bloque C). Sin ejecutar macros ni fórmulas, sin seguir enlaces y sin servicios externos.
 *
 * Se acepta únicamente .xlsx (Office Open XML). Se rechaza: archivos vacíos, ejecutables, XLS (binario heredado: no es posible comprobar su contenido de forma segura sin
 * ejecutar un intérprete), XLSM/macros, cifrados (contenedor OLE), renombrados (extensión ≠ estructura real), corruptos, con vínculos externos/OLE incrustado y bombas ZIP.
 * Cada rechazo devuelve un código estable y un mensaje para la persona usuaria (sin rutas internas).
 */
final class ValidadorExcelEvidencia
{
    public const MAX_ENTRADAS = 1500;

    public const MAX_DESCOMPRIMIDO = 157286400;   // 150 MB

    public const MAX_RAZON = 250;

    public static function maxBytes(): int
    {
        return max(1, (int) config('anfeca_coordinacion.evaluacion.evidencia.max_bytes', 10 * 1024 * 1024));
    }

    /** Nombre seguro para mostrar y para el encabezado de descarga (nunca se usa como ruta). */
    public static function normalizarNombre(string $original): string
    {
        $base = basename(str_replace('\\', '/', $original));
        $base = preg_replace('/[\x00-\x1F\x7F]/u', '', $base) ?? '';
        $base = preg_replace('/[^A-Za-z0-9._ -]/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base) ?: $base) ?? '';
        $base = trim(preg_replace('/\s+/', ' ', $base) ?? '', ' .');

        return $base === '' ? 'evidencia.xlsx' : mb_substr($base, 0, 100);
    }

    /** @return array{ok: bool, codigo: ?string, mensaje: ?string, hojas?: int} */
    public function validar(string $ruta, string $nombreOriginal): array
    {
        $no = fn (string $codigo, string $mensaje) => ['ok' => false, 'codigo' => $codigo, 'mensaje' => $mensaje];
        $tam = is_file($ruta) ? (int) filesize($ruta) : -1;
        if ($tam < 0) {
            return $no('ilegible', 'No fue posible leer el archivo recibido.');
        }
        if ($tam === 0) {
            return $no('vacio', 'El archivo está vacío.');
        }
        if ($tam > self::maxBytes()) {
            return $no('excede_tamano', 'El archivo excede el tamaño máximo permitido de '.number_format(self::maxBytes() / 1048576, 0).' MB.');
        }
        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        if ($ext === 'xlsm' || $ext === 'xlsb' || $ext === 'xltm') {
            return $no('macros', 'No se admiten libros con macros. Cargue un archivo Excel .xlsx.');
        }
        if ($ext !== 'xlsx') {
            return $no('formato', $ext === 'xls' ? 'El formato Excel 97-2003 (.xls) no se admite por seguridad. Guarde el libro como .xlsx.' : 'Solo se admite un archivo Excel con extensión .xlsx.');
        }
        $f = @fopen($ruta, 'rb');
        $cabecera = $f ? (string) fread($f, 8) : '';
        if ($f) {
            fclose($f);
        }
        if (str_starts_with($cabecera, "\xD0\xCF\x11\xE0")) {
            return $no('cifrado_o_heredado', 'El archivo está cifrado o usa un formato heredado no admitido.');
        }
        if (str_starts_with($cabecera, 'MZ') || str_starts_with($cabecera, "\x7FELF") || str_starts_with($cabecera, '#!')) {
            return $no('ejecutable', 'El archivo recibido no es un libro de Excel.');
        }
        if (!str_starts_with($cabecera, "PK\x03\x04")) {
            return $no('renombrado', 'El contenido del archivo no corresponde a un libro de Excel (.xlsx).');
        }
        $mime = function_exists('finfo_open') ? (string) @finfo_file(finfo_open(FILEINFO_MIME_TYPE), $ruta) : 'application/zip';
        if (!in_array($mime, ['application/zip', 'application/x-zip-compressed', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream'], true)) {
            return $no('mime', 'El tipo de archivo no corresponde a un libro de Excel (.xlsx).');
        }

        $zip = new \ZipArchive();
        if ($zip->open($ruta, \ZipArchive::RDONLY) !== true) {
            return $no('corrupto', 'El archivo está dañado o no se puede abrir como libro de Excel.');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRADAS) {
                return $no('estructura', 'La estructura interna del archivo no es válida.');
            }
            $total = 0;
            $nombres = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $s = $zip->statIndex($i);
                if ($s === false) {
                    return $no('corrupto', 'El archivo está dañado.');
                }
                $n = (string) $s['name'];
                $nombres[] = $n;
                if (str_contains($n, '..') || str_starts_with($n, '/') || str_contains($n, '\\') || str_contains($n, "\0")) {
                    return $no('estructura', 'La estructura interna del archivo no es válida.');
                }
                $total += (int) $s['size'];
                if ($total > self::MAX_DESCOMPRIMIDO || ((int) $s['comp_size'] > 0 && (int) $s['size'] / (int) $s['comp_size'] > self::MAX_RAZON && (int) $s['size'] > 1048576)) {
                    return $no('bomba_zip', 'El archivo excede los límites de contenido permitidos.');
                }
                $l = strtolower($n);
                if (str_contains($l, 'vbaproject') || str_contains($l, 'activex') || str_starts_with($l, 'xl/embeddings/') || str_starts_with($l, 'xl/externallinks/')
                    || preg_match('/\.(exe|dll|bat|cmd|com|js|vbs|ps1|sh|jar|msi|scr)$/', $l)) {
                    return $no('contenido_activo', 'El libro contiene macros, vínculos externos u objetos incrustados no admitidos.');
                }
            }
            if (!in_array('[Content_Types].xml', $nombres, true) || !in_array('xl/workbook.xml', $nombres, true)) {
                return $no('renombrado', 'El contenido del archivo no corresponde a un libro de Excel (.xlsx).');
            }
            $tipos = (string) $zip->getFromName('[Content_Types].xml', 2097152);
            if (stripos($tipos, 'macroEnabled') !== false || stripos($tipos, 'vbaProject') !== false) {
                return $no('macros', 'No se admiten libros con macros. Cargue un archivo Excel .xlsx.');
            }
            if (stripos($tipos, 'spreadsheetml.sheet.main+xml') === false) {
                return $no('renombrado', 'El contenido del archivo no corresponde a un libro de Excel (.xlsx).');
            }
            $libro = (string) $zip->getFromName('xl/workbook.xml', 2097152);
            $prev = libxml_use_internal_errors(true);
            $xml = @simplexml_load_string($libro, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_use_internal_errors($prev);
            if ($xml === false || !isset($xml->sheets->sheet) || count($xml->sheets->sheet) < 1) {
                return $no('corrupto', 'El libro no contiene hojas legibles.');
            }
        } finally {
            $zip->close();
        }
        try {
            $hojas = (new LectorXlsx())->listWorksheetInfo($ruta);   // lectura por flujo de las dimensiones: no evalúa fórmulas ni sigue enlaces
        } catch (\Throwable) {
            return $no('corrupto', 'El archivo está dañado o no se puede leer como libro de Excel.');
        }
        $conDatos = array_filter($hojas, fn ($h) => (int) ($h['totalRows'] ?? 0) >= 1 && (int) ($h['totalColumns'] ?? 0) >= 1);
        if ($hojas === [] || $conDatos === []) {
            return $no('vacio', 'El libro de Excel no contiene datos.');
        }

        return ['ok' => true, 'codigo' => null, 'mensaje' => null, 'hojas' => count($hojas)];
    }
}
