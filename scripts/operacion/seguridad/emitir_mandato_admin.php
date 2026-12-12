<?php

use App\Services\Admin\AutorizacionInicialAdmin as Firma;
use App\Services\Admin\AutorizacionAltaIndependiente as Datos;
use App\Services\Admin\PoliticaAltaAdmin as Raiz;
use App\Services\Admin\MandatoAdmin;

foreach (['AutorizacionInicialAdmin','AutorizacionAltaIndependiente','PoliticaAltaAdmin','MandatoAdmin'] as $clase) {
    require_once __DIR__."/../../../app/Services/Admin/$clase.php";
}
umask(0077);
if ($argc !== 5 || !in_array($argv[1], ['laboratorio','institucional'], true)) {
    fwrite(STDERR, "Uso: php emitir_mandato_admin.php laboratorio|institucional entrada.json privada.pem salida.json\n");
    exit(2);
}
try {
    $prod = $argv[1] === 'institucional';
    $d = json_decode(file_get_contents($argv[2]), true, 8, JSON_THROW_ON_ERROR);
    $k = openssl_pkey_get_private(file_get_contents($argv[3]), rtrim((string) @file_get_contents('php://fd/3'), "\r\n"));
    $publica = openssl_pkey_get_details($k)['key'];
    $email = Firma::normalizarCorreo($d['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $prod === str_ends_with($email, '@lab.invalid')
        || !preg_match('/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/D', $d['curp']) || !preg_match('/^[A-Z0-9]{12,13}$/D', $d['rfc'])
        || empty($d['alias_operador']) || ($d['usuario'] && empty($d['alias_objetivo']))) throw new DomainException();
    if (($prod && preg_match('/\.(?:test|invalid|example|localhost)$/i', $email))
        || !is_string($d['alias_operador']) || !is_string($d['alias_objetivo'] ?? '')) throw new DomainException();
    $sal = random_bytes(16);
    $p = [
        'catalogo' => $prod ? ($d['catalogo_ratificado'] ?? null) : 'laboratorio',
        'proposito' => MandatoAdmin::FIN, 'id' => 'pd-'.bin2hex(random_bytes(16)),
        'ambiente' => $prod ? 'production' : 'local', 'origen' => $prod ? Raiz::ORIGEN : 'https://plan-d.test',
        'identificador_operador' => hash('sha256', Firma::normalizarCorreo($d['alias_operador'])),
        'identificador_objetivo' => hash('sha256', Firma::normalizarCorreo($d['alias_objetivo'] ?? '')),
        'correo_kdf' => ['salt' => base64_encode($sal), 'iteraciones' => Firma::MIN_ITERACIONES,
            'hash' => Firma::kdf($email, $sal, Firma::MIN_ITERACIONES)],
        'persona_kdf' => Datos::personaKdf($d['curp'], $d['rfc'], $sal),
    ];
    foreach (['base','resolucion','operador','persona_operadora','usuario','persona','operacion','facultades','desde','hasta','propia_aprobada'] as $campo) {
        $p[$campo] = $d[$campo] ?? null;
    }
    if (!openssl_sign(Firma::canonico($p), $sig, $k, OPENSSL_ALGO_SHA256)) throw new RuntimeException();
    $doc = ['payload' => $p, 'firma' => base64_encode($sig)];
    if (!MandatoAdmin::verificar($doc, $publica, $prod) || $p['hasta'] <= time()) throw new DomainException();
    $contenido = json_encode($doc, JSON_THROW_ON_ERROR);
    $fp = fopen($argv[4], 'xb');
    if (!$fp || fwrite($fp, $contenido) !== strlen($contenido) || !fflush($fp)) throw new RuntimeException();
    fclose($fp);
    echo 'Referencia '.substr($p['id'], -8).PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "Mandato rechazado. Revise la resolución, identidad, vigencia y raíz.\n");
    exit(1);
}
