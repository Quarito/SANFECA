<?php
// ANFECA · Arnés HTTP de LABORATORIO (kernel de Laravel + PostgreSQL aislado). Una instancia NUEVA de la aplicación por petición
// y una sesión sembrada con la credencial de coordinación que exige AccesoCoordinacion. Solo laboratorio (APP_ENV local/testing
// y base con «lab» en el nombre); APP_ENV=testing desactiva CSRF. No forma parte del paquete de instalación.
use App\Models\Cuenta;
use Illuminate\Contracts\Console\Kernel as ConsolaKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

require_once getcwd().'/vendor/autoload.php';

function arnes_arrancar()
{
    $a = require getcwd().'/bootstrap/app.php';
    $a->make(ConsolaKernel::class)->bootstrap();
    if (!$a->environment('local', 'testing') || !(preg_match('/(lab|_qa|copia)/', (string) config('database.connections.pgsql.database')) === 1 && !preg_match('/(8097|produccion)/', (string) config('database.connections.pgsql.database')))) {
        fwrite(STDERR, "DETENIDO: solo laboratorio.\n");
        exit(1);
    }

    return $a;
}

/** @return array{estado:int, ubicacion:?string, cuerpo:string, errores:array<string,array>, flash:array, respuesta:object} */
function arnes_llamar(?Cuenta $usuario, string $metodo, string $uri, array $datos = [], array $archivos = [], array $cabeceras = []): array
{
    $a = arnes_arrancar();
    // Solo laboratorio: los limitadores de intentos (throttle) usan la caché; se vacía para que una prueba no afecte a la siguiente.
    $a['cache']->store()->flush();
    $a['auth']->shouldUse('web');
    $cookies = [];
    if ($usuario) {
        $usuario = Cuenta::find($usuario->id);
        $a['auth']->guard('web')->setUser($usuario);
        $sesion = $a['session']->driver();
        $sesion->setId(Str::random(40));
        $sesion->start();
        $sesion->put('anfeca_coordinacion_credencial', hash_hmac('sha256', (string) $usuario->getAuthPassword(), (string) config('app.key')));
        // F17-02: huella de credencial del módulo técnico (mismo cálculo; solo la usa el middleware `admin`).
        $sesion->put(\App\Services\Admin\AutorizacionAdmin::SESION_CREDENCIAL, hash_hmac('sha256', (string) $usuario->getAuthPassword(), (string) config('app.key')));
        $sesion->put(\App\Http\Middleware\ControlInactividad::CLAVE, time() - (int) ($GLOBALS['arnes_inactividad'] ?? 0));   // laboratorio: simula inactividad previa (QA-07)
        $sesion->save();
        $nombre = $sesion->getName();
        $cookies[$nombre] = $a['encrypter']->encrypt(Illuminate\Cookie\CookieValuePrefix::create($nombre, $a['encrypter']->getKey()).$sesion->getId(), false);
    }
    $peticion = Request::create($uri, $metodo, $datos, $cookies, $archivos);
    foreach ($cabeceras as $k => $v) {
        $peticion->headers->set($k, $v);
    }
    $excepcion = null;
    $a->make(Illuminate\Contracts\Debug\ExceptionHandler::class)->renderable(function (\Throwable $e) use (&$excepcion) { $excepcion = $e; return null; });
    $respuesta = $a->make(HttpKernel::class)->handle($peticion);
    $bolsas = $a['session.store']->get('errors');
    $errores = [];
    if ($bolsas instanceof Illuminate\Support\ViewErrorBag) {
        foreach ($bolsas->getBags() as $nombreBolsa => $bolsa) {
            $errores[$nombreBolsa] = $bolsa->all();
        }
    } elseif (is_array($bolsas)) {
        foreach ($bolsas as $nombreBolsa => $bolsa) {
            $errores[$nombreBolsa] = array_merge(...array_values($bolsa['messages'] ?? [[]]));
        }
    }

    $flash = $a['session.store']->all();
    try { $a['db']->purge(); } catch (\Throwable) {}   // laboratorio: libera la conexión de esta instancia (recorridos con cientos de peticiones)

    return ['estado' => $respuesta->getStatusCode(), 'ubicacion' => $respuesta->headers->get('Location'), 'cuerpo' => (string) $respuesta->getContent(),
        'errores' => $errores, 'excepcion' => $excepcion ? get_class($excepcion).': '.$excepcion->getMessage() : null, 'flash' => $flash, 'respuesta' => $respuesta];
}

function arnes_texto(string $html): string
{
    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
}
