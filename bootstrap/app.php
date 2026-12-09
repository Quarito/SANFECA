<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
	 $middleware->alias([
        'datos.autorizados' => \App\Http\Middleware\VerificarDatosAutorizados::class,
        // Módulo de coordinación: separación estricta de perfiles.
        'coordinacion' => \App\Http\Middleware\AccesoCoordinacion::class,
        // F17-02: módulo técnico independiente.
        'admin' => \App\Http\Middleware\AccesoAdmin::class,
        'admin.reauth' => \App\Http\Middleware\ReautenticacionAdmin::class,
        'solo.solicitantes' => \App\Http\Middleware\SoloSolicitantes::class,
    ]);
        // F17-06: identificadores numéricos de ruta acotados (404 en lugar de error de tipo).
        $middleware->appendToGroup('web', \App\Http\Middleware\ParametrosNumericosAcotados::class);
        // Activación inicial del Admin: la ventana de 24 h comienza con la primera solicitud web tras el despliegue autorizado.
        $middleware->appendToGroup('web', \App\Http\Middleware\IniciarVentanaActivacion::class);
        // Control de inactividad (usa la sesión existente; sin tablas ni servicios).
        $middleware->appendToGroup('web', \App\Http\Middleware\ControlInactividad::class);
        // Tras restablecer la contraseña, las sesiones abiertas con la contraseña anterior se cierran (sesiones en archivos).
        $middleware->appendToGroup('web', \Illuminate\Session\Middleware\AuthenticateSession::class);
        // Debe ejecutarse antes de la autenticación: así identifica la sesión vencida o perdida antes de que auth responda.
        $middleware->prependToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\ControlInactividad::class,
        );
})
        ->withExceptions(function (Exceptions $exceptions): void {
        // El token de recuperación nunca se guarda en la sesión al devolver errores de validación.
        $exceptions->dontFlash(['token', 'password', 'password_confirmation', 'current_password']);
        // Respuestas de sesión: el cuerpo y el código originales de Laravel NO se modifican; solo se agrega la cabecera
        // X-Anfeca-Sesion cuando la causa es verificable, para que el aviso distinga cada caso:
        //   419 sin sesión autenticada → «expirada» · 419 con sesión vigente → «token» (la página expiró)
        //   401 de una sesión que existía y ya no está en el servidor → «finalizada» (ver ControlInactividad).
        // La página HTML del 419 es resources/views/errors/419.blade.php. La validación CSRF no se toca.
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $respuesta, \Throwable $e, Request $request) {
            $encabezado = \App\Http\Middleware\ControlInactividad::ENCABEZADO;
            if ($respuesta->getStatusCode() === 419 && !$respuesta->headers->has($encabezado)) {
                $respuesta->headers->set($encabezado, \Illuminate\Support\Facades\Auth::check() ? 'token' : 'expirada');
            } elseif ($e instanceof \Illuminate\Auth\AuthenticationException
                && $request->attributes->get(\App\Http\Middleware\ControlInactividad::SESION_PERDIDA) === true) {
                $respuesta->headers->set($encabezado, 'finalizada');
            }

            return $respuesta;
        });

        // F17-01: demasiados intentos de acceso: se vuelve al formulario con un mensaje visible (en lugar de la página «429» sin contexto).
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if (!$request->routeIs('login.submit') || $request->expectsJson() || !$request->hasSession()) {
                return null;
            }

            return redirect()->route('login')->withInput($request->only('email'))->withErrors([
                'email' => 'Demasiados intentos de acceso. Espere un minuto antes de intentarlo de nuevo.',
            ]);
        });

        // OBS-106-009 / 015: un conflicto administrativo recuperable (HTTP 409 lanzado con abort() por los servicios de
        // coordinación) NO lleva al usuario a la página genérica de error: en formularios del navegador se regresa a la
        // pantalla con un mensaje específico en español y los datos capturados. La operación ya fue revertida por la
        // transacción de cada servicio. Las peticiones JSON conservan el 409 y su mensaje; los demás códigos no cambian.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 409 || $request->expectsJson() || $request->isMethod('GET') || $request->isMethod('HEAD')
                || !$request->routeIs('coordinacion.*') || !$request->hasSession()) {
                return null;
            }
            $mensaje = trim((string) $e->getMessage());
            if ($mensaje === '' || strcasecmp($mensaje, 'Conflict') === 0) {
                $mensaje = 'El expediente cambió o no admite esta operación en su estado actual. Actualice la página, revise los datos e inténtelo de nuevo.';
            }
            $destino = $request->routeIs('coordinacion.coordinadores*')
                ? route('coordinacion.coordinadores')
                : (($solicitud = $request->route('solicitud')) !== null && ctype_digit((string) $solicitud)
                    ? route('coordinacion.solicitudes.ver', (int) $solicitud) : url()->previous(route('coordinacion.inicio')));

            return redirect()->to($destino)->withInput($request->except(['_token', 'token', 'password', 'archivo', 'confirmacion']))
                ->with('coordinacion_conflicto', ['mensaje' => $mensaje, 'ruta' => (string) $request->route()?->getName()]);
        });

        // Errores internos inesperados (500) en formularios administrativos del navegador: el servicio ya revirtió la
        // transacción; se vuelve a la pantalla con un aviso en español (el error sigue reportándose en el registro).
        // Con APP_DEBUG activo se conserva la página de diagnóstico.
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (config('app.debug') || $request->expectsJson() || $request->isMethod('GET') || $request->isMethod('HEAD')
                || !$request->routeIs('coordinacion.*') || !$request->hasSession()
                || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\AuthenticationException
                || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Session\TokenMismatchException) {
                return null;
            }
            $solicitud = $request->route('solicitud');

            return redirect()->to(($solicitud !== null && ctype_digit((string) $solicitud))
                ? route('coordinacion.solicitudes.ver', (int) $solicitud) : url()->previous(route('coordinacion.inicio')))
                ->with('coordinacion_conflicto', ['mensaje' => 'No fue posible completar la operación; los cambios no se aplicaron. Actualice el expediente e inténtelo de nuevo; si persiste, informe a la administración del sistema.',
                    'ruta' => (string) $request->route()?->getName()]);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
