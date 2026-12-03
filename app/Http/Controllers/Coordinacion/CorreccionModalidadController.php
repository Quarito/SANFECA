<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\EdicionAdministrativa;
use App\Services\Coordinacion\CorreccionModalidad;
use Illuminate\Http\Request;

final class CorreccionModalidadController extends Controller
{
    public function antecedente(
        Request $request,
        int $solicitud,
        EdicionAdministrativa $edicion,
        CorreccionModalidad $correccion
    ) {
        $edicion->autorizarUsuario($request->user());

        $datos = $request->validate([
            'numero_certificado' => [
                'required','string','regex:/^[0-9]{1,7}$/',
            ],
            'numero_anterior' => [
                'required','string','max:10',
            ],
            'motivo' => [
                'required','string','min:10','max:240',
            ],
            'confirmacion' => ['required','accepted'],
        ]);

        $resultado = $correccion->corregirAntecedente(
            $request->user(),
            $solicitud,
            $datos['numero_certificado'],
            $datos['numero_anterior'],
            $datos['motivo']
        );

        return response()->json($resultado)
            ->header('Cache-Control', 'private, no-store');
    }

    public function modalidad(
        Request $request,
        int $solicitud,
        EdicionAdministrativa $edicion,
        CorreccionModalidad $correccion
    ) {
        $edicion->autorizarUsuario($request->user());

        $datos = $request->validate([
            'modalidad' => [
                'required','in:inicial,refrendo',
            ],
            'numero_certificado' => [
                'nullable','string','regex:/^[0-9]{1,7}$/',
            ],
            'inciso' => ['nullable','string','max:15'],
            'liga' => ['nullable','string','max:300'],
            'motivo' => [
                'required','string','min:10','max:240',
            ],
            'token' => ['required','string','size:64'],
            'confirmacion' => ['required','accepted'],
        ]);

        $resultado = $correccion->cambiarModalidad(
            $request->user(),
            $solicitud,
            $datos['modalidad'],
            $datos['numero_certificado'] ?? null,
            $datos['inciso'] ?? null,
            $datos['liga'] ?? null,
            $datos['motivo'],
            $datos['token']
        );

        return response()->json($resultado)
            ->header('Cache-Control', 'private, no-store');
    }
}
