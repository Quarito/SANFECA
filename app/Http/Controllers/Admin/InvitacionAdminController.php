<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\FacultadEmision;
use App\Services\Admin\InvitacionesAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Plan D: panel del operador (Coordinación Nacional → Altas administrativas) y pantalla pública del destinatario. Toda autorización se resuelve en el servicio (backend). */
final class InvitacionAdminController extends Controller
{
    private const MENSAJES = [
        'sin_facultad' => 'No cuentas con la facultad de emisión de invitaciones.', 'reautenticacion' => 'Tu contraseña no es correcta.',
        'duplicada' => 'Ya existe una invitación sin concluir para ese correo, cuenta o alias. Renuévala o revócala.', 'alias_no_disponible' => 'El alias no está disponible.',
        'cuenta_admin_existente' => 'Esa persona ya tiene una cuenta administrativa: usa la recuperación controlada.', 'cuenta_no_recuperable' => 'La cuenta elegida no puede recuperarse por este medio.',
        'correo_no_registrado' => 'El correo no es el registrado para la persona de esa cuenta.', 'correo_ambiguo' => 'El correo está asociado a más de una persona.',
        'buzon_ocupado' => 'Ese correo ya se usa como identificador de otra cuenta.', 'autoinvitacion' => 'No puedes invitar a tu propia persona.',
        'espera' => 'Espera un minuto antes de reenviar.', 'estado' => 'La invitación ya no admite esta operación.', 'vencida' => 'La invitación está vencida: renuévala.',
        'correo' => 'El correo no pudo enviarse. Intenta reenviar.', 'persona' => 'La persona asociada al correo no está disponible.',
    ];

    public function __construct(private readonly InvitacionesAdmin $servicio)
    {
    }

    // ------------------------------------------------------------------------------------------------ operador

    public function panel(Request $request)
    {
        abort_unless($this->servicio->puedeEmitir($request->user()), 403);

        return response()->view('coordinacion.altas', ['props' => ['urls' => ['datos' => route('coordinacion.altas.datos'), 'accion' => route('coordinacion.altas.gestionar')]]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function datos(Request $request)
    {
        abort_unless($this->servicio->puedeEmitir($request->user()), 403);
        try {
            return response()->json(['invitaciones' => $this->servicio->listar($request->user()), 'candidatos' => $this->servicio->candidatos($request->user())])->header('Cache-Control', 'no-store');
        } catch (\Throwable) {
            return response()->json(['message' => 'No fue posible consultar las invitaciones.'], 503);
        }
    }

    public function gestionar(Request $request)
    {
        abort_unless($this->servicio->puedeEmitir($request->user()), 403);
        $v = Validator::make($request->json()->all() ?: $request->all(), [
            'accion' => 'required|in:crear,reenviar,renovar,revocar,renunciar', 'password' => 'required|string|max:255', 'confirmar' => 'accepted',
            'id' => ['required_unless:accion,crear,renunciar', 'nullable', 'string', 'regex:/^inv-[a-f0-9]{32}$/D'],
            'operacion' => 'required_if:accion,crear|in:alta,recuperar', 'email' => 'required_if:accion,crear|nullable|email|max:150',
            'alias' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._%+\-]{0,63}$/D'], 'usuario' => 'required_if:operacion,recuperar|nullable|integer|min:1',
            'horas' => 'nullable|integer|min:1|max:'.InvitacionesAdmin::MAX_HORAS, 'facultades' => 'nullable|in:tecnico,tecnico_usuarios',
        ]);
        if ($v->fails()) {
            return response()->json(['message' => 'Revisa los campos y la confirmación.'], 422);
        }
        $d = $v->validated();
        $u = $request->user();
        try {
            $r = match ($d['accion']) {
                'crear' => $this->servicio->crear($u, $d),
                'reenviar' => $this->servicio->reenviar($u, $d['id'], $d['password']),
                'renovar' => $this->servicio->reenviar($u, $d['id'], $d['password'], (int) ($d['horas'] ?? 72)),
                'revocar' => $this->servicio->revocar($u, $d['id'], $d['password']),
                'renunciar' => $this->renunciar($request, $d['password']),
            };

            return response()->json($r)->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            $m = $e instanceof \DomainException ? $e->getMessage() : '';

            return response()->json(['message' => self::MENSAJES[$m] ?? 'Operación rechazada. Verifica los datos y tu contraseña.'], $m === 'sin_facultad' ? 403 : 422);
        }
    }

    private function renunciar(Request $request, string $clave): array
    {
        FacultadEmision::renunciar($request, $request->user(), $clave);

        return ['renunciada' => true];
    }

    // ------------------------------------------------------------------------------------------------ destinatario (público)

    public function formulario()
    {
        return response()->view('admin.invitacion')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function estado(Request $request)
    {
        $v = Validator::make($request->json()->all() ?: $request->all(), ['id' => ['required', 'string', 'regex:/^inv-[a-f0-9]{32}$/D'], 'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']]);
        if ($v->fails()) {
            return response()->json(['valida' => false])->header('Cache-Control', 'no-store');
        }

        return response()->json($this->servicio->validarEnlace($v->validated()['id'], $v->validated()['token']))->header('Cache-Control', 'no-store');
    }

    public function completar(Request $request)
    {
        $v = Validator::make($request->json()->all() ?: $request->all(), [
            'id' => ['required', 'string', 'regex:/^inv-[a-f0-9]{32}$/D'], 'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'], 'email' => ['required', 'string', 'email', 'max:150'],
            'curp' => ['required', 'string', 'size:18', 'regex:'.RecuperacionCuentas::PATRON_CURP], 'rfc' => 'required|string|min:12|max:13',
            'nombre' => 'nullable|string|max:100', 'apellido' => 'nullable|string|max:60', 'apellido_materno' => 'nullable|string|max:60',
            'password' => ['required', 'string', 'confirmed', 'max:72', Password::min(12)],
        ]);
        if ($v->fails()) {
            return response()->json(['message' => 'Revisa los campos: la contraseña debe tener al menos 12 caracteres y coincidir con su confirmación.'], 422);
        }
        try {
            return response()->json($this->servicio->completar($v->validated()))->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            $m = $e instanceof \DomainException ? $e->getMessage() : '';

            return response()->json(['message' => $m === 'consumida' ? 'Esta invitación ya fue utilizada. Inicia sesión con tu cuenta.'
                : 'No se pudo completar. Verifica el correo, tus datos y la vigencia del enlace; si persiste, solicita una invitación nueva.'], 422);
        }
    }
}
