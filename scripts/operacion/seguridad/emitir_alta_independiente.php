<?php

use App\Services\Admin\AutorizacionAltaIndependiente;
use App\Services\Admin\AutorizacionInicialAdmin;
use App\Services\Admin\PoliticaAltaAdmin;

foreach (['AutorizacionInicialAdmin', 'AutorizacionAltaIndependiente', 'PoliticaAltaAdmin'] as $clase) {
    require_once __DIR__.'/../../../app/Services/Admin/'.$clase.'.php';
}

// Uso offline. El descriptor 3 puede suministrar la frase de una llave cifrada.
umask(0077);
try {
    [$modo, $datos, $archivoLlave, $salida] = array_slice($argv, 1) + array_fill(0, 4, '');
    if (!in_array($modo, ['politica', 'alta', 'politica-sintetica', 'alta-sintetica'], true)
        || $datos === '' || $archivoLlave === '' || $salida === '') {
        throw new RuntimeException('Uso: php emitir_alta_independiente.php politica|alta|politica-sintetica|alta-sintetica entrada.json privada.pem salida.json [politica.json raiz-publica.pem]');
    }
    $leer = static fn (string $ruta): array => json_decode(file_get_contents($ruta), true, 16, JSON_THROW_ON_ERROR);
    $entrada = $leer($datos);
    $frase = @file_get_contents('php://fd/3');
    $privada = @openssl_pkey_get_private(file_get_contents($archivoLlave), rtrim((string) $frase, "\r\n"));
    if ($privada === false) {
        throw new RuntimeException('Llave privada ilegible.');
    }
    $publica = openssl_pkey_get_details($privada)['key'];
    $firmar = static function (array $p) use ($privada): array {
        if (!openssl_sign(AutorizacionInicialAdmin::canonico($p), $firma, $privada, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('No se pudo firmar.');
        }

        return ['payload' => $p, 'firma' => base64_encode($firma)];
    };
    $ahora = time();
    $sintetica = str_ends_with($modo, '-sintetica');
    if (str_starts_with($modo, 'politica')) {
        $firmante = file_get_contents($entrada['firmante_publica']);
        $p = [
            'proposito' => PoliticaAltaAdmin::POLITICA, 'version' => 1, 'ambiente' => 'produccion',
            'origen' => PoliticaAltaAdmin::ORIGEN, 'base' => $entrada['base'],
            'resolucion_sha256' => $entrada['resolucion_sha256'], 'emitida' => $ahora, 'vence' => $entrada['vence'],
            'firmante' => $firmante, 'firmante_sha256' => PoliticaAltaAdmin::huellaPublica($firmante),
            'altas' => ['aindprod-'.bin2hex(random_bytes(16)), 'aindprod-'.bin2hex(random_bytes(16))],
        ];
        $raiz = $publica;
    } else {
        $raiz = file_get_contents($argv[6] ?? '');
    }
    $pin = $sintetica ? PoliticaAltaAdmin::huellaPublica($raiz) : PoliticaAltaAdmin::RAIZ;
    if ($pin === null || ($sintetica && $pin === PoliticaAltaAdmin::RAIZ)) {
        throw new RuntimeException('Raíz incompatible con el modo de emisión.');
    }
    if (str_starts_with($modo, 'politica')) {
        $doc = $firmar($p);
        $ok = PoliticaAltaAdmin::verificarPolitica($doc, $raiz, $pin, $ahora);
    } else {
        $politica = PoliticaAltaAdmin::verificarPolitica($leer($argv[5]), $raiz, $pin, $ahora);
        if (!$politica || PoliticaAltaAdmin::huellaPublica($publica) !== $politica['firmante_sha256']) {
            throw new RuntimeException('Política o firmante incompatible.');
        }
        $correo = AutorizacionInicialAdmin::normalizarCorreo($entrada['correo']);
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 150
            || $sintetica !== str_ends_with($correo, '@lab.invalid')
            || !preg_match('/^[A-Z0-9]{18}$/D', $entrada['curp'])
            || !preg_match('/^[A-Z0-9]{12,13}$/D', $entrada['rfc'])) {
            throw new RuntimeException('Identidad o correo incompatible con el modo de emisión.');
        }
        $sal = random_bytes(16);
        $p = [
            'proposito' => PoliticaAltaAdmin::ALTA, 'version' => AutorizacionInicialAdmin::VERSION,
            'ambiente' => 'produccion', 'origen' => ['hosts' => [PoliticaAltaAdmin::HOST], 'puertos' => [443]],
            'id' => $entrada['id'], 'politica_sha256' => PoliticaAltaAdmin::huella($politica),
            'emitida' => $ahora, 'vence' => min($ahora + 86400, $politica['vence']),
            'facultades' => $entrada['facultades'],
            'correo_kdf' => ['salt' => base64_encode($sal), 'iteraciones' => AutorizacionInicialAdmin::MIN_ITERACIONES,
                'hash' => AutorizacionInicialAdmin::kdf($correo, $sal, AutorizacionInicialAdmin::MIN_ITERACIONES)],
            'persona_kdf' => AutorizacionAltaIndependiente::personaKdf($entrada['curp'], $entrada['rfc'], $sal),
        ];
        $doc = $firmar($p);
        $ok = PoliticaAltaAdmin::verificarAlta($doc, $politica, $ahora);
    }
    if (!$ok) {
        throw new RuntimeException('El documento no supera la validación.');
    }
    $contenido = json_encode($doc, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    $archivo = @fopen($salida, 'xb');
    if (!$archivo) {
        throw new RuntimeException('La salida ya existe o no es escribible.');
    }
    if (fwrite($archivo, $contenido) !== strlen($contenido) || !fflush($archivo)) {
        fclose($archivo);
        unlink($salida);
        throw new RuntimeException('Escritura incompleta.');
    }
    fclose($archivo);
    fwrite(STDOUT, 'sha256_payload='.PoliticaAltaAdmin::huella($p)."\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Emisión rechazada. Compruebe argumentos, archivos, llave, vigencia y alcance.\n");
    exit(1);
}
