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
    /** Mensajes claros por motivo (sin datos personales). Un intento fallido NO consume la autorización: se puede reintentar mientras la ventana siga vigente. */
    private const MENSAJES = [
        'enlace_invalido' => 'El enlace es inválido, fue sustituido por uno más reciente o ya venció (vigencia de 30 minutos). Solicite uno nuevo con el correo institucional.',
        'ventana_vencida' => 'La ventana de activación inicial ya concluyó. Si necesita acceso técnico, solicite una nueva autorización institucional.',
        'inicializacion_cerrada' => 'La activación inicial ya se realizó y está cerrada.',
        'datos_duplicados' => 'La CURP, el RFC o el correo ya están registrados. Verifique los datos; puede reintentar mientras el enlace siga vigente.',
        'cuenta_existente_no_reutilizable' => 'El correo ya pertenece a una cuenta que no puede convertirse en perfil técnico. Consulte a la institución.',
        'rol_admin_no_existe' => 'El rol institucional «admin» (ID 4) no existe en el catálogo: la activación no lo crea. Consulte a la institución.',
        'identificador_no_disponible' => 'El correo o su identificador local ya están en uso por otra cuenta administrativa. Consulte a la institución.',
        'sin_llave_publica_institucional' => 'La activación no está disponible: falta la llave pública institucional del paquete.',
        'enlace_vencido' => 'Tu enlace de activación ha vencido. Puedes solicitar uno nuevo para continuar con tu registro administrativo.',
        'enlace_sustituido' => 'Este enlace fue sustituido por uno más reciente. Usa el último enlace recibido o solicita uno nuevo.',
        'almacen_privado_no_disponible' => 'El almacenamiento privado no está disponible en este momento; no se realizó ningún cambio. Consulta a la institución.',
        'rol_admin_sin_privilegio' => 'El rol institucional «admin» no tiene asignado el privilegio de administración técnica: la activación no lo asigna. Consulta a la institución.',
        'error_de_activacion' => 'No fue posible completar la activación y no se realizó ningún cambio. Puede reintentar mientras el enlace siga vigente (30 minutos).',
    ];

    public function inicio(InicializacionAdmin $i)
    {
        $e = $i->estado(permitirSolicitud: true);

        return $this->vista('admin.activacion', ['abierta' => $e['abierta'], 'motivo' => $e['motivo'], 'vence' => $e['vence'] ? \Illuminate\Support\Carbon::createFromTimestamp($e['vence'], 'America/Mexico_City')->format('d/m/Y H:i').' (hora del centro de México)' : null]);
    }

    public function diagnostico()
    {
        return $this->vista('admin.activacion-diagnostico');
    }

    public function conciliar(Request $r, InicializacionAdmin $i)
    {
        // No redirigir con old input: el código y el documento no deben almacenarse en sesión.
        $correo = $r->input('email');
        $codigo = $r->input('codigo');
        $texto = $r->input('directiva', '');
        abort_unless(is_string($correo) && strlen($correo) <= 150 && is_string($codigo)
            && preg_match('/^[a-f0-9]{64}$/D', $codigo) && is_string($texto) && strlen($texto) <= 16384, 404);
        $documento = $texto === '' ? null : json_decode($texto, true);
        abort_unless($texto === '' || is_array($documento), 404);
        $resultado = $i->diagnosticarHistorico($correo, $codigo, $documento);
        return response()->json($resultado ?? ['estado' => 'sin_referencia_verificable'], $resultado === null ? 404 : 200)
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function solicitar(Request $r, InicializacionAdmin $i)
    {
        $d = $r->validate(['email' => ['required', 'email', 'max:150']]);
        $i->solicitar(Str::lower(trim($d['email'])));   // respuesta idéntica en todos los casos

        if ($r->expectsJson()) {
            return response()->json(['recibida' => true])->header('Cache-Control', 'no-store, private');   // neutra: no revela si el correo está autorizado
        }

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
        $e = $i->estadoEnlace((string) $r->input('token', ''), (string) $r->input('email', ''));

        // `ahora` y `expira` son del SERVIDOR: el contador del navegador no depende del reloj del equipo del usuario.
        return response()->json(['valido' => $e['estado'] === 'vigente', 'estado' => $e['estado'], 'ahora' => $e['ahora'], 'expira' => $e['expira'], 'restante' => $e['restante'],
            'minutos' => (int) config('anfeca_admin.inicializacion.minutos_enlace')])->header('Cache-Control', 'no-store, private');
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
            return redirect()->route('admin.activacion')->withErrors(['activacion' => self::MENSAJES[$motivo] ?? self::MENSAJES['error_de_activacion']]);
        }

        return redirect()->route('login')->with('status', 'Perfil técnico activado. Ya puede iniciar sesión.');
    }

    private function vista(string $v, array $datos = [])
    {
        return response()->view($v, $datos)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }
}
