import {
    normalizarNombrePropio,
    normalizarCaptura,
    PATRON_CAPTURA
} from './coordinacion-nombre-propio.js';

const nombres = new Set([
    'nombre','nombres','paterno','materno',
    'apellido_paterno','apellido_materno'
]);

const limites = {
    nombre:150,
    nombres:150,
    paterno:60,
    materno:60,
    apellido_paterno:60,
    apellido_materno:60,
    curp:18,
    rfc:13,
    telefono:10,
    telefono_particular:10,
    telefono_celular:10,
    correo:150,
    correo_electronico:150,
    codigo_postal:5,
    numero_afiliacion:7,
    numero_certificado:7,
    cedula:20,
    cedula_origen_numero:20,
    cedula_ultimo_grado_numero:20,
    calle:170,
    numero_exterior:6,
    numero_interior:4,
    colonia:150,
    municipio:150,
    entidad_federativa:85
};

const numeros = new Set([
    'telefono','telefono_particular','telefono_celular',
    'codigo_postal','numero_afiliacion','numero_certificado'
]);

const cedulas = new Set([
    'cedula','cedula_origen_numero',
    'cedula_ultimo_grado_numero'
]);

const correos = new Set([
    'correo','correo_electronico'
]);

const editados = new WeakSet();

function campo(el) {
    return (el.name || '')
        .replace(/^datos\[([^\]]+)\]$/, '$1');
}

function admite(el) {
    return el instanceof HTMLInputElement
        && !el.readOnly
        && !el.disabled
        && ['text','tel','email','search'].includes(el.type)
        && Object.hasOwn(limites,campo(el));
}

function preparar(el) {
    if (!admite(el)) return;

    const c = campo(el);

    el.maxLength = limites[c];

    if (numeros.has(c)) el.inputMode = 'numeric';

    if (nombres.has(c) || c === 'calle') {
        el.autocapitalize = 'words';
    }

    if (c === 'curp' || c === 'rfc') {
        el.autocapitalize = 'characters';
        el.spellcheck = false;
    }
}

function error(el) {
    const c = campo(el);
    const v = el.value;

    if (!v) return '';

    if (
        nombres.has(c)
        && !/^\p{L}[\p{L}\p{M}]*(?:(?: |-|['’])\p{L}[\p{L}\p{M}]*)*$/u.test(v)
    ) {
        return 'Capture únicamente letras, espacios, guiones y apóstrofos.';
    }

    if (
        c === 'curp'
        && !/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/.test(v)
    ) {
        return 'Capture una CURP válida de 18 caracteres.';
    }

    if (
        c === 'rfc'
        && !/^[A-ZÑ&0-9]{12,13}$/.test(v)
    ) {
        return 'El RFC debe contener 12 o 13 caracteres válidos.';
    }

    if (
        c.startsWith('telefono')
        && !/^\d{10}$/.test(v)
    ) {
        return 'El teléfono debe contener exactamente 10 dígitos.';
    }

    if (
        c === 'codigo_postal'
        && !/^\d{5}$/.test(v)
    ) {
        return 'El código postal debe contener cinco dígitos.';
    }

    if (numeros.has(c) && !/^\d+$/.test(v)) {
        return 'Capture únicamente números.';
    }

    if (
        cedulas.has(c)
        && !/^[A-Za-z0-9]{1,20}$/.test(v)
    ) {
        return 'Capture una cédula de hasta 20 caracteres alfanuméricos.';
    }

    if (c === 'calle' && !PATRON_CAPTURA.test(v)) {
        return 'Capture una calle válida.';
    }

    if (
        correos.has(c)
        && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)
    ) {
        return 'Capture un correo electrónico válido.';
    }

    return '';
}

function mostrar(el, mensaje) {
    el.setCustomValidity(mensaje);

    let aviso = el.nextElementSibling;

    if (!aviso?.classList.contains('rc4-error-captura')) {
        if (!mensaje) return;

        aviso = document.createElement('small');
        aviso.className = 'rc4-error-captura';
        aviso.setAttribute('role','status');
        aviso.style.cssText =
            'display:block;color:#a51c30;font-size:11px;margin-top:3px';

        el.after(aviso);
    }

    aviso.textContent = mensaje;
    aviso.hidden = !mensaje;
}

function normalizar(el, salida = false) {
    const c = campo(el);
    let v = el.value;

    if (numeros.has(c)) {
        v = v.replace(/[^0-9]/g,'');
    }

    if (cedulas.has(c)) {
        v = v.replace(/[^A-Za-z0-9]/g,'');
    }

    if (c === 'curp' || c === 'rfc') {
        v = v.toLocaleUpperCase('es-MX')
             .replace(/\s/g,'');
    }

    if (correos.has(c)) {
        v = v.toLocaleLowerCase('es-MX');
        if (salida) v = v.trim();
    }

    if (salida && nombres.has(c)) {
        v = normalizarNombrePropio(v);
    }

    if (salida && c === 'calle') {
        v = normalizarCaptura(v);
    }

    return v.slice(0,limites[c]);
}

document.addEventListener('focusin', e => {
    preparar(e.target);
}, true);

document.addEventListener('input', e => {
    const el = e.target;

    if (!admite(el) || e.isComposing) return;

    preparar(el);
    editados.add(el);

    el.value = normalizar(el);

    mostrar(el,'');
}, true);

document.addEventListener('focusout', e => {
    const el = e.target;

    if (!admite(el) || !editados.has(el)) return;

    const nuevo = normalizar(el,true);

    if (nuevo !== el.value) {
        el.value = nuevo;
        el.dispatchEvent(new Event('input',{bubbles:true}));
        el.dispatchEvent(new Event('change',{bubbles:true}));
    }

    mostrar(el,error(el));
}, true);

document.addEventListener('submit', e => {
    const form = e.target;

    if (!(form instanceof HTMLFormElement)) return;

    for (const el of Array.from(form.elements)) {
        if (!admite(el)) continue;

        if (
            !editados.has(el)
            && el.hasAttribute('data-original')
        ) continue;

        const nuevo = normalizar(el,true);

        if (nuevo !== el.value) {
            el.value = nuevo;
            el.dispatchEvent(
                new Event('input',{bubbles:true})
            );
        }

        mostrar(el,error(el));
    }

    if (!form.checkValidity()) {
        e.preventDefault();
        e.stopImmediatePropagation();
        form.reportValidity();
    }
}, true);

document.addEventListener('reset', e => {
    for (const el of Array.from(e.target.elements || [])) {
        if (!(el instanceof HTMLInputElement)) continue;

        mostrar(el,'');
        editados.delete(el);
    }
}, true);

document.querySelectorAll('input').forEach(preparar);
