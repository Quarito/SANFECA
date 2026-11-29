// OBS-026 · Medición real en navegador (Chromium) de todas las pantallas del solicitante, al 100 % de zoom.
// Uso: node medir_pantallas.cjs <URL> <cuentas.json> <salida> <etiqueta antes|despues> [clave]
// Viewport EFECTIVO = resolución del monitor menos la interfaz del navegador (Chrome en Windows, ventana maximizada,
// barra de pestañas + direcciones + marcadores ≈ 111 px; barra de tareas 48 px en 1080p y 40 px en el resto).
// Solo laboratorio y datos ficticios.
const { chromium } = require('playwright');
const fs = require('fs');
const [URL, CUENTAS, SALIDA, ETIQUETA, CLAVE] = process.argv.slice(2);
const cuentas = JSON.parse(fs.readFileSync(CUENTAS, 'utf8'));
const RES = [['1280x720', 1280, 609], ['1366x768', 1366, 657], ['1440x900', 1440, 789], ['1920x1080', 1920, 969]];
const espera = (ms) => new Promise((r) => setTimeout(r, ms));

const PANTALLAS = [
    ['01_login', null, '/login'],
    ['02_registro', null, '/registro/datos-personales'],
    ['03_recuperar', null, '/recuperar'],
    ['05_restablecer', null, '/restablecer'],
    ['06_datos_personales', 'datos', '/mis-datos'],
    ['07_modificar_domicilio', 'datos', '/mis-datos', async (p) => { const b = p.locator('button:has-text("Modificar datos")'); if (await b.count()) await b.first().click(); await espera(400); }],
    ['08_panel', 'enviada', '/panel'],
    ['09_certificacion', 'certificacion', '/registro/certificacion'],
    ['10_consulta_certificado', 'refrendo', '/registro/certificacion', async () => { await espera(1500); }],
    ['11_datos_refrendo', 'refrendo', '/registro/refrendo'],
    ['12_formacion', 'formacion', '/registro/formacion-academica', async (p) => { const a = p.locator('#numero_afiliacion'); if (await a.count() && !(await a.getAttribute('readonly'))) { await a.fill('LAB0002'); await espera(1300); } }],
    ['13_formacion_autorizada', 'documentos_refrendo', '/registro/formacion-academica'],
    ['14_documentos_primera_vez', 'documentos_primera_vez', '/registro/documentos-probatorios'],
    ['15_documentos_refrendo', 'documentos_refrendo', '/registro/documentos-probatorios'],
    ['16_documentos_art13_1', 'documentos_13_1', '/registro/documentos-probatorios'],
    ['17_documentos_art14_1', 'documentos_14_1', '/registro/documentos-probatorios'],
    ['18_documentos_art14_2', 'documentos_14_2', '/registro/documentos-probatorios'],
    ['19_compromiso', 'compromiso', '/registro/compromiso'],
    ['20_finalizacion', 'enviada', '/registro/completado'],
    ['21_consulta_documentos_enviada', 'enviada', '/registro/documentos-probatorios'],
    ['25_visor', 'enviada', '/registro/documentos-probatorios', async (p) => { const b = p.locator('[data-visor-solicitante]'); if (await b.count()) { await b.first().click(); await espera(1500); } }],
    ['26_validacion_registro', null, '/registro/datos-personales', async (p) => { await p.evaluate(() => { const f = document.querySelector('form'); if (f) f.noValidate = true; }); const b = p.locator('form button[type=submit]').last(); if (await b.count()) { await Promise.all([p.waitForLoadState('networkidle').catch(() => {}), b.click()]); await espera(800); } }],
];

(async () => {
    fs.mkdirSync(`${SALIDA}/capturas_${ETIQUETA}`, { recursive: true });
    const b = await chromium.launch();
    const contextos = {};
    let ultimoLogin = 0;
    const contexto = async (cuenta) => {
        const clave = cuenta || 'publico';
        if (contextos[clave]) return contextos[clave];
        const ctx = await b.newContext({ viewport: { width: 1366, height: 657 }, deviceScaleFactor: 1 });
        if (cuenta) {
            const pausa = 13000 - (Date.now() - ultimoLogin);   // límite institucional: 5 inicios de sesión por minuto
            if (pausa > 0) await espera(pausa);
            const p = await ctx.newPage();
            await p.goto(URL + '/login');
            await p.fill('#email', cuentas[cuenta]); await p.fill('#password', 'ClaveFicticia#2026');
            await Promise.all([p.waitForNavigation(), p.click('.botones button[type=submit]')]);
            ultimoLogin = Date.now();
            await p.close();
        }
        return (contextos[clave] = ctx);
    };
    const filas = [];
    for (const [nombre, cuenta, ruta, accion] of PANTALLAS) {
        if (CLAVE && !nombre.includes(CLAVE)) continue;
        const ctx = await contexto(cuenta);
        const p = await ctx.newPage();
        for (const [res, ancho, alto] of RES) {
            await p.setViewportSize({ width: ancho, height: alto });
            await p.goto(URL + ruta, { waitUntil: 'networkidle' });
            if (accion) await accion(p);
            const m = await p.evaluate(() => {
                const doc = document.documentElement;
                const visible = (sel) => {
                    const els = [...document.querySelectorAll(sel)].filter((e) => e.offsetParent !== null);
                    if (!els.length) return null;
                    return els.every((e) => { const r = e.getBoundingClientRect(); return r.bottom <= innerHeight && r.top >= 0; });
                };
                const tam = getComputedStyle(document.body).fontSize;
                return { alto_real: doc.scrollHeight, alto_disponible: innerHeight, ancho_real: doc.scrollWidth, ancho_disponible: innerWidth,
                    botones_visibles: visible('.botones a, .botones button, .boton-finalizar, button.boton, .boton-completado'),
                    fuente_base: tam, ruta_final: location.pathname };
            });
            const fila = { pantalla: nombre, escenario: cuenta || 'público', resolucion: res, viewport: `${ancho}x${alto}`, zoom: '100%', ...m,
                scroll_vertical: m.alto_real > m.alto_disponible + 1, scroll_horizontal: m.ancho_real > m.ancho_disponible + 1 };
            filas.push(fila);
            if (res === '1366x768') await p.screenshot({ path: `${SALIDA}/capturas_${ETIQUETA}/${nombre}_1366x768.png` });
            console.log(`${nombre.padEnd(32)} ${res.padEnd(9)} alto ${String(m.alto_real).padStart(5)}/${m.alto_disponible} ${fila.scroll_vertical ? 'SCROLL' : 'ok    '} botones=${m.botones_visibles} ${m.ruta_final}`);
        }
        await p.close();
    }
    fs.writeFileSync(`${SALIDA}/medicion_${ETIQUETA}${CLAVE ? '_' + CLAVE : ''}.json`, JSON.stringify(filas, null, 1));
    await b.close();
})();
