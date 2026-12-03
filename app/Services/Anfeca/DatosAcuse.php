<?php

namespace App\Services\Anfeca;

use App\Models\Cuenta;
use App\Services\Formacion\RequisitosFormacion;
use RuntimeException;

/**
 * ACUSE-005.2.
 * Datos vigentes y huella reproducible del expediente.
 * No modifica PostgreSQL ni documentos.
 */
final class DatosAcuse
{
    public function cargar(int $id): array
    {
        $solicitud = app(Tramites::class)->porId($id);

        if (!$solicitud
            || $solicitud->estado !== 'enviado') {

            throw new RuntimeException(
                'Solicitud enviada no disponible.'
            );
        }

        $cuenta = Cuenta::findOrFail(
            (int) $solicitud->user_id
        );

        if ((int) $cuenta->usua_id_persona
            !== (int) $solicitud->persona_id) {

            throw new RuntimeException(
                'Identidad del expediente inconsistente.'
            );
        }

        // Los datos siempre corresponden al solicitante,
        // nunca al superusuario que realiza la correccion.

        $datos = app(
            ExpedienteSolicitante::class
        )->datos($cuenta);

        $formacion = $solicitud->formacionAcademica;

        $institucion = app(
            Instituciones::class
        )->detalleFormacion(
            $formacion?->institucion_afiliada_id
        );

        $documentos = $solicitud->documentosProbatorios;

        if (!$datos || !$formacion
            || !$solicitud->fecha_envio) {

            throw new RuntimeException(
                'Informacion del expediente incompleta.'
            );
        }

        $archivos = [
            'Título de origen' =>
                $formacion?->titulo_origen_archivo,

            'Cédula de origen' =>
                $formacion?->cedula_origen_archivo,

            'Título del último grado' =>
                $formacion?->titulo_ultimo_grado_archivo,

            'Cédula del último grado' =>
                $formacion?->cedula_ultimo_grado_archivo,

            'Constancia de antigüedad' =>
                $documentos?->constancia_antiguedad_archivo,

            'Comprobante de pago' =>
                $documentos?->comprobante_pago_archivo,
        ];

        if (RequisitosFormacion::soloLicenciatura(
            $formacion
        )) {

            unset(
                $archivos['Título del último grado'],
                $archivos['Cédula del último grado']
            );
        }

        $articulos = [];

        foreach (
            RequisitosArticulo::documentos($solicitud)
            as $campo => $nombre
        ) {

            $archivos[$nombre] =
                $documentos?->{$campo};

            $articulos[] = $nombre;
        }

        $recibidos = [];
        $huellasDocumentos = [];

        $disco = app(DocumentosPdm::class)->disco();

        foreach ($archivos as $nombre => $ruta) {

            if (!filled($ruta)) {

                $huellasDocumentos[$nombre] = [
                    'estado' => 'sin_archivo',
                ];

                continue;
            }

            $ruta = (string) $ruta;

            if (!str_starts_with($ruta, 'anfeca/')
                || str_contains($ruta, '..')
                || str_contains($ruta, '\\')) {

                throw new RuntimeException(
                    'Referencia documental no permitida.'
                );
            }

            if (!$disco->exists($ruta)) {

                $huellasDocumentos[$nombre] = [
                    'estado' => 'no_disponible',
                    'ruta' => $ruta,
                ];

                continue;
            }

            $flujo = $disco->readStream($ruta);

            if (!is_resource($flujo)) {

                throw new RuntimeException(
                    'No fue posible leer un documento.'
                );
            }

            try {

                $contexto = hash_init('sha256');

                $bytes = hash_update_stream(
                    $contexto,
                    $flujo
                );

                $huella = hash_final($contexto);

            } finally {

                fclose($flujo);
            }

            if ($bytes < 1) {

                throw new RuntimeException(
                    'Documento vacio en expediente.'
                );
            }

            $recibidos[] = $nombre;

            $huellasDocumentos[$nombre] = [
                'estado' => 'recibido',
                'ruta' => $ruta,
                'bytes' => $bytes,
                'sha256' => $huella,
            ];
        }

        $fechaRecepcion = $solicitud->fecha_envio
            ->copy()
            ->timezone('America/Mexico_City')
            ->format('d/m/Y H:i:s');

        $entrada = [
            'solicitud' => $solicitud,
            'datos' => $datos,
            'formacion' => $formacion,
            'institucion' => $institucion,
            'documentosRecibidos' => $recibidos,
            'documentosArticulo' => $articulos,
            'fechaRecepcion' => $fechaRecepcion,
        ];

        $huella = $this->huella(
            $entrada,
            $huellasDocumentos
        );

        return [
            'entrada' => $entrada,
            'huella' => $huella,
            'documentos' => $huellasDocumentos,
        ];
    }

    private function seleccionar(
        mixed $registro,
        array $campos
    ): array {

        $resultado = [];

        foreach ($campos as $campo) {

            $valor = $registro?->{$campo};

            $resultado[$campo] = $valor === null
                ? null
                : (string) $valor;
        }

        return $resultado;
    }

    /**
     * No incluye hora de consulta ni usuario que consulta.
     * La misma informacion produce siempre la misma huella.
     */
    public function huella(
        array $entrada,
        array $documentos
    ): string {

        $solicitud = $entrada['solicitud'];

        ksort($documentos, SORT_STRING);

        $contenido = [

            'formato_huella' => 1,

            'solicitud' => $this->seleccionar(
                $solicitud,
                [
                    'id',
                    'persona_id',
                    'folio',
                    'certificacion',
                    'tipo_tramite',
                    'tipo_personal',
                    'area_certificacion',
                    'numero_certificado',
                    'estado',
                ]
            ),

            'articulo' =>
                RequisitosArticulo::inciso($solicitud),

            'fecha_recepcion' =>
                $entrada['fechaRecepcion'],

            'datos_personales' => $this->seleccionar(
                $entrada['datos'],
                [
                    'nombres',
                    'apellido_paterno',
                    'apellido_materno',
                    'curp',
                    'rfc',
                    'genero',
                    'correo_electronico',
                    'telefono_particular',
                    'telefono_celular',
                ]
            ),

            'formacion' => $this->seleccionar(
                $entrada['formacion'],
                [
                    'nivel_origen',
                    'titulo_origen',
                    'titulo_origen_especifico',
                    'titulo_origen_otro',
                    'cedula_origen_numero',
                    'nivel_ultimo_grado',
                    'titulo_ultimo_grado',
                    'titulo_ultimo_grado_especifico',
                    'titulo_ultimo_grado_otro',
                    'cedula_ultimo_grado_numero',
                    'cuenta_con_posgrado',
                    'institucion_afiliada_id',
                ]
            ),

            'solo_licenciatura' =>
                RequisitosFormacion::soloLicenciatura(
                    $entrada['formacion']
                ),

            'institucion' => $this->seleccionar(
                $entrada['institucion'],
                [
                    'numero_afiliacion',
                    'zona_anfeca',
                    'nombre',
                    'escuela_facultad',
                    'campus',
                    'sede',
                ]
            ),

            'liga_evidencias' =>
                $solicitud->tipo_tramite === 'inicial'
                    ? $solicitud->documentosProbatorios?->link
                    : null,

            'documentos' => $documentos,

            'compromiso_aceptado' =>
                (bool) $solicitud->compromiso_aceptado,

            'compromiso_fecha' =>
                (string) (
                    $solicitud->compromiso_aceptado_en
                    ?? ''
                ),

            'compromiso_texto' =>
                $solicitud->compromiso_aceptado
                    ? TextoCompromiso::para(
                        $solicitud->compromiso_aceptado_en
                        ?? null
                    )
                    : null,
        ];

        return hash(
            'sha256',
            json_encode(
                $contenido,
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
            )
        );
    }
}
