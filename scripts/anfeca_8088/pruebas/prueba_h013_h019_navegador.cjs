// H-013 a H-019 en Chromium con clics y teclado reales. La invoca prueba_h013_h019.py con las cookies de un usuario ficticio.
// Uso: node prueba_h013_h019_navegador.cjs <URL> <etapa: registro|aviso|formacion|visor> <directorio de capturas>  (cookies JSON por stdin)
// Imprime una línea «APROBADA|FALLIDA [id] descripción» por verificación y termina con código 1 si alguna falla.
const { chromium } = require('playwright');
const fs = require('node:fs');
const [url, etapa, capturas] = process.argv.slice(2);
const cookies = etapa === 'registro' ? [] : JSON.parse(fs.readFileSync(0, 'utf8'));
let fallas = 0;
const prueba = (id, nombre, ok, detalle = '') => {
    if (!ok) fallas++;
    console.log(`${ok ? 'APROBADA' : 'FALLIDA '} [${id}] ${nombre}${detalle ? ' — ' + detalle : ''}`);
};

async function nuevaPagina(browser, width = 1366, height = 768) {
    const ctx = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: 1 });
    if (cookies.length) await ctx.addCookies(cookies.map(({ name, value }) => ({ name, value, url })));
    const pagina = await ctx.newPage();
    const errores = [];
    const fallidas = [];
    pagina.on('console', m => m.type() === 'error' && errores.push(m.text()));
    pagina.on('pageerror', e => errores.push(String(e)));
    pagina.on('response', r => r.url().includes('/build/') && r.status() !== 200 && fallidas.push(`${r.status()} ${r.url()}`));
    return { ctx, pagina, errores, fallidas };
}

async function registro(browser) {
    const { ctx, pagina, errores, fallidas } = await nuevaPagina(browser);
    await pagina.goto(url + '/registro/datos-personales');
    const nombres = pagina.locator('input[name="nombres"]');
    await nombres.click();
    await pagina.keyboard.type('MARÍA FERNANDA');
    const calle = pagina.locator('input[name="calle"]');
    await calle.click();                                      // al salir de «nombres» se normaliza
    await pagina.keyboard.type('AVENIDA UNIVERSIDAD');
    await pagina.keyboard.press('Tab');
    prueba('N-H016.1', 'Vue normaliza al salir del campo: «MARÍA FERNANDA» → «María Fernanda» y «AVENIDA UNIVERSIDAD» → «Avenida Universidad»',
        (await nombres.inputValue()) === 'María Fernanda' && (await calle.inputValue()) === 'Avenida Universidad',
        `${await nombres.inputValue()} | ${await calle.inputValue()}`);
    // H-013: envío real sin teléfonos. Se completan los demás campos; el servidor responde con la lista de errores.
    const valores = {
        curp: 'FICT900101MDFCTA01', rfc: 'FICT900101AB1', apellido_paterno: 'Ficticia', numero_exterior: '12', codigo_postal: '04510',
        correo_electronico: `navegador.${Date.now()}@example.test`, password: 'ClaveFicticia#2026', password_confirmation: 'ClaveFicticia#2026',
    };
    for (const [campo, valor] of Object.entries(valores)) {
        const control = pagina.locator(`[name="${campo}"]`).first();
        if (await control.count()) await control.fill(valor);
    }
    await pagina.waitForTimeout(600);                         // autocompletado del código postal (SEPOMEX)
    for (const campo of ['entidad_federativa', 'municipio', 'colonia']) {
        const control = pagina.locator(`[name="${campo}"]`).first();
        if (await control.count() && !(await control.inputValue())) {
            await control.fill({ entidad_federativa: 'Ciudad de México', municipio: 'Coyoacán', colonia: 'Universidad Nacional Autónoma de México' }[campo]);
        }
    }
    const genero = pagina.locator('[name="genero"]').first();
    if (await genero.count()) await genero.selectOption('Femenino').catch(() => genero.check());
    await pagina.evaluate(() => document.querySelectorAll('form [required]').forEach(e => e.removeAttribute('required')));
    await Promise.all([pagina.waitForNavigation(), pagina.locator('form button[type="submit"]').first().click()]);
    const texto = await pagina.locator('.mensaje-error').innerText().catch(() => '');
    const veces = texto.split('Debes proporcionar al menos un teléfono: particular o celular.').length - 1;
    prueba('N-H013.1', 'Envío real sin teléfonos: el mensaje se ve UNA sola vez en el navegador', veces === 1, `${veces} vez/veces`);
    await pagina.screenshot({ path: `${capturas}/h013_mensaje_unico.png`, fullPage: true });
    prueba('N-VITE.1', 'Datos personales: sin errores de consola ni recursos Vite fallidos', errores.length === 0 && fallidas.length === 0,
        [...errores, ...fallidas].join(' | '));
    await ctx.close();
}

async function aviso(browser) {
    for (const [ancho, alto] of [[1366, 768], [1920, 1080], [390, 844]]) {
        const { ctx, pagina, errores } = await nuevaPagina(browser, ancho, alto);
        await pagina.goto(url + '/registro/certificacion');
        const m = await pagina.evaluate(() => {
            const caja = s => document.querySelector(s)?.getBoundingClientRect();
            const main = caja('main.certificacion-sin-convocatoria');
            const aviso = caja('#aviso-convocatoria');
            const contenedor = caja('.aviso-convocatoria-contenedor');
            const estilo = getComputedStyle(document.querySelector('#aviso-convocatoria'));
            return main && aviso && contenedor && {
                izquierda: aviso.left - main.left - parseFloat(getComputedStyle(document.querySelector('main')).paddingLeft),
                derecha: main.right - aviso.right - parseFloat(getComputedStyle(document.querySelector('main')).paddingRight),
                arriba: aviso.top - contenedor.top, abajo: contenedor.bottom - aviso.bottom, fondo: estilo.backgroundColor,
                fechas: [...document.querySelectorAll('.aviso-convocatoria-fechas dd')].map(e => [e.innerText, getComputedStyle(e).fontWeight]),
                anterior: !!document.querySelector('.botones a.boton'), menu: !!document.querySelector('.cert-layout aside, .sidebar-certificacion, nav'),
                pie: !!document.querySelector('footer.pie-pagina'), seleccion: !!document.querySelector('#vue-seleccion-certificacion'),
            };
        });
        const ok = m && Math.abs(m.izquierda - m.derecha) <= 2 && Math.abs(m.arriba - m.abajo) <= 2;
        prueba(`N-H014.1 ${ancho}px`, 'Aviso centrado horizontal y verticalmente en el área de contenido', ok, JSON.stringify(m && { i: m.izquierda, d: m.derecha, a: m.arriba, b: m.abajo }));
        if (ancho === 1366) {
            prueba('N-H014.2', 'Fondo azul institucional suave y fechas destacadas (30/11/2026 y 26/02/2027 en negritas)',
                m && m.fondo === 'rgb(238, 245, 252)' && JSON.stringify(m.fechas) === JSON.stringify([['30/11/2026', '700'], ['26/02/2027', '700']]), JSON.stringify(m?.fechas));
            prueba('N-H014.3', 'Se conservan Anterior, menú lateral y pie; no hay selección ni instrucciones', m && m.anterior && m.menu && m.pie && !m.seleccion);
            prueba('N-VITE.2', 'Certificación: sin errores de consola', errores.length === 0, errores.join(' | '));
            await pagina.screenshot({ path: `${capturas}/h014_aviso_1366.png`, fullPage: true });
        } else {
            await pagina.screenshot({ path: `${capturas}/h014_aviso_${ancho}.png`, fullPage: true });
        }
        await ctx.close();
    }
}

async function formacion(browser) {
    const { ctx, pagina, errores, fallidas } = await nuevaPagina(browser);
    await pagina.goto(url + '/registro/formacion-academica');
    prueba('N-VITE.3', 'Vue montado en Formación académica (buscador de títulos presente)', await pagina.locator('#vue-formacion-academica button#titulo_origen').count() === 1);
    const area = pagina.locator('#area_origen_filtro');
    const areaInicial = await area.inputValue();
    // Documento cargado y otra sección capturada ANTES de la captura manual: deben conservarse.
    await pagina.locator('input[type=file][name="titulo_origen_archivo"]').setInputFiles({ name: 'titulo.pdf', mimeType: 'application/pdf',
        buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n') });
    await pagina.locator('input[name="numero_afiliacion"]').fill('LAB0001');
    await pagina.locator('button#titulo_origen').click();
    await pagina.getByRole('option', { name: 'No encuentro mi título', exact: true }).click();
    const manual = pagina.locator('input[name="titulo_origen_manual"]');
    await manual.click();
    await pagina.keyboard.type('IngeNIERía En Computación');
    await pagina.keyboard.press('Tab');
    prueba('N-H016.2', 'Título manual normalizado al salir del campo: «Ingeniería en Computación»', (await manual.inputValue()) === 'Ingeniería en Computación', await manual.inputValue());
    await manual.click();
    const boton = pagina.locator('button[data-volver-catalogo="origen"]');
    const caja = await boton.boundingBox();
    const visible = await boton.evaluate(e => { const b = e.getBoundingClientRect(); const t = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2);
        return (t === e || e.contains(t)) && getComputedStyle(e).cursor === 'pointer'; });
    prueba('N-H017.1', '«Volver al catálogo» se presenta como botón accesible y no está cubierto', visible && (await boton.getAttribute('type')) === 'button');
    await pagina.screenshot({ path: `${capturas}/h017_manual_origen.png` });
    await pagina.mouse.click(caja.x + caja.width / 2, caja.y + caja.height / 2);          // clic real
    await pagina.locator('button#titulo_origen').waitFor({ timeout: 2000 }).catch(() => {});
    const estado = {
        manual: await manual.count(), buscador: await pagina.locator('button#titulo_origen').count(),
        foco: await pagina.evaluate(() => document.activeElement?.id), area: await area.inputValue(),
        archivo: await pagina.locator('input[type=file][name="titulo_origen_archivo"]').evaluate(e => e.files.length),
        afiliacion: await pagina.locator('input[name="numero_afiliacion"]').inputValue(),
        modo: await pagina.locator('input[name="modo_titulo_origen"]').count(),
    };
    prueba('N-H017.2', 'Origen: el clic restablece de inmediato el buscador y retira la captura manual', estado.manual === 0 && estado.buscador === 1
        && estado.modo === 0 && estado.foco === 'titulo_origen', JSON.stringify(estado));
    prueba('N-H017.3', 'Origen: se conservan Área, documento cargado y la afiliación capturada', estado.area === areaInicial && estado.archivo === 1
        && estado.afiliacion === 'LAB0001', JSON.stringify(estado));
    // Volver a elegir «No encuentro mi título»: la captura empieza vacía (lo no guardado se descartó).
    await pagina.locator('button#titulo_origen').click();
    await pagina.getByRole('option', { name: 'No encuentro mi título', exact: true }).click();
    prueba('N-H017.4', 'Lo capturado sin guardar se descarta: al volver a la captura manual el campo está vacío', (await manual.inputValue()) === '');
    await pagina.locator('button[data-volver-catalogo="origen"]').press('Enter');
    prueba('N-H017.5', 'Con teclado (Enter) también vuelve al catálogo', await pagina.locator('button#titulo_origen').count() === 1 && await manual.count() === 0);

    // Último grado de estudios.
    const casilla = pagina.locator('#cuenta_con_posgrado_casilla');
    if (!(await casilla.isChecked())) await casilla.check();
    await pagina.locator('#nivel_ultimo_grado').selectOption('Maestría');
    await pagina.locator('#titulo_ultimo_grado').selectOption('Administración');
    await pagina.locator('button#clave_posgrado_selector').click();
    await pagina.getByRole('option', { name: 'No encuentro mi título', exact: true }).click();
    const manualP = pagina.locator('input[name="titulo_ultimo_grado_manual"]');
    await manualP.click();
    await pagina.keyboard.type('MAESTRÍA EN ADMINISTRACIÓN');
    await pagina.screenshot({ path: `${capturas}/h017_manual_posgrado.png` });
    const botonP = await pagina.locator('button[data-volver-catalogo="posgrado"]').boundingBox();
    await pagina.mouse.click(botonP.x + botonP.width / 2, botonP.y + botonP.height / 2);
    await pagina.locator('button#clave_posgrado_selector').waitFor({ timeout: 2000 }).catch(() => {});
    prueba('N-H017.6', 'Último grado: el clic restablece el buscador y conserva Nivel y Área', await manualP.count() === 0
        && await pagina.locator('button#clave_posgrado_selector').count() === 1
        && (await pagina.locator('#nivel_ultimo_grado').inputValue()) === 'Maestría' && (await pagina.locator('#titulo_ultimo_grado').inputValue()) === 'Administración');
    // Tras volver, el formulario que se enviaría es idéntico al inicial (sin campos manuales) y el aviso de cambios no queda visible.
    await pagina.reload();
    const campos = () => pagina.evaluate(() => [...document.querySelector('#vue-formacion-academica').closest('form').querySelectorAll('input, select, textarea')]
        .filter(c => c.name && c.name !== '_token').map(c => `${c.name}=${c.type === 'file' ? c.files.length : c.value}`).join('&'));
    const inicial = await campos();
    await pagina.locator('button#titulo_origen').click();
    await pagina.getByRole('option', { name: 'No encuentro mi título', exact: true }).click();
    await manual.fill('Texto temporal');
    const conManual = await campos();
    await pagina.locator('button[data-volver-catalogo="origen"]').click();
    await pagina.waitForTimeout(200);
    const avisoCambios = pagina.locator('#aviso-cambios-formacion-1183');
    prueba('N-H017.7', 'Tras volver, el formulario enviado es idéntico al inicial (no viaja ningún título manual) y no queda aviso de cambios',
        conManual.includes('titulo_origen_manual=Texto temporal') && (await campos()) === inicial
        && !(await avisoCambios.count() && await avisoCambios.isVisible()), (await campos()));

    // H-018: espacio de «Cuento con estudios de posgrado» y alineación de ambas fichas.
    if (!(await casilla.isChecked())) await casilla.check();
    const m = await pagina.evaluate(() => {
        const y = s => [...document.querySelectorAll(s)].map(e => Math.round(e.getBoundingClientRect().top));
        const cb = document.querySelector('#cuenta_con_posgrado_casilla').getBoundingClientRect();
        return { declaracion: Math.round(document.querySelector('.ug-declaracion').getBoundingClientRect().height), casilla: [cb.width, cb.height],
            nivelArea: y('.ug-fila-nivel-area'), titulos: y('.ficha-titulo'), documentos: y('.documentos-anfeca'),
            fuente: getComputedStyle(document.querySelector('.ug-casilla')).fontSize };
    });
    prueba('N-H018.1', '«Cuento con estudios de posgrado»: 29 px (antes 36 px, −7 px) con casilla 16×16 y texto legible',
        m.declaracion === 29 && m.casilla[0] === 16 && m.casilla[1] === 16 && parseFloat(m.fuente) >= 13, JSON.stringify(m));
    prueba('N-H018.2', 'Nivel/Área, títulos y documentos alineados entre ambas fichas', new Set(m.nivelArea).size === 1 && new Set(m.titulos).size === 1
        && new Set(m.documentos).size === 1, JSON.stringify(m));
    await pagina.screenshot({ path: `${capturas}/h018_formacion_1366.png`, fullPage: true });
    prueba('N-VITE.4', 'Formación académica: sin errores de consola ni recursos Vite fallidos', errores.length === 0 && fallidas.length === 0,
        [...errores, ...fallidas].join(' | '));
    await ctx.close();
}

async function visor(browser) {
    const { ctx, pagina, errores, fallidas } = await nuevaPagina(browser);
    const recursos = [];
    pagina.on('response', r => r.url().includes('/build/assets/') && recursos.push([r.url().split('/').pop(), r.status(), r.headers()['content-type']]));
    await pagina.goto(url + '/registro/formacion-academica');
    const boton = pagina.locator('button[data-visor-solicitante]').first();
    await boton.click();
    const lienzo = pagina.locator('.visor-ventana canvas').first();
    await lienzo.waitFor({ timeout: 15000 }).catch(() => {});
    const pintado = await lienzo.evaluate(c => c.width > 0 && c.height > 0).catch(() => false);
    const pdf = recursos.filter(([n]) => /^pdf/.test(n));
    prueba('N-PDFJS.1', 'PDF.js carga bajo demanda (módulo y trabajador con HTTP 200 y JavaScript) y dibuja el documento',
        pintado && pdf.length >= 2 && pdf.every(([, s, t]) => s === 200 && /javascript/.test(t)), JSON.stringify(pdf));
    await pagina.screenshot({ path: `${capturas}/pdfjs_visor.png` });
    prueba('N-VITE.5', 'Visor: sin errores de consola ni recursos Vite fallidos', errores.length === 0 && fallidas.length === 0, [...errores, ...fallidas].join(' | '));
    await ctx.close();
}

(async () => {
    fs.mkdirSync(capturas, { recursive: true });
    const browser = await chromium.launch();
    try {
        await ({ registro, aviso, formacion, visor }[etapa])(browser);
    } finally {
        await browser.close();
    }
    process.exit(fallas ? 1 : 0);
})().catch(e => { console.log(`FALLIDA  [N-${etapa}] Error del navegador — ${e.message.split('\n')[0]}`); process.exit(1); });
