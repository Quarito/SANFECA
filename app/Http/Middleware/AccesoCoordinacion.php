<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe /coordinacion/* a cuentas con rol de coordinación (users.rol).
 * Los solicitantes y cualquier otro perfil reciben 403. Requiere 'auth' antes.
 */
class AccesoCoordinacion
{
    public function handle(Request $request, Closure $next): Response
    {
        // Los mensajes de validación del módulo administrativo se muestran siempre en español.
        app()->setLocale('es');
        \App\Services\Coordinacion\MensajesValidacion::registrar();

        $usuario = $request->user();

        if ($usuario && $usuario->esCoordinador()) {

            $estadoActivo = config(
                'anfeca_8088.estatus_usuario.ACTIVO'
            );

            $estadoAutorizado = config(
                'anfeca_8088.estatus_usuario.AUTORIZADO'
            );

            $estadosPermitidos = $usuario->esCoordinadorNacional()
                ? array_filter([$estadoActivo, $estadoAutorizado])
                : array_filter([$estadoActivo]);

            $huella = hash_hmac(
                'sha256',
                (string) $usuario->getAuthPassword(),
                (string) config('app.key')
            );

            $sesion = $request->session()->get(
                'anfeca_coordinacion_credencial'
            );

            if (!in_array(
                    $usuario->usua_estatus,
                    $estadosPermitidos,
                    true
                )
                || !is_string($sesion)
                || !hash_equals($huella, $sesion)) {

                Auth::logout();

                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' =>
                            'La sesión de coordinación ha finalizado.',
                    ], 401);
                }

                return redirect()->route('login');
            }
        }

        // COORD-07: salida controlada ante acceso no autorizado.
        if (!$request->user()
            || !Gate::forUser($request->user())->allows('acceder-coordinacion')) {

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'La cuenta no dispone de acceso autorizado a Coordinación.',
                ], 403);
            }

            return redirect()->route('login')->withErrors([
                'acceso' => 'La cuenta no dispone de acceso autorizado a Coordinación. Contacte al administrador.',
            ]);
        }

        return $next($request);
    }
}
