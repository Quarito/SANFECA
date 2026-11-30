<?php

namespace App\Services\Anfeca;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * H-027. Documentos del solicitante: exclusivamente PDF de hasta 5 MB.
 * Se valida el archivo REAL, no solo lo que declara el navegador:
 *  - extensión .pdf;
 *  - tipo MIME detectado por contenido (finfo) = application/pdf;
 *  - firma «%PDF-» al inicio y marca «%%EOF» al final (integridad básica: rechaza PDF truncados o renombrados);
 *  - tamaño mayor que 0 y no mayor que 5 MB (5 242 880 bytes).
 * Los documentos JPG/PNG registrados con reglas anteriores no se tocan: la regla aplica a cargas y sustituciones nuevas.
 */
final class PdfValido implements ValidationRule
{
    public const MAXIMO_BYTES = 5 * 1024 * 1024;

    public const MENSAJE = 'El archivo debe ser un PDF válido de máximo 5 MB.';

    public static function reglas(bool $obligatorio): array
    {
        return [$obligatorio ? 'required' : 'nullable', 'file', new self()];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$value instanceof UploadedFile || !$value->isValid()) {
            $fail('No fue posible recibir el archivo. Intente nuevamente con un PDF de máximo 5 MB.');

            return;
        }
        $tamano = (int) $value->getSize();
        if ($tamano <= 0) {
            $fail('El archivo está vacío. Seleccione un PDF válido.');

            return;
        }
        if ($tamano > self::MAXIMO_BYTES) {
            $fail('El archivo excede el tamaño máximo de 5 MB.');

            return;
        }
        if (strtolower($value->getClientOriginalExtension()) !== 'pdf') {
            $fail('Solo se admiten archivos PDF. '.self::MENSAJE);

            return;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($value->getRealPath()) ?: '';
        $manejador = fopen($value->getRealPath(), 'rb');
        $inicio = $manejador ? (string) fread($manejador, 5) : '';
        if ($manejador) {
            fseek($manejador, max(0, $tamano - 1024));
            $final = (string) fread($manejador, 1024);
            fclose($manejador);
        }
        if ($mime !== 'application/pdf' || $inicio !== '%PDF-') {
            $fail('El contenido del archivo no corresponde a un PDF. '.self::MENSAJE);

            return;
        }
        if (!str_contains($final ?? '', '%%EOF')) {
            $fail('El PDF está dañado o incompleto. '.self::MENSAJE);
        }
    }
}
