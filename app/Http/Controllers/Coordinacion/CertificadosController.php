<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\CertificadosOperativos;
use App\Services\Anfeca\HistoricoCertificados;
use App\Services\Anfeca\ConsultaRefrendo;
use App\Services\Coordinacion\AlcanceZona;
use Illuminate\Http\Request;
use App\Services\Coordinacion\SeguimientoCertificaciones;
use Illuminate\Support\Facades\DB;

/**
 * Visor institucional de antecedentes y certificados operativos.
 *
 * Restringido al superusuario con alcance nacional.
 * No realiza escrituras en PostgreSQL.
 * Los registros operativos no acreditados se muestran por separado.
 */
final class CertificadosController extends Controller
{
    public function index(
        Request $request,
        AlcanceZona $alcance,
        HistoricoCertificados $historico,
        CertificadosOperativos $operativos,
        ConsultaRefrendo $consulta,
        SeguimientoCertificaciones $seguimiento
    ) {
        abort_unless(
            $alcance->esNacional($request->user()),
            403
        );

        $datos = $request->validate([
            'modalidad' => [
                'nullable',
                'in:inicial,refrendo',
            ],
            'folio' => [
                'nullable',
                'string',
                'regex:/^[0-9]{1,7}$/',
            ],
        ], [
            'folio.regex' => 'Capture un folio de uno a siete dígitos.',
        ]);

        $folio = trim($datos['folio'] ?? '');

        $eventos = collect();
        $certificados = collect();
        $antecedente = null;
        $vigencia = null;

        if ($folio !== '') {
            $eventos = DB::table('historico_certificado')
                ->where('hice_folio_certificado', $folio)
                ->orderBy('hice_id_historico_certificado')
                ->get([
                    'hice_id_historico_certificado',
                    'hice_numero_certificacion',
                    'hice_anio_certificacion',
                    'hice_tipo',
                    'hice_nombre',
                    'hice_apaterno',
                    'hice_amaterno',
                    'hice_area_certificacion',
                ])
                ->sortBy(
                    fn ($e) => (int) $e->hice_numero_certificacion
                )
                ->values();

            $antecedente = $historico->certificado(
                $folio,
                'ANFECA'
            );

            if ($antecedente !== null) {
                $vigencia = $consulta
                    ->verificarVigenciaRefrendo($antecedente);
            }

            $certificados = $operativos
                ->porFolio($folio)
                ->map(fn ($c) => [
                    'certificado' => $c,
                    'refrendos' => $operativos->refrendos(
                        (int) $c->cert_id_certificado
                    ),
                ]);
        }

        return response()
            ->view('coordinacion.certificados', [
                'folio' => $folio,
                'resumenTramites' => $seguimiento->resumen(),
                'tramitesCertificacion' => $seguimiento->listado(
                    $datos['modalidad'] ?? null
                ),
                'modalidadSeleccionada' =>
                    $datos['modalidad'] ?? null,
                'eventos' => $eventos,
                'antecedente' => $antecedente,
                'vigencia' => $vigencia,
                'certificados' => $certificados,
            ])
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
