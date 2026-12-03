<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use App\Services\Anfeca\PdfValido;
use App\Services\Coordinacion\EdicionAdministrativa;
use App\Services\Coordinacion\SustitucionDocumental;
use App\Services\Coordinacion\SustitucionAcademica;
use Illuminate\Http\Request;

final class EdicionDocumentoController extends Controller
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly SustitucionDocumental $sustitucion,
        private readonly SustitucionAcademica $academica,
    ) {
    }

    public function actualizar(
        Request $request,
        int $solicitud,
        string $campo
    ) {
        $usuario = $request->user();

        abort_unless($usuario instanceof Cuenta, 403);

        $this->edicion->autorizarUsuario($usuario);

        if (SustitucionAcademica::admite($campo)) {
            $datos = $request->validate([
                'confirmacion' => ['required', 'accepted'],
                'archivo' => PdfValido::reglas(true),
                'motivo' => ['required', 'string', 'max:240'],
                'token' => [
                    'required',
                    'string',
                    'regex:/^[a-f0-9]{64}$/',
                ],
            ]);

            $resultado = $this->academica->sustituir(
                $usuario,
                $solicitud,
                $campo,
                $request->file('archivo'),
                $datos['motivo'],
                $datos['token']
            );

            return response()->json($resultado)
                ->header(
                    'Cache-Control',
                    'private, no-store, max-age=0'
                )
                ->header('Pragma', 'no-cache');
        }

        $datos = $request->validate([
            'archivo' => PdfValido::reglas(true),
            'motivo' => ['required', 'string', 'max:240'],
            'token' => [
                'required',
                'string',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'ultimo_evento' => [
                'required',
                'integer',
                'min:1',
            ],
        ]);

        $resultado = $this->sustitucion->sustituir(
            $usuario,
            $solicitud,
            $campo,
            $request->file('archivo'),
            $datos['motivo'],
            $datos['token'],
            (int) $datos['ultimo_evento']
        );

        return response()->json($resultado)
            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            )
            ->header('Pragma', 'no-cache');
    }
}
