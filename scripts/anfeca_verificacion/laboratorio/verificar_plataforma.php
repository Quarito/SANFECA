<?php
// ANFECA · Fase 18.1 · Verificación de la PLATAFORMA PHP (extensiones y límites que usan la activación, Reportes y la evidencia Excel). Se ejecuta en el servidor destino con el MISMO PHP-FPM
// (no solo en laboratorio). No modifica nada. Salida: OK/FALTA por requisito. Uso: php verificar_plataforma.php
$req = ['zip' => 'ZipArchive (XLSX, validación de evidencias)', 'xmlreader' => 'XMLReader (lectura en flujo de libros)', 'dom' => 'DOM', 'libxml' => 'libxml', 'simplexml' => 'SimpleXML (workbook.xml)', 'fileinfo' => 'Fileinfo (MIME)', 'mbstring' => 'Mbstring', 'openssl' => 'OpenSSL (firma RSA-SHA256)', 'gd' => 'GD', 'pdo_pgsql' => 'PDO PostgreSQL', 'pgsql' => 'pgsql', 'posix' => 'POSIX (diagnóstico)', 'hash' => 'hash (PBKDF2/HMAC)', 'iconv' => 'iconv (normalización de nombres)', 'ctype' => 'ctype', 'json' => 'json', 'tokenizer' => 'tokenizer', 'xmlwriter' => 'XMLWriter'];
$mal = 0; printf("PHP %s (%s)\n", PHP_VERSION, PHP_SAPI);
foreach ($req as $e => $d) { $ok = extension_loaded($e); $mal += $ok ? 0 : 1; printf("%-6s extensión %-10s %s\n", $ok ? 'OK' : 'FALTA', $e, $d); }
$ini = ['upload_max_filesize', 'post_max_size', 'memory_limit', 'max_execution_time', 'open_basedir', 'disable_functions', 'sys_temp_dir'];
foreach ($ini as $k) { printf("       ini %-20s %s\n", $k, ini_get($k) === '' || ini_get($k) === false ? '(vacío)' : ini_get($k)); }
$bytes = fn (string $v) => (int) $v * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr(trim($v), -1))] ?? 1);
$max = (int) (getenv('ANFECA_EVIDENCIA_MAX_BYTES') ?: 10 * 1048576);
foreach (['upload_max_filesize', 'post_max_size'] as $k) { $ok = $bytes((string) ini_get($k)) >= $max; $mal += $ok ? 0 : 1; printf("%-6s %s (%s) ≥ límite de evidencia (%d MB)\n", $ok ? 'OK' : 'AVISO', $k, ini_get($k), $max / 1048576); }
$t = sys_get_temp_dir(); $ok = is_dir($t) && is_writable($t); $mal += $ok ? 0 : 1; printf("%-6s directorio temporal escribible (%s)\n", $ok ? 'OK' : 'FALTA', $t);
foreach (['posix_kill'] as $f) { /* solo pruebas */ }
echo $mal === 0 ? "RESULTADO: plataforma suficiente\n" : "RESULTADO: $mal requisito(s) por atender (no se modifica nada automáticamente)\n";
exit($mal ? 1 : 0);
