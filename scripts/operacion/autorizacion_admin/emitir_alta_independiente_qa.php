<?php
// php emitir_alta_independiente_qa.php llave-qa.pem salida.json
// Entrada estándar: correo ficticio, CURP ficticia y RFC ficticio, uno por línea.
require __DIR__.'/../../../app/Services/Admin/AutorizacionInicialAdmin.php';
require __DIR__.'/../../../app/Services/Admin/AutorizacionAltaIndependiente.php';

use App\Services\Admin\AutorizacionAltaIndependiente as Q;
use App\Services\Admin\AutorizacionInicialAdmin as A;

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    fwrite(STDERR, "Uso: php emitir_alta_independiente_qa.php llave-qa.pem salida.json\n");
    exit(2);
}
$correo = A::normalizarCorreo((string) fgets(STDIN));
$curp = trim((string) fgets(STDIN));
$rfc = trim((string) fgets(STDIN));
$privada = @openssl_pkey_get_private((string) @file_get_contents($argv[1]));
$info = $privada === false ? [] : openssl_pkey_get_details($privada);
$der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $info['key'] ?? ''), true);
if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || !str_ends_with($correo, '@lab.invalid') ||
    !preg_match('/^[A-Z0-9]{18}$/D', $curp) || !preg_match('/^[A-Z0-9]{12,13}$/D', $rfc) ||
    !$der || ($info['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($info['bits'] ?? 0) < 2048 ||
    hash_equals('8df24ad93273cf5b59830e46d90a194bdb80e1d119dd46a3b5d5fd1239b819ba', hash('sha256', $der))) {
    fwrite(STDERR, "Se requiere una llave RSA ficticia y una identidad de pruebas.\n");
    exit(2);
}
$salt = random_bytes(16);
$ahora = time();
$p = ['proposito' => Q::PROPOSITO, 'version' => A::VERSION, 'id' => 'aindqa-'.bin2hex(random_bytes(16)),
    'ambiente' => 'alta-independiente-qa', 'origen' => ['hosts' => ['anfeca.lab.invalid'], 'puertos' => [443]],
    'facultades' => ['tecnico', 'usuarios'], 'emitida' => $ahora, 'vence' => $ahora + Q::MAX_SEGUNDOS,
    'correo_kdf' => ['salt' => base64_encode($salt), 'iteraciones' => A::MIN_ITERACIONES, 'hash' => A::kdf($correo, $salt, A::MIN_ITERACIONES)],
    'persona_kdf' => Q::personaKdf($curp, $rfc, $salt)];
if (!Q::valida($p) || !openssl_sign(A::canonico($p), $firma, $privada, OPENSSL_ALGO_SHA256)) {
    exit(2);
}
umask(0077);
$f = @fopen($argv[2], 'xb');
if (!$f) {
    exit(2);
}
$contenido = json_encode(['payload' => $p, 'firma' => base64_encode($firma)], JSON_THROW_ON_ERROR);
if (fwrite($f, $contenido) !== strlen($contenido) || !fclose($f)) {
    exit(2);
}
