// H-027. Validación previa en el navegador (el servidor valida de forma definitiva con App\Services\Anfeca\PdfValido).
export const MAXIMO_BYTES = 5 * 1024 * 1024;
export const ACEPTA_PDF = '.pdf,application/pdf';
export const LEYENDA_PDF = 'PDF. Máximo 5 MB.';

/** Devuelve el mensaje de rechazo o una cadena vacía si el archivo puede enviarse. */
export function validarPdf(archivo) {
    if (!archivo) return '';
    if (!/\.pdf$/i.test(archivo.name)) return 'Solo se admiten archivos PDF. Máximo 5 MB.';
    if (archivo.size <= 0) return 'El archivo está vacío. Seleccione un PDF válido.';
    if (archivo.size > MAXIMO_BYTES) return 'El archivo excede el tamaño máximo de 5 MB.';
    return '';
}
