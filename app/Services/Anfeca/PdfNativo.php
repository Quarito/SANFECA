<?php

namespace App\Services\Anfeca;

use RuntimeException;

/**
 * ACUSE-004.
 *
 * Motor PDF en memoria, compatible con PHP 8.3.
 * No utiliza Dompdf, procesos externos ni archivos temporales.
 */
final class PdfNativo
{
    private array $paginas = [];

    private array $imagenes = [];

    private string $contenido = '';

    private bool $iniciada = false;

    private const ANCHO = 612;

    private const ALTO = 792;

    public function pagina(): void
    {
        if ($this->iniciada) {
            $this->paginas[] = $this->contenido;
        }

        $this->contenido = '';
        $this->iniciada = true;
    }

    private function agregar(string $operacion): void
    {
        if (!$this->iniciada) {
            $this->pagina();
        }

        $this->contenido .= $operacion."\n";
    }

    private function numero(float $valor): string
    {
        if (!is_finite($valor)) {
            throw new RuntimeException(
                'Coordenada PDF no valida.'
            );
        }

        return number_format($valor, 3, '.', '');
    }

    private function color(array $rgb): string
    {
        if (count($rgb) !== 3) {
            throw new RuntimeException(
                'Color PDF no valido.'
            );
        }

        return implode(' ', array_map(
            fn ($v) => $this->numero(
                max(0, min(255, $v)) / 255
            ),
            $rgb
        ));
    }

    private function codificar(string $texto): string
    {
        $texto = preg_replace(
            '/[\x00-\x1F\x7F]/u',
            ' ',
            $texto
        );

        $resultado = @iconv(
            'UTF-8',
            'Windows-1252',
            $texto
        );

        if ($resultado === false) {
            throw new RuntimeException(
                'El texto contiene caracteres no compatibles.'
            );
        }

        return $resultado;
    }

    private function escapar(string $texto): string
    {
        return str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            $this->codificar($texto)
        );
    }

    public function texto(
        float $x,
        float $y,
        string $texto,
        float $tamano = 9,
        bool $negrita = false,
        array $color = [51, 51, 51]
    ): void {

        $fuente = $negrita ? 'F2' : 'F1';

        $this->agregar(
            'BT /'.$fuente.' '
            .$this->numero($tamano).' Tf '
            .$this->color($color).' rg '
            .'1 0 0 1 '
            .$this->numero($x).' '
            .$this->numero(self::ALTO - $y)
            .' Tm ('.$this->escapar($texto).') Tj ET'
        );
    }

    public function linea(
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        array $color = [153, 153, 153],
        float $grosor = 0.5
    ): void {

        $this->agregar(
            'q '.$this->color($color).' RG '
            .$this->numero($grosor).' w '
            .$this->numero($x1).' '
            .$this->numero(self::ALTO - $y1).' m '
            .$this->numero($x2).' '
            .$this->numero(self::ALTO - $y2)
            .' l S Q'
        );
    }

    public function rectangulo(
        float $x,
        float $y,
        float $ancho,
        float $alto,
        array $color
    ): void {

        $this->agregar(
            'q '.$this->color($color).' rg '
            .$this->numero($x).' '
            .$this->numero(self::ALTO - $y - $alto).' '
            .$this->numero($ancho).' '
            .$this->numero($alto)
            .' re f Q'
        );
    }

    /**
     * Ajuste conservador de texto al ancho disponible.
     * Divide tambien palabras excepcionalmente largas.
     */
    public function envolver(
        string $texto,
        float $ancho,
        float $tamano = 9
    ): array {

        $texto = trim(
            preg_replace('/\s+/u', ' ', $texto)
        );

        if ($texto === '') {
            return [''];
        }

        // Limite conservador para Helvetica.
        $limite = max(
            1,
            (int) floor($ancho / ($tamano * 1.02))
        );

        $lineas = [];
        $actual = '';

        foreach (explode(' ', $texto) as $palabra) {

            if (mb_strlen($palabra) > $limite) {

                if ($actual !== '') {
                    $lineas[] = $actual;
                    $actual = '';
                }

                while (mb_strlen($palabra) > $limite) {
                    $lineas[] = mb_substr(
                        $palabra, 0, $limite
                    );

                    $palabra = mb_substr(
                        $palabra, $limite
                    );
                }
            }

            $candidato = $actual === ''
                ? $palabra
                : $actual.' '.$palabra;

            if (mb_strlen($candidato) > $limite) {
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


    /**
     * Incorpora el logotipo PNG en memoria.
     * Conserva proporciones y usa fondo blanco.
     */
    public function imagenPng(
        string $archivo,
        float $x,
        float $y,
        float $ancho,
        float $altoMaximo
    ): void {

        if (!extension_loaded('gd')) {
            throw new RuntimeException(
                'Extension GD no disponible.'
            );
        }

        if (!is_file($archivo)
            || !is_readable($archivo)) {
            throw new RuntimeException(
                'Logotipo institucional no disponible.'
            );
        }

        $clave = hash_file('sha256', $archivo);

        if ($clave === false) {
            throw new RuntimeException(
                'No se pudo verificar el logotipo.'
            );
        }

        if (!isset($this->imagenes[$clave])) {

            $original = imagecreatefrompng($archivo);

            if ($original === false) {
                throw new RuntimeException(
                    'Imagen PNG no valida.'
                );
            }

            try {

                $w = imagesx($original);
                $h = imagesy($original);

                $escala = min(1, 480 / max($w, $h));

                $nw = max(1, (int) round($w * $escala));
                $nh = max(1, (int) round($h * $escala));

                $imagen = imagecreatetruecolor($nw, $nh);

                if ($imagen === false) {
                    throw new RuntimeException(
                        'No se pudo preparar el logotipo.'
                    );
                }

                try {

                    $blanco = imagecolorallocate(
                        $imagen, 255, 255, 255
                    );

                    imagefill($imagen, 0, 0, $blanco);

                    imagealphablending($imagen, true);

                    if (!imagecopyresampled(
                        $imagen,
                        $original,
                        0, 0, 0, 0,
                        $nw, $nh,
                        $w, $h
                    )) {
                        throw new RuntimeException(
                            'No se pudo ajustar el logotipo.'
                        );
                    }

                    ob_start();

                    try {
                        $ok = imagejpeg(
                            $imagen, null, 94
                        );

                        $contenido = ob_get_contents();

                    } finally {
                        ob_end_clean();
                    }

                    if (!$ok || !is_string($contenido)
                        || $contenido === '') {
                        throw new RuntimeException(
                            'No se pudo codificar el logotipo.'
                        );
                    }

                    $this->imagenes[$clave] = [
                        'nombre' => 'Im'.(
                            count($this->imagenes) + 1
                        ),
                        'ancho' => $nw,
                        'alto' => $nh,
                        'contenido' => $contenido,
                    ];

                } finally {
                    unset($imagen);
                }

            } finally {
                unset($original);
            }
        }

        $img = $this->imagenes[$clave];

        $alto = $ancho
            * $img['alto'] / $img['ancho'];

        if ($alto > $altoMaximo) {
            $ancho *= $altoMaximo / $alto;
            $alto = $altoMaximo;
        }

        $this->agregar(
            'q '
            .$this->numero($ancho).' 0 0 '
            .$this->numero($alto).' '
            .$this->numero($x).' '
            .$this->numero(self::ALTO - $y - $alto)
            .' cm /'.$img['nombre'].' Do Q'
        );
    }

    public function salida(): string
    {
        $paginas = $this->paginas;

        if ($this->iniciada) {
            $paginas[] = $this->contenido;
        }

        if (!$paginas) {
            throw new RuntimeException(
                'No hay paginas para generar.'
            );
        }

        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 '
                .'/BaseFont /Helvetica '
                .'/Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 '
                .'/BaseFont /Helvetica-Bold '
                .'/Encoding /WinAnsiEncoding >>',
        ];

        $hijos = [];
        $id = 5;
        $recursosImagen = [];

        foreach ($this->imagenes as $imagen) {

            $objeto = $id++;

            $recursosImagen[] =
                '/'.$imagen['nombre'].' '.$objeto.' 0 R';

            $objetos[$objeto] =
                '<< /Type /XObject /Subtype /Image '
                .'/Width '.$imagen['ancho'].' '
                .'/Height '.$imagen['alto'].' '
                .'/ColorSpace /DeviceRGB '
                .'/BitsPerComponent 8 '
                .'/Filter /DCTDecode '
                .'/Length '.strlen($imagen['contenido'])
                ." >>\nstream\n"
                .$imagen['contenido']
                ."\nendstream";
        }

        $xobjects = $recursosImagen
            ? ' /XObject << '
                .implode(' ', $recursosImagen).' >>'
            : '';

        foreach ($paginas as $contenido) {

            $pagina = $id++;
            $flujo = $id++;

            $hijos[] = $pagina.' 0 R';

            $objetos[$pagina] =
                '<< /Type /Page /Parent 2 0 R '
                .'/MediaBox [0 0 612 792] '
                .'/Resources << /Font << '
                .'/F1 3 0 R /F2 4 0 R >>'
                .$xobjects.' >> '
                .'/Contents '.$flujo.' 0 R >>';

            $objetos[$flujo] =
                '<< /Length '.strlen($contenido)
                ." >>\nstream\n"
                .$contenido
                ."endstream";
        }

        $objetos[2] =
            '<< /Type /Pages /Count '
            .count($paginas)
            .' /Kids ['.implode(' ', $hijos).'] >>';

        ksort($objetos);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";

        $posiciones = [];

        foreach ($objetos as $numero => $objeto) {

            $posiciones[$numero] = strlen($pdf);

            $pdf .= $numero." 0 obj\n"
                .$objeto."\nendobj\n";
        }

        $xref = strlen($pdf);

        $cantidad = count($objetos) + 1;

        $pdf .= "xref\n0 ".$cantidad."\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i < $cantidad; $i++) {

            $pdf .= sprintf(
                "%010d 00000 n \n",
                $posiciones[$i]
            );
        }

        $pdf .= "trailer\n<< /Size ".$cantidad
            ." /Root 1 0 R >>\n"
            ."startxref\n".$xref."\n%%EOF\n";

        return $pdf;
    }
}
