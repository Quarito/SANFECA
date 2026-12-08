<?php

namespace App\Services\Anfeca;

use App\Services\Formacion\RequisitosFormacion;
use RuntimeException;
use OverflowException;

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

    // ACU-01: la sangría, los márgenes y las fuentes institucionales son fijos.
    private const MARGEN = 34;
    private const ANCHO_UTIL = 544;
    private const CANAL = 10;
    private const LIMITE_CUERPO = 733;
    private int $separacionFila = 5;
    private int $avanceSeccion = 18;
    private int $separacionParrafo = 3;
    private bool $camposEnLinea = false;

    // Anchos de los glifos WinAnsi de Helvetica, máximo de regular y negrita.
    // Unidades por mil; permite aprovechar las columnas sin invadir la siguiente.
    private const ANCHOS = [
        761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761,
        761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761, 761,
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        1015, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 761,
        556, 1000, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 1000, 611, 1000,
        1000, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 1000, 500, 667,
        278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333,
        400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834, 611,
        722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
        722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
        556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278,
        611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556,
    ];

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
        if ($this->pagina !== 0) {
            throw new OverflowException('ACU-01: no se permite una segunda página.');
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
            'Página '.$this->pagina,
            8, false, self::GRIS
        );
    }

    private function espacio(float $alto): void
    {
        if ($this->y + $alto > self::LIMITE_CUERPO) {
            throw new OverflowException('ACU-01: el contenido rebasa la página institucional.');
        }
    }

    private function seccion(string $titulo): void
    {
        $this->espacio($this->avanceSeccion + 2);

        $this->pdf->texto(
            34, $this->y,
            $titulo,
            10, true, self::ROJO
        );

        $this->pdf->linea(
            34, $this->y + 5,
            578, $this->y + 5
        );

        $this->y += $this->avanceSeccion;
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

        $ancho = self::ANCHO_UTIL / $cantidad;

        $bloques = [];
        $maximo = 0;

        foreach ($campos as [$etiqueta, $valor]) {

            $etiquetas = $this->envolver(
                (string) $etiqueta,
                $ancho - self::CANAL,
                8
            );

            $lineas = $this->envolver(
                (string) $valor,
                $ancho - self::CANAL,
                9
            );

            // Solo el perfil de reserva coloca datos breves en la misma línea.
            // El comienzo de cada columna y sus sangrías no cambian.
            $enLinea = $this->camposEnLinea
                && count($etiquetas) === 1 && count($lineas) === 1
                && $this->anchoTexto($etiquetas[0].':', 8) + 5
                    + $this->anchoTexto($lineas[0], 9) <= $ancho - self::CANAL - 1.5;

            $alto = ($enLinea ? 11 : count($etiquetas) * 10 + count($lineas) * 11)
                + $this->separacionFila;

            $maximo = max($maximo, $alto);

            $bloques[] = [$etiquetas, $lineas, $enLinea];
        }

        if ($maximo > 580) {
            throw new OverflowException(
                'ACU-01: un campo excede el espacio permitido.'
            );
        }

        $this->espacio($maximo);

        foreach ($bloques as $i => [$etiquetas, $lineas, $enLinea]) {

            $x = self::MARGEN + $i * $ancho;
            $pos = $this->y;

            if ($enLinea) {
                $etiqueta = $etiquetas[0].':';
                $this->pdf->texto($x, $pos, $etiqueta, 8, false, self::GRIS);
                $this->pdf->texto($x + $this->anchoTexto($etiqueta, 8) + 5, $pos, $lineas[0], 9, true, self::OSCURO);
                continue;
            }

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
            $this->envolver(
                $texto, self::ANCHO_UTIL - self::CANAL, $tamano
            ) as $linea
        ) {

            $this->espacio($tamano + 2);

            $this->pdf->texto(
                34, $this->y,
                $linea,
                $tamano, $negrita
            );

            $this->y += $tamano + 2;
        }

        $this->y += $this->separacionParrafo;
    }

    /** Mide antes de dibujar: respeta ambas sangrías y el canal entre columnas. */
    private function anchoTexto(string $texto, float $tamano): float
    {
        $bytes = @iconv('UTF-8', 'Windows-1252', $texto);
        if ($bytes === false) {
            throw new RuntimeException('El texto contiene caracteres no compatibles.');
        }
        $unidades = 0;
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $unidades += self::ANCHOS[ord($bytes[$i])];
        }
        return $unidades * $tamano / 1000;
    }

    private function envolver(string $texto, float $ancho, float $tamano): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($texto === '') {
            return [''];
        }
        $limite = $ancho - 1.5;
        $lineas = [];
        $actual = '';
        foreach (explode(' ', $texto) as $palabra) {
            if ($this->anchoTexto($palabra, $tamano) > $limite) {
                if ($actual !== '') {
                    $lineas[] = $actual;
                    $actual = '';
                }
                foreach (preg_split('//u', $palabra, -1, PREG_SPLIT_NO_EMPTY) as $letra) {
                    if ($actual !== '' && $this->anchoTexto($actual.$letra, $tamano) > $limite) {
                        $lineas[] = $actual;
                        $actual = '';
                    }
                    $actual .= $letra;
                }
                continue;
            }
            $candidato = $actual === '' ? $palabra : $actual.' '.$palabra;
            if ($this->anchoTexto($candidato, $tamano) > $limite) {
                $lineas[] = $actual;
                $actual = $palabra;
            } else {
                $actual = $candidato;
            }
        }
        if ($actual !== '') {
            $lineas[] = $actual;
        }
        return $lineas;
    }

    /** Documentos en su cuadrícula original 3/3/2, sin repetir «Recibido». */
    private function filaDocumentos(array $campos): void
    {
        $ancho = self::ANCHO_UTIL / count($campos);
        $bloques = [];
        $alto = 0;
        foreach ($campos as [$nombre, $estado]) {
            $lineas = $this->envolver($nombre, $ancho - self::CANAL, 9);
            $estadoLineas = $estado === '' ? [] : $this->envolver($estado, $ancho - self::CANAL, 8);
            $alto = max($alto, count($lineas) * 11 + count($estadoLineas) * 10 + $this->separacionFila);
            $bloques[] = [$lineas, $estadoLineas];
        }
        $this->espacio($alto);
        foreach ($bloques as $i => [$lineas, $estadoLineas]) {
            $x = self::MARGEN + $i * $ancho;
            $pos = $this->y;
            foreach ($lineas as $linea) {
                $this->pdf->texto($x, $pos, $linea, 9, true, self::OSCURO);
                $pos += 11;
            }
            foreach ($estadoLineas as $linea) {
                $this->pdf->texto($x, $pos, $linea, 8, false, self::GRIS);
                $pos += 10;
            }
        }
        $this->y += $alto;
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
        // Los metadatos de versión se conservan en el historial, no ocupan otra fila del acuse.
        // Primero se ajustan espacios verticales; como último recurso se alinean campos breves.
        // Nunca se modifican márgenes, inicio de columnas, tamaño de fuente ni datos.
        foreach ([[5, 18, 3, false], [3, 16, 2, false], [2, 15, 1, false], [4, 17, 2, true], [2, 15, 1, true]] as $perfil) {
            [$this->separacionFila, $this->avanceSeccion, $this->separacionParrafo, $this->camposEnLinea] = $perfil;
            try {
                return $this->generarUnaPagina($d);
            } catch (OverflowException $e) {
                // Se descarta el PDF en memoria; no se publica ni se corta contenido.
            }
        }
        throw new RuntimeException('ACU-01: el acuse no cabe en una página sin alterar el formato. Requiere revisión técnica.');
    }

    private function generarUnaPagina(array $d): string
    {
        $solicitud = $d['solicitud'];

        $datos = $d['datos'];

        $formacion = $d['formacion'];

        $institucion = $d['institucion'];

        $recibidos = $d['documentosRecibidos'];

        $this->pdf = new PdfNativo();

        $this->pagina = 0;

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
                            ? ''
                            : 'No disponible')
                ];
            }

            if ($campos !== []) {
                $this->filaDocumentos($campos);
            }
        }

        $this->parrafo(
            'La lista refleja los archivos disponibles al generar el acuse. '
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

        $this->espacio(0);
        $this->pie();
        $contenido = $this->pdf->salida();
        if ($this->pagina !== 1 || !preg_match('/(?:^|\n)2 0 obj\n<< \/Type \/Pages \/Count 1 \/Kids \[/', $contenido)) {
            throw new RuntimeException('ACU-01: el PDF generado no tiene exactamente una página.');
        }
        return $contenido;
    }
}
