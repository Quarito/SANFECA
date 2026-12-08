<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\FormacionPdm;
use App\Services\Catalogos\TituloOrigen;
use App\Services\Catalogos\TituloUltimoGrado;
use App\Services\Catalogos\ProgramasAnuiesPostgres;
use App\Services\Coordinacion\EdicionAdministrativa;
use App\Services\Formacion\RequisitosFormacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EdicionFormacionController extends Controller
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly FormacionPdm $formacion,
        private readonly TituloOrigen $origen,
        private readonly TituloUltimoGrado $ultimo,
    ) {}

    private function estudios(int $persona)
    {
        return DB::table('persona_estudio_profesional as p')
            ->join(
                'estudio_profesional as e',
                'e.espr_id_estudio_profesional',
                '=',
                'p.pees_id_estuido_profesional'
            )
            ->join(
                'nivel_profesional as n',
                'n.nipr_id_nivel_profesional',
                '=',
                'e.espr_id_nivel_profesional'
            )
            ->where('p.pees_id_persona', $persona)
            ->orderBy('p.pees_id_persona_estudio_profesi');
    }

    private function token($modelo): string
    {
        $persona = DB::table('persona')
            ->where('pers_id_persona', $modelo->persona_id)
            ->first([
                'pers_id_institucion',
                'pers_num_afiliacion_institucion',
            ]);

        $estudios = $this->estudios(
            (int) $modelo->persona_id
        )->get();

        return hash('sha256', json_encode([
            $modelo->id,
            $modelo->area_certificacion,
            $modelo->tipo_tramite,
            $persona,
            $estudios,
        ], JSON_THROW_ON_ERROR));
    }

    private function estudioActual(
        $modelo,
        string $campo
    ): ?object {
        $filas = $this->estudios(
            (int) $modelo->persona_id
        )->get();

        $niveles = $campo === 'origen'
            ? ['Licenciatura']
            : RequisitosFormacion::NIVELES_POSGRADO;

        $coincidencias = $filas->filter(
            fn ($fila) => in_array(
                ProgramasAnuiesPostgres::nivelCanonico(
                    $fila->nipr_nivel_profesional
                ),
                $niveles,
                true
            )
        )->values();

        if ($coincidencias->count() !== 1) {
            return null;
        }

        $fila = $coincidencias->first();

        if ($fila->espr_estado !== 'ACT'
            || $fila->espr_id_area_certificacion === null) {
            return null;
        }

        return $fila;
    }

    private function candidatos(object $actual)
    {
        return DB::table('estudio_profesional')
            ->where('espr_estado', 'ACT')
            ->where(
                'espr_id_nivel_profesional',
                $actual->espr_id_nivel_profesional
            )
            ->where(
                'espr_id_area_certificacion',
                $actual->espr_id_area_certificacion
            )
            ->orderBy('espr_nombre');
    }

    private function opcionesCedulas($modelo): array
    {
        $formacion = $this->formacion->cargar(
            (int) $modelo->persona_id,
            (int) $modelo->id
        );

        if (!$formacion) {
            return [];
        }

        $resultado = [];

        foreach ([
            'cedula_origen_numero' => 'origen',
            'cedula_ultimo_grado_numero' => 'ultimo',
        ] as $campo => $papel) {
            if ($papel === 'ultimo'
                && RequisitosFormacion::soloLicenciatura($formacion)) {
                continue;
            }

            $fila = $this->estudioActual($modelo, $papel);

            if ($fila === null) {
                continue;
            }

            $numero = (string) ($fila->pees_cedula ?? '');

            if ($numero !== (string) ($formacion->{$campo} ?? '')) {
                continue;
            }

            $resultado[$campo] = $numero;
        }

        return $resultado;
    }

    private function actualizarCedula(
        $modelo,
        string $campo,
        string $valor
    ): void {
        $this->edicion->protegerDatosCompartidos($modelo);

        $disponibles = $this->opcionesCedulas($modelo);

        abort_unless(
            array_key_exists($campo, $disponibles),
            409,
            'No existe un estudio vigente inequívoco.'
        );

        validator(
            [$campo => $valor],
            [$campo => RequisitosFormacion::reglasCedula()],
            RequisitosFormacion::mensajesCedula()
        )->validate();

        $papel = $campo === 'cedula_origen_numero'
            ? 'origen'
            : 'ultimo';

        $fila = $this->estudioActual($modelo, $papel);

        abort_unless($fila !== null, 409);

        $consulta = DB::table('persona_estudio_profesional')
            ->where(
                'pees_id_persona_estudio_profesi',
                $fila->pees_id_persona_estudio_profesi
            )
            ->where(
                'pees_id_estuido_profesional',
                $fila->pees_id_estuido_profesional
            )
            ->where('pees_id_persona', $modelo->persona_id);

        $anterior = (clone $consulta)->lockForUpdate()->first();

        abort_unless($anterior !== null, 409);

        abort_unless(
            (string) ($anterior->pees_cedula ?? '')
                === $disponibles[$campo],
            409,
            'La cédula cambió. Actualice el expediente.'
        );

        abort_unless(
            $consulta->update(['pees_cedula' => $valor]) === 1,
            409
        );

        $esperado = (array) $anterior;
        $esperado['pees_cedula'] = $valor;

        abort_unless(
            (array) $consulta->first() === $esperado,
            409,
            'Se detectaron cambios fuera del alcance permitido.'
        );

        $despues = $this->formacion->cargar(
            (int) $modelo->persona_id,
            (int) $modelo->id
        );

        abort_unless(
            $despues
                && (string) $despues->{$campo} === $valor,
            409
        );
    }

    private function tokenCorreccionEstudio($modelo, string $papel): ?string
    {
        $fila = $this->estudioActual($modelo, $papel);

        if (!$fila) {
            return null;
        }

        $documentos = app(
            \App\Services\Coordinacion\DocumentosAplicables::class
        );

        $campos = $papel === 'origen'
            ? RequisitosFormacion::DOCUMENTOS_ORIGEN
            : RequisitosFormacion::DOCUMENTOS_ULTIMO;

        $versiones = [];

        foreach ($campos as $campo) {
            $versiones[$campo] =
                $documentos->version($modelo, $campo)->token();
        }

        return hash('sha256', json_encode([
            $modelo->id,
            $modelo->persona_id,
            $modelo->area_certificacion,
            $papel,
            (array) $fila,
            $versiones,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * OBS-106-015: mensajes específicos en español (campo afectado, regla incumplida y acción necesaria) para la corrección
     * de estudio. Se expanden a las reglas usadas porque Laravel no admite comodines por campo en los mensajes.
     */
    private function mensajesCorreccionEstudio(): array
    {
        $porCampo = [
            'papel' => 'Seleccione el estudio que se corrige (estudios de origen o último grado).',
            'estudio' => 'Seleccione un título profesional de la lista del catálogo institucional.',
            'titulo_pdf' => 'Adjunte el PDF del título (formato PDF válido, máximo 5 MB).',
            'cedula_pdf' => 'Adjunte el PDF de la cédula (formato PDF válido, máximo 5 MB).',
            'motivo' => 'Capture el motivo de la corrección (máximo 240 caracteres).',
            'confirmacion' => 'Marque la confirmación de que el título, la cédula y los documentos corresponden a la misma persona y estudio.',
            'token_estudio' => 'La pantalla perdió la referencia del estudio. Actualice el expediente e inténtelo de nuevo.',
        ];
        $mensajes = [];
        foreach ($porCampo as $campo => $texto) {
            foreach (['required', 'string', 'integer', 'min', 'max', 'in', 'accepted', 'regex', 'file', 'mimes', 'mimetypes', 'uploaded'] as $regla) {
                $mensajes["$campo.$regla"] = $texto;
            }
        }
        $formato = 'El número de cédula profesional solo admite letras y números, sin espacios ni caracteres especiales. Corrija el valor capturado.';

        return $mensajes + [
            'cedula.required' => 'Capture el número de cédula profesional del estudio que se corrige.',
            'cedula.max' => 'El número de cédula profesional no debe exceder los '.RequisitosFormacion::CEDULA_MAXIMO.' caracteres.',
            'cedula.regex' => $formato,
            'cedula.string' => $formato,
        ];
    }

    private function corregirEstudio(
        \Illuminate\Http\Request $request,
        int $solicitud
    ) {
        $actor = $request->user();

        $this->edicion->autorizarUsuario($actor);

        $datos = $request->validate([
            'papel' => ['required', 'in:origen,ultimo'],
            'estudio' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'cedula' => RequisitosFormacion::reglasCedula(),
            'titulo_pdf' => \App\Services\Anfeca\PdfValido::reglas(true),
            'cedula_pdf' => \App\Services\Anfeca\PdfValido::reglas(true),
            'motivo' => ['required', 'string', 'max:240'],
            'confirmacion' => ['required', 'accepted'],
            'token_estudio' => [
                'required', 'string', 'regex:/^[a-f0-9]{64}$/',
            ],
        ], $this->mensajesCorreccionEstudio());

        $disco = app(\App\Services\Anfeca\DocumentosPdm::class)
            ->disco();

        $aplicables = app(
            \App\Services\Coordinacion\DocumentosAplicables::class
        );

        $rutasNuevas = [];
        $auditoria = [];

        try {
            $this->edicion->ejecutar(
                $actor,
                $solicitud,
                'formacion_academica',
                function ($modelo) use (
                    $request, $datos, $actor, $disco,
                    $aplicables, &$rutasNuevas, &$auditoria
                ) {
                    $this->edicion
                        ->protegerDatosCompartidos($modelo);

                    $persona = (int) $modelo->persona_id;
                    $papel = $datos['papel'];

                    $formacionAntes = $this->formacion->cargar(
                        $persona, (int) $modelo->id
                    );

                    abort_unless($formacionAntes, 409);

                    abort_if(
                        $papel === 'ultimo'
                        && RequisitosFormacion::soloLicenciatura(
                            $formacionAntes
                        ),
                        409,
                        'El expediente no tiene posgrado vigente.'
                    );

                    $token = $this->tokenCorreccionEstudio(
                        $modelo, $papel
                    );

                    abort_unless(
                        $token !== null
                        && hash_equals(
                            $token, $datos['token_estudio']
                        ),
                        409,
                        'El estudio cambió. Actualice el expediente.'
                    );

                    $opciones = $this
                        ->opcionesCorreccionEstudio($modelo);

                    $destino = collect($opciones[$papel])
                        ->first(fn ($e) =>
                            (int) $e['id'] === (int) $datos['estudio']
                        );

                    abort_unless(
                        $destino !== null,
                        422,
                        'Estudio no disponible o incompatible.'
                    );

                    $fila = $this->estudioActual($modelo, $papel);

                    abort_unless($fila, 409);

                    $tabla = 'persona_estudio_profesional';

                    $consulta = DB::table($tabla)
                        ->where(
                            'pees_id_persona_estudio_profesi',
                            $fila->pees_id_persona_estudio_profesi
                        )
                        ->where(
                            'pees_id_estuido_profesional',
                            $fila->pees_id_estuido_profesional
                        )
                        ->where('pees_id_persona', $persona);

                    $anterior = (clone $consulta)
                        ->lockForUpdate()->first();

                    abort_unless($anterior, 409);

                    $otras = DB::table($tabla)
                        ->where('pees_id_persona', $persona)
                        ->where(
                            'pees_id_persona_estudio_profesi',
                            '<>',
                            $anterior->pees_id_persona_estudio_profesi
                        );

                    abort_if(
                        (clone $otras)
                            ->where(
                                'pees_id_estuido_profesional',
                                (int) $destino['id']
                            )->exists(),
                        409,
                        'La persona ya tiene registrado ese estudio.'
                    );

                    $otrasAntes = (clone $otras)
                        ->orderBy('pees_id_persona_estudio_profesi')
                        ->orderBy('pees_id_estuido_profesional')
                        ->get()->map(fn ($r) => (array) $r)->all();

                    $carpeta = trim(
                        (string) config('anfeca_8088.carpeta'),
                        '/'
                    ).'/'.$modelo->id.'/academicos';

                    $archivos = [];
                    $huellas = [];

                    foreach ([
                        'titulo_pdf' => 'pees_url_titulo',
                        'cedula_pdf' => 'pees_url_cedula',
                    ] as $campo => $columna) {

                        $archivo = $request->file($campo);

                        $nombre = $campo.'_'
                            .bin2hex(random_bytes(16)).'.pdf';

                        $ruta = $carpeta.'/'.$nombre;

                        abort_unless(
                            strlen($ruta) <= 180
                            && $aplicables->rutaSegura($ruta)
                            && !$disco->exists($ruta),
                            409
                        );

                        $hash = hash_file(
                            'sha256', $archivo->getRealPath()
                        );

                        abort_unless(is_string($hash), 422);

                        $rutasNuevas[] = $ruta;

                        $guardado = $disco->putFileAs(
                            $carpeta, $archivo, $nombre
                        );

                        abort_unless(
                            $guardado === $ruta
                            && $disco->exists($ruta),
                            500,
                            'No fue posible almacenar el PDF.'
                        );

                        abort_unless(
                            hash_equals(
                                $hash,
                                hash('sha256', $disco->get($ruta))
                            ),
                            500,
                            'Falló la integridad del PDF.'
                        );

                        $archivos[$columna] = $ruta;
                        $huellas[$campo] = $hash;
                    }

                    $cambios = [
                        'pees_id_estuido_profesional' =>
                            (int) $destino['id'],
                        'pees_cedula' => $datos['cedula'],
                        ...$archivos,
                    ];

                    abort_unless(
                        $consulta->update($cambios) === 1,
                        409
                    );

                    $final = DB::table($tabla)
                        ->where(
                            'pees_id_persona_estudio_profesi',
                            $anterior->pees_id_persona_estudio_profesi
                        )
                        ->where(
                            'pees_id_estuido_profesional',
                            (int) $destino['id']
                        )
                        ->where('pees_id_persona', $persona)
                        ->first();

                    $esperado = array_replace(
                        (array) $anterior, $cambios
                    );

                    abort_unless(
                        (array) $final === $esperado,
                        409,
                        'Se detectaron cambios fuera del alcance.'
                    );

                    $otrasDespues = (clone $otras)
                        ->orderBy('pees_id_persona_estudio_profesi')
                        ->orderBy('pees_id_estuido_profesional')
                        ->get()->map(fn ($r) => (array) $r)->all();

                    abort_unless(
                        $otrasAntes === $otrasDespues,
                        409,
                        'Se modificó otro estudio de la persona.'
                    );

                    $formacionDespues = $this->formacion->cargar(
                        $persona, (int) $modelo->id
                    );

                    abort_unless($formacionDespues, 409);

                    $sufijo = $papel === 'origen'
                        ? 'origen' : 'ultimo_grado';

                    $clave = $papel === 'origen'
                        ? 'clave_licenciatura_catalogo'
                        : 'clave_posgrado_catalogo';

                    abort_unless(
                        $formacionDespues->{$clave}
                            === $destino['clave']
                        && $formacionDespues->{"cedula_{$sufijo}_numero"}
                            === $datos['cedula']
                        && $formacionDespues->{"titulo_{$sufijo}_archivo"}
                            === $archivos['pees_url_titulo']
                        && $formacionDespues->{"cedula_{$sufijo}_archivo"}
                            === $archivos['pees_url_cedula']
                        && $this->mismoValor(
                            $formacionDespues->formacion_completada_at,
                            $formacionAntes->formacion_completada_at
                        )
                        && $formacionDespues->cuenta_con_posgrado
                            === $formacionAntes->cuenta_con_posgrado
                        && $formacionDespues->institucion_afiliada_id
                            === $formacionAntes->institucion_afiliada_id,
                        409,
                        'La formación resultante no es consistente.'
                    );

                    abort_if(
                        RequisitosFormacion::faltaPosgradoObligatorio(
                            $formacionDespues,
                            $modelo->area_certificacion
                        ),
                        422
                    );

                    $auditoria = [
                        'actor' => $actor->id,
                        'solicitud' => $modelo->id,
                        'papel' => $papel,
                        'relacion' =>
                            $anterior->pees_id_persona_estudio_profesi,
                        'estudio_anterior' =>
                            $anterior->pees_id_estuido_profesional,
                        'estudio_nuevo' => $destino['id'],
                        'antes' => (array) $anterior,
                        'despues' => (array) $final,
                        'sha256_archivos_nuevos' => $huellas,
                        'motivo' => $datos['motivo'],
                    ];
                }
            );
        } catch (\Throwable $e) {
            foreach ($rutasNuevas as $ruta) {
                try {
                    $referenciada = DB::table(
                        'persona_estudio_profesional'
                    )->where('pees_url_titulo', $ruta)
                     ->orWhere('pees_url_cedula', $ruta)
                     ->exists();

                    if (!$referenciada) {
                        $disco->delete($ruta);
                    }
                } catch (\Throwable $limpieza) {
                    report($limpieza);
                }
            }

            throw $e;
        }

        // AUD-005.13: el log no acredita una auditoría institucional persistente.
        $auditada = false;

        try {
            \Illuminate\Support\Facades\Log::notice(
                'ANFECA: corrección integral académica',
                $auditoria
            );
        } catch (\Throwable $e) {
            $auditada = false;
        }

        return response()->json([
            'mensaje' => 'Estudio académico corregido.',
            'auditoria_registrada' => $auditada,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function opcionesCorreccionEstudio($modelo): array
    {
        $catalogo = app(ProgramasAnuiesPostgres::class);

        $origen = $this->estudioActual($modelo, 'origen');
        $ultimo = $this->estudioActual($modelo, 'ultimo');

        $admitidas = (array) config(
            'anfeca_equivalencias.areas.'.$modelo->area_certificacion,
            []
        );

        $licenciaturas = collect(
            $catalogo->titulos(['Licenciatura'])
        )->filter(function ($estudio) use ($admitidas) {
            $categoria = $estudio['area']
                ?? (count($admitidas) === 1 ? $admitidas[0] : null);

            return $categoria !== null
                && in_array($categoria, $admitidas, true);
        })->values()->all();

        $posgrados = $catalogo->titulos(
            RequisitosFormacion::NIVELES_POSGRADO
        );

        return [
            'origen_actual' => $origen
                ? (int) $origen->pees_id_estuido_profesional
                : null,
            'ultimo_actual' => $ultimo
                ? (int) $ultimo->pees_id_estuido_profesional
                : null,
            'token_origen' =>
                $this->tokenCorreccionEstudio($modelo, 'origen'),
            'token_ultimo' =>
                $this->tokenCorreccionEstudio($modelo, 'ultimo'),
            'origen' => $licenciaturas,
            'ultimo' => $posgrados,
        ];
    }

    public function opciones($modelo): array
    {
        $persona = (int) $modelo->persona_id;

        $origen = $modelo->tipo_tramite === 'refrendo'
            ? null
            : $this->estudioActual($modelo, 'origen');

        $ultimo = $this->estudioActual($modelo, 'ultimo');

        $institucion = DB::table('persona')
            ->where('pers_id_persona', $persona)
            ->value('pers_id_institucion');

        $titulos = [];

        foreach ([
            'origen' => $origen,
            'ultimo' => $ultimo,
        ] as $campo => $actual) {

            if ($actual !== null) {
                $titulos[$campo] = [
                    'actual' => (int) $actual->pees_id_estuido_profesional,

                    'opciones' => $this->candidatos($actual)
                        ->get([
                            'espr_id_estudio_profesional as id',
                            'espr_nombre as nombre',
                        ]),
                ];
            }
        }

        return [
            'token' => $this->token($modelo),

            'institucion_actual' => $institucion,

            'titulos' => $titulos,
            'cedulas' => $this->opcionesCedulas($modelo),
            'correccion_estudio' => $this->opcionesCorreccionEstudio($modelo),
        ];
    }

    /**
     * Igualdad de valores de la formación antes y después de una corrección. «formacion_completada_at» se reconstruye
     * en cada lectura como un objeto de fecha NUEVO: comparar con === (identidad) fallaba siempre en formaciones
     * autorizadas y producía el HTTP 409 «fuera del alcance permitido» / «formación resultante no es consistente»
     * (OBS-106-008 y OBS-106-014). Las fechas se comparan por instante; el resto de los valores, estrictamente.
     */
    private function mismoValor(mixed $antes, mixed $despues): bool
    {
        if ($antes instanceof \DateTimeInterface || $despues instanceof \DateTimeInterface) {
            return $antes instanceof \DateTimeInterface
                && $despues instanceof \DateTimeInterface
                && $antes->format('Y-m-d H:i:s.u') === $despues->format('Y-m-d H:i:s.u');
        }

        return $antes === $despues;
    }

    private function verificarFormacion(
        $modelo,
        object $formacion
    ): void {
        foreach (RequisitosFormacion::campos($formacion) as $campo) {
            if (!RequisitosFormacion::campoCompleto(
                $formacion,
                $campo
            )) {
                throw ValidationException::withMessages([
                    'valor' => 'La correccion deja incompleta la formacion.',
                ]);
            }
        }

        if (RequisitosFormacion::faltaPosgradoObligatorio(
            $formacion,
            $modelo->area_certificacion
        )) {
            throw ValidationException::withMessages([
                'valor' => 'La certificacion requiere estudios de posgrado.',
            ]);
        }
    }


    private const ETIQUETAS_DIRECTAS = [
        'origen' => 'Título de origen',
        'ultimo' => 'Título del último grado',
        'institucion' => 'Institución de afiliación',
        'cedula_origen_numero' => 'Cédula profesional de origen',
        'cedula_ultimo_grado_numero' => 'Cédula profesional del último grado',
    ];

    private function valoresDirectos($modelo): array
    {

        $opciones = $this->opciones($modelo);

        $valores = [
            'institucion' => (int) $opciones['institucion_actual'],
        ];

        foreach ($opciones['titulos'] as $campo => $grupo) {
            $valores[$campo] = (int) $grupo['actual'];
        }

        return $valores + $opciones['cedulas'];

    }

    private function tokenDirecto($modelo): string
    {
        return $this->token($modelo);
    }

    public function actualizar(Request $request, int $solicitud)
    {
        if ($request->input('operacion') === 'corregir_estudio') {
            return $this->corregirEstudio($request, $solicitud);
        }


        $actor = $request->user();

        $this->edicion->autorizarUsuario($actor);

        try {

            $this->resolverAfiliacion($request);

            $entrada = $request->validate([
                'token' => [
                    'required',
                    'string',
                    'regex:/^[a-f0-9]{64}$/',
                ],
                'datos' => [
                    'required',
                    'array:'.implode(
                        ',',
                        array_keys(self::ETIQUETAS_DIRECTAS)
                    ),
                ],
                'datos.origen' => ['sometimes','nullable','integer','min:1'],
                'datos.ultimo' => ['sometimes','nullable','integer','min:1'],
                'numero_afiliacion' => ['sometimes','nullable','string','max:7'],
                'datos.institucion' => ['sometimes','nullable','integer','min:1'],
                'datos.cedula_origen_numero' => ['sometimes','nullable','string','max:20'],
                'datos.cedula_ultimo_grado_numero' => ['sometimes','nullable','string','max:20'],
                'confirmacion' => ['required','accepted'],
            ]);

            $actualizados = $this->edicion->ejecutar(
                $actor,
                $solicitud,
                'formacion_academica',
                function ($modelo) use (
                    $entrada,
                    $request,
                    $solicitud
                ) {

                    abort_unless(
                        hash_equals(
                            $this->tokenDirecto($modelo),
                            $entrada['token']
                        ),
                        409,
                        'Los datos cambiaron. Actualice el expediente.'
                    );

                    $antes = $this->valoresDirectos($modelo);

                    $tramites = app(
                        \App\Services\Anfeca\Tramites::class
                    );

                    // No mezclar el cambio de estudio con el número
                    // de cédula hasta validar conjuntamente sus documentos.
                    foreach ([
                        'origen' => 'cedula_origen_numero',
                        'ultimo' => 'cedula_ultimo_grado_numero',
                    ] as $estudio => $cedula) {
                        if (isset($entrada['datos'][$estudio])
                            && (int) $entrada['datos'][$estudio]
                                !== ($antes[$estudio] ?? 0)
                            && isset($entrada['datos'][$cedula])
                            && trim((string) $entrada['datos'][$cedula])
                                !== ($antes[$cedula] ?? '')) {
                            abort(
                                409,
                                'Corrija el estudio y sus documentos antes de cambiar la cédula.'
                            );
                        }
                    }

                    foreach ($entrada['datos'] as $campo => $valor) {

                        abort_unless(
                            array_key_exists($campo, $antes),
                            422,
                            'Campo no disponible para correccion.'
                        );

                        if (in_array($campo, [
                            'cedula_origen_numero',
                            'cedula_ultimo_grado_numero',
                        ], true)) {
                            $valor = trim((string) $valor);

                            if ($valor !== $antes[$campo]) {
                                $actual = $tramites->porId($solicitud);
                                abort_unless($actual, 409);

                                $this->actualizarCedula(
                                    $actual,
                                    $campo,
                                    $valor
                                );
                            }

                            continue;
                        }

                        if ((int) $valor === $antes[$campo]) {
                            continue;
                        }

                        abort_unless(
                            (int) $valor > 0,
                            422,
                            'Seleccione un registro existente.'
                        );

                        $actual = $tramites->porId($solicitud);

                        abort_unless($actual, 409);

                        $delegada = $request->duplicate(null, [
                            'campo' => $campo,
                            'valor' => $valor,
                            'token' => $this->tokenDirecto($actual),
                            'confirmacion' => '1',
                        ]);

                        $delegada->setUserResolver(
                            fn () => $request->user()
                        );

                        $this->actualizarCampo(
                            $delegada,
                            $solicitud
                        );
                    }

                    $actual = $tramites->porId($solicitud);

                    abort_unless($actual, 409);

                    $final = $this->valoresDirectos($actual);

                    $cambios = [];

                    foreach ($final as $campo => $valor) {

                        if (
                            array_key_exists($campo, $antes)
                            && $antes[$campo] !== $valor
                        ) {
                            $cambios[] =
                                self::ETIQUETAS_DIRECTAS[$campo];
                        }
                    }

                    return $cambios;
                }
            );

        } catch (ValidationException $e) {

            $e->errorBag = 'admin006';

            throw $e;
        }

        return redirect()
            ->route('coordinacion.solicitudes.ver', $solicitud)
            ->with('admin006_resultado', [
                'mensaje' => $actualizados === []
                    ? 'No se realizaron cambios.'
                    : 'Datos actualizados correctamente.',
                'campos' => $actualizados,
            ]);
    }

    /**
     * OBS-106-007: la institución se corrige capturando la CLAVE (número de afiliación) con el mismo mecanismo del módulo
     * de solicitantes (ClaveInstitucion → Instituciones::porAfiliacion, exactamente una coincidencia). La clave se conserva
     * como texto (ceros iniciales) y se traduce al identificador de INSTITUCION para reutilizar la lógica existente.
     */
    private function resolverAfiliacion(Request $request): void
    {
        $clave = $request->input('numero_afiliacion');
        if ($clave === null || $clave === '') {
            return;
        }
        $id = app(\App\Services\Coordinacion\ClaveInstitucion::class)->idPorClave($clave);
        $datos = (array) $request->input('datos', []);
        $datos['institucion'] = $id;
        $request->merge(['datos' => $datos]);
    }

    private function actualizarCampo(
        Request $request,
        int $solicitud
    )
    {

        $actor = $request->user();

        $this->edicion->autorizarUsuario($actor);

        try {
            $datos = $request->validate([
                'campo' => [
                    'required',
                    'in:origen,ultimo,institucion',
                ],

                'valor' => ['required','integer','min:1'],

                'token' => [
                    'required',
                    'string',
                    'regex:/^[a-f0-9]{64}$/',
                ],

                'confirmacion' => ['required','accepted'],
            ]);

            $this->edicion->ejecutar(
                $actor,
                $solicitud,
                'formacion_academica',
                function ($modelo) use ($datos) {

                    $this->edicion->protegerDatosCompartidos($modelo);

                    $persona = (int) $modelo->persona_id;
                    $valor = (int) $datos['valor'];
                    $campo = $datos['campo'];

                    abort_unless(
                        hash_equals(
                            $this->token($modelo),
                            $datos['token']
                        ),
                        409,
                        'La formacion cambio. Actualice el expediente.'
                    );

                    $antes = $this->formacion->cargar(
                        $persona,
                        $modelo->id
                    );

                    abort_unless($antes, 409);

                    if ($campo === 'institucion') {

                        $institucion = DB::table('institucion')
                            ->where('inst_id_institucion', $valor)
                            ->first();

                        abort_unless($institucion, 422);

                        abort_unless(
                            filled($institucion->inst_numero_afiliacion)
                            && mb_strlen(
                                (string) $institucion->inst_numero_afiliacion
                            ) <= 10,
                            422,
                            'Numero de afiliacion institucional no valido.'
                        );

                        DB::table('persona')
                            ->where('pers_id_persona', $persona)
                            ->update([
                                'pers_id_institucion' => $valor,
                                'pers_num_afiliacion_institucion' =>
                                    $institucion->inst_numero_afiliacion,
                            ]);

                    } else {

                        abort_if(
                            $campo === 'origen'
                            && $modelo->tipo_tramite === 'refrendo',
                            409,
                            'La licenciatura de origen del refrendo esta protegida.'
                        );

                        $actual = $this->estudioActual(
                            $modelo,
                            $campo
                        );

                        abort_unless(
                            $actual,
                            409,
                            'No existe un estudio vigente inequivoco.'
                        );

                        $nuevo = $this->candidatos($actual)
                            ->where(
                                'espr_id_estudio_profesional',
                                $valor
                            )->first();

                        abort_unless(
                            $nuevo,
                            422,
                            'Seleccione un estudio activo del mismo nivel y area.'
                        );

                        if ($valor !== (int) $actual->pees_id_estuido_profesional) {
                            abort_if(
                                filled($actual->pees_cedula)
                                || filled($actual->pees_url_titulo)
                                || filled($actual->pees_url_cedula),
                                409,
                                'El estudio tiene una cédula o documentos registrados. '
                                .'Se requiere verificar conjuntamente el título y sus documentos.'
                            );

                            $duplicado = DB::table('persona_estudio_profesional')
                                ->where('pees_id_persona', $persona)
                                ->where('pees_id_estuido_profesional', $valor)
                                ->exists();

                            abort_if(
                                $duplicado,
                                409,
                                'El estudio ya se encuentra vinculado a la persona.'
                            );

                            $clave =
                                ProgramasAnuiesPostgres::PREFIJO_CLAVE.$valor;

                            if ($campo === 'origen') {
                                $this->origen->validar([
                                    'clave_licenciatura_catalogo' => $clave,
                                ], $modelo, $antes);
                            } else {
                                $this->ultimo->validar([
                                    'clave_posgrado_catalogo' => $clave,
                                    'nivel_ultimo_grado' => $antes->nivel_ultimo_grado,
                                    'titulo_ultimo_grado' => $antes->titulo_ultimo_grado,
                                ]);
                            }

                            $actualizados =
                                DB::table('persona_estudio_profesional')
                                ->where(
                                    'pees_id_persona_estudio_profesi',
                                    $actual->pees_id_persona_estudio_profesi
                                )
                                ->where(
                                    'pees_id_estuido_profesional',
                                    $actual->pees_id_estuido_profesional
                                )
                                ->where('pees_id_persona', $persona)
                                ->update([
                                    'pees_id_estuido_profesional' => $valor,
                                ]);

                            abort_unless($actualizados === 1, 409);
                        }
                    }

                    $despues = $this->formacion->cargar(
                        $persona,
                        $modelo->id
                    );

                    abort_unless($despues, 409);

                    $this->verificarFormacion(
                        $modelo,
                        $despues
                    );

                    foreach ([
                        ...RequisitosFormacion::DOCUMENTOS_ORIGEN,
                        ...RequisitosFormacion::DOCUMENTOS_ULTIMO,
                        'formacion_completada_at',
                        'cuenta_con_posgrado',
                        'nivel_origen',
                        'nivel_ultimo_grado',
                    ] as $atributo) {

                        abort_unless(
                            $this->mismoValor(
                                $antes->{$atributo},
                                $despues->{$atributo}
                            ),
                            409,
                            'Se detecto un cambio academico fuera del alcance permitido.'
                        );
                    }

                    abort_unless(
                        RequisitosFormacion::documentos($antes)
                            === RequisitosFormacion::documentos($despues),
                        409
                    );
                }
            );

        } catch (ValidationException $e) {

            $e->errorBag = 'admin006';

            throw $e;
        }

        return redirect()
            ->route('coordinacion.solicitudes.ver', $solicitud)
            ->with(
                'admin006_ok',
                'Formacion academica actualizada correctamente.'
            );
    }
}
