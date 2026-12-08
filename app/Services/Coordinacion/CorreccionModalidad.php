<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use App\Services\Anfeca\ConsultaRefrendo;
use App\Services\Anfeca\SolicitudVista;
use App\Services\Anfeca\RequisitosArticulo;
use App\Services\Formacion\RequisitosFormacion;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\Anfeca\Convocatorias;
use App\Services\Anfeca\Tramites;
use App\Services\Catalogos\TituloOrigen;


final class CorreccionModalidad
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly ConsultaRefrendo $refrendos,
        private readonly DocumentosAplicables $documentos
    ) {}

    private function rechazar(
        string $campo,
        string $mensaje
    ): never {
        throw ValidationException::withMessages([
            $campo => $mensaje,
        ]);
    }

    public function validarAntecedente(
        Cuenta $actor,
        SolicitudVista $solicitud,
        string $modalidad,
        ?string $numero
    ): array {
        $this->edicion->autorizarUsuario($actor);

        $numero = trim((string) $numero);

        if (!in_array(
            $modalidad,
            ['inicial', 'refrendo'],
            true
        )) {
            $this->rechazar(
                'modalidad',
                'El tipo de trámite no es válido.'
            );
        }

        if ($modalidad === 'inicial') {

            if ($numero !== '') {
                $this->rechazar(
                    'numero_certificado',
                    'Primera vez no admite certificado anterior.'
                );
            }

            if (!$this->refrendos->primeraVezPermitida(
                (int) $solicitud->user_id,
                (string) $solicitud->certificacion,
                (string) $solicitud->area_certificacion
            )) {
                $this->rechazar(
                    'modalidad',
                    'No procede primera vez. Revise la identidad y los antecedentes de certificación.'
                );
            }

            return [
                'modalidad' => 'inicial',
                'numero_certificado' => null,
                'antecedente' => null,
                'vigencia' => null,
            ];
        }

        if (!preg_match('/^[0-9]{1,7}$/', $numero)) {
            $this->rechazar(
                'numero_certificado',
                'Capture un número de certificado válido.'
            );
        }

        $certificado =
            $this->refrendos->validarCertificadoAnterior(
                (int) $solicitud->user_id,
                (string) $solicitud->certificacion,
                $numero
            );

        if (!$certificado) {
            $this->rechazar(
                'numero_certificado',
                'El certificado no corresponde a la identidad autorizada.'
            );
        }

        if (!Catalogo::mismaArea(
            (string) $certificado->area_certificacion,
            (string) $solicitud->area_certificacion
        )) {
            $this->rechazar(
                'numero_certificado',
                'El área del certificado no corresponde a la solicitud.'
            );
        }

        $vigencia =
            $this->refrendos->verificarVigenciaRefrendo(
                $certificado
            );

        if (!$vigencia['elegible']) {

            $mensaje = isset($vigencia['proximo_anio'])
                ? 'El siguiente refrendo procede a partir del año '
                    .$vigencia['proximo_anio'].'.'
                : 'No fue posible determinar la vigencia.';

            $this->rechazar(
                'numero_certificado',
                $mensaje
            );
        }

        if ($this->refrendos->refrendoDuplicado(
            $certificado,
            (int) $solicitud->id
        )) {
            $this->rechazar(
                'numero_certificado',
                'Ya existe otro trámite de refrendo para este certificado.'
            );
        }

        return [
            'modalidad' => 'refrendo',
            'numero_certificado' => $numero,
            'antecedente' => $certificado,
            'vigencia' => $vigencia,
        ];
    }

    public function validarExpediente(
        SolicitudVista $solicitud
    ): void {

        $formacion = $solicitud->formacionAcademica;

        if (RequisitosFormacion::faltaPosgradoObligatorio(
            $formacion,
            $solicitud->area_certificacion
        )) {
            $this->rechazar(
                'formacion',
                RequisitosFormacion::mensajePosgradoObligatorio(
                    $solicitud->area_certificacion
                )
            );
        }

        foreach (
            RequisitosFormacion::campos($formacion)
            as $campo
        ) {
            if (!RequisitosFormacion::campoCompleto(
                $formacion,
                $campo
            )) {
                $this->rechazar(
                    'formacion',
                    'La formación académica está incompleta: '
                        .$campo
                );
            }
        }

        if (RequisitosArticulo::incisoPendiente(
            $solicitud
        )) {
            $this->rechazar(
                'articulo',
                'Debe determinarse el inciso aplicable.'
            );
        }

        foreach (
            DocumentosAplicables::DOCUMENTOS
            as $campo => $definicion
        ) {
            if (!$this->documentos->aplica(
                $solicitud,
                $campo
            )) {
                continue;
            }

            if ($this->documentos->estadoDocumental(
                $solicitud,
                $campo
            ) !== DocumentosAplicables::CARGADO) {

                $this->rechazar(
                    'documentos',
                    'Documento requerido no disponible: '
                        .$definicion[1]
                );
            }
        }

        if (!RequisitosArticulo::linkCompleto(
            $solicitud, true
        )) {
            $this->rechazar(
                'link',
                'La modalidad requiere una liga de evidencias válida.'
            );
        }
    }

    /**
     * Corrección administrativa de antecedente.
     * No modifica el histórico ni la convocatoria.
     */
    public function corregirAntecedente(
        Cuenta $actor,
        int $id,
        string $numero,
        string $numeroAnterior,
        string $motivo
    ): array {
        $this->edicion->autorizarUsuario($actor);

        $numero = trim($numero);
        $motivo = trim($motivo);

        if (mb_strlen($motivo) < 10
            || mb_strlen($motivo) > 240) {

            $this->rechazar(
                'motivo',
                'Indique un motivo de entre 10 y 240 caracteres.'
            );
        }

        $resultado = $this->edicion->ejecutar(
            $actor,
            $id,
            'certificacion',
            function () use (
                $actor,
                $id,
                $numero,
                $numeroAnterior
            ) {
                $fila = DB::table('solicitud')
                    ->where('soli_id_solicitud', $id)
                    ->lockForUpdate()
                    ->first();

                abort_unless($fila, 404);

                $actual = (string)
                    $fila->soli_numero_certificado;

                abort_unless(
                    $actual === $numeroAnterior,
                    409,
                    'El certificado anterior cambió. Actualice el expediente.'
                );

                abort_unless(
                    $actual !== '',
                    422,
                    'Esta operación corresponde exclusivamente a refrendos.'
                );

                abort_if(
                    $actual === $numero,
                    422,
                    'El número indicado es igual al registrado.'
                );

                // Utilizar el mismo mecanismo de carga
                // que la edición administrativa existente.

                $tramites = app(Tramites::class);

                $modelo = $tramites->porId($id);

                abort_unless(
                    $modelo instanceof SolicitudVista,
                    409,
                    'No se pudo recuperar el expediente.'
                );

                $validacion = $this->validarAntecedente(
                    $actor,
                    $modelo,
                    'refrendo',
                    $numero
                );

                $afectadas = DB::table('solicitud')
                    ->where('soli_id_solicitud', $id)
                    ->where(
                        'soli_numero_certificado',
                        $actual
                    )
                    ->update([
                        'soli_numero_certificado' => $numero,
                    ]);

                abort_unless(
                    $afectadas === 1,
                    409,
                    'No se pudo confirmar la corrección.'
                );

                $final = DB::table('solicitud')
                    ->where('soli_id_solicitud', $id)
                    ->first();

                $esperado = (array) $fila;
                $esperado['soli_numero_certificado'] =
                    $numero;

                abort_unless(
                    (array) $final === $esperado,
                    409,
                    'Se detectaron modificaciones no autorizadas.'
                );

                $nuevo = $tramites->porId($id);

                abort_unless(
                    $nuevo instanceof SolicitudVista
                    && $nuevo->tipo_tramite === 'refrendo'
                    && (string) $nuevo->numero_certificado
                        === $numero,
                    409
                );

                $this->validarExpediente($nuevo);

                return [
                    'solicitud' => $id,
                    'anterior' => $actual,
                    'nuevo' => $numero,
                    'vigencia' => $validacion['vigencia'],
                ];
            }
        );

        Log::notice(
            'ADMIN010: corrección de certificado anterior',
            [
                'actor' => $actor->id,
                'solicitud' => $id,
                'motivo' => $motivo,
                'anterior' => $resultado['anterior'],
                'nuevo' => $resultado['nuevo'],
            ]
        );

        return $resultado;
    }

    /**
     * Selecciona una convocatoria existente del mismo periodo.
     * No modifica el catalogo de convocatorias.
     */
    public function convocatoriaDestino(
        object $fila,
        SolicitudVista $solicitud,
        string $modalidad
    ): int {
        if (!in_array(
            $modalidad,
            ['inicial', 'refrendo'],
            true
        )) {
            $this->rechazar(
                'modalidad',
                'El tipo de tramite no es valido.'
            );
        }

        $convocatorias = app(Convocatorias::class);

        $origen = DB::table('convocatoria')
            ->where(
                'conv_id_convocatoria',
                $fila->soli_id_convocatoria
            )
            ->first();

        abort_unless(
            $origen,
            409,
            'La convocatoria original no esta disponible.'
        );

        $compatibles = DB::table('convocatoria')
            ->where('conv_anio', $origen->conv_anio)
            ->where(
                'conv_fecha_inicio_registro',
                $origen->conv_fecha_inicio_registro
            )
            ->where(
                'conv_fecha_fin_registro',
                $origen->conv_fecha_fin_registro
            )
            ->pluck('conv_id_convocatoria')
            ->map(fn ($id) => (int) $id)
            ->all();

        $destinos = [];

        foreach ($convocatorias->todas() as $c) {

            $id = (int) $c->id;

            if (!in_array($id, $compatibles, true)) {
                continue;
            }

            if ($c->certificacion !== $solicitud->certificacion) {
                continue;
            }

            if (!$convocatorias->admite(
                $id,
                (int) $fila->soli_id_tipo_personal_academico,
                $modalidad === 'refrendo'
            )) {
                continue;
            }

            $destinos[] = $id;
        }

        if (count($destinos) !== 1) {
            $this->rechazar(
                'modalidad',
                'No existe una convocatoria unica y compatible '
                .'para la modalidad solicitada.'
            );
        }

        return $destinos[0];
    }

    /**
     * Prepara los campos permitidos de la correccion.
     * Esta operacion no realiza escrituras.
     */
    public function prepararCambioModalidad(
        Cuenta $actor,
        SolicitudVista $solicitud,
        string $modalidad,
        ?string $numero,
        ?string $inciso
    ): array {

        $this->edicion->autorizarUsuario($actor);

        $fila = DB::table('solicitud')
            ->where('soli_id_solicitud', $solicitud->id)
            ->first();

        abort_unless($fila, 404);

        if ($modalidad === $solicitud->tipo_tramite) {
            $this->rechazar(
                'modalidad',
                'Seleccione una modalidad distinta a la registrada.'
            );
        }

        $destino = $this->convocatoriaDestino(
            $fila,
            $solicitud,
            $modalidad
        );

        $antecedente = $this->validarAntecedente(
            $actor,
            $solicitud,
            $modalidad,
            $numero
        );

        $inciso = trim((string) $inciso);

        $idArticulo = null;

        if ($inciso !== '') {

            if ($modalidad !== 'refrendo') {
                $this->rechazar(
                    'articulo',
                    'Primera vez no admite articulos de refrendo.'
                );
            }

            if (!array_key_exists(
                $inciso,
                (array) config('anfeca_8088.documentos_articulo')
            )) {
                $this->rechazar(
                    'articulo',
                    'El inciso seleccionado no es valido.'
                );
            }

            $idArticulo = Catalogo::articulo($inciso);

            if ($idArticulo === null) {
                $this->rechazar(
                    'articulo',
                    'El inciso no esta disponible en el catalogo.'
                );
            }
        }

        return [
            'soli_id_convocatoria' => $destino,
            'soli_numero_certificado' =>
                $antecedente['numero_certificado'],
            'soli_art13' =>
                $modalidad === 'refrendo'
                && $inciso === '13.1',
            'soli_art14' =>
                $modalidad === 'refrendo'
                && $inciso !== ''
                && $inciso !== '13.1',
            'soli_id_articulo' => $idArticulo,
        ];
    }

    /**
     * Huella de los datos que determinan la modalidad.
     * Evita guardar sobre una solicitud modificada.
     */
    public function tokenModalidad(int $id): string
    {
        $fila = DB::table('solicitud')
            ->where('soli_id_solicitud', $id)
            ->first();

        abort_unless($fila, 404);

        $documentos = DB::table('solicitud_documento')
            ->where('socu_id_solicitud', $id)
            ->orderBy('socu_id_documentacion')
            ->get()
            ->all();

        return hash('sha256', json_encode(
            [$fila, $documentos],
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Cambio administrativo de modalidad.
     * Mantiene folio, fechas y estado de envio.
     */
    public function cambiarModalidad(
        Cuenta $actor,
        int $id,
        string $modalidad,
        ?string $numero,
        ?string $inciso,
        ?string $liga,
        string $motivo,
        string $token
    ): array {

        $this->edicion->autorizarUsuario($actor);

        $motivo = trim($motivo);
        $liga = trim((string) $liga);

        if (mb_strlen($motivo) < 10
            || mb_strlen($motivo) > 240) {

            $this->rechazar(
                'motivo',
                'Indique un motivo de entre 10 y 240 caracteres.'
            );
        }

        $requiereLiga = $modalidad === 'inicial'
            || ($modalidad === 'refrendo'
                && trim((string) $inciso) === '');

        if ($requiereLiga) {

            if (
                mb_strlen($liga) > 300
                || filter_var($liga, FILTER_VALIDATE_URL) === false
                || !in_array(
                    strtolower((string) parse_url(
                        $liga,
                        PHP_URL_SCHEME
                    )),
                    ['http', 'https'],
                    true
                )
            ) {
                $this->rechazar(
                    'link',
                    'Capture una liga de evidencias valida.'
                );
            }

        } elseif ($liga !== '') {

            $this->rechazar(
                'link',
                'La liga de evidencias no aplica al refrendo por articulo.'
            );
        }

        $resultado = $this->edicion->ejecutar(
            $actor,
            $id,
            'certificacion',
            function (SolicitudVista $modelo) use (
                $actor,
                $id,
                $modalidad,
                $numero,
                $inciso,
                $liga,
                $token
            ) {

                abort_unless(
                    hash_equals(
                        $this->tokenModalidad($id),
                        $token
                    ),
                    409,
                    'El expediente cambio. Actualice la pagina.'
                );

                $fila = DB::table('solicitud')
                    ->where('soli_id_solicitud', $id)
                    ->lockForUpdate()
                    ->first();

                abort_unless($fila, 404);

                $antes = (array) $fila;

                $cambios = $this->prepararCambioModalidad(
                    $actor,
                    $modelo,
                    $modalidad,
                    $numero,
                    $inciso
                );

                $documentos = app(
                    \App\Services\Anfeca\DocumentosPdm::class
                );

                $constancia = $documentos
                    ->vigentes($id)['constancia_antiguedad_archivo']
                    ?? null;

                if (!$constancia) {
                    $this->rechazar(
                        'documentos',
                        'No existe una constancia de antiguedad vigente.'
                    );
                }

                $referencia = DB::table('solicitud_documento')
                    ->where('socu_id_solicitud', $id)
                    ->where(
                        'socu_id_documentacion',
                        (int) $constancia->socu
                    )
                    ->lockForUpdate()
                    ->first();

                abort_unless($referencia, 409);

                $ligaAnterior = $referencia->sodo_url;

                $ligaNueva = (
                    $modalidad === 'inicial'
                    || ($modalidad === 'refrendo'
                        && trim((string) $inciso) === '')
                ) ? $liga : null;

                // No eliminar archivos ni crear otros documentos.

                DB::table('solicitud_documento')
                    ->where('socu_id_solicitud', $id)
                    ->where(
                        'socu_id_documentacion',
                        (int) $constancia->socu
                    )
                    ->update(['sodo_url' => $ligaNueva]);

                $afectadas = DB::table('solicitud')
                    ->where('soli_id_solicitud', $id)
                    ->update($cambios);

                abort_unless($afectadas === 1, 409);

                $final = DB::table('solicitud')
                    ->where('soli_id_solicitud', $id)
                    ->first();

                $esperado = array_replace(
                    $antes,
                    $cambios
                );

                abort_unless(
                    (array) $final === $esperado,
                    409,
                    'Se detectaron cambios no autorizados.'
                );

                $nuevo = app(Tramites::class)->porId($id);

                abort_unless(
                    $nuevo instanceof SolicitudVista
                    && $nuevo->tipo_tramite === $modalidad
                    && $nuevo->estado === $modelo->estado,
                    409,
                    'No se pudo confirmar la nueva modalidad.'
                );

                // Al pasar a primera vez se deben comprobar
                // nuevamente las equivalencias de licenciatura.

                if ($modalidad === 'inicial') {

                    $formacion = $nuevo->formacionAcademica;

                    app(TituloOrigen::class)->validar(
                        [
                            'clave_licenciatura_catalogo' =>
                                $formacion?->clave_licenciatura_catalogo,
                        ],
                        $nuevo,
                        $formacion
                    );
                }

                // Comprobar todos los requisitos resultantes.
                // Una excepcion revierte la transaccion completa.

                $this->validarExpediente($nuevo);

                $referenciaFinal = DB::table('solicitud_documento')
                    ->where('socu_id_solicitud', $id)
                    ->where(
                        'socu_id_documentacion',
                        (int) $constancia->socu
                    )
                    ->first();

                $referenciaEsperada = (array) $referencia;
                $referenciaEsperada['sodo_url'] = $ligaNueva;

                abort_unless(
                    (array) $referenciaFinal === $referenciaEsperada,
                    409,
                    'La referencia documental no coincide.'
                );

                return [
                    'solicitud' => $id,
                    'modalidad_anterior' => $modelo->tipo_tramite,
                    'modalidad_nueva' => $modalidad,
                    'convocatoria_anterior' =>
                        $antes['soli_id_convocatoria'],
                    'convocatoria_nueva' =>
                        $cambios['soli_id_convocatoria'],
                    'certificado_anterior' =>
                        $antes['soli_numero_certificado'],
                    'certificado_nuevo' =>
                        $cambios['soli_numero_certificado'],
                    'articulo_anterior' =>
                        $antes['soli_id_articulo'],
                    'articulo_nuevo' =>
                        $cambios['soli_id_articulo'],
                    'liga_anterior_presente' =>
                        filled($ligaAnterior),
                    'liga_nueva_presente' =>
                        filled($ligaNueva),
                ];
            }
        );

        Log::notice(
            'ADMIN010: cambio administrativo de modalidad',
            [
                'actor' => $actor->id,
                'motivo' => $motivo,
                'cambios' => $resultado,
            ]
        );

        return $resultado;
    }
}
