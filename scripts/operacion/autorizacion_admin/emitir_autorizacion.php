<?php
/**
 * ANFECA · Herramienta INSTITUCIONAL (fuera de línea) para emitir y verificar la autorización inicial firmada del Admin técnico.
 * Se ejecuta en la máquina de la institución al EMPAQUETAR (no en el servidor ni por quien despliega). Requiere solo PHP con openssl.
 *
 *   php emitir_autorizacion.php claves   --privada=/ruta/segura/privada.pem --publica=/ruta/salida/llave_publica.pem
 *   php emitir_autorizacion.php firmar   --privada=/ruta/segura/privada.pem --publica=/ruta/salida/llave_publica.pem --salida=/ruta/autorizacion_admin
 *                                        --id=<id único> --ambiente=pruebas-8097|produccion --puertos=8097 [--hosts=host1,host2] [--horas=24]
 *                                        [--no-despues=2026-12-31T23:59:59-06:00] [--autoriza-catalogo]
 *   php emitir_autorizacion.php verificar --dir=/ruta/autorizacion_admin [--app-url=https://host:8097] [--probar-correo]
 *
 * El correo institucional se pide por la entrada estándar (sin eco) o por la variable de entorno indicada en --correo-env: NUNCA por argumento ni se imprime.
 * La llave privada debe guardarse FUERA del repositorio y del paquete. --autoriza-catalogo es la autorización EXPRESA de las cinco filas de catálogo del perfil admin.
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
function catalogoSha(): string
{
    $filas = ['rol' => ['rol_nombre' => 'admin'], 'privilegio' => [['admin_tecnico', 'Acceso al módulo técnico (consultas de solo lectura)'], ['admin_usuarios', 'Gestión de cuentas administrativas (superusuario y coordinador regional)']]];

    return hash('sha256', A::canonico($filas));
}

$orden = $argv[1] ?? '';
if ($orden === 'claves') {
    $priv = opcion('privada') ?? alto('Indique --privada='); $pub = opcion('publica') ?? alto('Indique --publica=');
    if (is_file($priv)) { alto('La llave privada ya existe: no se sobrescribe.'); }
    $k = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]) ?: alto('No se pudo generar la llave.');
    openssl_pkey_export($k, $pem); file_put_contents($priv, $pem); chmod($priv, 0600);
    file_put_contents($pub, openssl_pkey_get_details($k)['key']); chmod($pub, 0644);
    echo "Llave privada (0600, GUÁRDELA fuera del repositorio y del paquete): $priv\nLlave pública (va en el paquete): $pub\n";
} elseif ($orden === 'firmar') {
    $priv = opcion('privada') ?? alto('Indique --privada='); $salida = rtrim(opcion('salida') ?? alto('Indique --salida='), '/');
    $id = (string) opcion('id'); $amb = (string) opcion('ambiente');
    $puertos = array_values(array_filter(array_map('intval', explode(',', (string) opcion('puertos', '')))));
    $hosts = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string) opcion('hosts', ''))))));
    $horas = (int) opcion('horas', '24');
    if ($puertos === [] && $hosts === []) { alto('Indique --puertos= y/o --hosts= (origen del ambiente).'); }
    if ($horas < 1 || $horas > A::MAX_HORAS) { alto('--horas debe estar entre 1 y '.A::MAX_HORAS.'.'); }
    $correo = A::normalizarCorreo(leerCorreo());
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) { alto('El correo no es válido.'); }
    $salt = random_bytes(24); $it = 600000;
    $payload = ['version' => A::VERSION, 'id' => $id, 'ambiente' => $amb, 'origen' => array_filter(['puertos' => $puertos, 'hosts' => $hosts]), 'ventana_horas' => $horas,
        'correo_kdf' => ['salt' => base64_encode($salt), 'iteraciones' => $it, 'hash' => A::kdf($correo, $salt, $it)],
        'catalogo' => ['autoriza' => opcion('autoriza-catalogo') === '1', 'sha256' => catalogoSha()], 'emitido' => gmdate('c')];
    if ($nd = opcion('no-despues')) { if (strtotime($nd) === false) { alto('--no-despues no es una fecha válida.'); } $payload['no_despues'] = $nd; }
    $k = openssl_pkey_get_private((string) file_get_contents($priv)) ?: alto('No se pudo leer la llave privada.');
    openssl_sign(A::canonico($payload), $firma, $k, OPENSSL_ALGO_SHA256);
    if (!is_dir($salida) && !mkdir($salida, 0755, true)) { alto('No se pudo crear la carpeta de salida.'); }
    file_put_contents("$salida/autorizacion.json", json_encode(['payload' => $payload, 'firma' => base64_encode($firma)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    if ($pub = opcion('publica')) { copy($pub, "$salida/llave_publica.pem"); }
    chmod("$salida/autorizacion.json", 0644);
    echo "Autorización emitida (id $id, ambiente $amb, ventana {$horas} h, catálogo ".($payload['catalogo']['autoriza'] ? 'AUTORIZADO' : 'NO autorizado').") en $salida. El correo no se guarda en claro.\n";
} elseif ($orden === 'verificar') {
    $dir = opcion('dir') ?? alto('Indique --dir=');
    $r = (new A($dir))->cargar();
    if (!$r['ok']) { alto('Autorización NO válida: '.$r['motivo']); }
    $p = $r['payload']; echo "Firma y estructura VÁLIDAS · id {$p['id']} · ambiente {$p['ambiente']} · ventana {$p['ventana_horas']} h · catálogo ".($p['catalogo']['autoriza'] ? 'autorizado' : 'no autorizado').(($p['catalogo']['sha256'] ?? '') === catalogoSha() ? ' (huella de las 5 filas coincide)' : ' (HUELLA DE CATÁLOGO NO COINCIDE)')."\n";
    if ($u = opcion('app-url')) { echo 'Origen frente a '.parse_url($u, PHP_URL_HOST).':'.(parse_url($u, PHP_URL_PORT) ?: '(por defecto)').': '.(A::origenCoincide($p, $u) ? 'COINCIDE' : 'NO COINCIDE')."\n"; }
    if (opcion('probar-correo') === '1') { echo 'Identidad: '.(A::identidadCoincide($p, leerCorreo()) ? 'COINCIDE' : 'NO coincide')."\n"; }
} else {
    alto('Orden desconocida: use claves | firmar | verificar (ver el encabezado del archivo).');
}
