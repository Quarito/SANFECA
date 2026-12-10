<?php

use App\Services\Admin\AutorizacionInicialAdmin;
use App\Services\Admin\PoliticaAltaAdmin;

foreach (['AutorizacionInicialAdmin', 'AutorizacionAltaIndependiente', 'PoliticaAltaAdmin'] as $clase) {
    require_once __DIR__.'/../../../app/Services/Admin/'.$clase.'.php';
}

function app(): object
{
    return new class {
        public function environment(string $ambiente): bool
        {
            return $GLOBALS['ambiente'] === $ambiente;
        }
    };
}

function config(string $clave): mixed
{
    return $GLOBALS['config'][$clave] ?? null;
}

function now(): DateTimeImmutable
{
    return new DateTimeImmutable();
}

function comprobar(bool $ok, string $nombre): void
{
    echo ($ok ? 'PASS ' : 'FAIL ')."$nombre\n";
    $GLOBALS['fallos'] += (int) !$ok;
}

$fallos = 0;
umask(0077);
$tmp = sys_get_temp_dir().'/anfeca-politica-'.bin2hex(random_bytes(12));
mkdir($tmp, 0700);
register_shutdown_function(static function () use ($tmp): void {
    foreach (glob("$tmp/*") as $archivo) {
        unlink($archivo);
    }
    rmdir($tmp);
});
foreach (['raiz', 'firmante'] as $nombre) {
    $llave = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    openssl_pkey_export($llave, $privada);
    file_put_contents("$tmp/$nombre.key", $privada);
    file_put_contents("$tmp/$nombre.pem", openssl_pkey_get_details($llave)['key']);
}
unset($privada);
$emitir = static function (array $argumentos): int {
    $programa = __DIR__.'/../../operacion/seguridad/emitir_alta_independiente.php';
    $cmd = array_map('escapeshellarg', [PHP_BINARY, $programa, ...$argumentos]);
    exec(implode(' ', $cmd).' 2>&1', $salida, $estado);

    return $estado;
};
$raiz = file_get_contents("$tmp/raiz.pem");
$pin = PoliticaAltaAdmin::huellaPublica($raiz);
file_put_contents("$tmp/politica-entrada.json", json_encode([
    'base' => 'anfeca_simulada', 'resolucion_sha256' => hash('sha256', 'resolucion sintetica'),
    'vence' => time() + 172800, 'firmante_publica' => "$tmp/firmante.pem",
]));
$args = ["$tmp/politica-entrada.json", "$tmp/raiz.key", "$tmp/politica.json"];
comprobar($emitir(['politica-sintetica', ...$args]) === 0, 'Generación offline de política sintética');
$doc = json_decode(file_get_contents("$tmp/politica.json"), true, 16, JSON_THROW_ON_ERROR);
$hora = time();
$p = PoliticaAltaAdmin::verificarPolitica($doc, $raiz, $pin, $hora);
comprobar($p !== null, 'Firma y estructura de política válida con raíz sintética explícita');
comprobar(PoliticaAltaAdmin::verificarPolitica($doc, $raiz, PoliticaAltaAdmin::RAIZ, $hora) === null,
    'La raíz sintética no habilita producción');
comprobar($emitir(['politica', ...array_slice($args, 0, 2), "$tmp/rechazo.json"]) === 1 && !file_exists("$tmp/rechazo.json"),
    'Emisor institucional rechaza raíz de prueba');
$alterada = $doc;
$alterada['payload']['base'] .= '_otra';
comprobar(PoliticaAltaAdmin::verificarPolitica($alterada, $raiz, $pin, $hora) === null, 'Política alterada');
comprobar(PoliticaAltaAdmin::verificarPolitica($doc, $raiz, $pin, $p['vence']) === null, 'Caducidad exacta de política');
$ambiente = 'production';
$config = ['app.url' => PoliticaAltaAdmin::ORIGEN, 'anfeca_institucional.llave_publica_b64' => base64_encode($raiz)];
comprobar(PoliticaAltaAdmin::activa() === null, 'Denegación sin política');
$config['anfeca_institucional.politica_alta_b64'] = base64_encode(json_encode($doc));
comprobar(PoliticaAltaAdmin::activa() === null, 'Denegación de política sintética en modo production');
$ambiente = 'testing';
comprobar(PoliticaAltaAdmin::activa() === null, 'Denegación de política de producción en testing');

foreach ($p['altas'] as $i => $id) {
    $correo = "qa$i@lab.invalid";
    file_put_contents("$tmp/alta-entrada.json", json_encode([
        'id' => $id, 'correo' => $correo, 'curp' => str_repeat((string) $i, 18),
        'rfc' => str_repeat((string) $i, 13), 'facultades' => ['tecnico', 'usuarios'],
    ]));
    comprobar($emitir(['alta-sintetica', "$tmp/alta-entrada.json", "$tmp/firmante.key", "$tmp/alta-$i.json",
        "$tmp/politica.json", "$tmp/raiz.pem"]) === 0, 'Emisión individual '.($i + 1));
    $d = json_decode(file_get_contents("$tmp/alta-$i.json"), true, 16, JSON_THROW_ON_ERROR);
    $g = PoliticaAltaAdmin::verificarAlta($d, $p, time());
    comprobar($g !== null && $g['id'] === $id && $g['vence'] - $g['emitida'] === 86400
        && AutorizacionInicialAdmin::identidadCoincide($g, $correo)
        && !AutorizacionInicialAdmin::identidadCoincide($g, "otro@lab.invalid"), 'Identidad, aprobación y 24 h alta '.($i + 1));
}
comprobar(PoliticaAltaAdmin::verificarAlta($d, $p, $g['vence']) === null, 'Caducidad exacta de autorización');
$adulterada = $d;
$adulterada['firma'][0] = $adulterada['firma'][0] === 'A' ? 'B' : 'A';
comprobar(PoliticaAltaAdmin::verificarAlta($adulterada, $p, time()) === null, 'Firma individual alterada');
$otra = $p;
$otra['vence']++;
comprobar(PoliticaAltaAdmin::verificarAlta($d, $otra, time()) === null, 'Autorización no transferible entre políticas');
comprobar(PoliticaAltaAdmin::revocada(['autorizaciones' => [$g['id'] => true]], $g), 'Revocación individual');
comprobar(PoliticaAltaAdmin::revocada(['politicas_alta' => [$g['politica_sha256'] => true]], $g), 'Revocación de política');
comprobar(!PoliticaAltaAdmin::revocada(['autorizaciones' => [$p['altas'][0] => true]], $g), 'Revocar un alta preserva la otra');

$qa = $d['payload'];
$qa['proposito'] = 'alta_admin_independiente_qa';
$llave = openssl_pkey_get_private(file_get_contents("$tmp/firmante.key"));
openssl_sign(AutorizacionInicialAdmin::canonico($qa), $firma, $llave, OPENSSL_ALGO_SHA256);
comprobar(PoliticaAltaAdmin::verificarAlta(['payload' => $qa, 'firma' => base64_encode($firma)], $p, time()) === null,
    'Autorización con propósito QA rechazada incluso con firma válida');
comprobar(!App\Services\Admin\AutorizacionAltaIndependiente::valida($d['payload']), 'Autorización institucional rechazada por verificador QA');

echo 'PHP '.PHP_VERSION." | Fallos: $fallos\n";
exit($fallos === 0 ? 0 : 1);
