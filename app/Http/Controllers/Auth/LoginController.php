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

        try {
            $ingreso = Auth::attempt($datos);
        } catch (\Throwable $e) {
            // F17-01: un fallo inesperado al validar las credenciales (p. ej. hash ilegible) nunca debe terminar en una página de
            // error sin texto: se registra (sin credenciales) y se informa al usuario con un mensaje visible.
            report($e);
            throw ValidationException::withMessages([
                'email' => 'No fue posible validar las credenciales de esta cuenta. Si el problema continúa, contacte al administrador del sistema.',
            ]);
        }

        if (!$ingreso) {
            throw ValidationException::withMessages([
                'email' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        $request->session()->regenerate();

        // Perfiles administrativos: módulo de coordinación (nunca el flujo de solicitantes).
        if ($request->user()->esCoordinador()) {

            $usuario = $request->user();

            // Fase 17: el acceso depende solo de que la cuenta esté habilitada, igual para coordinadores nacionales y regionales;
            // la autorización de datos personales (propia de los solicitantes) no interviene.
            if ($usuario->cuentaHabilitada() && (string) $usuario->usua_estatus === (string) config('anfeca_8088.estatus_usuario.AUTORIZADO')) {
                // F17-03: no es silencioso. Una cuenta administrativa con el valor histórico queda registrada al ingresar.
                \Illuminate\Support\Facades\Log::notice('acceso.cuenta_administrativa_con_valor_historico', ['usuario_id' => (int) $usuario->usua_id_usuario, 'rol' => $usuario->rol]);
            }
            if (!$usuario->cuentaHabilitada()) {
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

        // F17-02: perfil técnico independiente (rol `admin`): su propio módulo; nunca el flujo de solicitantes ni Coordinación.
        if ($request->user()->esAdminTecnico()) {
            $usuario = $request->user();
            if (!$usuario->cuentaHabilitada() || !\App\Services\Admin\AutorizacionAdmin::puedeAcceder($usuario)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages(['email' => 'La cuenta no dispone de acceso al módulo técnico. Contacte a la responsable técnica.']);
            }
            $request->session()->put(\App\Services\Admin\AutorizacionAdmin::SESION_CREDENCIAL, \App\Services\Admin\AutorizacionAdmin::huellaCredencial($usuario));
            \App\Services\Admin\AutorizacionAdmin::auditar($request, 'inicio_sesion', null, 'correcta');

            return redirect()->route('admin.inicio');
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

