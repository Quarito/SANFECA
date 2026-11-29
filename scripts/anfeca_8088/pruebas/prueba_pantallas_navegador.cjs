// LABORATORIO · Recorrido de TODAS las pantallas desde navegador (Chromium) a 1366, 768 y 390 px, con cuentas ficticias.
// Por pantalla y ancho: respuesta sin error, sin desplazamiento horizontal, sin errores de JavaScript, identidad
// institucional («SISTEMA DE») donde corresponde y elementos propios (tarjetas, paneles, numeración, filtros, fichas).
// Uso: ANFECA_URL=... ANFECA_CAPTURAS=<dir> ANFECA_COORDINACION='{"nacional":[c,k],"zona7":[c,k],"zona6":[c,k]}'
//      [ANFECA_SOLICITANTE="correo:clave:folio" de una solicitud ENVIADA] node prueba_pantallas_navegador.cjs
const { chromium } = require('playwright');
const fs = require('fs');

const URL = (process.env.ANFECA_URL || 'http://127.0.0.1:8189').replace(/\/$/, '');
const CAPTURAS = process.env.ANFECA_CAPTURAS || '.';
const COORD = JSON.parse(process.env.ANFECA_COORDINACION || '{}');
const [ENV_CORREO, ENV_CLAVE, ENV_FOLIO] = (process.env.ANFECA_SOLICITANTE || '::').split(':');
const ANCHOS = [[1366, 768], [768, 1024], [390, 844]];
const CLAVE = 'ClavePantallasFicticia#2026';
fs.mkdirSync(CAPTURAS, { recursive: true });
const resultados = [];
const prueba = (nombre, ok, detalle = '') => {
    resultados.push(!!ok);
    console.log(`${ok ? 'APROBADA' : 'FALLIDA '} ${nombre}${detalle ? ' — ' + detalle : ''}`);
};

async function nuevoContexto(navegador) {
    const ctx = await navegador.newContext({ viewport: { width: 1366, height: 768 } });
    const p = await ctx.newPage();
    p.errores = [];
    p.on('pageerror', (e) => p.errores.push(e.message));
    return [ctx, p];
}

async function entrar(p, correo, clave) {
    await p.goto(URL + '/login', { waitUntil: 'networkidle' });
    await p.fill('input[name=email]', correo);
    await p.fill('input[name=password]', clave);
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
}

async function enviarFormulario(p, ruta, datos) {   // POST con la sesión y el CSRF del navegador
    const token = await p.evaluate(() => document.querySelector('meta[name=csrf-token]')?.content
        || document.querySelector('input[name=_token]')?.value);
    return p.request.post(URL + ruta, { form: { _token: token, ...datos }, maxRedirects: 0 });
}

// Recorre una pantalla en los tres anchos. extra(p) devuelve [ok, detalle] con comprobaciones propias de la pantalla.
async function pantalla(p, nombre, ruta, { identidad = true, extra = null, esperaVue = null } = {}) {
    const fallas = [];
    let destino = '';
    for (const [w, h] of ANCHOS) {
        await p.setViewportSize({ width: w, height: h });
        p.errores.length = 0;
        const r = await p.goto(URL + ruta, { waitUntil: 'networkidle' });
        if (esperaVue) await p.waitForSelector(esperaVue, { timeout: 8000 }).catch(() => fallas.push(`${w}px sin ${esperaVue}`));
        destino = new globalThis.URL(p.url()).pathname;
        const estado = r ? r.status() : 0;
        const desborde = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        const texto = await p.textContent('body');
        if (estado >= 400) fallas.push(`${w}px HTTP ${estado}`);
        if (desborde > 1) fallas.push(`${w}px desborde ${desborde}px`);
        if (p.errores.length) fallas.push(`${w}px JS: ${p.errores[0]}`);
        if (identidad && !/SISTEMA DE/.test(texto)) fallas.push(`${w}px sin «SISTEMA DE»`);
        if (/REGISTRO AL SISTEMA DE/.test(texto)) fallas.push(`${w}px encabezado anterior`);
        if (extra) {
            const [ok, det] = await extra(p, w);
            if (!ok) fallas.push(`${w}px ${det}`);
        }
        await p.screenshot({ path: `${CAPTURAS}/${nombre.replace(/[^a-z0-9]+/gi, '_').toLowerCase()}_${w}.png`, fullPage: true });
    }
    prueba(`${nombre} (${ruta}${destino && destino !== ruta.split('?')[0] ? ' → ' + destino : ''})`, fallas.length === 0, fallas.join('; '));
    return destino;
}

(async () => {
    const navegador = await chromium.launch();

    // ---------------- Públicas
    let [ctx, p] = await nuevoContexto(navegador);
    await pantalla(p, 'Login', '/login');
    await pantalla(p, 'Registro', '/registro/datos-personales', { extra: async (q) => [await q.locator('#codigo_postal').count() === 1, 'sin código postal SEPOMEX'] });
    await pantalla(p, 'Recuperación de contraseña', '/recuperar', { identidad: false });
    await pantalla(p, 'Recuperación enviada', '/recuperacion-enviada', { identidad: false });
    await pantalla(p, 'Restablecer sin enlace válido', '/restablecer', { identidad: false,
        extra: async (q) => [await q.locator('#enlace-invalido').isVisible() && !(await q.locator('#formulario-nueva-password').isVisible()), 'muestra el formulario sin token'] });
    await pantalla(p, 'Sesión finalizada', '/sesion-finalizada', { identidad: false });
    await ctx.close();

    // ---------------- Solicitante nuevo (primera vez) desde cero
    [ctx, p] = await nuevoContexto(navegador);
    const sufijo = String(Date.now()).slice(-6);
    const curp = `FICP8${sufijo.slice(0, 5)}MDFCTA0${sufijo.slice(5)}`.slice(0, 18);
    const correo = `pantallas.${sufijo}@example.test`;
    await p.goto(URL + '/registro/datos-personales', { waitUntil: 'networkidle' });
    await p.fill('#codigo_postal', '04510');
    await p.waitForFunction(() => document.getElementById('municipio').value === 'Coyoacán', null, { timeout: 8000 });
    for (const [k, v] of Object.entries({ curp, rfc: curp.slice(0, 10) + 'AB1', nombres: 'Pantallas', apellido_paterno: 'Ficticio',
        calle: 'Calle Tres', numero_exterior: '5', numero_interior: '', correo_electronico: correo, telefono_celular: '5512345678' })) {
        await p.fill('#' + k, v);
    }
    await p.selectOption('#genero', 'Masculino');
    await p.fill('input[name=password]', CLAVE);
    await p.fill('input[name=password_confirmation]', CLAVE);
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    prueba('Registro de un solicitante ficticio desde cero', p.url().endsWith('/mis-datos'), p.url());

    await pantalla(p, 'Panel principal', '/panel');
    await pantalla(p, 'Mis datos (antes de autorizar)', '/mis-datos',
        { extra: async (q) => [await q.locator('button:has-text("Modificar datos")').count() === 1, 'sin «Modificar datos»'] });
    await p.setViewportSize({ width: 1366, height: 768 });
    await p.goto(URL + '/mis-datos', { waitUntil: 'networkidle' });
    await p.check('input[name=confirmacion_datos]');
    await Promise.all([p.waitForNavigation(), p.click('button:has-text("Autorizar y continuar")')]);
    prueba('Autorización de datos personales lleva a Certificación', p.url().endsWith('/registro/certificacion'), p.url());
    await pantalla(p, 'Certificación', '/registro/certificacion');
    await pantalla(p, 'Refrendo (sin certificado validado)', '/registro/refrendo');
    await p.goto(URL + '/registro/certificacion');
    const tipos = JSON.parse(await p.locator('[data-tipos-personal-ids]').getAttribute('data-tipos-personal-ids'));
    const ptc = Object.keys(tipos).find((nombre) => tipos[nombre] === 1);
    const sel = await enviarFormulario(p, '/registro/certificacion', { certificacion: 'ANFECA', tipo_personal: ptc,
        area_certificacion: 'Administración', numero_certificado_anterior: '' });
    prueba('Selección de certificación de primera vez', sel.status() === 302, `HTTP ${sel.status()} → ${sel.headers().location || ''}`);
    await pantalla(p, 'Formación académica', '/registro/formacion-academica', { esperaVue: '#numero_afiliacion, [name=numero_afiliacion]',
        extra: async (q) => [await q.locator('text=Formación').count() > 0, 'sin título de Formación'] });
    await pantalla(p, 'Documentación probatoria (antes de autorizar formación)', '/registro/documentos-probatorios');
    await pantalla(p, 'Aceptación y compromiso (antes de documentos)', '/registro/compromiso');
    await pantalla(p, 'Guía', '/guia', { identidad: false });   // la guía de 8086 no lleva el encabezado institucional
    await ctx.close();

    // ---------------- Solicitante con solicitud ENVIADA (de la batería E2E)
    if (ENV_CORREO) {
        [ctx, p] = await nuevoContexto(navegador);
        await entrar(p, ENV_CORREO, ENV_CLAVE);
        await pantalla(p, 'Finalización (solicitud enviada)', '/registro/completado',
            { extra: async (q) => { const t = await q.textContent('body'); return [t.includes(ENV_FOLIO), `sin folio ${ENV_FOLIO}`]; } });
        await pantalla(p, 'Mis datos (autorizados, bloqueados)', '/mis-datos',
            { extra: async (q) => [await q.locator('button:has-text("Modificar datos")').count() === 0, 'ofrece modificar'] });
        await pantalla(p, 'Formación académica (enviada)', '/registro/formacion-academica');
        const acuse = await p.request.get(`${URL}/registro/acuse/${ENV_FOLIO}`);
        prueba('Acuse PDF de la solicitud enviada', acuse.status() === 200 && (await acuse.body()).subarray(0, 4).toString() === '%PDF',
            `HTTP ${acuse.status()} ${acuse.headers()['content-type']}`);
        await ctx.close();
    } else {
        prueba('Solicitud enviada disponible (ANFECA_SOLICITANTE)', false, 'no se indicó');
    }

    // ---------------- Coordinación nacional
    if (COORD.nacional) {
        [ctx, p] = await nuevoContexto(navegador);
        await entrar(p, ...COORD.nacional);
        await pantalla(p, 'Coordinación · inicio (6 tarjetas, 4 paneles de distribución)', '/coordinacion', { esperaVue: '.coord-tarjeta',
            extra: async (q) => {
                const t = await q.locator('.coord-tarjetas:not(.coord-tarjetas-4) > .coord-tarjeta:not(.pendiente)').count();
                const paneles = await q.locator('.coord-paneles:not(.coord-paneles-2) > .coord-panel').count();
                return [t === 6 && paneles === 4, `tarjetas=${t} paneles=${paneles}`];
            } });
        await pantalla(p, 'Coordinación · bandeja de solicitudes (numeración y filtros)', '/coordinacion/solicitudes', { esperaVue: '.coord-tabla tbody tr',
            extra: async (q) => {
                const nums = await q.$$eval('.coord-tabla tbody td.col-num', (t) => t.map((x) => x.textContent.trim()));
                const filtros = await q.locator('select, input[type=search], input[type=text]').count();
                return [nums.length > 0 && nums.every((n, i) => n === String(i + 1)) && filtros >= 2, `filas=${nums.length} filtros=${filtros}`];
            } });
        const folio = await p.$eval('.coord-tabla tbody td.col-folio', (t) => t.textContent.trim()).catch(() => ENV_FOLIO);
        await pantalla(p, 'Coordinación · detalle de solicitud (fichas y documentos)', `/coordinacion/solicitudes/${folio}`,
            { extra: async (q) => [await q.locator('text=Formación').count() > 0, 'sin Formación académica'] });
        await pantalla(p, 'Coordinación · seguimiento de registros', '/coordinacion/seguimiento', { esperaVue: '.coord-tabla' });
        await pantalla(p, 'Coordinación · seguimiento (borradores)', '/coordinacion/seguimiento?estado=borrador', { esperaVue: '.coord-tabla' });
        await ctx.close();
    }

    // ---------------- Coordinación regional: alcance por zona en el servidor
    if (COORD.zona6 && ENV_FOLIO) {
        [ctx, p] = await nuevoContexto(navegador);
        await entrar(p, ...COORD.zona6);
        await pantalla(p, 'Coordinación regional (zona 6) · inicio', '/coordinacion', { esperaVue: '.coord-tarjeta' });
        const fuera = await p.request.get(`${URL}/coordinacion/solicitudes/${ENV_FOLIO}`);
        const api = await p.request.get(`${URL}/coordinacion/api/solicitudes`, { headers: { Accept: 'application/json' } });
        const folios = ((await api.json().catch(() => ({}))).datos || []).map((f) => String(f.folio));
        prueba('Coordinación regional: la solicitud de otra zona no aparece en la bandeja y su detalle responde 404',
            fuera.status() === 404 && !folios.includes(String(ENV_FOLIO)), `detalle HTTP ${fuera.status()} · folios visibles=${folios.length}`);
        await ctx.close();
    }
    if (ENV_CORREO) {   // un solicitante no entra a coordinación
        [ctx, p] = await nuevoContexto(navegador);
        await entrar(p, ENV_CORREO, ENV_CLAVE);
        const r = await p.request.get(`${URL}/coordinacion`, { maxRedirects: 0 });
        prueba('Acceso por rol: un solicitante no accede a coordinación', [302, 403, 404].includes(r.status()), `HTTP ${r.status()}`);
        await ctx.close();
    }

    await navegador.close();
    console.log(`\nResultado: ${resultados.filter(Boolean).length}/${resultados.length} verificaciones aprobadas.`);
    process.exit(resultados.every(Boolean) ? 0 : 1);
})().catch((e) => { console.error('ERROR', e.message); process.exit(2); });
