<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\Catalogo;
use App\Services\Anfeca\Convocatorias;
use App\Services\Anfeca\Tramites;
use App\Services\Anfeca\RequisitosArticulo;
use App\Services\Coordinacion\EdicionAdministrativa;
use App\Services\Coordinacion\DocumentosAplicables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EdicionCertificacionController extends Controller
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly Convocatorias $convocatorias,
        private readonly Tramites $tramites,
        private readonly DocumentosAplicables $documentos,
    ) {}

    public function opciones($modelo): array
    {
        $actual = DB::table('solicitud')
            ->where('soli_id_solicitud', $modelo->id)
            ->first();

        abort_unless($actual, 404);

        $organismo = Catalogo::organismoDePersona(
            (int) $modelo->persona_id
        );

        $tipos = Catalogo::personalAcademicoActivo()
            ->orderBy('tipa_id_tipo_personal_academico')
            ->get([
                'tipa_id_tipo_personal_academico as id',
                'tipa_descripcion as descripcion',
            ])
            ->filter(fn ($tipo) =>
                $actual->soli_id_convocatoria !== null
                && $this->convocatorias->admite(
                    (int) $actual->soli_id_convocatoria,
                    (int) $tipo->id,
                    $modelo->tipo_tramite === 'refrendo'
                )
            )->values();

        return [
            'organismos' =>
                Catalogo::organismosParaSeleccion($organismo),

            'organismo_actual' => $organismo,

            'areas' => DB::table('area_certificacion')
                ->orderBy('area_id_area_certificacion')
                ->get([
                    'area_id_area_certificacion as id',
                    'area_descripcion as descripcion',
                ]),

            'area_actual' =>
                (int) $actual->soli_id_area_certificacion,

            'tipos' => $tipos,

            'tipo_actual' =>
                (int) $actual->soli_id_tipo_personal_academico,

            'token' => $this->token($actual, $organismo),
        ];
    }

    private function token(object $fila, ?int $organismo): string
    {
        return hash('sha256', json_encode([
            $fila->soli_id_solicitud,
            $fila->soli_id_convocatoria,
            $fila->soli_id_area_certificacion,
            $fila->soli_id_tipo_personal_academico,
            $fila->soli_numero_certificado,
            $organismo,
        ], JSON_THROW_ON_ERROR));
    }

    private function requisitos($modelo): array
    {
        $resultado = [];

        foreach (DocumentosAplicables::DOCUMENTOS as $campo => $doc) {
            $resultado[$campo] =
                $this->documentos->aplica($modelo, $campo);
        }

        $resultado['liga_evidencias'] =
            RequisitosArticulo::pideLink($modelo);

        return $resultado;
    }


    private const ETIQUETAS_DIRECTAS = [
        'organismo' => 'Organismo de pertenencia',
        'tipo_personal' => 'Tipo de personal académico',
        'area' => 'Área de conocimiento',
    ];

    private function valoresDirectos($modelo): array
    {

        $opciones = $this->opciones($modelo);

        return [
            'organismo' => (int) $opciones['organismo_actual'],
            'tipo_personal' => (int) $opciones['tipo_actual'],
            'area' => (int) $opciones['area_actual'],
        ];

    }

    private function tokenDirecto($modelo): string
    {
        return $this->opciones($modelo)['token'];
    }

    public function actualizar(Request $request, int $solicitud)
    {
        $actor = $request->user();

        $this->edicion->autorizarUsuario($actor);

        try {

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
                'datos.*' => ['nullable','integer','min:1'],
                
            ]);

            $actualizados = $this->edicion->ejecutar(
                $actor,
                $solicitud,
                'certificacion',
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

                    foreach ($entrada['datos'] as $campo => $valor) {

                        abort_unless(
                            array_key_exists($campo, $antes),
                            422,
                            'Campo no disponible para correccion.'
                        );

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

            $e->errorBag = 'admin005';

            throw $e;
        }

        return redirect()
            ->route('coordinacion.solicitudes.ver', $solicitud)
            ->with('admin005_resultado', [
                'mensaje' => $actualizados === []
                    ? 'No se realizaron cambios.'
                    : 'Datos actualizados correctamente.',
                'campos' => $actualizados,
            ]);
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
                    'required','in:organismo,tipo_personal,area',
                ],
                'valor' => ['required','integer','min:1'],
                'token' => [
                    'required','string','regex:/^[a-f0-9]{64}$/',
                ],
            ]);

            $this->edicion->ejecutar(
                $actor,
                $solicitud,
                'certificacion',
                function ($modelo) use ($datos) {

                    $id = (int) $modelo->id;
                    $persona = (int) $modelo->persona_id;
                    $valor = (int) $datos['valor'];

                    $actual = DB::table('solicitud')
                        ->where('soli_id_solicitud', $id)
                        ->lockForUpdate()
                        ->first();

                    abort_unless($actual, 404);

                    $organismo = Catalogo::organismoDePersona(
                        $persona
                    );

                    abort_unless(
                        hash_equals(
                            $this->token($actual, $organismo),
                            $datos['token']
                        ),
                        409,
                        'Los datos cambiaron. Actualice el expediente.'
                    );

                    if ($datos['campo'] === 'organismo') {

                        $this->edicion->protegerDatosCompartidos(
                            $modelo
                        );

                        if (!Catalogo::organismoActivo($valor)) {
                            throw ValidationException::withMessages([
                                'valor' => 'Seleccione un organismo activo.',
                            ]);
                        }

                        DB::table('persona')
                            ->where('pers_id_persona', $persona)
                            ->update([
                                'pers_id_organismo_accede_certificacion'
                                    => $valor,
                            ]);

                        return;
                    }

                    if ($datos['campo'] === 'area') {

                        $area = DB::table('area_certificacion')
                            ->where(
                                'area_id_area_certificacion',
                                $valor
                            )->first();

                        abort_unless(
                            $area,
                            422,
                            'Seleccione un área registrada.'
                        );

                        $descripcion = (string)
                            $area->area_descripcion;

                        $consulta = app(
                            \App\Services\Anfeca\ConsultaRefrendo::class
                        );

                        if ($modelo->tipo_tramite === 'refrendo') {

                            $certificado = $consulta
                                ->validarCertificadoAnterior(
                                    (int) $modelo->user_id,
                                    (string) $modelo->certificacion,
                                    (string) $actual->soli_numero_certificado
                                );

                            abort_unless(
                                $certificado
                                && Catalogo::mismaArea(
                                    (string) $certificado->area_certificacion,
                                    $descripcion
                                ),
                                422,
                                'El área debe corresponder al certificado anterior.'
                            );

                        } else {

                            abort_unless(
                                $consulta->primeraVezPermitida(
                                    (int) $modelo->user_id,
                                    (string) $modelo->certificacion,
                                    $descripcion
                                ),
                                422,
                                'Existe un certificado previo para esta área.'
                            );
                        }

                        $formacion = app(
                            \App\Services\Anfeca\FormacionPdm::class
                        )->cargar($persona, $id);

                        abort_unless(
                            $formacion,
                            409,
                            'No existe formación académica registrada.'
                        );

                        $requisitosAntes = $this->requisitos($modelo);

                        abort_unless(
                            DB::table('solicitud')
                                ->where('soli_id_solicitud', $id)
                                ->update([
                                    'soli_id_area_certificacion' => $valor,
                                ]) === 1,
                            409
                        );

                        $nuevo = $this->tramites->porId($id);

                        abort_unless($nuevo, 409);

                        $admitidas = (array) config(
                            'anfeca_equivalencias.areas.'
                                .$nuevo->area_certificacion,
                            []
                        );

                        $catalogo = app(
                            \App\Services\Catalogos\CatalogoLicenciaturas::class
                        );

                        $estudio = $catalogo->porClave(
                            $formacion->clave_licenciatura_catalogo
                        );

                        abort_unless(
                            $estudio !== null,
                            422,
                            'No se pudo verificar la licenciatura registrada.'
                        );

                        $categoria = $estudio['area']
                            ?? (count($admitidas) === 1
                                ? $admitidas[0] : null);

                        abort_unless(
                            $categoria !== null
                            && in_array(
                                $categoria,
                                $admitidas,
                                true
                            ),
                            422,
                            'La licenciatura no es compatible con el área seleccionada.'
                        );

                        abort_if(
                            \App\Services\Formacion\RequisitosFormacion
                                ::faltaPosgradoObligatorio(
                                    $formacion,
                                    $nuevo->area_certificacion
                                ),
                            422,
                            'El área seleccionada exige estudios de posgrado.'
                        );

                        abort_unless(
                            $requisitosAntes ===
                                $this->requisitos($nuevo),
                            422,
                            'La corrección cambia los requisitos documentales.'
                        );

                        $final = DB::table('solicitud')
                            ->where('soli_id_solicitud', $id)
                            ->first();

                        $esperado = (array) $actual;

                        $esperado['soli_id_area_certificacion'] =
                            $final->soli_id_area_certificacion;

                        abort_unless(
                            (array) $final === $esperado,
                            409,
                            'Se detectaron cambios fuera del alcance.'
                        );

                        return;
                    }

                    $tipo = Catalogo::personalAcademicoActivo()
                        ->where(
                            'tipa_id_tipo_personal_academico',
                            $valor
                        )->first();

                    if (!$tipo
                        || $actual->soli_id_convocatoria === null
                        || !$this->convocatorias->admite(
                            (int) $actual->soli_id_convocatoria,
                            $valor,
                            $modelo->tipo_tramite === 'refrendo'
                        )) {
                        throw ValidationException::withMessages([
                            'valor' => 'Tipo de personal incompatible con la convocatoria.',
                        ]);
                    }

                    $requisitosAntes = $this->requisitos($modelo);

                    DB::table('solicitud')
                        ->where('soli_id_solicitud', $id)
                        ->update([
                            'soli_id_tipo_personal_academico' => $valor,
                        ]);

                    $nuevo = $this->tramites->porId($id);

                    abort_unless($nuevo, 409);

                    if ($requisitosAntes !== $this->requisitos($nuevo)) {
                        throw ValidationException::withMessages([
                            'valor' => 'La correccion modifica los requisitos documentales del expediente.',
                        ]);
                    }

                    $final = DB::table('solicitud')
                        ->where('soli_id_solicitud', $id)
                        ->first();

                    $esperado = (array) $actual;

                    $esperado['soli_id_tipo_personal_academico'] =
                        $final->soli_id_tipo_personal_academico;

                    abort_unless(
                        (array) $final === $esperado,
                        409,
                        'Se detectaron cambios fuera del alcance permitido.'
                    );
                }
            );

        } catch (ValidationException $e) {
            $e->errorBag = 'admin005';

            throw $e;
        }

        return redirect()
            ->route('coordinacion.solicitudes.ver', $solicitud)
            ->with(
                'admin005_ok',
                'Datos de solicitud actualizados correctamente.'
            );
    }
}
