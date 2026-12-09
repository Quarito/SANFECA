<?php

namespace App\Http\Middleware;

use App\Services\Admin\AutorizacionAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceso al módulo técnico: rol institucional superusuario + autorización técnica FIRMADA vigente + cuenta habilitada + persona activa, comprobados en CADA petición
 * (no se confía en la sesión), y huella de la contraseña vigente en la sesión (un restablecimiento cierra las sesiones abiertas).
 */
class AccesoAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        $huella = $request->session()->get(AutorizacionAdmin::SESION_CREDENCIAL);
        $valido = AutorizacionAdmin::puedeAcceder($usuario) && is_string($huella) && hash_equals(AutorizacionAdmin::huellaCredencial($usuario), $huella);
        if (!$valido) {
            if ($usuario !== null) {
                try {
                    AutorizacionAdmin::auditar($request, 'acceso_modulo_tecnico', null, 'denegada', ['codigo' => 'sin_autorizacion_tecnica_vigente']);
                } catch (\Throwable) {
                    // la denegación no depende de poder escribir la evidencia
                }
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'La sesión técnica no es válida o la cuenta no dispone de acceso.'], 401);
            }

            return redirect()->route('login')->withErrors(['acceso' => 'La sesión técnica no es válida o la cuenta no dispone de acceso. Inicie sesión de nuevo o contacte a la responsable técnica.']);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
