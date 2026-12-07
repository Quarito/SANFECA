<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\AlcanceZona;
use App\Services\Coordinacion\CorreccionCertificados;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Corrección administrativa de folio y años de certificados y refrendos operativos acreditados.
 * Solo superusuario. Exige motivo, confirmación y versión vigente; deja evidencia y señala solicitudes afectadas.
 */
final class CorreccionCertificadosController extends Controller
{
    public function corregir(Request $request, AlcanceZona $alcance, CorreccionCertificados $correcciones, int $certificado)
    {
        abort_unless($alcance->esNacional($request->user()), 403);

        $datos = $request->validate([
            'folio' => ['required', 'string', 'regex:/^[0-9]{1,7}$/D'],
            'anio' => ['required', 'integer', 'between:1990,2100'],
            'refrendos' => ['nullable', 'array'],
            'refrendos.*' => ['required', 'integer', 'between:1990,2100'],
            'motivo' => ['required', 'string', 'min:5', 'max:300'],
            'confirmacion' => ['accepted'],
            'version' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ], [
            'folio.regex' => 'Capture un folio de uno a siete dígitos.',
            'motivo.required' => 'Capture el motivo de la corrección.',
            'motivo.min' => 'Capture un motivo de 5 a 300 caracteres.',
            'motivo.max' => 'Capture un motivo de 5 a 300 caracteres.',
            'confirmacion.accepted' => 'Confirme la corrección para continuar.',
        ]);

        try {
            $resultado = $correcciones->corregir(
                $request->user(),
                $certificado,
                $datos['folio'],
                (int) $datos['anio'],
                array_map('intval', $datos['refrendos'] ?? []),
                $datos['motivo'],
                $datos['version']
            );
        } catch (ValidationException $e) {
            return redirect()->route('coordinacion.certificados', ['folio' => $request->input('folio_consulta', $datos['folio'])])
                ->withErrors($e->errors())->withInput();
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('coordinacion.certificados', ['folio' => $request->input('folio_consulta', $datos['folio'])])
                ->withErrors(['correccion' => 'No fue posible aplicar la corrección. Consulte el registro e intente de nuevo.']);
        }

        return redirect()->route('coordinacion.certificados', ['folio' => $datos['folio']])
            ->with('correccion_aplicada', [
                'cambios' => count($resultado['cambios']),
                'solicitudes' => $resultado['solicitudes_para_revision'],
            ]);
    }
}
