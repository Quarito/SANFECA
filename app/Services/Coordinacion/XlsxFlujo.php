<?php

namespace App\Services\Coordinacion;

/**
 * Escritor XLSX (Office Open XML) de FLUJO para las exportaciones de Reportes (Fase 18 · Bloque B): las filas se escriben a un archivo temporal a medida que llegan
 * (memoria constante, sin cargar todo el resultado), con texto en línea (sin tabla de cadenas compartidas), SIN fórmulas, SIN vínculos ni objetos externos.
 *
 * Protección contra inyección de fórmulas: ninguna celda es una fórmula; además toda cadena que comience con = + - @ TAB o CR se escribe con el estilo «quotePrefix»
 * (Excel la guarda como texto literal aunque se edite la celda). Los números se escriben como números; los folios y claves con ceros iniciales, como texto.
 */
final class XlsxFlujo
{
    public const MAX_FILAS = 1048575;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private static function limpiar(string $t): string
    {
        $t = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $t) ?? '';

        return htmlspecialchars(mb_substr($t, 0, 32000), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function celda(int $c, int $fila, mixed $v, int $estilo = 0): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        $ref = self::col($c).$fila;
        if (is_int($v) || is_float($v)) {
            return '<c r="'.$ref.'" s="'.($estilo ?: 4).'"><v>'.$v.'</v></c>';
        }
        $v = (string) $v;
        $e = $estilo ?: (preg_match('/^[=+\-@\t\r]/', $v) ? 3 : 2);

        return '<c r="'.$ref.'" s="'.$e.'" t="inlineStr"><is><t xml:space="preserve">'.self::limpiar($v).'</t></is></c>';
    }

    /**
     * @param list<array{0:string,1:string}>|callable(int):array $contexto pares etiqueta/valor o generador con el número de filas escritas
     * @param list<string> $encabezados
     * @param iterable<array> $filas
     * @return int número de filas de datos escritas
     */
    public static function escribir(string $destino, string $nombreHoja, array|callable $contexto, array $encabezados, iterable $filas): int
    {
        $temporales = [];
        try {
            return self::generar($destino, $nombreHoja, $contexto, $encabezados, $filas, $temporales);
        } catch (\Throwable $e) {
            @unlink($destino);   // nunca se entrega un archivo incompleto (falta de espacio, error de escritura o de cierre)

            throw $e;
        } finally {
            foreach ($temporales as $t) {
                @unlink($t);
            }
        }
    }

    private static function escribirFlujo($f, string $datos): void
    {
        if (@fwrite($f, $datos) !== strlen($datos)) {
            throw new \RuntimeException('Error de escritura de la exportación (¿sin espacio en disco?).');
        }
    }

    private static function generar(string $destino, string $nombreHoja, array|callable $contexto, array $encabezados, iterable $filas, array &$temporales): int
    {
        $tmp = tempnam(sys_get_temp_dir(), 'anfeca_xlsx_');
        $temporales[] = $tmp;
        $f = fopen($tmp, 'wb') ?: throw new \RuntimeException('No fue posible crear el temporal de la exportación.');
        self::escribirFlujo($f, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="'.self::NS.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        $n = count($encabezados);
        self::escribirFlujo($f, '<cols>'.implode('', array_map(fn ($i) => '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.($i === 0 ? 7 : 22).'" customWidth="1"/>', range(0, $n - 1))).'</cols><sheetData>');
        self::escribirFlujo($f, '<row r="1">'.implode('', array_map(fn ($i, $h) => self::celda($i, 1, $h, 1), array_keys($encabezados), $encabezados)).'</row>');
        $total = 0;
        foreach ($filas as $fila) {
            if (++$total > self::MAX_FILAS) {
                fclose($f);

                throw new \RuntimeException('La exportación excede el máximo de filas de una hoja de Excel.');
            }
            $celdas = '';
            foreach (array_values($fila) as $i => $v) {
                $celdas .= self::celda($i, $total + 1, $v);
            }
            self::escribirFlujo($f, '<row r="'.($total + 1).'">'.$celdas.'</row>');
        }
        // Autofiltro nativo de Excel sobre TODO el rango exportado (encabezado + todas las filas).
        $ultima = $total + 1;
        self::escribirFlujo($f, '</sheetData><autoFilter ref="A1:'.self::col($n - 1).$ultima.'"/></worksheet>');
        if (!fclose($f)) {
            throw new \RuntimeException('No fue posible cerrar el temporal de la exportación.');
        }

        if (is_callable($contexto)) {
            $contexto = $contexto($total);
        }
        $ctx = tempnam(sys_get_temp_dir(), 'anfeca_xlsx_');
        $temporales[] = $ctx;
        $c = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="'.self::NS.'"><cols><col min="1" max="1" width="34" customWidth="1"/><col min="2" max="2" width="70" customWidth="1"/></cols><sheetData>';
        foreach (array_values($contexto) as $i => [$k, $v]) {
            $c .= '<row r="'.($i + 1).'">'.self::celda(0, $i + 1, $k, 5).self::celda(1, $i + 1, $v).'</row>';
        }
        if (file_put_contents($ctx, $c.'</sheetData></worksheet>') === false) {
            throw new \RuntimeException('Error de escritura de la exportación.');
        }

        $z = new \ZipArchive();
        if ($z->open($destino, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No fue posible crear el archivo de exportación.');
        }
        $hoja = self::limpiar($nombreHoja);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="'.self::NS.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$hoja.'" sheetId="1" r:id="rId1"/><sheet name="Contexto" sheetId="2" r:id="rId2"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\''.$hoja.'\'!$A$1:$'.self::col($n - 1).'$'.$ultima.'</definedName></definedNames></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="'.self::NS.'"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF8A1E2D"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1"><alignment wrapText="1" vertical="center"/></xf><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" quotePrefix="1"/><xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/></cellXfs></styleSheet>');
        if (!$z->addFile($tmp, 'xl/worksheets/sheet1.xml') || !$z->addFile($ctx, 'xl/worksheets/sheet2.xml')) {
            throw new \RuntimeException('No fue posible agregar las hojas al libro.');
        }
        if (!$z->close()) {   // ZipArchive escribe al cerrar: si falla (p. ej. sin espacio) no se entrega nada
            throw new \RuntimeException('No fue posible completar el libro de Excel.');
        }
        if (!is_file($destino) || filesize($destino) < 100) {
            throw new \RuntimeException('El libro de Excel quedó incompleto.');
        }

        return $total;
    }
}
