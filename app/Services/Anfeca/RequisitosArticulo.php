<?php

namespace App\Services\Anfeca;

use App\Services\Anfeca\SolicitudVista as SolicitudCertificacion;

/**
 * OBS-023 / OBS-024. Regla única de los documentos del trámite para Documentos probatorios, Finalización, acuse
 * y consulta. Antes cada pantalla repetía su propia lista de incisos y su propio criterio.
 *
 *  - Artículo 13 o 14: refrendo con el supuesto marcado (SOLI_ART13, SOLI_ART14 o SOLI_ID_ARTICULO).
 *  - Documentos adicionales por inciso: config('anfeca_8088.documentos_articulo'). Sus nombres son las
 *    descripciones de DOCUMENTO.
 *  - Formato Word: solo los incisos del formato oficial D18 (14, 14.1, 14.2 y 14.3).
 *  - Link de evidencias: obligatorio en certificación inicial y refrendo normal.
 *    En refrendo por artículo conserva las reglas específicas autorizadas.
 */
final class RequisitosArticulo
{
    public const INCISOS_FORMATO = ['14', '14.1', '14.2', '14.3'];

    /** Refrendo con el supuesto de los artículos 13 o 14 marcado, con o sin inciso reconocido. */
    public static function marcado(?SolicitudCertificacion $solicitud): bool
    {
        $datos = $solicitud?->datosRefrendo;

        return $solicitud?->tipo_tramite === 'refrendo' && $datos !== null && (bool) $datos->aplica_articulo_14;
    }

    /** Inciso aprobado del refrendo por artículo, o null si no aplica o no está reconocido. */
    public static function inciso(?SolicitudCertificacion $solicitud): ?string
    {
        if (!self::marcado($solicitud)) {
            return null;
        }
        $inciso = (string) $solicitud->datosRefrendo->inciso_articulo_14;

        return array_key_exists($inciso, (array) config('anfeca_8088.documentos_articulo')) ? $inciso : null;
    }

    public static function aplica(?SolicitudCertificacion $solicitud): bool
    {
        return self::inciso($solicitud) !== null;
    }

    /** Supuesto marcado sin inciso reconocible: el expediente debe volver a Datos de refrendo. */
    public static function incisoPendiente(?SolicitudCertificacion $solicitud): bool
    {
        return self::marcado($solicitud) && self::inciso($solicitud) === null;
    }

    /** @return array<string, string> campo => descripción de DOCUMENTO, en el orden aprobado */
    public static function documentos(?SolicitudCertificacion $solicitud): array
    {
        $inciso = self::inciso($solicitud);
        if ($inciso === null) {
            return [];
        }
        $documentos = [];
        // El inciso lleva punto («14.1»): se indexa el arreglo, no la notación de puntos de config().
        foreach ((array) (((array) config('anfeca_8088.documentos_articulo'))[$inciso] ?? []) as $campo) {
            $documentos[$campo] = (string) config("anfeca_8088.documentos.{$campo}");
        }

        return $documentos;
    }

    /** Todos los campos de artículo que existen en la aplicación (para consultar archivos ya guardados). */
    public static function camposArticulo(): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map('array_values', (array) config('anfeca_8088.documentos_articulo'))))));
    }

    public static function ofreceFormato(?SolicitudCertificacion $solicitud): bool
    {
        return in_array(self::inciso($solicitud), self::INCISOS_FORMATO, true);
    }

    /** Liga obligatoria en primera vez y refrendo normal. */
    public static function pideLink(?SolicitudCertificacion $solicitud): bool
    {
        if ($solicitud?->tipo_tramite === 'inicial') {
            return true;
        }

        return $solicitud?->tipo_tramite === 'refrendo'
            && $solicitud->datosRefrendo !== null
            && !self::marcado($solicitud);
    }

    /**
     * EXP-23 / OBS-024:
     * Liga obligatoria en certificacion inicial y refrendo normal.
     */
    public static function linkCompleto(
        ?SolicitudCertificacion $solicitud,
        bool $estricto = false
    ): bool {
        if (!self::pideLink($solicitud)) {
            return true;
        }

        $link = $solicitud->documentosProbatorios?->link;

        // Preservar refrendos normales enviados bajo la regla anterior.
        // Los borradores y correcciones de modalidad se validan estrictamente.
        if (!$estricto
            && $solicitud->estado === 'enviado'
            && $solicitud->tipo_tramite === 'refrendo'
            && !self::marcado($solicitud)
            && ($link === null || trim((string) $link) === '')
        ) {
            return true;
        }

        return is_string($link)
            && mb_strlen($link) <= 300
            && filter_var($link, FILTER_VALIDATE_URL) !== false
            && in_array(
                strtolower((string) parse_url($link, PHP_URL_SCHEME)),
                ['http', 'https'],
                true
            );
    }

}
