/*
 * Reglas de captura de Coordinación (puerto declarativo de coordinacion-validaciones.js del 8097, AUD-07).
 * Sin manipulación del DOM: funciones puras que usan los componentes Vue. El servidor repite y aplica de forma definitiva
 * todas las validaciones (Laravel); estas reglas solo dan retroalimentación inmediata y NO truncan en silencio: un valor
 * mayor al límite se informa como error.
 */
import { normalizarNombrePropio, normalizarCaptura, PATRON_CAPTURA } from './nombrePropio.js';

export const LIMITES = {
    nombre: 150, nombres: 150, paterno: 60, materno: 60, apellido_paterno: 60, apellido_materno: 60,
    curp: 18, rfc: 13, telefono: 10, telefono_particular: 10, telefono_celular: 10,
    correo: 150, correo_electronico: 150, codigo_postal: 5, numero_afiliacion: 7, numero_certificado: 7,
    cedula: 20, cedula_origen_numero: 20, cedula_ultimo_grado_numero: 20,
    calle: 170, numero_exterior: 6, numero_interior: 4, colonia: 150, municipio: 150, entidad_federativa: 85,
};

const NOMBRES = new Set(['nombre', 'nombres', 'paterno', 'materno', 'apellido_paterno', 'apellido_materno']);
const NUMEROS = new Set(['telefono', 'telefono_particular', 'telefono_celular', 'codigo_postal', 'numero_afiliacion', 'numero_certificado']);
const CEDULAS = new Set(['cedula', 'cedula_origen_numero', 'cedula_ultimo_grado_numero']);
const CORREOS = new Set(['correo', 'correo_electronico']);
const PATRON_NOMBRE = /^\p{L}[\p{L}\p{M}]*(?:(?: |-|['’])\p{L}[\p{L}\p{M}]*)*$/u;

export const conoce = (campo) => Object.hasOwn(LIMITES, campo);

/** Filtrado mientras se escribe (solo quita caracteres imposibles para el campo; no corta por longitud). */
export function filtrarEntrada(campo, valor) {
    let v = String(valor ?? '');
    if (NUMEROS.has(campo)) v = v.replace(/[^0-9]/g, '');
    if (CEDULAS.has(campo)) v = v.replace(/[^A-Za-z0-9]/g, '');
    if (campo === 'curp' || campo === 'rfc') v = v.toLocaleUpperCase('es-MX').replace(/\s/g, '');
    if (CORREOS.has(campo)) v = v.toLocaleLowerCase('es-MX');
    return v;
}

/** Normalización al salir del campo o al enviar. */
export function normalizarSalida(campo, valor) {
    let v = filtrarEntrada(campo, valor);
    if (CORREOS.has(campo)) v = v.trim();
    if (NOMBRES.has(campo)) v = normalizarNombrePropio(v);
    if (campo === 'calle') v = normalizarCaptura(v);
    return v;
}

/** Mensaje de error en español o cadena vacía. Incluye el límite de longitud (no se trunca en silencio). */
export function errorCampo(campo, valor) {
    const v = String(valor ?? '');
    if (!v) return '';
    if (conoce(campo) && v.length > LIMITES[campo]) return `Máximo ${LIMITES[campo]} caracteres.`;
    if (NOMBRES.has(campo) && !PATRON_NOMBRE.test(v)) return 'Capture únicamente letras, espacios, guiones y apóstrofos.';
    if (campo === 'curp' && !/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/.test(v)) return 'Capture una CURP válida de 18 caracteres.';
    if (campo === 'rfc' && !/^[A-ZÑ&0-9]{12,13}$/.test(v)) return 'El RFC debe contener 12 o 13 caracteres válidos.';
    if (campo.startsWith('telefono') && !/^\d{10}$/.test(v)) return 'El teléfono debe contener exactamente 10 dígitos.';
    if (campo === 'codigo_postal' && !/^\d{5}$/.test(v)) return 'El código postal debe contener cinco dígitos.';
    if (NUMEROS.has(campo) && !/^\d+$/.test(v)) return 'Capture únicamente números.';
    if (CEDULAS.has(campo) && !/^[A-Za-z0-9]{1,20}$/.test(v)) return 'Capture una cédula de hasta 20 caracteres alfanuméricos.';
    if (campo === 'calle' && !PATRON_CAPTURA.test(v)) return 'Capture una calle válida.';
    if (CORREOS.has(campo) && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return 'Capture un correo electrónico válido.';
    return '';
}
