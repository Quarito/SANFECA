<?php
/**
 * ANFECA · Herramienta INSTITUCIONAL (fuera de línea) para emitir y verificar autorizaciones firmadas del Admin técnico (Fase 17.2).
 * Se ejecuta en la máquina de la institución al EMPAQUETAR (no en el servidor ni por quien despliega). Requiere solo PHP con openssl.
 *
 *   php emitir_autorizacion.php claves   --privada=/ruta/segura/privada.pem --publica=/ruta/salida/llave_publica_admin.pem
 *       (la llave PÚBLICA se coloca en config/institucional/llave_publica_admin.pem del código; la privada NUNCA sale de la institución)
 *   php emitir_autorizacion.php firmar   --privada=/ruta/segura/privada.pem --salida=/ruta/autorizacion_admin
 *                                        --id=<id único> --ambiente=pruebas-8097|produccion --puertos=8097 [--hosts=host1,host2] [--horas=24]
 *                                        --facultades=tecnico,usuarios [--no-despues=2026-12-31T23:59:59-06:00]
 *       (autorización INICIAL: habilita la activación de UNA cuenta con el rol institucional admin (ID 4, Administración técnica) que YA existe; no crea roles ni privilegios)
 *   php emitir_autorizacion.php autorizar-cuenta --privada=... --salida=/ruta/cuenta_<id>.json --id=<id único> --ambiente=... --puertos=... --facultades=tecnico
 *                                        --usuario-id=<n> --persona-id=<n> [--vence=2027-06-30T23:59:59-06:00]
 *       (autorización firmada para una cuenta con rol admin YA existente; se coloca en el almacén privado: admin_tecnico/cuenta_<id>.json)
 *   php emitir_autorizacion.php verificar --publica=/ruta/llave_publica_admin.pem --dir=/ruta/autorizacion_admin [--app-url=https://host:8097] [--probar-correo]
 *
 * El correo institucional se pide por la entrada estándar (sin eco) o por la variable de entorno indicada en --correo-env: NUNCA por argumento ni se imprime.
 * La llave privada debe guardarse FUERA del repositorio y del paquete. Ya no existe autorización de catálogo: la aplicación nunca inserta roles ni privilegios.
 */
require __DIR__.'/../../../app/Services/Admin/AutorizacionInicialAdmin.php';

use App\Services\Admin\AutorizacionInicialAdmin as A;

function opcion(string $n, ?string $d = null): ?string { global $argv; foreach ($argv as $a) { if (str_starts_with($a, "--$n=")) { return substr($a, strlen($n) + 3); } if ($a === "--$n") { return '1'; } } return $d; }
function alto(string $m): never { fwrite(STDERR, "ERROR: $m\n"); exit(1); }
function leerCorreo(): string
{
    if (($v = opcion('correo-env')) && ($c = getenv($v))) { return $c; }
    fwrite(STDERR, 'Correo institucional autorizado (no se muestra): ');
    if (function_exists('posix_isatty') && posix_isatty(STDIN)) { shell_exec('stty -echo'); }
    $c = trim((string) fgets(STDIN));
    if (function_exists('posix_isatty') && posix_isatty(STDIN)) { shell_exec('stty echo'); fwrite(STDERR, "\n"); }

    return $c;
}
function facultades(): array
{
    $f = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string) opcion('facultades', ''))))));
    if ($f === [] || array_diff($f, A::FACULTADES) !== []) { alto('Indique --facultades= con valores de: '.implode(', ', A::FACULTADES).'.'); }

    return $f;
}
function origen(): array
{
    $puertos = array_values(array_filter(array_map('intval', explode(',', (string) opcion('puertos', '')))));
    $hosts = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string) opcion('hosts', ''))))));
    if ($puertos === [] && $hosts === []) { alto('Indique --puertos= y/o --hosts= (origen del ambiente).'); }

    return array_filter(['puertos' => $puertos, 'hosts' => $hosts]);
}
function firmar(array $payload): string
{
    $priv = opcion('privada') ?? alto('Indique --privada=');
    $k = openssl_pkey_get_private((string) file_get_contents($priv)) ?: alto('No se pudo leer la llave privada.');
    confirmarLlaveProduccion($payload, $k);
    if (!openssl_sign(A::canonico($payload), $firma, $k, OPENSSL_ALGO_SHA256)) {
        alto('No se pudo firmar el documento.');
    }

    return json_encode(['payload' => $payload, 'firma' => base64_encode($firma)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}

function confirmarLlaveProduccion(array $payload, OpenSSLAsymmetricKey $llave): void
{
    if (($payload['ambiente'] ?? null) !== 'produccion' && !in_array('certificacion.anfeca.unam.mx', $payload['origen']['hosts'] ?? [], true)) {
        return;
    }
    $pem = openssl_pkey_get_details($llave)['key'];
    $der = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem), true);
    if ($der === false || hash('sha256', $der) !== '8df24ad93273cf5b59830e46d90a194bdb80e1d119dd46a3b5d5fd1239b819ba') {
        alto('La llave no coincide con la huella DER institucional de producción.');
    }
}

$orden = $argv[1] ?? '';
if ($orden === 'claves') {
    $priv = opcion('privada') ?? alto('Indique --privada='); $pub = opcion('publica') ?? alto('Indique --publica=');
    if (is_file($priv)) { alto('La llave privada ya existe: no se sobrescribe.'); }
    $k = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]) ?: alto('No se pudo generar la llave.');
    openssl_pkey_export($k, $pem); file_put_contents($priv, $pem); chmod($priv, 0600);
    file_put_contents($pub, openssl_pkey_get_details($k)['key']); chmod($pub, 0644);
    echo "Llave privada (0600, GUÁRDELA fuera del repositorio y del paquete): $priv\nLlave pública (va en el paquete): $pub\n";
} elseif ($orden === 'autorizar-recuperacion') {
    $base = json_decode((string) file_get_contents(opcion('autorizacion') ?? alto('Indique --autorizacion=')), true);
    $ref = json_decode((string) file_get_contents(opcion('referencia') ?? alto('Indique --referencia=')), true);
    $k = openssl_pkey_get_private((string) file_get_contents(opcion('privada') ?? alto('Indique --privada='))) ?: alto('Llave inválida.');
    $p = A::payloadFirmado(is_array($base) ? $base : [], openssl_pkey_get_details($k)['key']);
    if ($p === null || A::estructura($p) !== null || !isset($p['diagnostico_sha256']) || isset($p['recuperacion'])
        || !is_array($ref) || !is_int($ref['caduca'] ?? null) || $ref['caduca'] <= time()
        || !is_string($ref['origen'] ?? null) || !A::origenCoincide($p, $ref['origen'])) {
        alto('Autorización de diagnóstico o referencia inválida.');
    }
    $p['recuperacion'] = array_intersect_key($ref, array_flip(['proposito', 'autorizacion_original', 'autorizacion_nueva', 'sha256_vinculo', 'origen', 'caduca']));
    if (A::estructura($p) !== null) {
        alto('La referencia no corresponde a la autorización de diagnóstico.');
    }
    $salida = opcion('salida') ?? alto('Indique --salida=.');
    $f = @fopen($salida, 'xb') ?: alto('No se pudo crear una salida nueva.');
    chmod($salida, 0600);
    $doc = firmar($p);
    if (fwrite($f, $doc) !== strlen($doc) || !fclose($f)) {
        alto('Escritura incompleta.');
    }
    echo "Directiva firmada para el vínculo identificado.\n";
} elseif ($orden === 'firmar') {
    $salida = rtrim(opcion('salida') ?? alto('Indique --salida='), '/');
    $id = (string) opcion('id'); $amb = (string) opcion('ambiente');
    $horas = (int) opcion('horas', '24');
    if ($horas < 1 || $horas > A::MAX_HORAS) { alto('--horas debe estar entre 1 y '.A::MAX_HORAS.'.'); }
    $fac = facultades(); $origen = origen();
    $correo = A::normalizarCorreo(leerCorreo());
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) { alto('El correo no es válido.'); }
    $salt = random_bytes(24); $it = 600000;
    $payload = ['version' => A::VERSION, 'id' => $id, 'ambiente' => $amb, 'origen' => $origen, 'ventana_horas' => $horas, 'facultades' => $fac,
        'correo_kdf' => ['salt' => base64_encode($salt), 'iteraciones' => $it, 'hash' => A::kdf($correo, $salt, $it)], 'emitido' => gmdate('c')];
    if ($nd = opcion('no-despues')) { if (strtotime($nd) === false) { alto('--no-despues no es una fecha válida.'); } $payload['no_despues'] = $nd; }
    if (($huellaDiagnostico = opcion('diagnostico-sha256')) !== null) {
        $payload['diagnostico_sha256'] = $huellaDiagnostico;
    }
    if (($rutaVinculo = opcion('recuperar-vinculo')) !== null) {
        $origenExacto = rtrim(opcion('recuperar-origen') ?? alto('Indique --recuperar-origen con la URL institucional.'), '/');
        $caduca = strtotime(opcion('recuperar-hasta') ?? alto('Indique --recuperar-hasta con zona horaria.'));
        $bytes = @file_get_contents($rutaVinculo);
        $registro = $bytes === false ? null : json_decode($bytes, true);
        $privada = openssl_pkey_get_private((string) file_get_contents(opcion('privada') ?? alto('Indique --privada=')));
        $publica = $privada === false ? null : (openssl_pkey_get_details($privada)['key'] ?? null);
        $anterior = is_array($registro) && is_string($publica)
            ? A::payloadFirmado((array) ($registro['autorizacion'] ?? []), $publica) : null;
        if ($anterior === null || A::estructura($anterior) !== null || ($registro['tipo'] ?? null) !== 'vinculo'
            || array_key_exists('xid', $registro) || array_key_exists('origen', $registro) || array_key_exists('version_vinculo', $registro)
            || !A::identidadCoincide($anterior, $correo) || $amb !== $anterior['ambiente']
            || !filter_var($origenExacto, FILTER_VALIDATE_URL) || !A::origenCoincide($anterior, $origenExacto) || !A::origenCoincide($payload, $origenExacto)
            || $caduca === false || $caduca <= time() || $caduca > time() + A::MAX_HORAS * 3600) {
            alto('El vínculo histórico, identidad, origen o vigencia de recuperación no son verificables.');
        }
        $payload['recuperacion'] = ['proposito' => 'recuperar_activacion_historica',
            'autorizacion_original' => $anterior['id'], 'autorizacion_nueva' => $id,
            'sha256_vinculo' => hash('sha256', $bytes), 'origen' => $origenExacto, 'caduca' => $caduca];
    } elseif (opcion('recuperar-origen') !== null || opcion('recuperar-hasta') !== null) {
        alto('Los parámetros de recuperación requieren --recuperar-vinculo.');
    }
    if (A::estructura($payload) !== null) {
        alto('La autorización no cumple la estructura institucional.');
    }
    $doc = firmar($payload);
    if (!is_dir($salida) && !mkdir($salida, 0755, true)) { alto('No se pudo crear la carpeta de salida.'); }
    file_put_contents("$salida/autorizacion.json", $doc); chmod("$salida/autorizacion.json", 0644);
    echo "Autorización inicial emitida (id $id, ambiente $amb, ventana {$horas} h, facultades ".implode('+', $fac).") en $salida. El correo no se guarda en claro. La llave pública NO se copia aquí: vive en config/institucional/.\n";
} elseif ($orden === 'autorizar-cuenta') {
    $salida = opcion('salida') ?? alto('Indique --salida=');
    $uid = (int) opcion('usuario-id'); $pid = (int) opcion('persona-id');
    if ($uid < 1 || $pid < 1) { alto('Indique --usuario-id= y --persona-id= (cuenta con rol admin existente).'); }
    $correo = A::normalizarCorreo(leerCorreo());
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) && !preg_match('/^[a-z0-9._-]{3,}$/', $correo)) { alto('El identificador de la cuenta no es válido.'); }
    $payload = ['version' => A::VERSION, 'tipo' => 'cuenta', 'id' => (string) opcion('id'), 'ambiente' => (string) opcion('ambiente'), 'origen' => origen(), 'facultades' => facultades(),
        'usuario_id' => $uid, 'persona_id' => $pid, 'correo_sha256' => hash('sha256', $correo), 'emitido' => gmdate('c')];
    if ($v = opcion('vence')) { if (strtotime($v) === false) { alto('--vence no es una fecha válida.'); } $payload['vence'] = $v; }
    $doc = json_decode(firmar($payload), true);
    $reg = ['tipo' => 'cuenta', 'usuario_id' => $uid, 'persona_id' => $pid, 'autorizacion' => $doc, 'vinculado' => gmdate('c')];
    file_put_contents($salida, json_encode($reg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); chmod($salida, 0600);
    echo "Autorización de cuenta emitida (usuario $uid, persona $pid, facultades ".implode('+', $payload['facultades']).") en $salida. Colóquela en admin_tecnico/cuenta_$uid.json del almacén privado.\n";
} elseif ($orden === 'verificar') {
    $dir = opcion('dir') ?? alto('Indique --dir='); $pub = opcion('publica') ?? alto('Indique --publica=');
    $r = (new A($dir, (string) @file_get_contents($pub)))->cargar();
    if (!$r['ok']) { alto('Autorización NO válida: '.$r['motivo']); }
    $p = $r['payload']; echo "Firma y estructura VÁLIDAS · id {$p['id']} · ambiente {$p['ambiente']} · ventana {$p['ventana_horas']} h · facultades ".implode('+', $p['facultades'])."\n";
    if ($u = opcion('app-url')) { echo 'Origen frente a '.parse_url($u, PHP_URL_HOST).':'.(parse_url($u, PHP_URL_PORT) ?: '(por defecto)').': '.(A::origenCoincide($p, $u) ? 'COINCIDE' : 'NO COINCIDE')."\n"; }
    if (opcion('probar-correo') === '1') { echo 'Identidad: '.(A::identidadCoincide($p, leerCorreo()) ? 'COINCIDE' : 'NO coincide')."\n"; }
} else {
    alto('Orden desconocida: use claves | firmar | autorizar-cuenta | verificar (ver el encabezado del archivo).');
}
