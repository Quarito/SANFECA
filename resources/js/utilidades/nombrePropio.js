// OBS-028. Misma regla que App\Services\Anfeca\NombrePropio (el servidor normaliza y valida de forma definitiva).
const PARTICULAS = new Set(['de', 'del', 'la', 'las', 'los', 'y', 'e', 'da', 'das', 'do', 'dos', 'van', 'von', 'der', 'di']);

export function normalizarNombrePropio(valor) {
    const limpio = String(valor ?? '').normalize('NFC').replace(/\s+/gu, ' ').trim().replace(/\s*([-'’])\s*/gu, '$1');
    if (!limpio) {
        return '';
    }

    return limpio.toLocaleLowerCase('es-MX').split(' ').map((palabra, i) => (i > 0 && PARTICULAS.has(palabra)
        ? palabra
        : palabra.replace(/(^|[-'’])(\p{L})/gu, (_, sep, letra) => sep + letra.toLocaleUpperCase('es-MX')))).join(' ');
}

export function normalizarCaptura(valor) {
    return normalizarNombrePropio(valor).replace(/ (?:En|Para|Con|Por)(?= |$)/gu, palabra => palabra.toLowerCase()).replace(
        /(?<![\p{L}\p{N}])(?:ANFECA|UNAM|IPN|UAM|UACM|UANL|UABC|BUAP|SEP|CONAHCYT|IMSS|ISSSTE|TIC|TI|IA|MBA|ISO)(?![\p{L}\p{N}])/giu,
        sigla => sigla.toLocaleUpperCase('es-MX'),
    );
}
