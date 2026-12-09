<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\CuentasAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use App\Services\Anfeca\NombrePropio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** F17-02 · Operaciones SENSIBLES sobre cuentas administrativas: privilegio `admin_usuarios` + reautenticación + validación en Laravel + auditoría. */
class UsuariosAdminController extends Controller
{
    public function __construct(private readonly CuentasAdmin $cuentas)
    {
    }

    private function clave(): Password
    {
        return Password::min(12)->letters()->mixedCase()->numbers()->symbols();
    }

    /** Ejecuta una operación sensible dejando evidencia también cuando se RECHAZA (validación o regla de negocio). */
    private function auditado(Request $r, string $accion, ?int $objetivo, callable $f): mixed
    {
        \App\Services\Admin\AuditoriaAdmin::exigirDisponible();
        try {
            return $f();
        } catch (\Illuminate\Validation\ValidationException $e) {
            AutorizacionAdmin::auditar($r, $accion, $objetivo, 'rechazada', ['codigo' => 'validacion']);
            throw $e;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            AutorizacionAdmin::auditar($r, $accion, $objetivo, 'rechazada', ['codigo' => 'http_'.$e->getStatusCode()]);
            throw $e;
        }
    }

    public function alta(Request $r): JsonResponse
    {
        AutorizacionAdmin::exigir($r->user(), AutorizacionAdmin::PRIVILEGIO_USUARIOS);
        $d = $r->validate([
            'perfil' => ['required', 'in:superusuario,coordinador'],
            'nombre' => ['required', 'string', 'max:150', 'regex:'.NombrePropio::PATRON],
            'paterno' => ['required', 'string', 'max:60', 'regex:'.NombrePropio::PATRON],
            'materno' => ['nullable', 'string', 'max:60', 'regex:'.NombrePropio::PATRON],
            'curp' => ['required', 'string', 'size:18', 'regex:/^[A-Za-z]{4}[0-9]{6}[HMhm][A-Za-z]{5}[A-Za-z0-9][0-9]$/'],
            'rfc' => ['required', 'string', 'min:12', 'max:13', 'regex:/^[A-Za-zÑ&]{3,4}[0-9]{6}[A-Za-z0-9]{3}$/u'],
            'correo' => ['required', 'email:rfc', 'max:150'],
            'password' => ['required', 'string', 'confirmed', $this->clave()],
            'zona' => ['exclude_unless:perfil,coordinador', 'required', 'integer', 'between:1,7'],
            'institucion' => ['exclude_unless:perfil,coordinador', 'required', 'integer', 'min:1'],
        ]);
        $res = $this->auditado($r, 'alta_cuenta', null, fn () => $this->cuentas->alta($r, $d, $d['password']));

        return response()->json($res, 201);
    }

    public function operacion(Request $r, int $id, string $op): JsonResponse
    {
        AutorizacionAdmin::exigir($r->user(), AutorizacionAdmin::PRIVILEGIO_USUARIOS);
        abort_unless(in_array($op, ['desactivar', 'activar', 'restablecer', 'editar', 'nueva-liga'], true), 404);
        $res = $this->auditado($r, str_replace('-', '_', $op), $id, fn () => match ($op) {
            'desactivar' => $this->cuentas->desactivar($r, $id),
            'activar' => $this->cuentas->activar($r, $id, ($d = $r->validate(['password' => ['nullable', 'string', 'confirmed', $this->clave()]]))['password'] ?? null),
            'restablecer' => $this->cuentas->restablecer($r, $id, $r->validate(['password' => ['required', 'string', 'confirmed', $this->clave()]])['password']),
            'editar' => $this->cuentas->editar($r, $id, $r->validate([
                'nombre' => ['required', 'string', 'max:150', 'regex:'.NombrePropio::PATRON], 'paterno' => ['required', 'string', 'max:60', 'regex:'.NombrePropio::PATRON],
                'materno' => ['nullable', 'string', 'max:60', 'regex:'.NombrePropio::PATRON], 'zona' => ['nullable', 'integer', 'between:1,7'], 'institucion' => ['nullable', 'integer', 'min:1'],
            ])),
            'nueva-liga' => $this->cuentas->nuevaLiga($r, $id),
        });

        return response()->json($res);
    }
}
