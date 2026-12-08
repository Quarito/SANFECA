<?php

namespace App\Services\Coordinacion;

use App\Services\Anfeca\SolicitudVista as SolicitudCertificacion;

/**
 * Documentos de una solicitud y su aplicabilidad según las reglas del trámite.
 * «No aplica» se determina EXCLUSIVAMENTE aquí (art. 13/14 solo en refrendo con aplica_articulo_14,
 * mismo criterio que la pantalla de Documentos probatorios del solicitante). Solo lectura.
 */
class DocumentosAplicables
{
    /** campo => [origen, etiqueta]. Orden = orden de la cuadrícula. */
    public const DOCUMENTOS = [
        'titulo_origen_archivo' => ['formacion', 'Título de licenciatura'],
        'cedula_origen_archivo' => ['formacion', 'Cédula de licenciatura'],
        'titulo_ultimo_grado_archivo' => ['formacion', 'Título del último grado'],
        'cedula_ultimo_grado_archivo' => ['formacion', 'Cédula del último grado'],
        'constancia_antiguedad_archivo' => ['probatorios', 'Constancia de antigüedad'],
        'comprobante_pago_archivo' => ['probatorios', 'Comprobante de pago'],
        'solicitud_articulo_14_archivo' => ['probatorios', 'Carta solicitud de refrendo por Art. 14'],
        'constancia_articulo_14_archivo' => ['probatorios', 'Constancia de refrendo por Art. 14'],
        'probatorio_articulo_14_archivo' => ['probatorios', 'Documento probatorio por Art. 14'],
    ];

    /** Estados documentales de la consulta (EXP-14). */
    public const CARGADO = 'cargado';
    public const PENDIENTE = 'pendiente';
    public const NO_APLICA = 'no_aplica';
    public const NO_DISPONIBLE = 'no_disponible';

    /** @var array<int, array<string, object>> referencias vigentes en SOLICITUD_DOCUMENTO por solicitud (una consulta por petición). */
    private array $referencias = [];

    public static function existe(string $campo): bool
    {
        return array_key_exists($campo, self::DOCUMENTOS);
    }

    public static function esArticulo(string $campo): bool
    {
        return str_contains($campo, 'articulo_14');
    }

    /**
     * H-20: integridad ELECTRÓNICA de una solicitud (todos los documentos aplicables cargados y localizables y, si procede,
     * la liga de evidencias). No se asume por la sola recepción física.
     *
     * @return array{completa:bool,pendientes:list<string>}
     */
    public function integridadElectronica(int $solicitud): array
    {
        $modelo = app(\App\Services\Anfeca\Tramites::class)->porId($solicitud);
        if ($modelo === null) {
            return ['completa' => false, 'pendientes' => ['solicitud']];
        }
        $pendientes = [];
        foreach (array_keys(self::DOCUMENTOS) as $campo) {
            if ($this->aplica($modelo, $campo) && $this->estadoDocumental($modelo, $campo) !== self::CARGADO) {
                $pendientes[] = $campo;
            }
        }
        // La liga se exigió al ENVIAR (1.0.7). Una solicitud ya enviada sin liga (anterior a la regla) conserva su situación: no se
        // bloquea su recepción ni su evaluación por una regla posterior; una liga registrada pero inválida sí es una inconsistencia.
        $liga = $modelo->documentosProbatorios?->link;
        if (!\App\Services\Anfeca\RequisitosArticulo::linkCompleto($modelo) && !($modelo->estado === 'enviado' && trim((string) $liga) === '')) {
            $pendientes[] = 'link';
        }

        return ['completa' => $pendientes === [], 'pendientes' => $pendientes];
    }

    public function aplicaArticulo13o14(SolicitudCertificacion $solicitud): bool
    {
        return \App\Services\Anfeca\RequisitosArticulo::aplica($solicitud);
    }

    /**
     * ¿El documento aplica al trámite? Los del artículo según la regla; los del último grado NO aplican cuando el
     * solicitante declaró que solo cuenta con licenciatura (no se revisan dos veces los mismos documentos).
     */
    public function aplica(SolicitudCertificacion $solicitud, string $campo): bool
    {
        // OBS-023: del artículo solo aplican los documentos del inciso (misma regla que el solicitante).
        return self::existe($campo)
            && (!self::esArticulo($campo) || array_key_exists($campo, \App\Services\Anfeca\RequisitosArticulo::documentos($solicitud)))
            && \App\Services\Formacion\RequisitosFormacion::documentoAplica($solicitud->formacionAcademica, $campo);
    }

    public function ruta(SolicitudCertificacion $solicitud, string $campo): ?string
    {
        [$origen] = self::DOCUMENTOS[$campo];
        $registro = $origen === 'formacion' ? $solicitud->formacionAcademica : $solicitud->documentosProbatorios;
        $ruta = $registro?->{$campo};

        return filled($ruta) ? (string) $ruta : null;
    }

    /** Estado de carga sin leer el archivo (para la consulta básica). */
    public function estadoCarga(?string $ruta): string
    {
        return match (true) {
            $ruta === null => VersionDocumento::NO_CARGADO,
            $this->rutaSegura($ruta) && app(\App\Services\Anfeca\DocumentosPdm::class)->disco()->exists($ruta) => VersionDocumento::CARGADO,
            default => VersionDocumento::NO_LOCALIZADO,
        };
    }

    /**
     * ¿Hay una referencia documental registrada aunque el archivo no se pueda recuperar?
     *  - Formación académica: PERSONA_ESTUDIO_PROFESIONAL.PEES_URL_TITULO / PEES_URL_CEDULA (la ruta ES la referencia; ya viene en ruta()).
     *  - Probatorios y artículo 13/14: fila vigente de SOLICITUD_DOCUMENTO (el archivo vive en {carpeta}/{SOLI_ID}/{SOCU_ID}.ext,
     *    por lo que ruta() es null cuando la fila existe y el archivo no).
     */
    public function referenciaRegistrada(SolicitudCertificacion $solicitud, string $campo): bool
    {
        if (self::DOCUMENTOS[$campo][0] === 'formacion') {
            return $this->ruta($solicitud, $campo) !== null;
        }

        return isset(($this->referencias[$solicitud->id] ??= app(\App\Services\Anfeca\DocumentosPdm::class)->vigentes((int) $solicitud->id))[$campo]);
    }

    /**
     * Estado documental ÚNICO para la consulta de coordinación (EXP-14). Usa las mismas reglas de obligatoriedad que el
     * módulo de solicitantes, el seguimiento y el acuse (aplica(): RequisitosFormacion y RequisitosArticulo):
     *  - cargado: hay referencia y el archivo existe en el disco de expedientes;
     *  - no_disponible: hay referencia pero el archivo no puede recuperarse;
     *  - pendiente: el documento es obligatorio para el trámite y no existe;
     *  - no_aplica: no se requiere para este trámite (y no hay archivo).
     * Un archivo existente se reporta como cargado aunque el trámite ya no lo requiera: no se oculta lo que existe.
     */
    public function estadoDocumental(SolicitudCertificacion $solicitud, string $campo): string
    {
        $ruta = $this->ruta($solicitud, $campo);
        if ($ruta !== null) {
            return $this->estadoCarga($ruta) === VersionDocumento::CARGADO ? self::CARGADO : self::NO_DISPONIBLE;
        }
        if ($this->referenciaRegistrada($solicitud, $campo)) {
            return self::NO_DISPONIBLE;
        }

        return $this->aplica($solicitud, $campo) ? self::PENDIENTE : self::NO_APLICA;
    }

    /** Versión vigente calculada desde el ARCHIVO REAL (huella y tamaño leídos en el servidor). */
    public function version(SolicitudCertificacion $solicitud, string $campo): VersionDocumento
    {
        $ruta = $this->ruta($solicitud, $campo);
        if ($ruta === null) {
            return new VersionDocumento(VersionDocumento::NO_CARGADO, null, null, null);
        }

        $disco = app(\App\Services\Anfeca\DocumentosPdm::class)->disco();
        if (!$this->rutaSegura($ruta) || !$disco->exists($ruta)) {
            return new VersionDocumento(VersionDocumento::NO_LOCALIZADO, $ruta, null, null);
        }

        $flujo = $disco->readStream($ruta);
        $contexto = hash_init('sha256');
        $bytes = hash_update_stream($contexto, $flujo);
        fclose($flujo);

        return new VersionDocumento(VersionDocumento::CARGADO, $ruta, hash_final($contexto), $bytes);
    }

    public function rutaSegura(string $ruta): bool
    {
        return str_starts_with($ruta, 'anfeca/') && !str_contains($ruta, '..');
    }
}
