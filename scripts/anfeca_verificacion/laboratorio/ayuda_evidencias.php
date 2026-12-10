<?php
// ANFECA · Fase 18 · AYUDA DE LABORATORIO: genera libros .xlsx de prueba (PhpSpreadsheet) y archivos hostiles ficticios para validar la evidencia Excel. Solo laboratorio.
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function lab_xlsx(string $ruta, array $filas = [['Criterio', 'Puntos'], ['Docencia', 1200], ['Investigación', 900]], bool $conFormula = false): string
{
    $s = new Spreadsheet();
    $h = $s->getActiveSheet();
    foreach ($filas as $i => $fila) { foreach ($fila as $j => $v) { $h->setCellValue([$j + 1, $i + 1], $v); } }
    if ($conFormula) { $h->setCellValue('D1', '=HYPERLINK("http://127.0.0.1:9/x","x")'); }
    (new Xlsx($s))->save($ruta);

    return $ruta;
}

/** Variante hostil por nombre: txt_xlsx | exe_xlsx | vacio | xls | xlsm | docx_xlsx | corrupto | cifrado | bomba | externo | sin_hojas | sin_datos */
function lab_hostil(string $tipo, string $dir): array
{
    $base = "$dir/hostil_$tipo";
    switch ($tipo) {
        case 'txt_xlsx': file_put_contents("$base.xlsx", "esto no es excel\n"); return ["$base.xlsx", 'evidencia.xlsx'];
        case 'exe_xlsx': file_put_contents("$base.xlsx", "MZ\x90\x00\x03\x00\x00\x00"); return ["$base.xlsx", 'programa.xlsx'];
        case 'vacio': file_put_contents("$base.xlsx", ''); return ["$base.xlsx", 'vacio.xlsx'];
        case 'xls': file_put_contents("$base.xls", "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 600)); return ["$base.xls", 'antiguo.xls'];
        case 'cifrado': file_put_contents("$base.xlsx", "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 600)); return ["$base.xlsx", 'cifrado.xlsx'];
        case 'xlsm':
            lab_xlsx("$base.xlsx"); $z = new ZipArchive(); $z->open("$base.xlsx"); $z->addFromString('xl/vbaProject.bin', 'VBA'); $z->close();
            return ["$base.xlsx", 'macros.xlsm'];
        case 'macro_xlsx':
            lab_xlsx("$base.xlsx"); $z = new ZipArchive(); $z->open("$base.xlsx"); $z->addFromString('xl/vbaProject.bin', 'VBA'); $z->close();
            return ["$base.xlsx", 'macros.xlsx'];
        case 'docx_xlsx':
            $z = new ZipArchive(); $z->open("$base.xlsx", ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $z->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $z->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>'); $z->close();
            return ["$base.xlsx", 'documento.xlsx'];
        case 'corrupto':
            lab_xlsx("$base.xlsx"); $b = (string) file_get_contents("$base.xlsx"); file_put_contents("$base.xlsx", substr($b, 0, (int) (strlen($b) / 2))); return ["$base.xlsx", 'corrupto.xlsx'];
        case 'bomba':
            lab_xlsx("$base.xlsx"); $z = new ZipArchive(); $z->open("$base.xlsx"); $z->addFromString('xl/relleno.xml', str_repeat('A', 160 * 1048576)); $z->close();
            return ["$base.xlsx", 'bomba.xlsx'];
        case 'externo':
            lab_xlsx("$base.xlsx"); $z = new ZipArchive(); $z->open("$base.xlsx"); $z->addFromString('xl/externalLinks/externalLink1.xml', '<externalLink/>'); $z->close();
            return ["$base.xlsx", 'externo.xlsx'];
        case 'sin_datos':
            $s = new Spreadsheet(); (new Xlsx($s))->save("$base.xlsx"); return ["$base.xlsx", 'sin_datos.xlsx'];
    }
    throw new InvalidArgumentException($tipo);
}
