<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    // Mostrar formulario
    public function show()
    {
        return view('auth.login');
    }

    // Procesar inicio de sesión
    public function login(Request $request)
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt($datos)) {
            throw ValidationException::withMessages([
                'email' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        $request->session()->regenerate();

        // Perfiles administrativos: módulo de coordinación (nunca el flujo de solicitantes).
        if ($request->user()->esCoordinador()) {

            $usuario = $request->user();

            $estadoActivo = config(
                'anfeca_8088.estatus_usuario.ACTIVO'
            );

            $estadoAutorizado = config(
                'anfeca_8088.estatus_usuario.AUTORIZADO'
            );

            $estadosPermitidos = $usuario->esCoordinadorNacional()
                ? array_filter([$estadoActivo, $estadoAutorizado])
                : array_filter([$estadoActivo]);

            if (!in_array(
                $usuario->usua_estatus,
                $estadosPermitidos,
                true
            )) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages([
                    'email' => 'Usuario o contraseña incorrectos.',
                ]);
            }

            $request->session()->put(
                'anfeca_coordinacion_credencial',
                hash_hmac(
                    'sha256',
                    (string) $usuario->getAuthPassword(),
                    (string) config('app.key')
                )
            );

            return redirect()->route('coordinacion.inicio');
        }

        return redirect()->route(app(\App\Services\Anfeca\SolicitudActiva::class)
            ->rutaInicio($request->user()));
    }

    // Cerrar sesión
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

