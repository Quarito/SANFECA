<?php

namespace App\Services\Anfeca;

use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

final class ConsultaAntecedentesVigentes
{
    public function __construct(
        private readonly ConsultaRefrendo $historico,
        private readonly CertificadosOperativos $operativos,
        private readonly ProcedenciaCertificados $procedencia,
        private readonly VigenciaCertificadoOperativo $vigencia
    ) {}

    public function consultar(
        int $usuario,
        string $certificacion,
        string $folio

    ): ?array {

        $folio = trim($folio);

        if (
            !preg_match('/^[0-9]{1,7}$/D', $folio)
            || ltrim($folio, '0') === ''
        ) {
            return null;
        }

        $cuenta = Cuenta::find($usuario);

        if (
            !$cuenta
            || $cuenta->rol !== Cuenta::ROL_SOLICITANTE
            || !$cuenta->datosAutorizados()
        ) {
            return null;
        }

        $personaId = (int) $cuenta->usua_id_persona;

        if (!DB::table('persona')
            ->where('pers_id_persona', $personaId)
            ->where('pers_activo', true)
            ->exists()) {
            return null;
        }

        // Validar identidad con el mecanismo existente.
        // El historico permanece exclusivamente en lectura.

        $antecedente = $this->historico
            ->validarCertificadoAnterior(
                $usuario,
                $certificacion,
                $folio
            );

        // Resolver posibles correcciones de folio.
        // Los archivos existentes solo acreditan procedencia.

        $relacion = $this->procedencia->resolverFolio($folio);

        $folioOriginal = $relacion['historico'];
        $folioVigente = $relacion['operativo'];

        if ($folioOriginal !== $folio) {

            $antecedente = $this->historico
                ->validarCertificadoAnterior(
                    $usuario,
                    $certificacion,
                    $folioOriginal
                );
        }

        if (!$antecedente) {
            return null;
        }

        $certificados = $this->operativos
            ->porFolio($folioVigente);

        if ($certificados->count() !== 1) {
            return null;
        }

        $certificado = $certificados->first();

        $id = (int) $certificado->cert_id_certificado;

        // Evitar ambiguedades por ceros iniciales.

        if (DB::table('certificado')
            ->whereRaw(
                "ltrim(cert_folio, '0') = ?",
                [ltrim($folioVigente, '0')]
            )->count() !== 1) {
            return null;
        }

        $origen = $this->procedencia->consultar($id);

        if ($origen && (
            $origen['persona_id'] !== $personaId
            || $origen['folio_historico'] !== $folioOriginal
        )) {
            return null;
        }

        if ($folioOriginal !== $folioVigente && !$origen) {
            return null;
        }

        if ($certificado->cert_id_evaluacion !== null
            && (int) $certificado->soli_id_persona
                !== $personaId) {
            return null;
        }

        $refrendos = $this->operativos->refrendos($id);

        foreach ($refrendos as $r) {

            if ($r->rece_id_evaluacion !== null
                && (int) $r->soli_id_persona !== $personaId) {
                return null;

            }
        }

        // Contrastar los numeros historicos, pero no los años:
        // los años pueden haber sido corregidos legitimamente.

        $numerosHistoricos = array_map(
            'intval',
            array_column(
                $this->historico->refrendos($antecedente),
                'numero'
            )
        );

        $numerosOperativos = $refrendos
            ->pluck('rece_numero_refrendo')
            ->map(fn ($n) => (int) $n)
            ->all();

        if (array_diff(
            $numerosHistoricos,
            $numerosOperativos
        ) !== []) {
            return null;
        }

        $calculo = $this->vigencia->calcular(
            $certificado,
            $refrendos
        );

        if (!$calculo['valido']) {
            return null;
        }

        return [
            'certificado_id' => $id,
            'persona_id' => $personaId,
            'folio_original' => $folioOriginal,
            'folio_vigente' => $folioVigente,
            'certificacion' => $certificacion,
            'area_certificacion' =>
                $antecedente->area_certificacion,
            'primera_vez' =>
                (string) $certificado->cert_anio,
            'refrendos' => $refrendos->map(fn ($r) => [
                'numero' => (int) $r->rece_numero_refrendo,
                'anio' => (string) $r->rece_anio_refrendo
            ])->all(),
            'vigencia' => $calculo,
            'origen' => 'postgresql'
        ];
    }
}
