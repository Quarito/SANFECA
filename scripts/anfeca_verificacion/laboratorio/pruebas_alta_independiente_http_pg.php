<?php

declare(strict_types=1);

/**
 * Banco HTTP en proceso. No inicia un servidor. Exige PHP 8.3.37 o 8.5.12, PostgreSQL 18.6 ya disponible, conexión TEMP y Laravel 13.42.0.
 * ANFECA_QA_PG_DSN='pgsql:service=anfeca_alta_qa' php este-script.php /ruta/checkout-aislado
 */
use App\Services\Admin\AutorizacionAltaIndependiente as Qa;
use App\Services\Admin\AutorizacionInicialAdmin as Firma;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\PostgresConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

function salir(string $motivo): never
{
    fwrite(STDERR, "BLOCKED $motivo\n");
    exit(2);
}

if (PHP_SAPI !== 'cli' || !in_array(PHP_VERSION, ['8.3.37', '8.5.12'], true) || $argc !== 2) {
    salir('Uso con PHP CLI 8.3.37 o 8.5.12 y la ruta de un checkout de QA.');
}
foreach (['pdo_pgsql', 'openssl', 'mbstring', 'dom'] as $extension) {
    if (!extension_loaded($extension)) salir("Falta la extensión $extension.");
}
$raiz = realpath($argv[1]);
if (!$raiz || str_starts_with("$raiz/", '/var/www/') || !is_file("$raiz/AGENTS.md") || !is_file("$raiz/vendor/autoload.php")) {
    salir('Se requiere un checkout aislado fuera de /var/www con vendor instalado desde composer.lock.');
}
// Fija los archivos que gobiernan el flujo y el lock antes de conectarse.
$huellas = [
    'app/Http/Controllers/Admin/AltaIndependienteQaController.php' => '057954c30670d0391ac8b4b26b3a4cdb8d9834b145acf0327331ceae04ba9fc5',
    'app/Services/Admin/AltaIndependienteAdmin.php' => '20948b83aefb536d8e62b81756e95dbf6f56e756bf635127cfab738b53943344',
    'app/Services/Admin/AutorizacionAltaIndependiente.php' => '93b2f6fd04dab23b62b8c0bbc6e9160cdffee9dba769589aab3aea2e8cf5adf3',
    'app/Services/Admin/AutorizacionTecnica.php' => '4b16ca488230df617cd9934b0a18f95936d00e28795e2610ac588159a30253d3',
    'app/Services/Admin/RegistroAdmin.php' => 'd804e1b8e856ac0a76ac27ae1645c242dd8ac9d4f1c778b25cd718fbbc93b4a7',
    'routes/web.php' => '9c48f17444b93f6bd3168097a0db4efd87e7b0fc2ddcc8726660797db74c0d39',
    'resources/views/admin/alta-independiente-qa.blade.php' => '3c4ef6ecced35cb4003f958aee095ebacaa16903dc7bc802bb5fda39422d68ac',
    'composer.lock' => '88b861934d360cd5dadd5deff4fe4aa947d1dc1056eb7e25e6c270a91274352c',
];
foreach ($huellas as $archivo => $huella) {
    if (!is_file("$raiz/$archivo") || hash_file('sha256', "$raiz/$archivo") !== $huella) {
        salir("La huella de $archivo no coincide con el banco.");
    }
}
$lock = json_decode((string) file_get_contents("$raiz/composer.lock"), true);
$instalados = json_decode((string) @file_get_contents("$raiz/vendor/composer/installed.json"), true);
$versiones = array_column($instalados['packages'] ?? [], 'version', 'name');
foreach ($lock['packages'] ?? [] as $paquete) {
    if (($versiones[$paquete['name']] ?? null) !== $paquete['version']) {
        salir('vendor no coincide con composer.lock: '.$paquete['name']);
    }
}
$dsn = (string) getenv('ANFECA_QA_PG_DSN');
if (!str_starts_with($dsn, 'pgsql:')) salir('Declare ANFECA_QA_PG_DSN de una conexión QA existente.');
try {
    $pdo = new PDO($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_PERSISTENT => false]);
    if ($pdo->query('select current_database()')->fetchColumn() !== 'certificacion_anfeca_alta_qa'
        || (int) $pdo->query('show server_version_num')->fetchColumn() !== 180006) {
        salir('La conexión efectiva debe ser certificacion_anfeca_alta_qa y PostgreSQL 18.6.');
    }
    $pdo->exec("SET search_path TO pg_temp, pg_catalog; SET lock_timeout TO '2s'; SET statement_timeout TO '10s'");
    $pdo->exec(<<<'SQL'
        CREATE TEMP TABLE qa_permiso_confirmacion (id int PRIMARY KEY);
        CREATE TEMP TABLE persona (
            pers_id_persona integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY, pers_nombre text NOT NULL,
            pers_apellido_paterno text NOT NULL, pers_apellido_materno text, pers_curp text UNIQUE NOT NULL,
            pers_rfc text UNIQUE NOT NULL, pers_activo boolean NOT NULL,
            permiso integer NOT NULL DEFAULT 1 REFERENCES pg_temp.qa_permiso_confirmacion(id) DEFERRABLE INITIALLY DEFERRED
        );
        CREATE TEMP TABLE rol (rol_id_rol integer PRIMARY KEY, rol_nombre text UNIQUE NOT NULL);
        CREATE TEMP TABLE privilegio (priv_id_privilegio integer PRIMARY KEY, priv_nombre text UNIQUE NOT NULL);
        CREATE TEMP TABLE rol_privilegio (ropr_id_rol integer REFERENCES pg_temp.rol, ropr_id_privilegio integer REFERENCES pg_temp.privilegio);
        CREATE TEMP TABLE usuario (
            usua_id_usuario integer GENERATED ALWAYS AS IDENTITY (START WITH 200) PRIMARY KEY,
            usua_id_persona integer NOT NULL REFERENCES pg_temp.persona,
            usua_id_rol integer NOT NULL REFERENCES pg_temp.rol,
            usua_nombre text NOT NULL UNIQUE, usua_contrasenia text NOT NULL, usua_estatus text NOT NULL
        );
        CREATE TEMP TABLE tipo_comunicacion (tico_id_tipo_comunicacion integer PRIMARY KEY, tico_tipo_comunicacion text NOT NULL);
        CREATE TEMP TABLE comunicacion (
            comu_id_persona integer NOT NULL REFERENCES pg_temp.persona,
            comu_id_tipo_comunicacion integer NOT NULL REFERENCES pg_temp.tipo_comunicacion,
            comu_valor text NOT NULL, comu_visible boolean NOT NULL
        );
        INSERT INTO pg_temp.rol VALUES (4, 'admin');
        INSERT INTO pg_temp.privilegio VALUES (1, 'admin_tecnico');
        INSERT INTO pg_temp.rol_privilegio VALUES (4, 1);
        SQL);
} catch (Throwable) {
    salir('No se pudo conectar o preparar el esquema temporal con el permiso TEMP.');
}

umask(0077);
$tmp = sys_get_temp_dir().'/anfeca-http-pg-'.bin2hex(random_bytes(10));
if (!mkdir($tmp, 0700)) salir('No se pudo crear almacenamiento temporal privado.');
register_shutdown_function(static function () use ($tmp, $pdo): void {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iter as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($tmp);
});
foreach (['framework/sessions', 'framework/views', 'framework/cache/data', 'logs', 'private'] as $sub) {
    if (!mkdir("$tmp/$sub", 0700, true)) salir('No se pudo inicializar directorios de QA.');
}
$env = [
    'APP_ENV' => 'local', 'APP_URL' => 'https://anfeca.lab.invalid', 'APP_DEBUG' => 'false',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'SESSION_DRIVER' => 'file',
    'LOG_CHANNEL' => 'single', 'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array',
    'APP_CONFIG_CACHE' => "$tmp/config.php", 'APP_ROUTES_CACHE' => "$tmp/routes.php",
    'APP_SERVICES_CACHE' => "$tmp/services.php", 'APP_PACKAGES_CACHE' => "$tmp/packages.php",
    'APP_EVENTS_CACHE' => "$tmp/events.php",
];
foreach ($env as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $_SERVER[$k] = $v;
}
chdir($raiz);
require "$raiz/vendor/autoload.php";
$app = require "$raiz/bootstrap/app.php";
$app->loadEnvironmentFrom('.env-qa-aislado-'.bin2hex(random_bytes(16)));
$app->useStoragePath($tmp);
try {
    $app->make(ConsoleKernel::class)->bootstrap();
} catch (Throwable) {
    salir('No arrancó Laravel con la configuración y cachés aisladas.');
}
if ($app->version() !== '13.42.0' || $app['config']->get('app.url') !== 'https://anfeca.lab.invalid') {
    salir('Se exige Laravel 13.42.0 y origen ficticio de QA.');
}

$privada = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
if ($privada === false) salir('No se pudo generar llave ficticia.');
$app['config']->set([
    'anfeca_admin.alta_independiente_qa' => true,
    'anfeca_admin.llave_alta_independiente_qa_b64' => base64_encode(openssl_pkey_get_details($privada)['key']),
    'anfeca_admin.llave_publica' => "$tmp/no-publica.pem",
    'anfeca_admin.llave_publica_laboratorio' => "$tmp/no-publica.pem",
    'anfeca_admin.inicializacion.directorio' => "$tmp/no-autorizaciones",
    'anfeca_institucional.llave_publica_b64' => null,
    'anfeca_institucional.autorizacion_inicial_b64' => null,
    'anfeca_8088.almacen_privado' => "$tmp/private",
    'mail.default' => 'array',
    'mail.from.address' => 'qa@lab.invalid',
    'session.files' => "$tmp/framework/sessions",
    'session.domain' => null,
    'view.compiled' => "$tmp/framework/views",
    'database.connections.anfeca_qa' => ['driver' => 'ephemeral-qa', 'database' => 'certificacion_anfeca_alta_qa'],
]);
DB::extend('ephemeral-qa', static fn ($cfg) => new PostgresConnection($pdo, 'certificacion_anfeca_alta_qa', '', $cfg));
DB::setDefaultConnection('anfeca_qa');
// Si Laravel detecta desconexión, se detiene. Nunca abre una sesión sin las tablas temporales.
DB::connection()->setReconnector(static function (): never { throw new RuntimeException('Conexión temporal perdida'); });
$q = $pdo->prepare('INSERT INTO pg_temp.tipo_comunicacion VALUES (1, ?)');
$q->execute([(string) config('anfeca_8088.tipos_comunicacion.CORREO')]);
$priv = new AlmacenPrivado();
$priv->escribir('admin_inicializacion/cierre.json', ['cerrada' => true, 'autorizacion_id' => 'historica-ficticia']);
$cierre = hash_file('sha256', $priv->ruta('admin_inicializacion/cierre.json'));
$priv->escribir(AutorizacionTecnica::REVOCACIONES, ['autorizaciones' => ['revocacion-ficticia' => true]]);
$revocaciones = hash_file('sha256', $priv->ruta(AutorizacionTecnica::REVOCACIONES));

$kernel = $app->make(HttpKernel::class);
$origen = Qa::ORIGEN_QA;
$ruta = '/activacion-admin/alta-qa';
$cookies = [];
$http = static function ($metodo, array $datos = []) use ($kernel, $origen, $ruta, &$cookies) {
    Auth::forgetGuards();
    $request = Request::create($origen.$ruta, $metodo, $datos, $cookies, [], ['REMOTE_ADDR' => '192.0.2.10']);
    $respuesta = $kernel->handle($request);
    foreach ($respuesta->headers->getCookies() as $cookie) $cookies[$cookie->getName()] = $cookie->getValue();
    $kernel->terminate($request, $respuesta);
    return $respuesta;
};
function probar(bool $ok, string $nombre): void
{
    echo ($ok ? 'PASS ' : 'FAIL ').$nombre.PHP_EOL;
    if (!$ok) exit(1);
}
$emitir = static function ($correo, $curp, $rfc) use ($privada) {
    $salt = random_bytes(16);
    $ahora = now()->getTimestamp();
    $p = ['version' => Firma::VERSION, 'proposito' => Qa::PROPOSITO, 'ambiente' => 'alta-independiente-qa',
        'origen' => ['hosts' => ['anfeca.lab.invalid'], 'puertos' => [443]], 'facultades' => Firma::FACULTADES,
        'id' => 'aindqa-'.bin2hex(random_bytes(16)), 'emitida' => $ahora, 'vence' => $ahora + 7200,
        'correo_kdf' => ['salt' => base64_encode($salt), 'iteraciones' => Firma::MIN_ITERACIONES, 'hash' => Firma::kdf($correo, $salt, Firma::MIN_ITERACIONES)],
        'persona_kdf' => Qa::personaKdf($curp, $rfc, $salt)];
    if (!openssl_sign(Firma::canonico($p), $sig, $privada, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Firma QA fallida');
    return json_encode(['payload' => $p, 'firma' => base64_encode($sig)], JSON_THROW_ON_ERROR);
};
$reloj = Carbon::now()->startOfSecond();
Carbon::setTestNow($reloj);
$avanzar = static function (int $seg) use (&$reloj): void { Carbon::setTestNow($reloj = $reloj->copy()->addSeconds($seg)); };
$captura = Mail::mailer('array')->getSymfonyTransport();
$token = static function ($correo) use ($captura): string {
    $ultimo = $captura->messages()->last();
    if (!$ultimo) return '';
    $mensaje = $ultimo->getOriginalMessage();
    if (($mensaje->getTo()[0]->getAddress() ?? null) !== $correo) return '';
    return preg_match('/#t=([a-f0-9]{64})/', (string) $mensaje->getHtmlBody(), $m) ? $m[1] : '';
};
$pedir = static fn ($doc, $email, $csrf) => $http('POST', ['operacion' => 'liga', 'email' => $email, 'documento' => $doc, '_token' => $csrf]);
$cuentas = static fn () => (int) $pdo->query('SELECT count(*) FROM pg_temp.usuario')->fetchColumn();
try {
    $g = $http('GET');
    probar($g->getStatusCode() === 200 && preg_match('/name="_token" value="([^"]+)"/', $g->getContent(), $m) === 1, 'formulario GET y token CSRF');
    $csrf = $m[1];
    $p1 = ['email' => 'primera@lab.invalid', 'curp' => 'AAAA900101MDFBBBA1', 'rfc' => 'AAAA900101AA1'];
    $p2 = ['email' => 'segunda@lab.invalid', 'curp' => 'BBBB900101HDFCCCA2', 'rfc' => 'BBBB900101BB2'];
    foreach ([$p1, $p2] as $idx => $p) {
        $n = $idx + 1;
        $doc = $emitir(...array_values($p));
        $antes = $captura->messages()->count();
        $avanzar(65);
        probar($pedir($doc, $p['email'], $csrf)->getStatusCode() === 202 &&
            $captura->messages()->count() === $antes + 1 && ($t = $token($p['email'])) !== '', "correo Laravel capturado para identidad $n");
        $pass = bin2hex(random_bytes(16));
        $datos = $p + ['_token' => $csrf, 'operacion' => 'alta', 'documento' => $doc, 'token' => $t,
            'nombre' => 'Ficticio', 'apellido' => 'QA', 'password' => $pass, 'password_confirmation' => $pass];
        if ($n === 1) {
            probar($http('POST', array_replace($datos, ['_token' => 'incorrecto']))->getStatusCode() === 419 && $cuentas() === 0, 'POST sin CSRF válido se rechaza');
            probar($http('POST', array_replace($datos, ['password_confirmation' => 'incorrecta']))->getStatusCode() === 422 && $cuentas() === 0, 'validación del formulario completo');
            $avanzar(1801);
            probar($http('POST', $datos)->getStatusCode() === 422 && $cuentas() === 0, 'liga vencida rechazada');
            probar($pedir($doc, $p['email'], $csrf)->getStatusCode() === 202 && ($nuevo = $token($p['email'])) !== '' && $nuevo !== $t, 'renovación dentro de vigencia');
            $datos['token'] = $nuevo;
            probar($http('POST', $datos)->getStatusCode() === 422 && $cuentas() === 0
                && (int) $pdo->query('SELECT count(*) FROM pg_temp.persona')->fetchColumn() === 0
                && count($priv->listar(AutorizacionTecnica::DIRECTORIO, 'cuenta_*.json')) === 1, 'FK diferida fuerza rollback real después de escribir vínculo');
            $pdo->exec('INSERT INTO pg_temp.qa_permiso_confirmacion VALUES (1)');
            $avanzar(65);
        }
        probar($http('POST', $datos)->getStatusCode() === 302 && $cuentas() === $n, "alta independiente $n con commit PostgreSQL");
        $fila = $pdo->prepare('SELECT usua_id_usuario, usua_contrasenia FROM pg_temp.usuario WHERE usua_nombre = ?');
        $fila->execute([$p['email']]);
        $u = $fila->fetch(PDO::FETCH_ASSOC);
        probar($u && password_verify($pass, $u['usua_contrasenia']), "credencial de identidad $n verificada desde PostgreSQL");
        $vinculo = $priv->leer(AutorizacionTecnica::archivoCuenta((int) $u['usua_id_usuario']));
        $estado = $pdo->prepare('select pg_xact_status(?::xid8)');
        $estado->execute([$vinculo['xid'] ?? null]);
        probar($estado->fetchColumn() === 'committed', "testigo del commit confirmado para identidad $n");
        if ($n === 1) $idPrimera = $u['usua_id_usuario'];
        probar($http('POST', $datos)->getStatusCode() === 422 && $cuentas() === $n, "no reutilizar autorización $n");
    }
    $primera = $pdo->query('SELECT min(usua_id_usuario) FROM pg_temp.usuario')->fetchColumn();
    probar($primera === $idPrimera && $cuentas() === 2 && hash_file('sha256', $priv->ruta('admin_inicializacion/cierre.json')) === $cierre
        && hash_file('sha256', $priv->ruta(AutorizacionTecnica::REVOCACIONES)) === $revocaciones, 'primera cuenta, cierre y revocaciones preservados');
    echo "RESULTADO PASS | PHP ".PHP_VERSION." | HTTP en proceso | PostgreSQL 18.6 temporal | correo de captura\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL ejecución integrada | '.get_class($e).PHP_EOL);
    exit(1);
} finally {
    Carbon::setTestNow();
}
