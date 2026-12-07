<?php

namespace App\Services\Anfeca;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Capa de consulta de certificados y refrendos operativos.
 *
 * Utiliza exclusivamente las relaciones existentes en PostgreSQL.
 * No modifica registros ni determina por si sola si un antecedente
 * constituye una correccion administrativa o un otorgamiento.
 *
 * Las consultas por folio son internas y requieren autorizacion
 * y verificacion de identidad antes de exponer sus resultados.
 */
final class CertificadosOperativos
{
    /**
     * Recupera el certificado y su procedencia institucional.
     *
     * La evaluacion es opcional en el modelo existente.
     * Una evaluacion nula no acredita por si sola la titularidad
     * ni la procedencia de una correccion.
     */
    private function consulta(): Builder
    {
        return DB::table('certificado as ce')
            ->leftJoin(
                'evaluacion as e',
                'ce.cert_id_evaluacion',
                '=',
                'e.eval_id_evaluacion'
            )
            ->leftJoin(
                'solicitud as s',
                'e.eval_id_solicitud',
                '=',
                's.soli_id_solicitud'
            )
            ->leftJoin(
                'area_certificacion as a',
                's.soli_id_area_certificacion',
                '=',
                'a.area_id_area_certificacion'
            )
            ->leftJoin(
                'convocatoria as c',
                's.soli_id_convocatoria',
                '=',
                'c.conv_id_convocatoria'
            )
            ->leftJoin(
                'certificacion as ca',
                'c.conv_id_certificacion',
                '=',
                'ca.certi_id_certificacion'
            )
            ->select([
                'ce.cert_id_certificado',
                'ce.cert_id_evaluacion',
                'ce.cert_folio',
                'ce.cert_anio',
                'ce.cert_estado',
                's.soli_id_solicitud',
                's.soli_id_persona',
                's.soli_id_area_certificacion',
                's.soli_numero_certificado',
                'a.area_descripcion',
                'ca.certi_id_certificacion',
                'ca.certi_nombre',
            ]);
    }

    /**
     * Candidatos por folio exacto.
     *
     * Conserva ceros iniciales y no convierte el folio a entero.
     * Devuelve todos los candidatos para identificar duplicidades.
     */
    public function porFolio(string $folio): Collection
    {
        $folio = trim($folio);

        if ($folio === '' || mb_strlen($folio) > 100) {
            return collect();
        }

        return $this->consulta()
            ->where('ce.cert_folio', $folio)
            ->orderBy('ce.cert_id_certificado')
            ->get();
    }

    /**
     * Certificados vinculados a una persona mediante una evaluacion
     * y una solicitud reales.
     *
     * Los certificados sin evaluacion requieren acreditar su
     * identidad a traves de la capa de antecedentes historicos.
     */
    public function dePersona(int $persona): Collection
    {
        if ($persona < 1) {
            return collect();
        }

        return $this->consulta()
            ->where('s.soli_id_persona', $persona)
            ->orderBy('ce.cert_id_certificado')
            ->get();
    }

    /**
     * Recupera eventos operativos de un certificado por su PK.
     *
     * Conserva los datos de procedencia necesarios para contrastar
     * titularidad, solicitud, evaluacion y numero de refrendo.
     */
    public function refrendos(int $certificado): Collection
    {
        if ($certificado < 1) {
            return collect();
        }

        return DB::table('refrendo_certificado as r')
            ->leftJoin(
                'evaluacion as e',
                'r.rece_id_evaluacion',
                '=',
                'e.eval_id_evaluacion'
            )
            ->leftJoin(
                'solicitud as s',
                'e.eval_id_solicitud',
                '=',
                's.soli_id_solicitud'
            )
            ->where('r.rece_id_certificado', $certificado)
            ->select([
                'r.rece_id_refrendo_certificacion',
                'r.rece_id_certificado',
                'r.rece_id_evaluacion',
                'r.rece_numero_refrendo',
                'r.rece_anio_refrendo',
                'r.rece_art13',
                'r.rece_art14',
                's.soli_id_solicitud',
                's.soli_id_persona',
                's.soli_id_area_certificacion',
                's.soli_id_convocatoria',
                's.soli_numero_certificado',
            ])
            ->orderBy('r.rece_numero_refrendo')
            ->orderBy('r.rece_id_refrendo_certificacion')
            ->get();
    }
}
