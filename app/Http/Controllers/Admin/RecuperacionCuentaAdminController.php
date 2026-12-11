<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\RecuperacionCuentaAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** ANFECA 1.1.1 · Recuperación WEB de una cuenta administrativa existente (Escenario C). Pública y sin privilegios por sí misma; toda la lógica y los controles están en RecuperacionCuentaAdmin. */
final class RecuperacionCuentaAdminController extends Controller
{
    private const MENSAJES = [
        'enlace_invalido' => 'El enlace es inválido, fue sustituido por uno más reciente o ya venció (vigencia de 30 minutos). Solicita uno nuevo con tu correo institucional.',
        'autorizacion_ya_utilizada' => 'Esta autorización ya fue utilizada. Inicia sesión con tu cuenta administrativa.',
        'autorizacion_revocada' => 'La autorización fue revocada. Consulta a la institución.',
        'autorizacion_no_vigente' => 'La autorización institucional no está vigente. Consulta a la institución.',
        'autorizacion_previa_no_sustituible' => 'La cuenta ya cuenta con otra autorización técnica registrada: no se sustituye. Consulta a la institución.',
        'cuenta_no_verificable' => 'La cuenta no pudo verificarse con la autorización institucional (identidad, rol, privilegio o estado). No se realizó ningún cambio. Consulta a la institución.',
        'identidad_no_coincide' => 'Los datos de identidad no coinciden con la autorización. Verifícalos; puedes reintentar mientras el enlace siga vigente.',
        'intento_no_verificable' => 'Hay una operación anterior pendiente de verificación. Inténtalo de nuevo en unos minutos.',
        'revocaciones_ilegibles' => 'No fue posible verificar las revocaciones. No se realizó ningún cambio.',
        'error_de_activacion' => 'No fue posible completar la operación y no se realizó ningún cambio. Puedes reintentar mientras el enlace siga vigente (30 minutos).',
    ];

    public function inicio(RecuperacionCuentaAdmin $r)
    {
        return $this->vista('admin.recuperacion-cuenta', ['modo' => 'solicitud', 'abierta' => $r->habilitada(), 'motivo' => $r->habilitada() ? '' : 'recuperacion_no_habilitada']);
    }

    public function solicitar(Request $request, RecuperacionCuentaAdmin $r)
    {
        $d = $request->validate(['email' => ['required', 'email', 'max:150']]);
        $r->solicitar(Str::lower(trim($d['email'])));   // respuesta idéntica en todos los casos

        if ($request->expectsJson()) {
            return response()->json(['recibida' => true])->header('Cache-Control', 'no-store, private');
        }

        return redirect()->route('admin.activacion.enviada');
    }

    public function completar()
    {
        return $this->vista('admin.recuperacion-cuenta', ['modo' => 'completar', 'abierta' => true, 'motivo' => '']);   // el token llega en el fragmento (#t=…&e=…): nunca en el GET
    }

    public function validar(Request $request, RecuperacionCuentaAdmin $r)
    {
        $e = $r->estadoEnlace((string) $request->input('token', ''), (string) $request->input('email', ''));

        return response()->json(['valido' => $e['estado'] === 'vigente', 'estado' => $e['estado'], 'ahora' => $e['ahora'], 'expira' => $e['expira'], 'restante' => $e['restante'],
            'requiere_persona' => $e['estado'] === 'vigente' && $r->requierePersona((string) $request->input('email', '')), 'minutos' => 30])->header('Cache-Control', 'no-store, private');
    }

    public function guardar(Request $request, RecuperacionCuentaAdmin $r)
    {
        $request->merge(['curp' => Str::upper(trim((string) $request->input('curp'))), 'rfc' => Str::upper(trim((string) $request->input('rfc'))), 'email' => Str::lower(trim((string) $request->input('email')))]);
        $d = $request->validate([
            'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'], 'email' => ['required', 'email', 'max:150'],
            'curp' => ['nullable', 'size:18', 'regex:'.RecuperacionCuentas::PATRON_CURP], 'rfc' => ['nullable', 'string', 'min:12', 'max:13'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ], ['curp.regex' => 'La CURP no tiene un formato válido.', 'curp.size' => 'La CURP debe tener 18 caracteres.']);
        $motivo = $r->completar($d['token'], $d['email'], $d);
        if ($motivo !== null) {
            return redirect()->route('admin.recuperar-cuenta')->withErrors(['activacion' => self::MENSAJES[$motivo] ?? self::MENSAJES['error_de_activacion']]);
        }

        return redirect()->route('login')->with('status', 'Contraseña establecida y acceso administrativo recuperado. Ya puedes iniciar sesión.');
    }

    private function vista(string $v, array $datos = [])
    {
        return response()->view($v, $datos)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }
}
