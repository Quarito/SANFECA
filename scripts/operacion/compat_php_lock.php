<?php
// Compatibilidad ESTÁTICA de composer.lock con versiones de PHP objetivo (solo lectura, sin Composer ni red).
// Evalúa la restricción `require.php` de cada paquete bloqueado (producción) frente a 8.3.37 y 8.5.12. NO sustituye ejecutar la suite en esas versiones.
// Uso: php scripts/operacion/compat_php_lock.php [composer.lock] [versiones...]
$lock = json_decode(file_get_contents($argv[1] ?? 'composer.lock'), true);
$versiones = array_slice($argv, 2) ?: ['8.3.37', '8.5.12'];
function cumple(string $v, string $c): bool {
    foreach (preg_split('/\s*\|\|?\s*/', trim($c)) as $alt) {
        if (preg_match('/^\s*v?(\d+(?:\.\d+){0,2})\s+-\s+v?(\d+)(?:\.(\d+))?(?:\.(\d+))?\s*$/', trim($alt), $h)) {   // rango «A - B» (B parcial = hasta B.99.999)
            $lo = implode('.', array_pad(explode('.', $h[1]), 3, '0')); $hi = $h[2].'.'.($h[3] ?? '99').'.'.($h[4] ?? '999');
            if (version_compare($v, $lo, '>=') && version_compare($v, $hi, '<=')) return true;
            continue;
        }
        $ok = true;
        foreach (preg_split('/(?<![<>=!~^|])\s*,\s*|\s+(?=[<>=!~^*\d])/', trim($alt)) as $t) {
            $t = trim($t); if ($t === '' || $t === '*') continue;
            if (!preg_match('/^(\^|~|>=|<=|>|<|==|=|!=)?\s*v?(\d+)(?:\.(\d+|\*|x))?(?:\.(\d+|\*|x))?/', $t, $m)) { $ok = false; break; }
            $op = $m[1] ?: '='; $base = ($m[2]).'.'.(is_numeric($m[3] ?? '') ? $m[3] : '0').'.'.(is_numeric($m[4] ?? '') ? $m[4] : '0');
            $comodin = !isset($m[3]) || !is_numeric($m[3]) || (isset($m[4]) && !is_numeric($m[4]));
            switch (true) {
                case $op === '^': $maj = (int) $m[2]; $r = version_compare($v, $base, '>=') && ($maj > 0 ? version_compare($v, ($maj + 1).'.0.0', '<') : version_compare($v, '1.0.0', '<')); break;
                case $op === '~': $partes = isset($m[4]) && is_numeric($m[4]) ? 3 : (isset($m[3]) && is_numeric($m[3]) ? 2 : 1); $lim = $partes === 3 ? $m[2].'.'.($m[3] + 1).'.0' : ($partes === 2 ? ($m[2] + 1).'.0.0' : ($m[2] + 1).'.0.0'); $r = version_compare($v, $base, '>=') && version_compare($v, $lim, '<'); break;
                case $op === '>=': $r = version_compare($v, $base, '>='); break; case $op === '>': $r = version_compare($v, $base, '>'); break;
                case $op === '<=': $r = $comodin ? version_compare($v, $m[2].'.'.($m[3] ?? 99).'.999', '<=') : version_compare($v, $base, '<='); break; case $op === '<': $r = version_compare($v, $base, '<'); break;
                case $op === '!=': $r = version_compare($v, $base, '!='); break;
                default: $r = $comodin ? str_starts_with($v, $m[2].'.'.(is_numeric($m[3] ?? '') ? $m[3].'.' : '')) : version_compare($v, $base, '=='); }
            if (!$r) { $ok = false; break; }
        }
        if ($ok) return true;
    }
    return false;
}
$fallos = [];
foreach ($lock['packages'] as $p) {
    $c = $p['require']['php'] ?? null; if ($c === null) continue;
    foreach ($versiones as $v) { if (!cumple($v, $c)) $fallos[] = [$v, $p['name'], $p['version'], $c]; }
}
printf("Paquetes de producción: %d · con restricción php: %d · versiones evaluadas: %s\n", count($lock['packages']), count(array_filter($lock['packages'], fn ($p) => isset($p['require']['php']))), implode(', ', $versiones));
echo $fallos === [] ? "Todas las restricciones de PHP se satisfacen (evaluación estática).\n" : "INCOMPATIBLES:\n";
foreach ($fallos as [$v, $n, $ver, $c]) echo "  PHP $v ✗ $n $ver (php: $c)\n";
exit($fallos === [] ? 0 : 1);
