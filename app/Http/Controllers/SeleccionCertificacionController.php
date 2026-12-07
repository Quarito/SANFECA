<?php

namespace App\Http\Controllers;

use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use App\Services\Anfeca\ConsultaRefrendo;
use App\Services\Anfeca\Convocatorias;
use App\Services\Anfeca\SolicitudActiva;
use App\Services\Anfeca\Tramites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Selección de certificación sobre SOLICITUD (convocatoria, área, tipo de personal, número de certificado).
 * El refrendo solo inicia cuando la persona captura explícitamente el número de su certificado.
 */
class SeleccionCertificacionController extends Controller
{
    public function __construct(
        private readonly Tramites $tramites,
        private readonly ConsultaRefrendo $refrendo,
        private readonly SolicitudActiva $activa,
    ) {
    }

    private const MENSAJE_AREA_SIN_EQUIVALENCIA = 'El área registrada en su certificado histórico no tiene equivalencia en el catálogo de áreas de certificación. Solicite a Coordinación su revisión.';

    /** @return list<string> */
    private function certificacionesPermitidas(Request $request): array
    {
        $disponibles = app(\App\Services\Anfeca\Convocatorias::class)->certificacionesDisponibles();
        $borrador = $this->activa->borrador($request->user());

        return array_values(array_unique(array_merge($disponibles, $borrador ? [(string) $borrador->certificacion] : [])));
    }

    /**
     * H-020: sin borrador y con una solicitud ENVIADA, Certificación se presenta en modo consulta con los datos de
     * PostgreSQL (no de la sesión). Un trámite nuevo solo se inicia con la acción explícita «nuevo_refrendo».
     */
    private function enviadaSinBorrador(Request $request): ?\App\Services\Anfeca\SolicitudVista
    {
        $cuenta = $request->user();
        if ($this->activa->borrador($cuenta)) {
            return null;
        }

        return $this->tramites->ultimaEnviada((int) $cuenta->usua_id_persona);
    }

    private const MENSAJE_ENVIADA = 'Su solicitud ya fue enviada y se presenta en modo consulta. No es posible modificarla.';

    public function create(Request $request)
    {
        $cuenta = $request->user();
        // H-020.1: la solicitud ENVIADA se muestra con el diseño original, con su selección de PostgreSQL y bloqueada.
        $enviada = $this->enviadaSinBorrador($request);
        $solicitud = $this->activa->borrador($cuenta) ?? $enviada;
        $seleccion = $solicitud ? (object) [
            'certificacion' => $solicitud->certificacion,
            'tipo_personal' => $solicitud->tipo_personal,
            // La vista guarda el nombre interno; el formulario muestra la descripción exacta del catálogo.
            'area_certificacion' => \App\Services\Anfeca\Catalogo::descripcionArea($solicitud->area_certificacion) ?? $solicitud->area_certificacion,
        ] : null;

        $resultado = $this->refrendo->consultar($cuenta->id, $seleccion?->certificacion);
        $resultado['certificacion_consultada'] = $seleccion?->certificacion;

        // OBS-027: certificaciones y convocatorias disponibles según PostgreSQL y la fecha del servidor.
        $convocatorias = app(\App\Services\Anfeca\Convocatorias::class)->estadoPantalla();
        if ($enviada) {
            $convocatorias['aviso'] = null;   // consulta: sin aviso de convocatoria
        }
        if ($solicitud) {
            // Un borrador conserva su certificación aunque la convocatoria haya cerrado (no se reasigna).
            $convocatorias['borrador'] = true;
            $convocatorias['certificaciones'] = array_values(array_unique(array_merge($convocatorias['certificaciones'], [$solicitud->certificacion])));
        }
        $tipos = Catalogo::personalAcademicoActivo()->orderBy('tipa_id_tipo_personal_academico')
            ->get(['tipa_id_tipo_personal_academico as id', 'tipa_descripcion as descripcion']);

        return view('registro.certificacion', [
            'convocatorias' => $convocatorias,
            'tiposPersonalIds' => $tipos->pluck('id', 'descripcion'),
            'tiposPersonalReales' => $tipos->pluck('descripcion')->values(),
            'areasReales' => DB::table('area_certificacion')
                ->orderBy('area_id_area_certificacion')
                ->pluck('area_descripcion')->values(),
            'seleccion' => $seleccion,
            'resultadoAntecedentes' => $resultado,
            'numeroCertificadoGuardado' => $solicitud?->tipo_tramite === 'refrendo' ? (string) $solicitud->numero_certificado : '',
            'consulta' => $enviada !== null,
            // H-023: catálogo de organismos (PostgreSQL) y el registrado en la persona; sin valor predeterminado.
            'organismos' => Catalogo::organismosParaSeleccion(
                Catalogo::organismoDePersona((int) $cuenta->usua_id_persona)
            ),
            'organismoPersona' => Catalogo::organismoDePersona((int) $cuenta->usua_id_persona),
            'siguienteConsulta' => $enviada ? ($enviada->tipo_tramite === 'refrendo' ? route('registro.refrendo') : route('registro.formacion')) : null,
        ]);
    }

    public function consultarCertificadoAnterior(Request $request)
    {
        $datos = $request->validate([
            'numero_certificado' => ['required', 'string', 'regex:/^[0-9]{1,7}$/'],
        ]);
        $cuenta = $request->user();
        if (!$cuenta->datosAutorizados()) {
            return response()->json(['mensaje' => 'Complete y autorice sus datos personales antes de consultar.'], 422);
        }
        // H-020: en una solicitud enviada solo se consulta (lectura) el certificado ya vinculado a su refrendo.
        if (($enviada = $this->enviadaSinBorrador($request)) && !($enviada->tipo_tramite === 'refrendo'
            && ltrim((string) $enviada->numero_certificado, '0') === ltrim($datos['numero_certificado'], '0'))) {
            return response()->json(['encontrado' => false, 'mensaje' => self::MENSAJE_ENVIADA], 409);
        }

        $mensajeNoDisponible = 'No fue posible verificar un certificado con los datos proporcionados.';
        $certificado = null;
        $habilitarIncidencia = config('anfeca_8088.confirmacion_antecedentes', false) && !$this->enviadaSinBorrador($request);
        foreach ((array) config('anfeca_8088.certificaciones_soportadas') as $certificacion) {
            // AUD-04: una sola fuente (bandera apagada = histórico; encendida = operativo acreditado) para consulta y guardado.
            $resolucion = $this->refrendo->fuenteAntecedente($cuenta->id, $certificacion, $datos['numero_certificado']);

            // AUD-06: transferencia automática individual, solo con la bandera operativa encendida y solo del folio consultado.
            if ($resolucion['estado'] === 'pendiente_transferencia' && $this->refrendo->operativoActivo()) {
                app(\App\Services\Anfeca\PersistenciaAntecedentes::class)
                    ->transferirFolioDeTitular((int) $cuenta->id, $datos['numero_certificado']);
                $resolucion = $this->refrendo->fuenteAntecedente($cuenta->id, $certificacion, $datos['numero_certificado']);
            }

            if ($resolucion['estado'] === 'verificado') {
                $certificado = $resolucion['certificado'];
            } elseif (in_array($resolucion['estado'], ['requiere_conciliacion', 'pendiente_transferencia'], true)) {
                return response()->json([
                    'encontrado' => false,
                    'mensaje' => 'Los antecedentes requieren revisión por Coordinación.',
                    'incidencia_habilitada' => $habilitarIncidencia,
                ]);
            }
            if ($certificado) {
                break;
            }
        }
        if (!$certificado) {
            // Respuesta genérica: no revela existencia ni titularidad del folio. La acción de reportar sigue disponible.
            return response()->json(['encontrado' => false, 'mensaje' => $mensajeNoDisponible, 'incidencia_habilitada' => $habilitarIncidencia]);
        }
        // OBS-018: el área del refrendo es la del certificado histórico seleccionado.
        $area = \App\Services\Anfeca\Catalogo::areaHistorica($certificado->area_certificacion);
        if (!$area) {
            return response()->json(['encontrado' => false, 'mensaje' => self::MENSAJE_AREA_SIN_EQUIVALENCIA]);
        }

        return response()->json([
            'encontrado' => true,
            'mensaje' => 'Certificado verificado correctamente.',
            'historial' => [
                'area' => $area->descripcion,
                'certificacion' => $certificado->certificacion,
                'primera_vez' => $certificado->primera_vez,
                'origen_antecedentes' => $certificado->origen === 'operativo'
                    ? 'operativo'
                    : 'historico',
                'confirmacion_habilitada' =>
                    config('anfeca_8088.confirmacion_antecedentes', false)
                    && !$this->enviadaSinBorrador($request),
                'incidencia_abierta' =>
                    config('anfeca_8088.confirmacion_antecedentes', false)
                    && app(\App\Services\Anfeca\IncidenciasAntecedentes::class)
                        ->abiertaDe((int) $cuenta->id, (string) $certificado->numero_certificado, $this->organismoCanonico($cuenta)),

                'huella_antecedentes' => $this->huellaAntecedentes(
                    (int) $cuenta->id,
                    $certificado
                ),
                'refrendos' => $this->refrendo->refrendos($certificado),
            ],
        ]);
    }

    public function store(Request $request)
    {
        // H-020: una solicitud enviada no se modifica ni se sustituye por una selección nueva implícita.
        if ($this->enviadaSinBorrador($request) && !($request->input('accion') === 'nuevo_refrendo'
            && filled($request->input('numero_certificado_anterior')))) {
            return $request->expectsJson()
                ? response()->json(['message' => self::MENSAJE_ENVIADA, 'errors' => ['certificacion' => [self::MENSAJE_ENVIADA]]], 409)
                : redirect()->route('registro.certificacion')->with('error', self::MENSAJE_ENVIADA);
        }
        $request->session()->forget('certificado_anterior_validado');
        $datos = $request->validate([
            // OBS-027: solo certificaciones con convocatoria vigente (o la del borrador en curso); la convocatoria exacta
            // se determina después en el servidor, dentro de la transacción.
            'certificacion' => ['required', Rule::in($this->certificacionesPermitidas($request))],
            'tipo_personal' => ['required', 'string', 'max:150', Rule::exists('tipo_personal_academico', 'tipa_descripcion')
                ->whereIn('tipa_id_tipo_personal_academico', Catalogo::TIPOS_PERSONAL_ADMITIDOS)->where('tipa_estado', true)],
            'area_certificacion' => ['required', 'string', 'max:200', Rule::exists('area_certificacion', 'area_descripcion')],
            'numero_certificado_anterior' => ['nullable', 'string', 'regex:/^[0-9]{1,7}$/'],
            'organismo' => ['required', 'integer', function (string $atributo, mixed $valor, \Closure $falla) {
                if (!Catalogo::organismoActivo((int) $valor)) {
                    $falla('Seleccione un organismo válido y habilitado.');
                }
            }],
        ], [
            'organismo.required' => 'Seleccione el organismo al que pertenece.',
            'organismo.integer' => 'Seleccione un organismo válido y habilitado.',
            'certificacion.required' => \App\Services\Anfeca\Convocatorias::SIN_CONVOCATORIA,
            'certificacion.in' => \App\Services\Anfeca\Convocatorias::SIN_CONVOCATORIA,
        ]);
        $cuenta = $request->user();
        $persona = (int) $cuenta->usua_id_persona;
        $numero = trim((string) ($datos['numero_certificado_anterior'] ?? ''));

        $borrador = $this->tramites->borrador($persona);
        if ($borrador && ($aviso = app(Convocatorias::class)->avisoBorrador($borrador))) {
            if ($request->expectsJson()) {
                throw ValidationException::withMessages(['convocatoria' => $aviso['mensaje']]);
            }

            return redirect()->route('registro.certificacion')->with('aviso_convocatoria', $aviso);
        }

        if ($borrador && $borrador->certificacion !== $datos['certificacion']) {
            return redirect()->route('registro.certificacion')->withErrors([
                'certificacion' => 'Ya tiene una solicitud en proceso. Debe continuarla antes de iniciar otra certificación.',
            ]);
        }
        if ($borrador && $borrador->tipo_tramite === 'refrendo' && $numero !== '' && $numero !== (string) $borrador->numero_certificado) {
            return back()->withErrors(['numero_certificado_anterior' => 'El número proporcionado no corresponde al certificado vinculado al refrendo.'])->withInput();
        }
        if ($borrador && $borrador->tipo_tramite === 'inicial' && $numero !== '') {
            return redirect()->route('registro.certificacion')->withErrors([
                'certificacion' => 'Ya existe una solicitud en proceso. Debe continuarla antes de iniciar otra.',
            ]);
        }
        if ($borrador && $borrador->tipo_tramite === 'refrendo') {
            $numero = (string) $borrador->numero_certificado;
        }

        // Refrendo: el certificado debe ser propio, de la certificación elegida y estar en periodo de refrendo.
        $certificado = null;
        if ($numero !== '') {

            // GUARDADO_HOMOLOGADO_V3

            $certificado = $this->antecedenteParaGuardar(
                (int) $cuenta->id,
                $datos['certificacion'],
                $numero
            );

            if (
                $certificado
                && $borrador
                && (string) $borrador->numero_certificado
                    !== (string) $certificado->numero_certificado
            ) {
                throw ValidationException::withMessages([
                    'numero_certificado_anterior' =>
                        'El folio del certificado fue actualizado. Solicite a Coordinación la revisión de su trámite.'
                ]);
            }

            if (!$certificado) {
                return back()->withErrors([
                    'numero_certificado_anterior' => $borrador
                        ? 'No fue posible verificar el certificado histórico vinculado al refrendo.'
                        : 'No fue posible validar el certificado anterior. Verifique el número y la certificación seleccionada.',
                ])->withInput();
            }
            // OBS-018: el área no se elige en refrendo; debe ser la del certificado histórico seleccionado.
            $areaHistorica = \App\Services\Anfeca\Catalogo::areaHistorica($certificado->area_certificacion);
            if (!$areaHistorica) {
                return back()->withErrors(['area_certificacion' => self::MENSAJE_AREA_SIN_EQUIVALENCIA])->withInput();
            }
            if (\App\Services\Anfeca\Catalogo::area($datos['area_certificacion']) !== $areaHistorica->id) {
                return back()->withErrors(['area_certificacion' => 'El área de certificación debe ser la registrada en su certificado histórico: '
                    .$areaHistorica->descripcion.'.'])->withInput();
            }
            $datos['area_certificacion'] = $areaHistorica->descripcion;
            if (!$borrador) {
                $vigencia = $this->refrendo->verificarVigenciaRefrendo($certificado);
                if (!$vigencia['elegible']) {
                    $mensaje = ($vigencia['motivo'] ?? '') === 'certificado_vigente'
                        ? 'El certificado todavía está vigente. Podrá solicitar el siguiente refrendo a partir del año '.$vigencia['proximo_anio'].'.'
                        : 'No fue posible determinar la vigencia del certificado histórico. Se requiere revisión.';

                    return back()->withErrors(['numero_certificado_anterior' => $mensaje])->withInput();
                }
            }
        } elseif (!$borrador && !$this->refrendo->primeraVezPermitida($cuenta->id, $datos['certificacion'], $datos['area_certificacion'])) {
            return redirect()->route('registro.certificacion')->with('error',
                'Ya cuenta con un certificado de '.$datos['certificacion'].' en el área '.$datos['area_certificacion']
                .'. Para refrendarlo, capture el número de su certificado anterior.');
        }

        try {
            $tipo = DB::transaction(function () use ($persona, $datos, $certificado, $borrador, $cuenta, $request) {

                if ($certificado) {
                    DB::selectOne(
                        'SELECT pg_advisory_xact_lock(1062027, -13)'
                    );
                }
                // Serializa las selecciones simultáneas de la misma persona.
                $filaPersona = DB::table('persona')->where('pers_id_persona', $persona)->lockForUpdate()->first();
                // H-023: el organismo se guarda en la persona, en la misma transacción que la selección.
                if ((int) ($filaPersona->pers_id_organismo_accede_certificacion ?? 0) !== (int) $datos['organismo']) {
                    DB::table('persona')->where('pers_id_persona', $persona)
                        ->update(['pers_id_organismo_accede_certificacion' => (int) $datos['organismo']]);
                }
                $actual = $this->tramites->borrador($persona);
                if (($actual?->id) !== ($borrador?->id)) {
                    throw new \RuntimeException('borrador_incompatible');
                }
                if ($certificado) {

                    $vigente = $this->antecedenteParaGuardar(
                        (int) $cuenta->id,
                        $datos['certificacion'],
                        (string) $certificado->numero_certificado
                    );

                    $area = $vigente
                        ? Catalogo::areaHistorica(
                            $vigente->area_certificacion
                        )
                        : null;

                    if (
                        !$vigente
                        || !$area
                        || Catalogo::area(
                            $datos['area_certificacion']
                        ) !== $area->id
                        || (string) $vigente->numero_certificado
                            !== (string) $certificado->numero_certificado
                        || $this->refrendo->refrendos($vigente)
                            !== $this->refrendo->refrendos($certificado)
                        || (string) $vigente->primera_vez
                            !== (string) $certificado->primera_vez
                    ) {
                        throw ValidationException::withMessages([
                            'numero_certificado_anterior' =>
                                'Los antecedentes cambiaron. Consulte nuevamente su certificado.'
                        ]);
                    }

                    if (config(
                        'anfeca_8088.confirmacion_antecedentes',
                        false
                    )) {

                        $this->validarConfirmacionAntecedentes(
                            $request,
                            (int) $cuenta->id,
                            $vigente
                        );
                    }

                    $certificado = $vigente;
                }

                if ($certificado && $this->refrendo->refrendoDuplicado($certificado, $actual?->id)) {
                    throw ValidationException::withMessages([
                        'numero_certificado_anterior' => 'Ya existe una solicitud de refrendo de este certificado en el periodo vigente.',
                    ]);
                }
                if ($actual) {
                    $this->tramites->actualizarSeleccion($actual->id, $datos['tipo_personal'], $datos['area_certificacion']);

                    return $actual->tipo_tramite;
                }
                $this->tramites->crear($persona, $datos['certificacion'], $datos['tipo_personal'], $datos['area_certificacion'],
                    $certificado?->numero_certificado);

                return $certificado ? 'refrendo' : 'inicial';
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'borrador_incompatible') {
                throw $e;
            }

            return redirect()->route('registro.certificacion')->withErrors([
                'certificacion' => 'Ya existe una solicitud en proceso. Debe continuarla antes de iniciar otra.',
            ]);
        }

        if ($tipo === 'refrendo') {
            return redirect()->route('registro.refrendo');
        }

        return redirect()->route('registro.formacion');
    }

    /**
     * Unifica la fuente de antecedentes para el guardado.
     * No modifica certificados ni registros históricos.
     */
    private function antecedenteParaGuardar(
        int $usuario,
        string $certificacion,
        string $folio
    ): ?\Illuminate\Support\Fluent {

        // AUD-04: misma fuente que la consulta (bandera apagada = histórico; encendida = operativo acreditado).
        $resultado = $this->refrendo->fuenteAntecedente($usuario, $certificacion, $folio);

        // AUD-06: si aún no se transfirió, la transferencia individual ocurre aquí (idempotente) antes de guardar.
        if ($resultado['estado'] === 'pendiente_transferencia' && $this->refrendo->operativoActivo()) {
            app(\App\Services\Anfeca\PersistenciaAntecedentes::class)->transferirFolioDeTitular($usuario, $folio);
            $resultado = $this->refrendo->fuenteAntecedente($usuario, $certificacion, $folio);
        }

        $certificado = null;

        if ($resultado['estado'] === 'verificado') {
            $certificado = $resultado['certificado'];
        } elseif (in_array($resultado['estado'], ['requiere_conciliacion', 'pendiente_transferencia'], true)) {
            throw ValidationException::withMessages([
                'numero_certificado_anterior' =>
                    'Los antecedentes requieren revisión por Coordinación.'
            ]);
        }

        if (!$certificado) {
            return null;
        }

        $vigencia = $this->refrendo
            ->verificarVigenciaRefrendo($certificado);

        if (!($vigencia['elegible'] ?? false)) {

            $anio = $vigencia['proximo_anio'] ?? null;

            $mensaje = $anio
                ? 'El certificado continúa vigente. El siguiente refrendo corresponde al año '.$anio.'.'
                : 'No fue posible determinar la vigencia del certificado. Solicite su revisión.';

            throw ValidationException::withMessages([
                'numero_certificado_anterior' => $mensaje
            ]);
        }

        return $certificado;
    }


    /**
     * CONFIRMACION_ANTECEDENTES_V2
     *
     * Vincula la confirmacion con la identidad y
     * los antecedentes efectivamente consultados.
     */
    private function huellaAntecedentes(
        int $usuario,
        \Illuminate\Support\Fluent $certificado
    ): string {
        return $this->refrendo->huellaAntecedentes($usuario, $certificado);
    }

    private function validarConfirmacionAntecedentes(
        Request $request,
        int $usuario,
        \Illuminate\Support\Fluent $certificado
    ): void {

        $datos = $request->validate([
            'confirmacion_antecedentes' => [
                'required',
                'in:si,no'
            ],
            'huella_antecedentes' => [
                'required',
                'string',
                'regex:/^[a-f0-9]{64}$/D'
            ],
            'observacion_antecedentes' => [
                'nullable',
                'required_if:confirmacion_antecedentes,no',
                'string',
                'max:300'
            ]
        ], [
            'confirmacion_antecedentes.required' =>
                'Confirme si la información de certificación es correcta.',
            'observacion_antecedentes.required_if' =>
                'Indique qué información requiere corrección.'
        ]);

        if (!hash_equals(
            $this->huellaAntecedentes(
                $usuario,
                $certificado
            ),
            $datos['huella_antecedentes']
        )) {

            throw ValidationException::withMessages([
                'confirmacion_antecedentes' =>
                    'Los antecedentes cambiaron. Consulte nuevamente su certificado.'
            ]);
        }

        $incidencias = app(\App\Services\Anfeca\IncidenciasAntecedentes::class);
        $folio = (string) $certificado->numero_certificado;
        $organismo = $this->organismoCanonico(Cuenta::find($usuario));

        // AUD-01: solo una incidencia abierta de ESTE certificado (y organismo) bloquea este trámite.
        if ($incidencias->abiertaDe($usuario, $folio, $organismo)) {
            throw ValidationException::withMessages([
                'confirmacion_antecedentes' =>
                    'Su notificación a Coordinación sigue pendiente de atención. No es posible continuar hasta que se resuelva.'
            ]);
        }

        if ($datos['confirmacion_antecedentes'] !== 'si') {

            throw ValidationException::withMessages([
                'confirmacion_antecedentes' =>
                    'Los antecedentes requieren revisión antes de continuar.'
            ]);
        }

        try {
            // AUD-02: la comprobación de incidencia abierta y la escritura de la confirmación comparten el bloqueo por usuario.
            $incidencias->confirmar($usuario, $folio, $datos['huella_antecedentes'], $organismo);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages([
                'confirmacion_antecedentes' =>
                    'Su notificación a Coordinación sigue pendiente de atención. No es posible continuar hasta que se resuelva.'
            ]);
        }
    }

    /** Organismo CANÓNICO del servidor: el de la persona (organismo_accede_certificacion), nunca el que envía el cliente. */
    private function organismoCanonico(?Cuenta $cuenta): ?int
    {
        if (!$cuenta) {
            return null;
        }

        $id = DB::table('persona')->where('pers_id_persona', $cuenta->usua_id_persona)->value('pers_id_organismo_accede_certificacion');

        return $id === null ? null : (int) $id;
    }

    /**
     * Notifica a Coordinación que el solicitante NO confirma sus antecedentes (solo avisos internos, sin correo).
     * AUD-11: el organismo se toma del servidor; un organismo del cliente se valida contra el catálogo y la titularidad.
     * Se permite reportar sin elegibilidad y sin solicitud. Si el servidor no acredita el folio, la respuesta es genérica
     * (no revela existencia ni titularidad) y la incidencia se registra como NO verificada (no bloquea trámites).
     */
    public function reportarIncidencia(Request $request)
    {
        abort_unless(config('anfeca_8088.confirmacion_antecedentes', false), 404);

        $cuenta = $request->user();

        if (!$cuenta->datosAutorizados()) {
            return response()->json(['registrada' => false, 'mensaje' => 'Complete y autorice sus datos personales antes de notificar.'], 422);
        }

        $datos = $request->validate([
            'numero_certificado' => ['required', 'string', 'regex:/^[0-9]{1,7}$/'],
            'observacion_antecedentes' => ['required', 'string', 'max:'.\App\Services\Anfeca\IncidenciasAntecedentes::MAX_OBSERVACION],
            'huella_antecedentes' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'organismo' => ['nullable', 'integer'],
        ], [
            'observacion_antecedentes.required' => 'Indique qué información requiere corrección.',
            'observacion_antecedentes.max' => 'La observación no puede exceder 300 caracteres.',
        ]);

        // Organismo: canónico del servidor; el del cliente solo se acepta si es un organismo activo y coincide con el de la persona.
        $canonico = $this->organismoCanonico($cuenta);
        if (isset($datos['organismo'])) {
            if (!\App\Services\Anfeca\Catalogo::organismoActivo((int) $datos['organismo'])
                || ($canonico !== null && (int) $datos['organismo'] !== $canonico)) {
                throw ValidationException::withMessages(['organismo' => 'Seleccione un organismo válido y habilitado.']);
            }
        }
        $organismo = $canonico ?? (isset($datos['organismo']) ? (int) $datos['organismo'] : null);

        $folio = $datos['numero_certificado'];
        $certificado = null;
        $certificacion = (string) (config('anfeca_8088.certificaciones_soportadas')[0] ?? 'ANFECA');

        foreach ((array) config('anfeca_8088.certificaciones_soportadas') as $c) {
            $r = $this->refrendo->fuenteAntecedente((int) $cuenta->id, $c, $folio);
            if ($r['estado'] === 'verificado' && $r['certificado']) {
                $certificado = $r['certificado'];
                $certificacion = $c;
                break;
            }
        }

        $verificado = $certificado !== null
            && isset($datos['huella_antecedentes'])
            && hash_equals($this->huellaAntecedentes((int) $cuenta->id, $certificado), $datos['huella_antecedentes']);

        // Huella: la del antecedente acreditado; si no se acredita, una huella del servidor ligada a persona, folio y organismo.
        $huella = $verificado
            ? $datos['huella_antecedentes']
            : hash_hmac('sha256', json_encode(['usuario' => (int) $cuenta->id, 'folio' => ltrim($folio, '0'), 'organismo' => $organismo, 'resultado' => 'no_verificado'], JSON_THROW_ON_ERROR), (string) config('app.key'));

        if ($certificado !== null && isset($datos['huella_antecedentes']) && !$verificado) {
            // Huella obsoleta de un folio propio: se informa de forma genérica (sin confirmar ni negar nada de terceros).
            return response()->json(['registrada' => false, 'mensaje' => 'Los antecedentes cambiaron. Consulte nuevamente su certificado.'], 409);
        }

        try {
            $r = app(\App\Services\Anfeca\IncidenciasAntecedentes::class)->registrar(
                (int) $cuenta->id,
                $certificacion,
                $organismo,
                $folio,
                $datos['observacion_antecedentes'],
                $huella,
                $verificado
            );
        } catch (\Throwable $e) {
            report($e);

            if ($e->getMessage() === 'LIMITE DE INCIDENCIAS ABIERTAS') {
                return response()->json(['registrada' => false, 'mensaje' => 'Ya tiene notificaciones pendientes de atención.'], 429);
            }

            // Nunca se informa «registrada» si la persistencia falló.
            return response()->json(['registrada' => false, 'mensaje' => 'No fue posible registrar la notificación. Intente nuevamente más tarde.'], 500);
        }

        return response()->json([
            'registrada' => true,
            'nueva' => $r['nueva'],
            'bloquea' => $verificado,
            'mensaje' => $verificado
                ? 'Su notificación fue enviada a Coordinación. No podrá continuar hasta que se atienda.'
                : 'Su notificación fue enviada a Coordinación para su revisión.',
        ]);
    }
}
