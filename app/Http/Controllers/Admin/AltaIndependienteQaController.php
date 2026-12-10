<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AltaIndependienteAdmin;
use App\Services\Admin\AutorizacionAltaIndependiente;
use App\Services\Admin\PoliticaAltaAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class AltaIndependienteQaController extends Controller
{
    private function verificarOrigen(Request $request): bool
    {
        $produccion = $request->routeIs('admin.alta-institucional*');
        $origen = $produccion ? PoliticaAltaAdmin::ORIGEN : AutorizacionAltaIndependiente::ORIGEN_QA;
        abort_unless($request->getSchemeAndHttpHost() === $origen
            && ($produccion ? PoliticaAltaAdmin::activa() !== null : AutorizacionAltaIndependiente::llaveQa() !== null), 404);

        return $produccion;
    }

    public function inicio(Request $request)
    {
        $produccion = $this->verificarOrigen($request);

        return response()->view('admin.alta-independiente-qa', ['produccion' => $produccion])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function enviar(Request $request, AltaIndependienteAdmin $alta)
    {
        $produccion = $this->verificarOrigen($request);
        $completar = $request->input('operacion') === 'alta';
        $reglas = ['operacion' => 'required|in:liga,alta', 'email' => 'required|email|max:150', 'documento' => 'required|string|max:8192'];
        if ($completar) {
            $reglas += [
                'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
                'nombre' => 'required|string|max:100', 'apellido' => 'required|string|max:100',
                'apellido_materno' => 'nullable|string|max:100',
                'curp' => ['required', 'size:18', 'regex:'.RecuperacionCuentas::PATRON_CURP],
                'rfc' => 'required|string|min:12|max:13', 'password' => ['required', 'confirmed', Password::min(12)],
            ];
        }
        $v = Validator::make($request->all(), $reglas);
        // Respuesta directa. No se guardan inputs en sesión ni se devuelven los valores.
        if ($v->fails()) {
            return response('Revise los datos requeridos.', 422)->header('Cache-Control', 'no-store, private');
        }
        $d = $v->validated();
        $doc = json_decode($d['documento'], true, 16);
        if (!is_array($doc)) {
            return response('Documento no reconocido.', 422)->header('Cache-Control', 'no-store, private');
        }
        if (!$completar) {
            $alta->solicitar($doc, $d['email'], $produccion);
            return response('Solicitud recibida. Si es válida, el enlace llegará al correo autorizado.', 202)->header('Cache-Control', 'no-store, private');
        }
        $resultado = $alta->completar($doc, $d['email'], $d['token'], $d, $produccion);
        if ($resultado !== null) {
            return response('Alta no completada. Revise la autorización, los datos y la vigencia de la liga.', 422)
                ->header('Cache-Control', 'no-store, private');
        }

        return redirect()->route('login')->with('status', 'Alta administrativa completada.');
    }
}
