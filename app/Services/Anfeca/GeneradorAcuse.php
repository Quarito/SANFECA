<?php

namespace App\Services\Anfeca;

use App\Services\Formacion\RequisitosFormacion;
use RuntimeException;

/**
 * ACUSE-004.3
 *
 * Generador institucional independiente de Dompdf.
 * Recibe los datos del expediente y devuelve el PDF en memoria.
 * No modifica la base de datos ni guarda archivos.
 */
final class GeneradorAcuse
{
    private PdfNativo $pdf;

    private float $y = 0;

    private int $pagina = 0;

    private string $folio = '';

    private ?int $version = null;

    private const ROJO = [214, 0, 0];

    private const GRIS = [100, 100, 100];

    private const OSCURO = [51, 51, 51];

    private function valor(
        mixed $valor,
        string $alternativo = 'No registrado'
    ): string {

        $texto = trim((string) ($valor ?? ''));

        return $texto !== '' ? $texto : $alternativo;
    }

    private function nuevaPagina(): void
    {
        if ($this->pagina > 0) {
            $this->pie();
        }

        $this->pdf->pagina();

        $this->pagina++;

        $this->pdf->imagenPng(
            public_path('images/certificacion_anfeca.png'),
            34, 22, 95, 58
        );

        $this->pdf->texto(
            275, 36,
            'ASOCIACIÓN NACIONAL DE FACULTADES Y ESCUELAS',
            8.5, true
        );

        $this->pdf->texto(
            275, 48,
            'DE CONTADURÍA Y ADMINISTRACIÓN',
            8.5, true
        );

        $this->pdf->texto(
            275, 60,
            'Coordinación Nacional de Certificación Académica',
            8.5
        );

        $this->pdf->texto(
            34, 99,
            'Acuse de recepción de solicitud',
            16, true, self::ROJO
        );

        $this->pdf->texto(
            34, 113,
            'Comprobante de recepción en el sistema de certificación académica',
            9, false, self::GRIS
        );

        $this->y = 133;
    }

    private function pie(): void
    {
        $this->pdf->linea(34, 748, 578, 748);

        $this->pdf->texto(
            34, 762,
            'ANFECA · Folio '.$this->folio,
            8, false, self::GRIS
        );

        $this->pdf->texto(
            380, 762,
            ($this->version !== null
                ? 'Versión '.$this->version.' · '
                : '')
            .'Página '.$this->pagina,
            8, false, self::GRIS
        );
    }

    private function espacio(float $alto): void
    {
        if ($this->y + $alto > 733) {
            $this->nuevaPagina();
        }
    }

    private function seccion(string $titulo): void
    {
        $this->espacio(55);

        $this->pdf->texto(
            34, $this->y,
            $titulo,
            10, true, self::ROJO
        );

        $this->pdf->linea(
            34, $this->y + 5,
            578, $this->y + 5
        );

        $this->y += 20;
    }

    /**
     * Fila adaptable de uno, dos o tres campos.
     */
    private function fila(array $campos): void
    {
        $cantidad = count($campos);

        if ($cantidad < 1 || $cantidad > 3) {
            throw new RuntimeException(
                'Distribución de campos no válida.'
            );
        }

        $ancho = 544 / $cantidad;

        $bloques = [];
        $maximo = 0;

        foreach ($campos as [$etiqueta, $valor]) {

            $etiquetas = $this->pdf->envolver(
                (string) $etiqueta,
                $ancho - 10,
                8
            );

            $lineas = $this->pdf->envolver(
                (string) $valor,
                $ancho - 10,
                9
            );

            $alto = count($etiquetas) * 10
                + count($lineas) * 11
                + 7;

            $maximo = max($maximo, $alto);

            $bloques[] = [$etiquetas, $lineas];
        }

        if ($maximo > 580) {
            throw new RuntimeException(
                'Un campo excede el espacio permitido.'
            );
        }

        $this->espacio($maximo);

        foreach ($bloques as $i => [$etiquetas, $lineas]) {

            $x = 34 + $i * $ancho;
            $pos = $this->y;

            foreach ($etiquetas as $etiqueta) {

                $this->pdf->texto(
                    $x, $pos,
                    $etiqueta,
                    8, false, self::GRIS
                );

                $pos += 10;
            }

            foreach ($lineas as $linea) {

                $this->pdf->texto(
                    $x, $pos,
                    $linea,
                    9, true, self::OSCURO
                );

                $pos += 11;
            }
        }

        $this->y += $maximo;
    }

    private function parrafo(
        string $texto,
        float $tamano = 8,
        bool $negrita = false
    ): void {

        foreach (
            $this->pdf->envolver(
                $texto, 534, $tamano
            ) as $linea
        ) {

            $this->espacio(14);

            $this->pdf->texto(
                34, $this->y,
                $linea,
                $tamano, $negrita
            );

            $this->y += $tamano + 3;
        }

        $this->y += 4;
    }

    private function tituloEstudio(
        mixed $formacion,
        string $campo
    ): string {

        $exacto = $formacion?->{$campo.'_especifico'};

        $general = $formacion?->{$campo};

        $otro = $formacion?->{$campo.'_otro'};

        if (filled($exacto)) {
            return (string) $exacto
                .(filled($general)
                    ? ' · Área: '.$general
                    : '');
        }

        if ($general === 'Otro' && filled($otro)) {
            return (string) $otro;
        }

        return $this->valor($general);
    }

    public function generar(
        array $d,
        ?int $version = null,
        ?string $fechaActualizacion = null
    ): string {

        $solicitud = $d['solicitud'];

        $datos = $d['datos'];

        $formacion = $d['formacion'];

        $institucion = $d['institucion'];

        $recibidos = $d['documentosRecibidos'];

        $this->pdf = new PdfNativo();

        $this->pagina = 0;

        $this->version = $version;

        $this->folio = $this->valor(
            $solicitud->folio ?? $solicitud->id
        );

        $this->nuevaPagina();

        $inciso = RequisitosArticulo::inciso($solicitud);

        $tipo = $solicitud->tipo_tramite === 'inicial'
            ? 'Primera vez'
            : ($inciso !== null
                ? 'Refrendo por artículo '.$inciso
                : 'Refrendo');

        $this->fila([
            ['Folio de solicitud', $this->folio],
            [
                'Fecha de recepción · Ciudad de México',
                $d['fechaRecepcion']
            ],
        ]);

        $this->fila([
            [
                'Certificación solicitada',
                $this->valor($solicitud->certificacion)
            ],
            ['Tipo de trámite', $tipo],
        ]);

        $this->fila([
            [
                'Personal académico',
                $this->valor($solicitud->tipo_personal)
            ],
            [
                'Área de certificación',
                $this->valor($solicitud->area_certificacion)
            ],
        ]);

        if ($solicitud->tipo_tramite === 'refrendo') {

            $this->fila([
                [
                    'Número de certificado anterior',
                    $this->valor(
                        $solicitud->numero_certificado
                    )
                ],
            ]);
        }

        if ($version !== null) {

            $this->fila([
                ['Versión del acuse', (string) $version],
                [
                    'Fecha de generación de esta versión',
                    $this->valor($fechaActualizacion)
                ],
            ]);
        }

        $this->seccion('Datos del solicitante');

        $this->fila([
            [
                'Nombre completo',
                trim(
                    ($datos?->nombres ?? '').' '
                    .($datos?->apellido_paterno ?? '').' '
                    .($datos?->apellido_materno ?? '')
                )
            ],
        ]);

        $this->fila([
            ['CURP', $this->valor($datos?->curp)],
            [
                'Correo electrónico',
                $this->valor($datos?->correo_electronico)
            ],
        ]);

        $this->fila([
            [
                'Teléfono particular',
                $this->valor($datos?->telefono_particular)
            ],
            [
                'Teléfono celular',
                $this->valor($datos?->telefono_celular)
            ],
        ]);

        $this->seccion('Formación académica');

        $soloLicenciatura =
            RequisitosFormacion::soloLicenciatura(
                $formacion
            );

        $this->fila([
            [
                'Formación de origen · '
                    .$this->valor($formacion?->nivel_origen),
                $this->tituloEstudio(
                    $formacion, 'titulo_origen'
                )
            ],
            [
                'Último grado · '
                    .($soloLicenciatura
                        ? 'Licenciatura'
                        : $this->valor(
                            $formacion?->nivel_ultimo_grado
                        )),
                $soloLicenciatura
                    ? 'Corresponde a la formación de origen'
                    : $this->tituloEstudio(
                        $formacion, 'titulo_ultimo_grado'
                    )
            ],
        ]);

        $this->fila([
            [
                'Cédula profesional de origen',
                $this->valor(
                    $formacion?->cedula_origen_numero
                )
            ],
            [
                'Cédula profesional del último grado',
                $soloLicenciatura
                    ? 'No aplica'
                    : $this->valor(
                        $formacion?->cedula_ultimo_grado_numero
                    )
            ],
        ]);

        $this->seccion('Institución de procedencia');

        $this->fila([
            [
                'Número de afiliación',
                $this->valor(
                    $institucion?->numero_afiliacion,
                    'No aplica'
                )
            ],
            [
                'Zona regional',
                $this->valor(
                    $institucion?->zona_anfeca,
                    'No aplica'
                )
            ],
        ]);

        $this->fila([
            [
                'Institución',
                $this->valor(
                    $institucion?->nombre, 'No aplica'
                )
            ],
            [
                'Escuela o facultad',
                $this->valor(
                    $institucion?->escuela_facultad,
                    'No aplica'
                )
            ],
        ]);

        $this->fila([
            [
                'Campus',
                $this->valor(
                    $institucion?->campus, 'No aplica'
                )
            ],
            [
                'Sede',
                $this->valor(
                    $institucion?->sede, 'No aplica'
                )
            ],
        ]);

        $this->seccion(
            'Documentos disponibles en el expediente'
        );

        $orden = [
            [
                'Título de origen',
                'Título del último grado',
                'Constancia de antigüedad',
            ],
            [
                'Cédula de origen',
                'Cédula del último grado',
                'Comprobante de pago',
            ],
        ];

        if ($inciso !== null) {

            $orden[] = array_pad(
                array_values(
                    $d['documentosArticulo']
                ),
                3,
                null
            );
        }

        foreach ($orden as $fila) {

            $campos = [];

            foreach ($fila as $documento) {

                if ($documento === null) {
                    continue;
                }

                $noAplica = $soloLicenciatura
                    && in_array(
                        $documento,
                        [
                            'Título del último grado',
                            'Cédula del último grado',
                        ],
                        true
                    );

                $campos[] = [
                    $documento,
                    $noAplica
                        ? 'No aplica'
                        : (in_array(
                            $documento,
                            $recibidos,
                            true
                        )
                            ? 'Recibido'
                            : 'No disponible')
                ];
            }

            if ($campos !== []) {
                $this->fila($campos);
            }
        }

        $this->parrafo(
            'La lista refleja los archivos disponibles '
            .'al generar esta versión del acuse. '
            .'No representa validación de su contenido.',
            8
        );

        if ($solicitud->compromiso_aceptado ?? false) {

            $this->seccion(
                'Compromiso de entrega de documentación'
            );

            $compromiso = TextoCompromiso::para(
                $solicitud->compromiso_aceptado_en ?? null
            );

            foreach ($compromiso['parrafos'] as $parrafo) {

                $this->parrafo((string) $parrafo);
            }

            if ($compromiso['fecha_limite']) {

                $this->parrafo(
                    'La fecha límite de entrega de esta '
                    .'documentación será el '
                    .$compromiso['fecha_limite'].'.',
                    8, true
                );
            }

            $this->parrafo(
                'Compromiso aceptado por el solicitante.',
                8, true
            );
        }

        $this->seccion('Alcance de este acuse');

        $this->parrafo(
            'Este documento acredita únicamente la '
            .'recepción de la solicitud en el sistema. '
            .'Al momento del envío, la solicitud queda '
            .'pendiente de revisión. No implica aprobación, '
            .'validación de los documentos ni otorgamiento '
            .'de la certificación.'
        );

        $this->parrafo(
            'Conserve el folio para consultar su solicitud.'
        );

        $this->pie();

        return $this->pdf->salida();
    }
}
