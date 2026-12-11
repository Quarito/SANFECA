<?php

use App\Services\Admin\AutorizacionInicialAdmin;
use App\Services\Admin\AutorizacionRecuperacionCuenta;
use App\Services\Admin\PoliticaAltaAdmin;

foreach (['AutorizacionInicialAdmin', 'AutorizacionAltaIndependiente', 'AutorizacionRecuperacionCuenta', 'PoliticaAltaAdmin'] as $clase) {
    require_once __DIR__.'/../../../app/Services/Admin/'.$clase.'.php';
}

/*
| ANFECA 1.1.1 · HERRAMIENTA INSTITUCIONAL FUERA DE LÍNEA: emite la autorización INDIVIDUAL de recuperación de una cuenta administrativa EXISTENTE.
| Se ejecuta en el equipo institucional con la llave privada ORIGINAL (nunca sale de la institución). La persona que despliega NO la ejecuta.
|
|   php emitir_recuperacion_cuenta.php recuperacion|recuperacion-sintetica entrada.json privada.pem salida.json
|
| entrada.json: {"usuario_id": 11, "persona_id": 9, "identificador": "<USUARIO.USUA_NOMBRE tal como está en PostgreSQL>", "correo": "<buzón institucional>",
|                "facultades": ["tecnico"] | ["tecnico","usuarios"], "horas": 72, "curp": "<opcional>", "rfc": "<opcional>", "id": "<opcional: rcuenta-<hex32>>"}
|   · usuario_id/persona_id/identificador deben obtenerse de la base de PRODUCCIÓN VIGENTE (no de un respaldo): la aplicación comprueba la identidad real al ejecutar y rechaza la
|     operación si alguno difiere.
|   · curp y rfc (opcionales) agregan un segundo factor: la persona deberá confirmarlos al establecer su contraseña.
|   · horas: vigencia de la autorización (1–168; por omisión 72). La liga individual dura 30 min y se renueva mientras la autorización siga vigente.
| El modo `recuperacion` exige la raíz original (huella DER fijada) y el origen de producción; `recuperacion-sintetica` es SOLO para llaves y buzones @lab.invalid de laboratorio
| (el origen de laboratorio se indica en la entrada con "origen_lab": {"hosts":[...],"puertos":[...]}). La frase de una llave cifrada se suministra por el descriptor 3.
*/
umask(0077);
try {
    [$modo, $datos, $archivoLlave, $salida] = array_slice($argv, 1) + array_fill(0, 4, '');
    if (!in_array($modo, ['recuperacion', 'recuperacion-sintetica'], true) || $datos === '' || $archivoLlave === '' || $salida === '') {
        throw new RuntimeException('Uso: php emitir_recuperacion_cuenta.php recuperacion|recuperacion-sintetica entrada.json privada.pem salida.json');
    }
    $sintetica = $modo === 'recuperacion-sintetica';
    $e = json_decode((string) file_get_contents($datos), true, 16, JSON_THROW_ON_ERROR);
    $frase = @file_get_contents('php://fd/3');
    $privada = @openssl_pkey_get_private(file_get_contents($archivoLlave), rtrim((string) $frase, "\r\n"));
    if ($privada === false) {
        throw new RuntimeException('Llave privada ilegible.');
    }
    $publica = openssl_pkey_get_details($privada)['key'];
    $huella = PoliticaAltaAdmin::huellaPublica($publica);
    if ($huella === null || ($sintetica && $huella === PoliticaAltaAdmin::RAIZ) || (!$sintetica && $huella !== PoliticaAltaAdmin::RAIZ)) {
        throw new RuntimeException('La llave no corresponde al modo de emisión (producción exige la raíz institucional original).');
    }
    $correo = AutorizacionInicialAdmin::normalizarCorreo((string) ($e['correo'] ?? ''));
    $ident = AutorizacionInicialAdmin::normalizarCorreo((string) ($e['identificador'] ?? ''));
    $uid = $e['usuario_id'] ?? null;
    $pid = $e['persona_id'] ?? null;
    $horas = (int) ($e['horas'] ?? 72);
    $fac = $e['facultades'] ?? null;
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 150 || $sintetica !== str_ends_with($correo, '@lab.invalid')
        || $ident === '' || !preg_match('/^[a-z0-9][a-z0-9._%+@-]{0,149}$/D', $ident) || !is_int($uid) || !is_int($pid) || $uid < 1 || $pid < 1
        || $horas < 1 || $horas > 168 || !in_array($fac, [['tecnico'], ['tecnico', 'usuarios']], true)) {
        throw new RuntimeException('Entrada incompatible con el modo de emisión.');
    }
    $conPersona = isset($e['curp']) || isset($e['rfc']);
    if ($conPersona && (!preg_match('/^[A-Z0-9]{18}$/D', (string) ($e['curp'] ?? '')) || !preg_match('/^[A-Z0-9]{12,13}$/D', (string) ($e['rfc'] ?? '')))) {
        throw new RuntimeException('CURP/RFC no válidos.');
    }
    $origen = $sintetica ? (array) ($e['origen_lab'] ?? []) : ['hosts' => [PoliticaAltaAdmin::HOST], 'puertos' => [443]];
    $id = (string) ($e['id'] ?? 'rcuenta-'.bin2hex(random_bytes(16)));
    $ahora = time();
    $sal = random_bytes(16);
    $p = [
        'version' => AutorizacionInicialAdmin::VERSION, 'tipo' => 'cuenta', 'proposito' => AutorizacionRecuperacionCuenta::PROPOSITO, 'id' => $id,
        'ambiente' => $sintetica ? 'laboratorio' : 'produccion', 'origen' => $origen, 'facultades' => $fac, 'usuario_id' => $uid, 'persona_id' => $pid,
        'correo_sha256' => hash('sha256', $ident),
        'correo_kdf' => ['salt' => base64_encode($sal), 'iteraciones' => AutorizacionInicialAdmin::MIN_ITERACIONES, 'hash' => AutorizacionInicialAdmin::kdf($correo, $sal, AutorizacionInicialAdmin::MIN_ITERACIONES)],
        'emitido' => gmdate('c', $ahora), 'vence' => gmdate('c', $ahora + $horas * 3600),
    ];
    if ($conPersona) {
        $p['persona_kdf'] = AutorizacionRecuperacionCuenta::personaKdf((string) $e['curp'], (string) $e['rfc'], $sal);
    }
    if (!AutorizacionRecuperacionCuenta::valida($p)) {
        throw new RuntimeException('El documento no supera la validación estructural.');
    }
    if (!openssl_sign(AutorizacionInicialAdmin::canonico($p), $firma, $privada, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('No se pudo firmar.');
    }
    $doc = ['payload' => $p, 'firma' => base64_encode($firma)];
    if (AutorizacionInicialAdmin::payloadFirmado($doc, $publica) === null) {
        throw new RuntimeException('La firma generada no verifica.');
    }
    $contenido = json_encode($doc, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    $f = @fopen($salida, 'xb');
    if (!$f) {
        throw new RuntimeException('La salida ya existe o no es escribible.');
    }
    if (fwrite($f, $contenido) !== strlen($contenido) || !fflush($f)) {
        fclose($f);
        unlink($salida);
        throw new RuntimeException('Escritura incompleta.');
    }
    fclose($f);
    fwrite(STDOUT, "id=$id\nsha256_payload=".hash('sha256', AutorizacionInicialAdmin::canonico($p))."\nvence=".$p['vence']."\n");
} catch (Throwable $ex) {
    fwrite(STDERR, 'Emisión rechazada: '.$ex->getMessage()."\n");
    exit(1);
}
