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
            'nombre' => ['nullable', 'string', 'max:150'],
            'folio' => [
                'nullable',
                'string',
                'regex:/^[0-9]{1,7}$/',
            ],
        ], [
            'folio.regex' => 'Capture un folio de uno a siete dígitos.',
        ]);

        $folio = trim($datos['folio'] ?? '');

        $nombreBusqueda = trim($datos['nombre'] ?? '');
        $coincidencias = collect();
        if (mb_strlen($nombreBusqueda) >= 3) {
            // Consulta de candidatos, nunca acredita identidad ni modifica datos.
            $historicos = DB::table('historico_certificado')->select([
                'hice_folio_certificado as folio', 'hice_nombre as nombre',
                'hice_apaterno as paterno', 'hice_amaterno as materno',
            ])->whereRaw("hice_folio_certificado ~ '^[0-9]{1,7}$'");
            $operativosNombre = DB::table('certificado as ce')
                ->join('evaluacion as e', 'ce.cert_id_evaluacion', '=', 'e.eval_id_evaluacion')
                ->join('solicitud as s', 'e.eval_id_solicitud', '=', 's.soli_id_solicitud')
                ->join('persona as p', 's.soli_id_persona', '=', 'p.pers_id_persona')
                ->select(['ce.cert_folio as folio', 'p.pers_nombre as nombre',
                    'p.pers_apellido_paterno as paterno', 'p.pers_apellido_materno as materno'])
                ->whereRaw("ce.cert_folio ~ '^[0-9]{1,7}$'");
            $candidatos = DB::query()->fromSub($historicos->union($operativosNombre), 'titulares');
            foreach (preg_split('/\s+/u', $nombreBusqueda, -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
                $candidatos->whereRaw("strpos(translate(lower(concat_ws(' ', nombre, paterno, materno)), 'áéíóúü', 'aeiouu'), translate(lower(?), 'áéíóúü', 'aeiouu')) > 0", [$palabra]);
            }
            $coincidencias = $candidatos->orderBy('paterno')->orderBy('materno')
                ->orderBy('nombre')->orderBy('folio')->limit(101)->get();
        }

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
                'nombreBusqueda' => $nombreBusqueda,
                'coincidenciasNombre' => $coincidencias,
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
                'correccion' => 'No fue posible confirmar la corrección. Consulte el estado actual del registro y su historial antes de repetirla.',
            ]);
        }

        if ($request->expectsJson()) {
            // CERT-04: volver a consultar el folio canónico para actualizar todas las fichas.
            $request->session()->flash('correccion_exitosa', 'Los datos fueron actualizados correctamente.');
            $request->session()->flash('solicitudes_revision', $resultado['solicitudes_para_revision']);

            return response()->json([
                'mensaje' => 'Los datos fueron actualizados correctamente.',
                'folio' => $resultado['folio'],
                'solicitudes_revision' => $resultado['solicitudes_para_revision'],
                'url_consulta' => route('coordinacion.certificados', ['folio' => $resultado['folio']]),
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
