<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\InvitacionesAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Validator;

final class InvitacionAdminController extends Controller
{
    public function __construct(private readonly InvitacionesAdmin $servicio) {}

    public function panel(Request $request)
    {
        $opciones = $this->servicio->opciones($request->user());
        abort_unless($opciones, 403);
        return response()->view('coordinacion.altas', compact('opciones'))->header('Cache-Control', 'private, no-store');
    }

    public function gestionar(Request $request)
    {
        $opciones = $this->servicio->opciones($request->user());
        abort_unless(in_array($request->input('id'), array_column($opciones, 'id'), true), 403);
        return $this->procesar($request, false);
    }

    public function formulario()
    {
        return response()->view('admin.invitacion')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function completar(Request $request)
    {
        return $this->procesar($request, true);
    }

    private function procesar(Request $request, bool $destinatario)
    {
        $reglas = ['id' => ['required', 'string', 'regex:/^pd-[a-f0-9]{32}$/D'],
            'email' => ['required_unless:accion,cancelar,revocar_operador', 'nullable', 'email', 'max:150']];
        if ($destinatario) {
            $reglas['email'] = ['required', 'string', 'email', 'max:150'];
            $reglas += ['token' => ['required','string','regex:/^[a-f0-9]{64}$/D'],
                'curp' => ['required', 'string', 'size:18', 'regex:'.RecuperacionCuentas::PATRON_CURP],
                'rfc' => 'required|string|min:12|max:13', 'nombre' => 'nullable|string|max:100',
                'apellido' => 'nullable|string|max:60', 'apellido_materno' => 'nullable|string|max:60',
                'password' => ['required','string','confirmed', 'max:72', Password::min(12)]];
        } else {
            $reglas += ['accion' => 'required|in:enviar,cancelar,revocar_operador', 'password' => 'required|string|max:255', 'confirmar' => 'accepted'];
        }
        $v = Validator::make($request->isJson() ? $request->json()->all() : $request->request->all(), $reglas);
        if ($v->fails()) return response()->json(['message' => 'Revisa los campos y la confirmación.'], 422);
        $d = $v->validated();
        try {
            $resultado = $this->servicio->ejecutar($destinatario ? 'completar' : $d['accion'], $d, $request->user());
            return response()->json($resultado)->header('Cache-Control', 'no-store');
        } catch (\Throwable) {
            return response()->json(['message' => $destinatario
                ? 'No se pudo completar. Verifica los datos y la vigencia del enlace.'
                : 'Operación rechazada. Verifica la autorización, el correo y tu contraseña. Espera un minuto antes de reenviar.'], 422);
        }
    }
}
