<?php
// Enrutador de laboratorio para `php -S` (sirve archivos estáticos y delega lo demás a public/index.php). NO forma parte del TAR.
$u = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($u !== '/' && is_file(__DIR__.'/public'.$u)) { return false; }
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/public/index.php'; chdir(__DIR__.'/public'); require __DIR__.'/public/index.php';
