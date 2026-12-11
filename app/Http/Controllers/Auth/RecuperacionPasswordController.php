<?php

namespace App\Http\Controllers\Auth;

use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class RecuperacionPasswordController extends Controller
{
    public function mostrarSolicitud()
    {
        return view('auth.recuperar-password');
    }

    public function enviarEnlace(Request $request)
    {
        $request->merge([
            'curp' => Str::upper(trim((string) $request->input('curp'))),
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);
        $datos = $request->validate([
            'curp' => ['required', 'string', 'size:18', 'regex:'.RecuperacionCuentas::PATRON_CURP],
            // Identificador de acceso: correo completo (solicitante) o identificador/alias administrativo. Selecciona la CUENTA; el correo registrado de esa cuenta recibe el enlace.
            'email' => ['required', 'string', 'max:150', $this->reglaIdentificador()],
        ], [
            'curp.regex' => 'La CURP no tiene un formato válido.',
            'curp.size' => 'La CURP debe tener 18 caracteres.',
        ]);

        // Solo la cuenta vinculada a ambos datos recibe el enlace. La respuesta es la misma exista o no la cuenta y
        // el envío del correo ocurre después de responder, para que el tiempo de respuesta no revele si existe.
        app(RecuperacionCuentas::class)->enviar($datos['curp'], $datos['email']);

        return redirect()->route('password.sent');

    }

    public function mostrarNuevaPassword()
    {
        // El token llega en el fragmento de la URL: el formulario lo lee en el navegador, lo valida con
        // password.validar y solo entonces se muestra. Sin token válido no se muestra el formulario.
        return response()->view('auth.nueva-password')->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }

    public function validarEnlace(Request $request)
    {
        $token = (string) $request->input('token', '');
        $email = Str::lower(trim((string) $request->input('email', '')));
        $valido = $token !== '' && app(RecuperacionCuentas::class)->validar($token, $email) !== null;

        return response()->json(['valido' => $valido])->header('Cache-Control', 'no-store, private');
    }

    public function guardarNuevaPassword(Request $request)
    {
        $datos = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'max:150', $this->reglaIdentificador()],
            'password' => [
                'required',
                'confirmed',
                PasswordRule::min(12),
            ],
        ]);

        return $this->resultado(app(RecuperacionCuentas::class)->restablecer($datos));
    }

    private function reglaIdentificador(): \Closure
    {
        return function (string $atributo, mixed $valor, \Closure $falla) {
            if (!is_string($valor) || !\App\Services\Anfeca\Autenticacion\ResolucionIdentificador::esFormatoValido($valor)) {
                $falla('El identificador de acceso no es válido.');
            }
        };
    }

    private function resultado(bool $restablecida)
    {
        if (! $restablecida) {
            return redirect()->route('password.request')
                ->withErrors([
                    'email' => 'El enlace es inválido, ya fue utilizado o ha expirado. Solicite uno nuevo.',
                ]);
        }

        return redirect()
            ->route('login')
            ->with(
                'status',
                'Contraseña actualizada. Ya puedes iniciar sesión.'
            );
    }
}
