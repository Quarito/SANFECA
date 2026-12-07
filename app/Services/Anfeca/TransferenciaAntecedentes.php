<?php

namespace App\Services\Anfeca;

use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

final class TransferenciaAntecedentes
{
    public function __construct(
        private readonly HistoricoCertificados $historico,
        private readonly CertificadosOperativos $operativos,
        private readonly VigenciaCertificadoOperativo $vigencia
    ) {}

    /**
     * Prepara antecedentes sin modificar PostgreSQL.
     */
    public function preparar(int $usuario): array
    {
        $cuenta = Cuenta::find($usuario);

        if (
            !$cuenta
            || !$cuenta->datosAutorizados()
        ) {
            return [];
        }

        $persona = DB::table('persona')
            ->where(
                'pers_id_persona',
                $cuenta->usua_id_persona
            )
            ->first();

        if (!$persona) {
            return [];
        }

        $resultado = [];

        foreach (
            $this->historico->dePersona(
                $persona,
                'ANFECA'
            ) as $antecedente
        ) {

            $folio = (string)
                $antecedente->numero_certificado;

            $eventos = DB::table(
                'historico_certificado'
            )
                ->where(
                    'hice_folio_certificado',
                    $folio
                )
                ->orderBy(
                    'hice_id_historico_certificado'
                )
                ->get();

            $observaciones = [];

            $certificacion = null;

            $refrendos = [];

            $numeros = [];

            foreach ($eventos as $evento) {

                $numero = trim((string)
                    $evento->hice_numero_certificacion
                );

                $anio = trim((string)
                    $evento->hice_anio_certificacion
                );

                if (
                    !preg_match(
                        '/^[0-9]{4}$/',
                        $anio
                    )
                ) {
                    $observaciones[] =
                        'ANIO_HISTORICO_INVALIDO';

                    continue;
                }

                if (
                    $numero === '0'
                    || strcasecmp($numero, 'PV') === 0
                ) {

                    if (
                        $certificacion !== null
                        || $evento->hice_tipo !==
                            'Certificación'
                    ) {
                        $observaciones[] =
                            'CERTIFICACION_ORIGINAL_INCONSISTENTE';

                        continue;
                    }

                    $certificacion = [
                        'cert_folio' => $folio,
                        'cert_anio' => $anio,
                        'cert_id_evaluacion' => null,
                        'cert_estado' => null,
                    ];

                    continue;
                }

                if (
                    !ctype_digit($numero)
                    || (int) $numero < 1
                    || $evento->hice_tipo !== 'Refrendo'
                ) {
                    $observaciones[] =
                        'EVENTO_HISTORICO_INVALIDO';

                    continue;
                }

                $numero = (int) $numero;

                if (isset($numeros[$numero])) {

                    $observaciones[] =
                        'REFRENDO_DUPLICADO_'.$numero;

                    continue;
                }

                $numeros[$numero] = true;

                $refrendos[] = [
                    'rece_numero_refrendo' => $numero,
                    'rece_anio_refrendo' => (int) $anio,
                    'rece_id_evaluacion' => null,
                ];

                // El histórico no acredita estos valores.
                // No se preparan datos ficticios para insertar.

                $observaciones[] =
                    'ART13_NO_ACREDITADO_REFRENDO_'.$numero;
            }

            if ($certificacion === null) {
                $observaciones[] =
                    'SIN_CERTIFICACION_ORIGINAL';
            }

            usort(
                $refrendos,
                fn ($a, $b) =>
                    $a['rece_numero_refrendo']
                    <=>
                    $b['rece_numero_refrendo']
            );

            $existentes =
                $this->operativos->porFolio($folio);

            if ($existentes->isNotEmpty()) {
                $observaciones[] =
                    'CONCILIAR_CERTIFICADO_EXISTENTE';
            }

            $calculo = $certificacion
                ? $this->vigencia->calcular(
                    (object) $certificacion,
                    collect($refrendos)->map(
                        fn ($r) => (object) $r
                    )
                )
                : null;

            if (
                $calculo !== null
                && !$calculo['valido']
            ) {
                $observaciones[] =
                    $calculo['motivo'];
            }

            $resultado[] = [
                'persona_id' =>
                    $persona->pers_id_persona,

                'folio' => $folio,

                'certificacion' => $certificacion,

                'refrendos' => $refrendos,

                'vigencia' => $calculo,

                'observaciones' =>
                    array_values(
                        array_unique($observaciones)
                    ),

                'apto_preliminar' =>
                    $observaciones === [],
            ];
        }

        return $resultado;
    }

    /**
     * PREPARACION_INDIVIDUAL_V1
     *
     * Examina exclusivamente los antecedentes del
     * solicitante autorizado.
     *
     * No modifica PostgreSQL ni genera archivos.
     */
    public function prepararIndividual(int $usuario): array
    {
        $cuenta = Cuenta::find($usuario);

        if (
            !$cuenta
            || $cuenta->rol !== Cuenta::ROL_SOLICITANTE
            || !$cuenta->datosAutorizados()
        ) {
            return [
                'estado' => 'no_autorizado',
                'antecedentes' => []
            ];
        }

        $persona = DB::table('persona')
            ->where(
                'pers_id_persona',
                $cuenta->usua_id_persona
            )
            ->where('pers_activo', true)
            ->first();

        if (!$persona) {
            return [
                'estado' => 'no_autorizado',
                'antecedentes' => []
            ];
        }

        $registros = $this->preparar($usuario);

        if ($registros === []) {
            return [
                'estado' => 'sin_antecedentes',
                'antecedentes' => []
            ];
        }

        $consulta = app(ConsultaRefrendo::class);

        $resultado = [];
        $folios = [];

        foreach ($registros as $registro) {

            $folio = (string) $registro['folio'];

            if (
                (int) $registro['persona_id']
                    !== (int) $persona->pers_id_persona
                || !preg_match('/^[0-9]{1,7}$/D', $folio)
                || ltrim($folio, '0') === ''
            ) {
                throw new \RuntimeException(
                    'ANTECEDENTE INCONSISTENTE'
                );
            }

            $clave = ltrim($folio, '0');

            if (isset($folios[$clave])) {
                throw new \RuntimeException(
                    'FOLIO DUPLICADO'
                );
            }

            $folios[$clave] = true;

            $resolucion = $consulta->resolverParaTramite(
                $usuario,
                'ANFECA',
                $folio
            );

            $certificado = $resolucion['certificado'];

            $estado = $resolucion['estado'];

            if (
                $estado === 'pendiente_transferencia'
                && !$registro['apto_preliminar']
            ) {
                $estado = 'requiere_revision';
            }

            $resultado[] = [
                'folio' => $folio,
                'estado' => $estado,
                'persona_id' =>
                    (int) $persona->pers_id_persona,

                'certificado_id' =>
                    $resolucion['origen'] === 'operativo'
                    ? $certificado->certificado_operativo_id
                    : null,

                'folio_vigente' =>
                    $certificado?->numero_certificado,

                'origen' => $resolucion['origen'],

                'vigencia' =>
                    $resolucion['origen'] === 'operativo'
                    ? $consulta->verificarVigenciaRefrendo(
                        $certificado
                    )
                    : $registro['vigencia'],

                'observaciones' =>
                    $registro['observaciones']
            ];
        }

        return [
            'estado' => 'procesado',
            'antecedentes' => $resultado
        ];
    }


    /**
     * ANTECEDENTES_CERTIFICACION_V1
     *
     * Informacion disponible para la pantalla
     * de certificacion del solicitante.
     *
     * No autoriza refrendos ni genera solicitudes.
     * No modifica los antecedentes originales.
     */
    public function paraCertificacion(int $usuario): array
    {
        $resultado = $this->prepararIndividual($usuario);

        $respuesta = [
            'estado' => $resultado['estado'],
            'antecedentes' => [],
            'requiere_revision' => false
        ];

        foreach ($resultado['antecedentes'] as $registro) {

            $verificado =
                $registro['estado'] === 'verificado'
                && $registro['origen'] === 'operativo';

            if (!$verificado) {
                $respuesta['requiere_revision'] = true;
            }

            $respuesta['antecedentes'][] = [
                'folio' => $registro['folio_vigente']
                    ?? $registro['folio'],

                'estado' => $registro['estado'],

                'verificado' => $verificado,

                'elegible' => $verificado
                    && ($registro['vigencia']['elegible']
                        ?? false),

                'proximo_anio' => $verificado
                    ? $registro['vigencia']['proximo_anio']
                    : null,

                'refrendo_correspondiente' => $verificado
                    ? $registro['vigencia']['refrendo_correspondiente']
                    : null
            ];
        }

        return $respuesta;
    }

}
