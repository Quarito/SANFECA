<?php
// Escaneo ESTÁTICO (solo lectura) de usos obsoletos/eliminados en PHP 8.4/8.5 en el código propio (app, routes, config, database, bootstrap).
// NO sustituye ejecutar la suite en PHP 8.3.37 y 8.5.12. Uso: php scripts/operacion/escaneo_compatibilidad_php.php
$raiz = getcwd(); $hallazgos = []; $archivos = 0;
$patrones = [
    'implicit nullable (8.4)' => '/\(([^()]*,\s*)?(?<![?\w|\\\\])[A-Za-z_\\\\]+\s+\$\w+\s*=\s*null\b/',
    'utf8_encode/decode (8.2)' => '/\butf8_(en|de)code\s*\(/',
    'strftime (8.1)' => '/\b(gm)?strftime\s*\(/',
    'interpolación ${var} (8.2)' => '/"[^"\n]*\$\{[A-Za-z_]+\}/',
    'casts no canónicos (8.5)' => '/\((integer|boolean|double|binary)\)/',
    'operador backtick (8.5)' => '/(?<![\\\\\'"])`[^`\n]+`/',
    'E_STRICT/create_function/each' => '/\b(E_STRICT|create_function|money_format)\b/',
    'null como índice (8.5)' => '/\[\s*null\s*\]/',
];
foreach (['app', 'routes', 'config', 'database', 'bootstrap'] as $d) {
    if (!is_dir("$raiz/$d")) { continue; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$raiz/$d", FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), '/cache/')) { continue; }
        $archivos++; $lineas = file($f->getPathname());
        foreach ($lineas as $i => $l) {
            if (preg_match('/^\s*(\/\/|\*|#)/', $l)) { continue; }
            foreach ($patrones as $nombre => $re) { if (preg_match($re, $l)) { $hallazgos[] = [$nombre, str_replace($raiz.'/', '', $f->getPathname()), $i + 1, trim($l)]; } }
        }
    }
}
echo "Archivos revisados: $archivos\nHallazgos: ".count($hallazgos)."\n";
foreach ($hallazgos as [$n, $f, $l, $t]) { echo "  [$n] $f:$l  ".substr($t, 0, 110)."\n"; }
exit($hallazgos === [] ? 0 : 1);
