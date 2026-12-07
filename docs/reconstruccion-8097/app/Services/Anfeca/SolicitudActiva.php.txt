<?php

namespace App\Services\Anfeca;

use App\Models\Cuenta;

/**
 * Resuelve la solicitud con la que trabaja cada pantalla del registro:
 *  - borrador(): la solicitud sin enviar de la persona; un refrendo solo es válido si su certificado
 *    histórico sigue perteneciendo a la persona (CURP) y a la certificación.
 *  - paraConsulta(): el borrador válido o, si no hay, la última solicitud enviada.
 */
final class SolicitudActiva
{
    public function __construct(private readonly Tramites $tramites, private readonly ConsultaRefrendo $refrendo)
    {
    }

    public function borrador(Cuenta $cuenta): ?SolicitudVista
    {
        $solicitud = $this->tramites->borrador((int) $cuenta->usua_id_persona);
        if (!$solicitud) {
            return null;
        }
        if ($solicitud->tipo_tramite === 'refrendo'
            && !$this->antecedenteReconocido(
                (int) $cuenta->id,
                (string) $solicitud->certificacion,
                (string) $solicitud->numero_certificado
            )) {
            return null;
        }

        return $solicitud;
    }

    public function rutaInicio(Cuenta $cuenta): string
    {
        if (!$cuenta->datosAutorizados()) {
            return 'mis-datos.edit';
        }

        $solicitud = $this->paraConsulta($cuenta);
        if (!$solicitud) {
            return 'registro.certificacion';
        }
        if ($solicitud->estado === 'enviado') {
            return 'registro.completado';
        }
        if (app(Convocatorias::class)->avisoBorrador($solicitud)) {
            return 'registro.certificacion';
        }

        $etapas = $this->tramites->eventos($solicitud->id);

        return match (true) {
            $solicitud->tipo_tramite === 'refrendo' && !in_array('RF', $etapas, true) => 'registro.refrendo',
            !in_array('FA', $etapas, true) => 'registro.formacion',
            !in_array('DP', $etapas, true) => 'registro.documentos',
            !in_array('CA', $etapas, true) => 'registro.compromiso',
            default => 'registro.completado',
        };
    }

    public function paraConsulta(Cuenta $cuenta): ?SolicitudVista
    {
        return $this->borrador($cuenta) ?? $this->tramites->ultimaEnviada((int) $cuenta->usua_id_persona);
    }

    /**
     * SOLICITUD_ACTIVA_OPERATIVA_V1
     *
     * Reconoce la identidad del titular sin confundir
     * titularidad con elegibilidad para un nuevo refrendo.
     *
     * Una correccion administrativa no elimina ni
     * modifica una solicitud existente.
     */
    private function antecedenteReconocido(
        int $usuario,
        string $certificacion,
        string $folio
    ): bool {

        if (!config(
            'anfeca_8088.consulta_operativa_refrendo',
            false
        )) {
            return $this->refrendo
                ->validarCertificadoAnterior(
                    $usuario,
                    $certificacion,
                    $folio
                ) !== null;
        }

        $resultado = $this->refrendo
            ->resolverParaTramite(
                $usuario,
                $certificacion,
                $folio
            );

        if (
            $resultado['estado'] === 'verificado'
            && $resultado['certificado'] !== null
        ) {
            return true;
        }

        // Reconocer la solicitud previamente registrada.
        // Esto no autoriza su envio ni habilita un refrendo.
        // La elegibilidad se valida en sus controladores.

        return $this->refrendo
            ->validarCertificadoAnterior(
                $usuario,
                $certificacion,
                $folio
            ) !== null;
    }

}
