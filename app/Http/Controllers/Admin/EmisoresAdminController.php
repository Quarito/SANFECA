<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\FacultadEmision;
use Illuminate\Http\Request;

/** Plan D: el administrador técnico (facultad `usuarios`) otorga o retira la facultad de emisión de invitaciones a superusuarios nacionales de OTRA persona. */
final class EmisoresAdminController extends Controller
{
    public function pagina(Request $r)
    {
        AutorizacionAdmin::exigir($r->user(), AutorizacionAdmin::PRIVILEGIO_USUARIOS);

        return response()->view('admin.emisores', ['titulo' => 'Emisores de invitaciones', 'props' => ['urls' => ['datos' => route('admin.emisores.datos'), 'cambiar' => url('/admin/emisores/{id}/{op}'), 'reautenticar' => route('admin.reautenticar')]]]);
    }

    public function datos(Request $r)
    {
        AutorizacionAdmin::exigir($r->user(), AutorizacionAdmin::PRIVILEGIO_USUARIOS);

        return response()->json(['datos' => FacultadEmision::listar()])->header('Cache-Control', 'no-store');
    }

    public function cambiar(Request $r, int $id, string $op)
    {
        AutorizacionAdmin::exigir($r->user(), AutorizacionAdmin::PRIVILEGIO_USUARIOS);
        $d = $r->validate(['password' => 'required|string|max:255']);
        abort_unless(in_array($op, ['otorgar', 'retirar'], true), 404);
        try {
            FacultadEmision::cambiar($r, $r->user(), $id, $op === 'otorgar', $d['password']);

            return response()->json(['ok' => true]);
        } catch (\Throwable $e) {
            $m = $e instanceof \DomainException ? $e->getMessage() : '';

            return response()->json(['message' => match ($m) {
                'autootorgamiento' => 'No puedes otorgar la facultad a tu propia persona.', 'no_autorizado' => 'Contraseña incorrecta o sin la facultad de usuarios.',
                'objetivo' => 'La cuenta no es un superusuario nacional elegible.', 'sin_cambio' => 'La cuenta ya tiene ese estado.', default => 'Operación rechazada.',
            }], 422);
        }
    }
}
