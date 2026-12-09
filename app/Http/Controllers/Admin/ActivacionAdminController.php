<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\InicializacionAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** C01 · Activación inicial del perfil técnico desde el navegador. Pública, sin privilegios por sí misma; la lógica está en InicializacionAdmin. */
class ActivacionAdminController extends Controller
{
    public function inicio(InicializacionAdmin $i)
    {
        return $this->vista('admin.activacion', ['abierta' => $i->estado()['abierta']]);
    }

    public function solicitar(Request $r, InicializacionAdmin $i)
    {
        $d = $r->validate(['email' => ['required', 'email', 'max:150']]);
        $i->solicitar(Str::lower(trim($d['email'])));   // respuesta idéntica en todos los casos

        return redirect()->route('admin.activacion.enviada');
    }

    public function enviada()
    {
        return $this->vista('admin.activacion-enviada');
    }

    public function completar()
    {
        return $this->vista('admin.activacion-completar');   // el token llega en el fragmento (#t=…&e=…): nunca en el GET
    }

    public function validar(Request $r, InicializacionAdmin $i)
    {
        return response()->json(['valido' => $i->enlaceValido((string) $r->input('token', ''), (string) $r->input('email', ''))])
            ->header('Cache-Control', 'no-store, private');
    }

    public function guardar(Request $r, InicializacionAdmin $i)
    {
        $r->merge(['curp' => Str::upper(trim((string) $r->input('curp'))), 'rfc' => Str::upper(trim((string) $r->input('rfc'))), 'email' => Str::lower(trim((string) $r->input('email')))]);
        $d = $r->validate([
            'token' => ['required', 'string'], 'email' => ['required', 'email', 'max:150'],
            'nombre' => ['required', 'string', 'max:100'], 'apellido' => ['required', 'string', 'max:100'], 'apellido_materno' => ['nullable', 'string', 'max:100'],
            'curp' => ['required', 'size:18', 'regex:'.RecuperacionCuentas::PATRON_CURP], 'rfc' => ['required', 'string', 'min:12', 'max:13'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ], ['curp.regex' => 'La CURP no tiene un formato válido.', 'curp.size' => 'La CURP debe tener 18 caracteres.']);
        $motivo = $i->completar($d['token'], $d['email'], $d);
        if ($motivo !== null) {
            return redirect()->route('admin.activacion')->withErrors(['activacion' => 'No fue posible completar la activación. Verifique que el enlace sea vigente y que los datos sean correctos; si persiste, consulte al responsable del despliegue.']);
        }

        return redirect()->route('login')->with('status', 'Perfil técnico activado. Ya puede iniciar sesión.');
    }

    private function vista(string $v, array $datos = [])
    {
        return response()->view($v, $datos)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }
}
