<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\CertificadosOperativos;
use App\Services\Anfeca\HistoricoCertificados;
use App\Services\Anfeca\ConsultaRefrendo;
use App\Services\Anfeca\VigenciaCertificadoOperativo;
use App\Services\Coordinacion\AlcanceZona;
use Illuminate\Http\Request;
use App\Services\Anfeca\ProcedenciaCertificados;
use App\Services\Coordinacion\CorreccionCertificados;
use App\Services\Coordinacion\SeguimientoCertificaciones;
use Illuminate\Support\Facades\DB;

/**
 * Visor institucional de antecedentes y certificados operativos.
 *
 * Restringido al superusuario con alcance nacional.
 * Permite correcciones administrativas de años acreditados.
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
        SeguimientoCertificaciones $seguimiento,
        VigenciaCertificadoOperativo $calculoOperativo,
        ProcedenciaCertificados $procedencia,
        CorreccionCertificados $correcciones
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

        $folios = $procedencia->resolverFolio($folio);
        $folioHistorico = $folios['historico'];
        $folioOperativo = $folios['operativo'];

        $eventos = collect();
        $certificados = collect();
        $antecedente = null;
        $vigencia = null;

        $vigenciaOperativa = null;
        $observacionesOperativas = [];


        if ($folio !== '') {
            $eventos = DB::table('historico_certificado')
                ->where('hice_folio_certificado', $folioHistorico)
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
                $folioHistorico,
                'ANFECA'
            );

            if ($antecedente !== null) {
                $vigencia = $consulta
                    ->verificarVigenciaRefrendo($antecedente);
            }

            $certificados = $operativos
                ->porFolio($folioOperativo)
                ->map(function ($c) use (
                    $operativos,
                    $calculoOperativo,
                    $procedencia,
                    $correcciones
                ) {

                    $refrendos = $operativos->refrendos(
                        (int) $c->cert_id_certificado
                    );

                    $origen = $procedencia->consultar(
                        (int) $c->cert_id_certificado
                    );

                    return [
                        'procedencia' => $origen,
                        'version' => $origen
                            ? $correcciones->version($origen)
                            : null,
                        'certificado' => $c,
                        'refrendos' => $refrendos,
                        'calculo' => $calculoOperativo
                            ->calcular($c, $refrendos),
                    ];
                });

            if ($certificados->count() > 1) {

                $observacionesOperativas[] =
                    'Existen varios certificados operativos '
                    .'con el mismo folio. Requiere conciliación.';

            } elseif ($certificados->count() === 1) {

                $registro = $certificados->first();

                // Un folio por si solo no acredita titularidad.
                // Se muestra el calculo para revision administrativa,
                // no para autorizar un nuevo tramite.

                $vigenciaOperativa = $registro['calculo'];

                $observacionesOperativas[] =
                    'Cálculo operativo sujeto a verificación '
                    .'de titularidad y procedencia.';

            } elseif ($antecedente !== null) {

                $observacionesOperativas[] =
                    'Antecedente histórico sin certificado operativo.';

                if (count(
                    $consulta->refrendos($antecedente)
                ) > 0) {

                    $observacionesOperativas[] =
                        'La transferencia de refrendos históricos '
                        .'requiere acreditar el artículo 13.';
                }
            }
        }

        return response()
            ->view('coordinacion.certificados', [
                'folio' => $folio,
                'folioHistorico' => $folioHistorico,
                'folioOperativo' => $folioOperativo,
                'resumenTramites' => $seguimiento->resumen(),
                'tramitesCertificacion' => $seguimiento->listado(
                    $datos['modalidad'] ?? null
                ),
                'modalidadSeleccionada' =>
                    $datos['modalidad'] ?? null,
                'eventos' => $eventos,
                'antecedente' => $antecedente,
                'vigencia' => $vigencia,
                'vigenciaOperativa' => $vigenciaOperativa,
                'observacionesOperativas' =>
                    $observacionesOperativas,

                'certificados' => $certificados,
            ])
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function corregir(
        Request $request,
        int $certificado,
        AlcanceZona $alcance,
        CorreccionCertificados $correcciones
    ) {
        abort_unless(
            $alcance->esNacional($request->user()),
            403
        );

        $datos = $request->validate([
            'folio_operativo' => [
                'required',
                'string',
                'regex:/^[0-9]{1,7}$/D',
            ],
            'anio' => [
                'required',
                'integer',
                'digits:4',
                'min:1900',
                'max:'.now('America/Mexico_City')->year,
            ],
            'refrendos' => ['present', 'array'],
            'refrendos.*' => [
                'required',
                'integer',
                'digits:4',
                'min:1900',
                'max:'.now('America/Mexico_City')->year,
            ],
            'motivo' => ['required', 'string', 'min:5', 'max:300'],
            'version' => ['required', 'string', 'size:64'],
            'confirmacion' => ['required', 'accepted'],
        ], [
            'anio.required' => 'Capture el año de certificación.',
            'anio.digits' => 'Capture un año de cuatro dígitos.',
            'anio.max' => 'El año no puede ser futuro.',
            'refrendos.*.required' => 'Capture el año del refrendo.',
            'refrendos.*.digits' => 'Capture un año de cuatro dígitos.',
            'refrendos.*.max' => 'El año no puede ser futuro.',
            'motivo.required' => 'Capture el motivo de la corrección.',
            'motivo.min' => 'El motivo debe contener al menos cinco caracteres.',
            'motivo.max' => 'El motivo no puede superar 300 caracteres.',
            'confirmacion.accepted' => 'Confirme la corrección administrativa.',
        ]);

        try {
            $resultado = $correcciones->corregir(
                $request->user(),
                $certificado,
                $datos['folio_operativo'],
                (int) $datos['anio'],
                array_map('intval', $datos['refrendos']),
                $datos['motivo'],
                $datos['version']
            );
        } catch (\Illuminate\Validation\ValidationException | \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Fallo de infraestructura (p. ej. almacén de evidencia): PostgreSQL no cambió; mensaje claro y diagnóstico en el registro.
            report($e);

            throw \Illuminate\Validation\ValidationException::withMessages([
                'correccion' => 'No fue posible aplicar la corrección; los datos no cambiaron. Consulte el registro e inténtelo de nuevo.',
            ]);
        }

        if ($request->expectsJson()) {
            // Versión nueva del registro corregido, para encadenar otra corrección sin recargar la página.
            $origen = app(ProcedenciaCertificados::class)->consultar($certificado);

            return response()->json([
                'mensaje' => 'Los datos fueron actualizados correctamente.',
                'folio' => $resultado['folio'],
                'solicitudes_revision' => $resultado['solicitudes_para_revision'],
                'version' => $origen ? $correcciones->version($origen) : null,
            ]);
        }

        return redirect()
            ->route('coordinacion.certificados', [
                'folio' => $resultado['folio']
            ])
            ->with(
                'correccion_exitosa',
                'Los datos fueron actualizados correctamente.'
            )
            ->with(
                'solicitudes_revision',
                $resultado['solicitudes_para_revision']
            );
    }
}
