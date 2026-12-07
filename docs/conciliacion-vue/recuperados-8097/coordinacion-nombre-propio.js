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

// H-016. Espejo exacto de App\Services\Anfeca\NombrePropio::normalizarCaptura (el servidor normaliza y valida de forma
// definitiva antes de guardar). Títulos capturados manualmente y calle del domicilio. No agrega ni quita acentos.
export const PATRON_CAPTURA = /^(?=.*\p{L})[\p{L}\p{M}\p{N} .,;:'’()/&#°ºª"“”–—-]+$/u;

export const SIGLAS = new Set(['ANFECA', 'ANUIES', 'CACECA', 'CACSLA', 'UNAM', 'IPN', 'UAM', 'UACM', 'UANL', 'UABC', 'BUAP',
    'UAEM', 'UADY', 'UACJ', 'UVM', 'ITESM', 'ITAM', 'TECNM', 'SEP', 'CONAHCYT', 'CONACYT', 'IMSS', 'ISSSTE', 'CDMX',
    'UNESCO', 'OCDE', 'PAES', 'PTC', 'PMT', 'TIC', 'TICS', 'TI', 'IA', 'MBA', 'ISO', 'SAT', 'INEGI', 'PYME', 'PYMES']);
const ENLACES = new Set(['de', 'del', 'al', 'en', 'para', 'con', 'por', 'sin', 'sobre', 'entre', 'ante', 'bajo',
    'desde', 'hacia', 'hasta', 'según', 'tras', 'y', 'e']);
const ARTICULOS = new Set(['el', 'la', 'los', 'las']);
const ROMANO = /^X{0,3}(?:IX|IV|V?I{0,3})$/u;

export function espaciosCaptura(valor) {
    return String(valor ?? '').replace(/[\s\u0085\u180E]+/gu, ' ').trim().normalize('NFC');
}

export function normalizarCaptura(valor) {
    const limpio = espaciosCaptura(valor);
    if (!limpio) {
        return '';
    }
    const palabras = limpio.split(' ');
    const ultima = palabras.length - 1;
    const minusculas = palabras.map(p => p.toLocaleLowerCase('es-MX'));

    return palabras.map((palabra, i) => {
        const enlace = i > 0 && i < ultima && (ENLACES.has(minusculas[i])
            || (ARTICULOS.has(minusculas[i]) && ENLACES.has(minusculas[i - 1])));
        if (enlace) {
            return minusculas[i];
        }

        return palabra.replace(/[\p{L}\p{M}\p{N}]+/gu, (nucleo) => {
            const mayusculas = nucleo.toLocaleUpperCase('es-MX');
            if (SIGLAS.has(mayusculas) || ROMANO.test(mayusculas)) {
                return mayusculas;
            }
            const texto = nucleo.toLocaleLowerCase('es-MX');

            return texto.charAt(0).toLocaleUpperCase('es-MX') + texto.slice(1);
        });
    }).join(' ');
}
