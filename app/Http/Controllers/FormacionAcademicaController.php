<?php

namespace App\Http\Controllers;

use App\Services\Anfeca\FormacionPdm;
use App\Services\Anfeca\Instituciones;
use App\Services\Anfeca\SolicitudActiva;
use App\Services\Anfeca\SolicitudVista;
use App\Services\Anfeca\Tramites;
use App\Services\Catalogos\CatalogoLicenciaturas;
use App\Services\Catalogos\CatalogoPosgrados;
use App\Services\Catalogos\TituloOrigen;
use App\Services\Catalogos\TituloUltimoGrado;
use App\Services\Formacion\RequisitosFormacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

/**
 * Formación académica sobre NIVEL_PROFESIONAL, ESTUDIO_PROFESIONAL, PERSONA_ESTUDIO_PROFESIONAL, PERSONA
 * (institución) y SOLICITUD_DOCUMENTO (historial de títulos y cédulas). Reglas de validación sin cambios.
 */
class FormacionAcademicaController extends Controller
{
    public function __construct(
        private readonly SolicitudActiva $activa,
        private readonly FormacionPdm $formaciones,
        private readonly Tramites $tramites,
        private readonly Instituciones $instituciones,
    ) {
    }

    private function verificarSolicitud(Request $request): ?SolicitudVista
    {
        return $this->activa->borrador($request->user());
    }

    // BLOQUEO DEFINITIVO DE FORMACION ACADEMICA
    private function formacionEstaCompletada(?Fluent $formacion): bool
    {
        return $formacion !== null
            && $formacion->formacion_completada_at !== null;
    }



public function create(Request $request)
    {
        $solicitud = $this->activa->paraConsulta($request->user());
        if (!$solicitud) return redirect()->route("registro.certificacion")->with("error", "No existe una solicitud válida para continuar.");
        // Una solicitud ENVIADA se consulta siempre (solo lectura): la falta de datos de refrendo no la bloquea.
        if ($solicitud->estado !== 'enviado' && $solicitud->tipo_tramite === "refrendo" && !$solicitud->datosRefrendo) return redirect()->route("registro.refrendo")->with("error", "Primero debe completar los datos de refrendo.");
        $formacion = $solicitud->formacionAcademica;

        
        $formacionBloqueada = $solicitud->estado === 'enviado' || $this->formacionEstaCompletada($formacion);

        $catalogoPosgrados = app(CatalogoPosgrados::class)->estado();
        // Se mantiene la licenciatura registrada al refrendar.
        $tituloOrigen = app(TituloOrigen::class);
        $catalogoLicenciaturas = app(CatalogoLicenciaturas::class)->estado();
        $catalogoLicenciaturas['aplica'] = $catalogoLicenciaturas['estado'] === 'activo' && $tituloOrigen->usaCatalogo($solicitud, $formacion);

        return view('registro.formacion-academica', [
            'catalogoPosgrados' => $catalogoPosgrados,
            'catalogoLicenciaturas' => $catalogoLicenciaturas,
            'declaracionPosgrado' => RequisitosFormacion::declaracionActiva($formacion),
            'posgradoObligatorio' => RequisitosFormacion::exigePosgrado($solicitud->area_certificacion),
            'formacionBloqueada' => $formacionBloqueada,
            'solicitud' => $solicitud,
            'areaCertificacion' => $solicitud->area_certificacion,
            'titulosPermitidos' => config(
                'anfeca_equivalencias.areas.'
                . $solicitud->area_certificacion,
                []
            ),
            'formacion' => $formacion,
            'institucionGuardada' => $this->instituciones->detalleFormacion(
                DB::table('persona')->where('pers_id_persona', $solicitud->persona_id)->value('pers_id_institucion')
            ),
        ]);
    }

    public function buscarInstitucion(Request $request): JsonResponse
    {
        abort_unless($this->verificarSolicitud($request), 403);
        $datos = $request->validate([
            'numero_afiliacion' => ['required', 'string', 'max:7'],
        ]);

        $ids = $this->instituciones->porAfiliacion($datos['numero_afiliacion']);
        if ($ids->count() !== 1) {
            return response()->json(['message' => $this->errorAfiliacion($ids->count())], $ids->isEmpty() ? 404 : 409);
        }

        $institucion = $this->instituciones->detalleFormacion($ids->first());
        abort_if($institucion === null, 404, $this->errorAfiliacion(0));

        return response()->json($institucion)->header('Cache-Control', 'private, no-store');
    }

    private function errorAfiliacion(int $coincidencias): string
    {
        return $coincidencias === 0
            ? 'No se encontró una institución con ese número de afiliación.'
            : 'El número de afiliación coincide con más de una institución. Contacta a Coordinación.';
    }

	public function store(Request $request)
        {
            $solicitud = $this->verificarSolicitud($request);
            if (!$solicitud) return redirect()->route("registro.certificacion")->with("error", "No existe una solicitud válida para continuar.");
            if ($solicitud->tipo_tramite === "refrendo" && !$solicitud->datosRefrendo) return redirect()->route("registro.refrendo")->with("error", "Primero debe completar los datos de refrendo.");
            $formacion = $solicitud->formacionAcademica;

		
            // BLOQUEO DEFINITIVO DE FORMACION ACADEMICA
            if ($this->formacionEstaCompletada($formacion)) {
                if ($request->except(['_token']) !== [] || $request->allFiles() !== []) {
                    return redirect()
                        ->route('registro.formacion')
                        ->with('error', 'La formación académica está finalizada y no puede modificarse.');
                }

                return redirect()->route('registro.documentos');
            }

            $esRefrendo = $solicitud->tipo_tramite === 'refrendo';

            // Casilla «Cuento con estudios de posgrado concluidos»: escenario 1 (solo licenciatura) o 2 (con posgrado).
            $declaracion = RequisitosFormacion::declaracionActiva($formacion);
            // Si el formulario no envía la casilla (p. ej., interfaz anterior tras una reversión de código), rige la
            // declaración ya guardada: nunca se reinterpreta ni se pierde.
            $declarada = RequisitosFormacion::declaracion($formacion);
            $valorDeclaracion = $request->input('cuenta_con_posgrado', $declarada === null ? null : ($declarada ? '1' : '0'));
            // Normalizado a texto (un 0 numérico no debe tomarse como escenario 2; un arreglo lo rechaza la validación).
            $valorDeclaracion = is_scalar($valorDeclaracion) ? (string) $valorDeclaracion : null;
            $sinPosgrado = $declaracion && $valorDeclaracion === '0';

	    // Documentos académicos aplicables (centralizado): en el escenario 1 solo los de licenciatura; nunca se
	    // piden de nuevo ni se copian los mismos archivos como «último grado».
		$documentos = $sinPosgrado
		    ? RequisitosFormacion::DOCUMENTOS_ORIGEN
		    : [...RequisitosFormacion::DOCUMENTOS_ORIGEN, ...RequisitosFormacion::DOCUMENTOS_ULTIMO];

		// Durante un refrendo, los documentos de origen
		// solo pueden cargarse cuando no existen físicamente.
		if ($esRefrendo) {
		    $documentosOrigen = [
		        'titulo_origen_archivo',
		        'cedula_origen_archivo',
		    ];

		    foreach ($documentosOrigen as $campo) {
		        $ruta = $formacion?->{$campo};

		        $archivoExiste = !empty($ruta)
		            && Storage::disk(config('anfeca_8088.disco'))->exists($ruta);

		        if ($archivoExiste && $request->hasFile($campo)) {
		            return back()
		                ->withInput()
		                ->withErrors([
		                    $campo =>
		                        'Este documento de origen ya está registrado y no puede sustituirse durante un refrendo.',
		                ]);
		        }
		    }
		}

            $reglas = [
                'nivel_origen' => ['required', Rule::in(['Licenciatura'])],
                'titulo_ultimo_grado' => ['required', 'string', Rule::in(CatalogoPosgrados::AREAS)],
                'institucion_afiliada_id' => ['required', 'exists:institucion,inst_id_institucion'],
            ];

		foreach ($documentos as $campo) {
		    $ruta = $formacion?->{$campo};

		    $archivoExiste = !empty($ruta)
		        && Storage::disk(config('anfeca_8088.disco'))->exists($ruta);

		    // H-027: nuevas cargas y sustituciones exclusivamente PDF (5 MB); lo ya guardado se conserva.
		    $reglas[$campo] = \App\Services\Anfeca\PdfValido::reglas(!$archivoExiste);
		}

            // Reglas de selección del catálogo y de captura explícita de un título.
            $tituloUltimoGrado = app(TituloUltimoGrado::class);
            $tituloOrigen = app(TituloOrigen::class);
            if ($declaracion) {
                // Escenario 1 o 2 (y áreas que exigen posgrado): reglas centralizadas en RequisitosFormacion.
                $reglas = array_merge($reglas, RequisitosFormacion::reglasDeclaracion($sinPosgrado, $declarada, $solicitud->area_certificacion));
            }
            if (!$sinPosgrado) {
                $reglas = array_merge($reglas, $tituloUltimoGrado->reglas());
            }
            $reglas = array_merge($reglas, $tituloOrigen->reglas($solicitud, $formacion));
            // Número de cédula profesional (PEES_CEDULA): obligatorio para cada estudio aplicable. En el escenario 1
            // solo el de origen; el del último grado queda prohibido (ver RequisitosFormacion::reglasDeclaracion).
            foreach ($sinPosgrado ? [RequisitosFormacion::CEDULA_ORIGEN] : [RequisitosFormacion::CEDULA_ORIGEN, RequisitosFormacion::CEDULA_ULTIMO] as $campoCedula) {
                $reglas[$campoCedula] = RequisitosFormacion::reglasCedula();
                // Espacios accidentales al inicio y al final; el valor se conserva como TEXTO (ceros iniciales).
                if (is_string($request->input($campoCedula))) {
                    $request->merge([$campoCedula => trim($request->input($campoCedula))]);
                }
            }
            $manualOrigen = $request->input('modo_titulo_origen') === 'manual'
                && $tituloOrigen->usaCatalogo($solicitud, $formacion);
            $manualPosgrado = $request->input('modo_titulo_ultimo_grado') === 'manual' && !$sinPosgrado;
            $reglaTituloManual = ['required', 'string', 'min:3', 'max:150', 'regex:'.\App\Services\Anfeca\NombrePropio::PATRON_CAPTURA];
            // H-016: espacios normalizados antes de validar; formato y equivalencia en RegistrarTituloProfesional.
            foreach (['titulo_origen_manual', 'titulo_ultimo_grado_manual'] as $campoManual) {
                if (is_string($request->input($campoManual))) {
                    $request->merge([$campoManual => \App\Services\Anfeca\NombrePropio::espaciosCaptura($request->input($campoManual))]);
                }
            }

            if ($manualOrigen) {
                $reglas['modo_titulo_origen'] = ['required', Rule::in(['manual'])];
                $reglas['titulo_origen_manual'] = $reglaTituloManual;
                $reglas['clave_licenciatura_catalogo'] = ['prohibited'];
                $reglas['area_titulo_origen_manual'] = ['required', 'string', Rule::in((array) config(
                    'anfeca_equivalencias.areas.'.$solicitud->area_certificacion, []
                ))];
            }
            $reglas['titulo_ultimo_grado_manual'] = ['prohibited'];
            if ($manualPosgrado) {
                $reglas['modo_titulo_ultimo_grado'] = ['required', Rule::in(['manual'])];
                $reglas['titulo_ultimo_grado_manual'] = $reglaTituloManual;
                $reglas['clave_posgrado_catalogo'] = ['prohibited'];
            }
            // El contrato por ID se conserva para el formulario anterior durante una reversión.
            $capturaManual = $request->exists('numero_afiliacion');
            if ($capturaManual) {
                unset($reglas['institucion_afiliada_id']);
                $reglas['numero_afiliacion'] = ['required', 'string', 'max:7'];
            }
            $datos = $request->validate($reglas, array_merge(
                $tituloUltimoGrado->mensajes(),
                $tituloOrigen->mensajes(),
                RequisitosFormacion::mensajesDeclaracion($solicitud->area_certificacion),
                RequisitosFormacion::mensajesCedula(),
                [
                    'titulo_origen_manual.regex' => 'El nombre del título admite letras (con acentos y Ñ), números, espacios y los signos . , ; : - / ( ) y comillas.',
                    'titulo_ultimo_grado_manual.regex' => 'El nombre del título admite letras (con acentos y Ñ), números, espacios y los signos . , ; : - / ( ) y comillas.',
                ]
            ));

            if ($capturaManual) {
                $ids = $this->instituciones->porAfiliacion($datos['numero_afiliacion']);
                if ($ids->count() !== 1) {
                    throw ValidationException::withMessages(['numero_afiliacion' => $this->errorAfiliacion($ids->count())]);
                }
                $datos['institucion_afiliada_id'] = $ids->first();
                unset($datos['numero_afiliacion']);
            }

            if ($declaracion) {
                $datos['cuenta_con_posgrado'] = !$sinPosgrado;
            }
            $conservarOrigen = !$tituloOrigen->usaCatalogo($solicitud, $formacion);

	    // Las rutas se generan en el servidor,
	    // no se aceptan directamente del formulario.
	    foreach ($documentos as $campo) {
	        unset($datos[$campo]);
	    }

	    // Los archivos se registran como SOLICITUD_DOCUMENTO dentro de la misma transacción.
	    $nuevosArchivos = [];
	    foreach ($documentos as $campo) {
	        if ($request->hasFile($campo)) {
	            $nuevosArchivos[$campo] = $request->file($campo);
	        }
	    }
	    $rutasCreadas = [];

	    try {
	        $guardadoBloqueado = DB::transaction(function () use ($solicitud, $datos, $nuevosArchivos, $sinPosgrado, $conservarOrigen, $tituloOrigen, $tituloUltimoGrado, $manualOrigen, $manualPosgrado, &$rutasCreadas) {
                $solicitudBloqueada = $this->tramites->bloquear($solicitud->id);
                app(\App\Services\Anfeca\EtapasSolicitud::class)->exigirSinInconsistencias((int) $solicitud->id);

                if (!$solicitudBloqueada || $solicitudBloqueada->estado !== 'borrador') {
                    return true;
                }

                if ($this->tramites->tieneEvento($solicitud->id, 'FA')) {
                    return true;
                }

                $formacionBloqueada = $solicitudBloqueada->formacionAcademica;
                if ($manualOrigen && !$tituloOrigen->usaCatalogo($solicitudBloqueada, $formacionBloqueada)) {
                    throw ValidationException::withMessages([
                        'titulo_origen_manual' => 'La licenciatura de origen ya está registrada para este refrendo.',
                    ]);
                }
                $titulos = app(\App\Services\Catalogos\RegistrarTituloProfesional::class);
                if ($manualOrigen) {
                    $datos['clave_licenciatura_catalogo'] = $titulos->resolver(
                        $datos['titulo_origen_manual'], 'Licenciatura', $datos['area_titulo_origen_manual'], 'titulo_origen_manual'
                    );
                }
                if ($manualPosgrado) {
                    $datos['clave_posgrado_catalogo'] = $titulos->resolver(
                        $datos['titulo_ultimo_grado_manual'], $datos['nivel_ultimo_grado'], $datos['titulo_ultimo_grado'],
                        'titulo_ultimo_grado_manual'
                    );
                }
                if (!$sinPosgrado) {
                    $tituloUltimoGrado->validar($datos);
                }
                $tituloOrigen->validar($datos, $solicitudBloqueada, $formacionBloqueada);

                $antes = Storage::disk(config('anfeca_8088.disco'))->allFiles(config('anfeca_8088.carpeta').'/'.$solicitud->id);
                try {
                    $this->formaciones->guardar($solicitud->persona_id, $solicitud->id, $datos, $nuevosArchivos, $sinPosgrado, $conservarOrigen);
                } finally {
                    $rutasCreadas = array_diff(Storage::disk(config('anfeca_8088.disco'))->allFiles(config('anfeca_8088.carpeta').'/'.$solicitud->id), $antes);
                }

                return false;
            });

            if ($guardadoBloqueado) {
                return redirect()
                    ->route('registro.formacion')
                    ->with(
                        'error',
                        'La formación académica ya fue autorizada y no puede modificarse.'
                    );
            }
	    } catch (\Throwable $e) {
	        // Si falla la operación (la transacción ya se revirtió), se retiran los archivos recién escritos.
	        foreach ($rutasCreadas as $ruta) {
	            Storage::disk(config('anfeca_8088.disco'))->delete($ruta);
	        }

            if ($e instanceof \Illuminate\Validation\ValidationException) {
                throw $e;
            }

	        report($e);

	        return back()
	            ->withInput()
	            ->withErrors([
	                'documentos' =>
	                    'Ocurrió un problema al guardar los documentos.',
	            ]);
	    }

	    return redirect()
                ->route('registro.formacion')
                ->with(
                    'success',
                    'Formación académica guardada. Para autorizarla, marca la confirmación y selecciona «Autorizar y continuar».'
                );
	}


    /*
    |--------------------------------------------------------------------------
    | AUTORIZACIÓN DE FORMACIÓN ACADÉMICA
    |--------------------------------------------------------------------------
    */
    public function autorizar(Request $request)
    {
        $solicitud = $this->verificarSolicitud($request);

        if (!$solicitud) {
            return redirect()
                ->route('registro.certificacion')
                ->with('error', 'No existe una solicitud válida.');
        }

        if (
            $solicitud->tipo_tramite === 'refrendo'
            && !$solicitud->datosRefrendo
        ) {
            return redirect()
                ->route('registro.refrendo')
                ->with('error', 'Primero debe completar los datos de refrendo.');
        }

        $request->validate([
            'confirmacion_formacion' => ['required', 'accepted'],
        ], [
            'confirmacion_formacion.required' =>
                'Debes confirmar que tu formación académica es correcta.',
            'confirmacion_formacion.accepted' =>
                'Debes aceptar la confirmación de tu formación académica.',
        ]);

        $respuesta = DB::transaction(function () use ($solicitud) {
            $this->tramites->bloquear($solicitud->id);
            app(\App\Services\Anfeca\EtapasSolicitud::class)->exigirSinInconsistencias((int) $solicitud->id);

            $formacion = $this->formaciones->cargar($solicitud->persona_id, $solicitud->id);

            if (!$formacion) {
                return redirect()
                    ->route('registro.formacion')
                    ->with('error', 'Primero guarda tu formación académica.');
            }

            if ($this->formacionEstaCompletada($formacion)) {
                return redirect()->route('registro.documentos');
            }

            foreach (RequisitosFormacion::campos($formacion) as $campo) {
                if (!RequisitosFormacion::campoCompleto($formacion, $campo)) {
                    return redirect()
                        ->route('registro.formacion')
                        ->with(
                            'error',
                            'Completa todos los datos académicos antes de autorizar.'
                        );
                }
            }

            // Número de cédula profesional: debe estar guardado en PostgreSQL (PEES_CEDULA) antes de autorizar.
            // Solo rige para nuevas autorizaciones: las formaciones ya autorizadas se atienden arriba y no se revalidan.
            if (($faltaCedula = RequisitosFormacion::cedulaFaltante($formacion)) !== null) {
                return redirect()
                    ->route('registro.formacion')
                    ->with('error', RequisitosFormacion::mensajesCedula()[$faltaCedula.'.required'].' Captúralo, selecciona «Guardar» y vuelve a autorizar.');
            }

            if (RequisitosFormacion::faltaPosgradoObligatorio($formacion, $solicitud->area_certificacion)) {
                // El área de certificación cambió después de guardar «solo licenciatura».
                return redirect()
                    ->route('registro.formacion')
                    ->with('error', RequisitosFormacion::mensajePosgradoObligatorio($solicitud->area_certificacion));
            }

            foreach (RequisitosFormacion::documentos($formacion) as $campo) {
                $ruta = $formacion->{$campo};

                if (
                    blank($ruta)
                    || !Storage::disk(config('anfeca_8088.disco'))->exists($ruta)
                ) {
                    return redirect()
                        ->route('registro.formacion')
                        ->with(
                            'error',
                            RequisitosFormacion::soloLicenciatura($formacion)
                                ? 'Debes contar con el título y la cédula de licenciatura antes de autorizar.'
                                : 'Debes contar con los cuatro documentos académicos antes de autorizar.'
                        );
                }
            }

            // Evento «Formación académica autorizada» (ESTADO_SOLICITUD).
            $this->tramites->registrarEvento($solicitud->id, 'FA');

            // «Autorizar y continuar»: tras confirmar el servidor la autorización,
            // se avanza a Documentos probatorios.
            return redirect()
                ->route('registro.documentos');
        });

        // Transferencia automática, individual y transparente de los antecedentes (refrendo). Ocurre DESPUÉS de confirmada la
        // autorización, en su propia transacción: nunca la invalida ni muestra avisos al solicitante.
        if ($solicitud->tipo_tramite === 'refrendo' && $this->tramites->tieneEvento($solicitud->id, 'FA')) {
            app(\App\Services\Anfeca\TransferenciaTransparente::class)
                ->despuesDeAutorizacion((int) $request->user()->id, (string) $solicitud->numero_certificado);
        }

        return $respuesta;
    }

}

