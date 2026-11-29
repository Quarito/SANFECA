// ANFECA · Capturas del Manual de Usuario del solicitante (laboratorio, datos FICTICIOS, 1366 × 768 efectivo 1366 × 657, zoom 100 %).
// Recorridos: A) certificación por primera vez, B) refrendo ordinario, C) refrendo por artículo 14, inciso 14.1.
// El escenario D (sin convocatoria vigente) se captura con capturas_obs_025_027.cjs.
// Basado en la herramienta del manual previo (candidato d45c046), actualizado a OBS-025…OBS-028. No toca Coordinación.
// Uso: ANFECA_URL=… ANFECA_CAPTURAS=<dir> ANFECA_CORREOS=<laravel.log> PSQL=… PG*=… node capturas_manual_solicitante.cjs
//   Requiere en la base de LABORATORIO: convocatorias vigentes y los históricos ficticios FICB800101HDFRRT01 y FICR850505HDFRFR05.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const URL = (process.env.ANFECA_URL || 'http://127.0.0.1:8098').replace(/\/$/, '');
const DIR = process.env.ANFECA_CAPTURAS || 'capturas';
const CORREOS = process.env.ANFECA_CORREOS || '';
const CLAVE = 'ManualFicticio#2026';
fs.mkdirSync(DIR, { recursive: true });
const indice = []; const mensajes = []; const fallas = [];
const sql = (q) => execFileSync(process.env.PSQL || 'psql', ['-X', '-At', '-c', q], { encoding: 'utf8' }).trim();
const espera = (ms) => new Promise((r) => setTimeout(r, ms));
const minPdf = (n) => Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/MediaBox[0 0 612 792]/Parent 2 0 R>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n% DOCUMENTO FICTICIO ' + n + '\n');
const pdf = (n) => ({ name: n + '.pdf', mimeType: 'application/pdf', buffer: minPdf(n) });

async function shot(p, archivo, pantalla, recorrido, nota = '') {
    await p.waitForTimeout(450);
    await p.screenshot({ path: path.join(DIR, archivo + '.png'), fullPage: true });
    indice.push({ archivo: archivo + '.png', pantalla, recorrido, ruta: new globalThis.URL(p.url()).pathname, nota });
    console.log('captura', archivo);
}
async function mensaje(p, pantalla, campo, origen, selector = '.errores, .alert, .anfeca-aviso--error, .error, .mensaje-error, .errores-recuperacion, .invalid-feedback, [role=alert]') {
    const textos = await p.$$eval(selector, (n) => n.map((x) => x.innerText.trim()).filter(Boolean)).catch(() => []);
    for (const t of [...new Set(textos)]) mensajes.push({ pantalla, campo, origen, mensaje: t.replace(/\s+/g, ' ') });
}
const token = (p) => p.evaluate(() => document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value);
async function enviar(p, ruta, datos, archivos = {}, desde = null) {   // POST como el formulario, con la misma sesión del navegador
    if (desde) await p.goto(URL + desde, { waitUntil: 'networkidle' });
    const r = await p.request.post(URL + ruta, { multipart: { _token: await token(p), ...datos, ...archivos }, maxRedirects: 0, headers: desde ? { Referer: URL + desde } : {} });
    await p.goto(r.headers().location || URL + (desde || ruta), { waitUntil: 'networkidle' });
    return r.status();
}
async function paso(nombre, f) { try { await f(); } catch (e) { fallas.push(`${nombre}: ${e.message.split('\n')[0]}`); console.log('FALLA', nombre, e.message.split('\n')[0]); } }
const salir = (p) => p.context().clearCookies();
const ep = (nombre) => 'EP-' + sql(`select espr_id_estudio_profesional from estudio_profesional where espr_nombre = '${nombre}' and espr_estado = 'ACT' limit 1`);
const folioDe = (curp) => sql(`select max(soli_id_solicitud) from solicitud s join persona pe on pe.pers_id_persona = s.soli_id_persona where pe.pers_curp = '${curp}'`);

async function registrar(p, d, pre, capturar) {
    await p.goto(URL + '/registro/datos-personales', { waitUntil: 'networkidle' });
    if (capturar) await shot(p, `${pre}_registro_vacio`, 'Registro de cuenta', d.rec);
    await p.fill('#codigo_postal', d.cp);
    await p.waitForFunction(() => document.getElementById('municipio').value !== '', null, { timeout: 8000 });
    await p.fill('#colonia', d.colonia);
    // OBS-028: se capturan en minúsculas para mostrar la normalización al salir del campo
    for (const [k, v] of Object.entries({ curp: d.curp, rfc: d.curp.slice(0, 10) + 'AB1', nombres: d.nombres.toLowerCase(), apellido_paterno: d.ap.toUpperCase(),
        apellido_materno: d.am.toLowerCase(), calle: d.calle, numero_exterior: '25', numero_interior: '3', correo_electronico: d.correo, telefono_celular: d.tel })) await p.fill('#' + k, v);
    await p.click('#calle');
    await p.selectOption('#genero', d.genero);
    await p.fill('input[name=password]', CLAVE); await p.fill('input[name=password_confirmation]', CLAVE);
    if (capturar) await shot(p, `${pre}_registro_lleno`, 'Registro de cuenta · datos capturados (nombres normalizados, código postal consultado)', d.rec);
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
}
async function autorizar(p, d, pre, capturar) {
    if (capturar) await shot(p, `${pre}_mis_datos_antes`, 'Mis datos · antes de autorizar', d.rec);
    if (capturar) {
        await p.click('button:has-text("Modificar datos")');
        await shot(p, `${pre}_mis_datos_modificar`, 'Mis datos · modificar domicilio y teléfonos', d.rec);
        await p.goto(URL + '/mis-datos', { waitUntil: 'networkidle' });
    }
    await p.check('input[name=confirmacion_datos]');
    if (capturar) await shot(p, `${pre}_autorizacion`, 'Autorización de datos personales', d.rec);
    await Promise.all([p.waitForNavigation(), p.click('button:has-text("Autorizar y continuar")')]);
}
async function formacion(p, d, pre, capturar) {
    await p.goto(URL + '/registro/formacion-academica', { waitUntil: 'networkidle' });
    if (capturar) {
        await shot(p, `${pre}_formacion_vacia`, 'Formación académica', d.rec);
        // H-027: solo PDF. Un archivo de imagen se rechaza en el navegador con un mensaje claro.
        await p.locator('input[type=file][name="titulo_origen_archivo"]').setInputFiles({ name: 'titulo.png', mimeType: 'image/png', buffer: Buffer.from('89504e470d0a1a0a', 'hex') });
        await shot(p, `${pre}_formacion_solo_pdf`, 'Formación · solo se admiten archivos PDF de máximo 5 MB', d.rec);
        await mensaje(p, 'Formación académica', 'Documento', 'Navegador', '.error-documento');
        await p.fill('#numero_afiliacion', d.afiliacion); await p.waitForTimeout(1500);
        await shot(p, `${pre}_formacion_institucion`, 'Formación · institución de procedencia (tres columnas, OBS-025)', d.rec);
        await p.click('#titulo_origen').catch(() => {});
        await p.fill('input.selector-busqueda', 'Administración').catch(() => {});
        await p.waitForTimeout(1800);
        await shot(p, `${pre}_formacion_busqueda`, 'Formación · búsqueda de estudios profesionales', d.rec);
        await p.keyboard.press('Escape');
    }
    await enviar(p, '/registro/formacion-academica', { nivel_origen: 'Licenciatura', clave_licenciatura_catalogo: ep('Licenciatura Ficticia en Administración'),
        numero_afiliacion: d.afiliacion, cuenta_con_posgrado: '1', nivel_ultimo_grado: 'Maestría', titulo_ultimo_grado: 'Administración',
        clave_posgrado_catalogo: ep('Maestría Ficticia en Dirección de Empresas') },
        { titulo_origen_archivo: pdf('titulo_licenciatura'), cedula_origen_archivo: pdf('cedula_licenciatura'), titulo_ultimo_grado_archivo: pdf('titulo_maestria'),
          cedula_ultimo_grado_archivo: pdf('cedula_maestria') }, '/registro/formacion-academica');
    if (capturar) await shot(p, `${pre}_formacion_guardada`, 'Formación académica · guardada (antes de autorizar)', d.rec);
    await enviar(p, '/registro/formacion-academica/autorizar', { confirmacion_formacion: '1' }, {}, '/registro/formacion-academica');
}
async function finalizar(p, d, pre, documentos, capturar) {
    await p.goto(URL + '/registro/documentos-probatorios', { waitUntil: 'networkidle' });
    await shot(p, `${pre}_documentos`, `Documentos probatorios · ${d.modalidad}`, d.rec);
    if (capturar) {
        await enviar(p, '/registro/documentos-probatorios', {}, {}, '/registro/documentos-probatorios');
        await shot(p, `${pre}_documentos_validacion`, 'Documentos probatorios · faltan documentos obligatorios', d.rec);
        await mensaje(p, 'Documentos probatorios', 'Obligatorios', 'Servidor');
    }
    await enviar(p, '/registro/documentos-probatorios', d.link ? { link: d.link } : {}, documentos, '/registro/documentos-probatorios');
    await p.goto(URL + '/registro/documentos-probatorios', { waitUntil: 'networkidle' });
    await shot(p, `${pre}_documentos_cargados`, 'Documentos probatorios · documentos registrados', d.rec);
    await p.goto(URL + '/registro/compromiso', { waitUntil: 'networkidle' });
    if (capturar) {
        await shot(p, `${pre}_compromiso`, 'Aceptación y compromiso', d.rec);
        await enviar(p, '/registro/compromiso/guardar', {}, {}, '/registro/compromiso');
        await mensaje(p, 'Aceptación y compromiso', 'Compromiso', 'Servidor');
    }
    await enviar(p, '/registro/compromiso/guardar', { compromiso_aceptado: '1' }, {}, '/registro/compromiso');
    await p.goto(URL + '/registro/completado', { waitUntil: 'networkidle' });
    await shot(p, `${pre}_finalizacion_previa`, 'Finalización · revisión antes del envío', d.rec);
    await enviar(p, '/registro/completado/confirmar', {}, {}, '/registro/completado');
    const folio = folioDe(d.curp);
    await shot(p, `${pre}_finalizacion_enviada`, 'Finalización · «Su solicitud fue registrada correctamente.»', d.rec, 'Folio ficticio ' + folio);
    const acuse = await p.request.get(`${URL}/registro/acuse/${folio}`);
    fs.writeFileSync(path.join(DIR, `${pre}_acuse.pdf`), await acuse.body());
    indice.push({ archivo: `${pre}_acuse.pdf`, pantalla: 'Acuse de recepción (PDF)', recorrido: d.rec, ruta: '/registro/acuse/{folio}', nota: `HTTP ${acuse.status()}` });
    return folio;
}

(async () => {
    const nav = await chromium.launch({ args: ['--lang=es-MX'] });
    const ctx = await nav.newContext({ viewport: { width: 1366, height: 657 }, locale: 'es-MX' });
    const p = await ctx.newPage();
    const suf = String(Date.now()).slice(-5);
    const A = { rec: 'A. Primera vez', modalidad: 'primera vez', curp: `FICM9${suf.slice(0, 1)}0101MDFNNL0${suf.slice(-1)}`.slice(0, 18), nombres: 'María Fernanda', ap: 'De la Garza',
        am: 'Ficticia', calle: 'Avenida Universidad', cp: '04510', colonia: 'Universidad Nacional Autónoma de México', genero: 'Femenino', tel: '5512345678',
        correo: `primera.vez.${suf}@example.test`, afiliacion: 'LAB0002', link: 'https://evidencias.example/anfeca/manual' };
    const B = { rec: 'B. Refrendo ordinario', modalidad: 'refrendo ordinario', curp: 'FICB800101HDFRRT01', nombres: 'Bruno', ap: 'Ordinario', am: 'Manual', calle: 'Calle Hidalgo',
        cp: '04510', colonia: 'Universidad Nacional Autónoma de México', genero: 'Masculino', tel: '3312345678', correo: `refrendo.ordinario.${suf}@example.test`, afiliacion: 'LAB0003', certificado: process.env.ANFECA_FOLIO_B };
    const C = { rec: 'C. Refrendo artículo 14.1', modalidad: 'refrendo por artículo 14, inciso 14.1', curp: 'FICR850505HDFRFR05', nombres: 'Roberto', ap: 'Refrendo', am: 'Manual',
        calle: 'Calle Morelos', cp: '04510', colonia: 'Universidad Nacional Autónoma de México', genero: 'Masculino', tel: '3398765432', correo: `refrendo.art14.${suf}@example.test`, afiliacion: 'LAB0003',
        certificado: process.env.ANFECA_FOLIO_C };

    // ======================= Acceso, registro y recuperación (públicos)
    await paso('acceso', async () => {
        await p.goto(URL + '/login', { waitUntil: 'networkidle' });
        await shot(p, 'G01_login', 'Inicio de sesión', 'General');
        await p.fill('#email', 'no.registrado@example.test'); await p.fill('#password', 'ClaveIncorrecta#1');
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        await shot(p, 'G02_login_error', 'Inicio de sesión · credenciales incorrectas', 'General');
        await mensaje(p, 'Inicio de sesión', 'Correo / contraseña', 'Servidor');
    });
    await paso('registro validaciones', async () => {
        await p.goto(URL + '/registro/datos-personales', { waitUntil: 'networkidle' });
        await p.fill('#codigo_postal', '44130');
        await p.waitForFunction(() => document.getElementById('municipio').value === 'Guadalajara', null, { timeout: 8000 });
        await p.click('#colonia'); await p.fill('#colonia', '');
        await shot(p, 'G03_sepomex_colonias', 'Registro · código postal con varias colonias (SEPOMEX)', 'General');
        await p.fill('#nombres', 'Ana2 $'); await p.fill('#curp', 'ABC');
        await p.fill('input[name=password]', 'Corta1'); await p.fill('input[name=password_confirmation]', 'Distinta2');
        await p.$eval('form', (f) => f.setAttribute('novalidate', ''));
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        await shot(p, 'G04_registro_validaciones', 'Registro · validaciones del servidor', 'General');
        await mensaje(p, 'Registro', 'Varios', 'Servidor');
    });

    // ======================= A. Primera vez
    let folioA = '';
    await paso('A', async () => {
        await registrar(p, A, 'A01', true);
        await autorizar(p, A, 'A02', true);
        await shot(p, 'A03_certificacion', 'Selección de certificación · convocatoria vigente', A.rec);
        await p.goto(URL + '/panel', { waitUntil: 'networkidle' });
        await shot(p, 'A04_panel', 'Panel principal', A.rec);
        await p.goto(URL + '/mis-datos', { waitUntil: 'networkidle' });
        await shot(p, 'A05_mis_datos_autorizados', 'Mis datos · autorizados (solo consulta)', A.rec);
        await p.goto(URL + '/registro/certificacion', { waitUntil: 'networkidle' });
        await p.locator('.opciones-organismo label', { hasText: 'ANFECA' }).click();   // H-023
        await p.selectOption('#tipo_personal', { index: 1 }).catch(() => {});
        await p.selectOption('#area_certificacion', 'Administración').catch(() => {});
        await shot(p, 'A06_certificacion_llena', 'Certificación · organismo, tipo de personal y área (primera vez)', A.rec);
        await Promise.all([p.waitForNavigation(), p.click('button.boton[type=submit]')]);
        await formacion(p, A, 'A07', true);
        folioA = await finalizar(p, A, 'A08', { constancia_antiguedad_archivo: pdf('constancia_antiguedad'), comprobante_pago_archivo: pdf('comprobante_pago') }, true);
        await p.goto(URL + '/panel', { waitUntil: 'networkidle' });
        await shot(p, 'A09_panel_enviada', 'Panel · solicitud enviada', A.rec);
        await p.goto(URL + '/registro/documentos-probatorios', { waitUntil: 'networkidle' });
        await shot(p, 'A10_consulta_posterior', 'Consulta posterior al envío (solo lectura)', A.rec);
        const v = p.locator('a[data-ver], button:has-text("Ver")').first();
        if (await v.count()) { await v.click(); await p.waitForTimeout(1800); await shot(p, 'A11_visor', 'Visor de documentos', A.rec); await p.keyboard.press('Escape'); }
        // H-020/H-020.1: expediente enviado en consulta (mismos controles, bloqueados).
        for (const [ruta, archivo, titulo] of [['/registro/certificacion', 'A12_certificacion_consulta', 'Certificación · expediente enviado (solo consulta)'],
            ['/registro/formacion-academica', 'A13_formacion_consulta', 'Formación académica · expediente enviado (solo consulta)'],
            ['/registro/compromiso', 'A14_compromiso_consulta', 'Aceptación y compromiso · consulta']]) {
            await p.goto(URL + ruta, { waitUntil: 'networkidle' }); await shot(p, archivo, titulo, A.rec);
        }
    });

    // ======================= Recuperación de contraseña (con la cuenta A)
    await paso('recuperación', async () => {
        await salir(p);
        await p.goto(URL + '/recuperar', { waitUntil: 'networkidle' });
        await shot(p, 'G05_recuperar', 'Recuperación de contraseña', 'General');
        await p.fill('#curp', A.curp); await p.fill('#email', A.correo);
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        await shot(p, 'G06_recuperacion_enviada', 'Recuperación · solicitud registrada (respuesta genérica)', 'General');
        await espera(1500);
        const texto = CORREOS && fs.existsSync(CORREOS) ? fs.readFileSync(CORREOS, 'utf8') : '';
        const m = [...texto.matchAll(/\/restablecer#t=([A-Za-z0-9._-]+)&(?:amp;)?e=([A-Za-z0-9%._@+-]+)/g)].filter((x) => decodeURIComponent(x[2]) === A.correo).pop();
        if (m) {
            await p.goto(`${URL}/restablecer#t=${m[1]}&e=${m[2]}`, { waitUntil: 'networkidle' });
            await p.waitForSelector('#formulario-nueva-password:not([hidden])', { timeout: 8000 });
            await shot(p, 'G07_nueva_contrasena', 'Recuperación · nueva contraseña (enlace válido)', 'General');
        }
        await p.goto(URL + '/restablecer', { waitUntil: 'networkidle' });
        await shot(p, 'G08_enlace_invalido', 'Recuperación · enlace inválido o vencido', 'General');
    });

    // ======================= B. Refrendo ordinario y C. Refrendo 14.1
    const refrendo = async (d, pre, art14) => {
        await salir(p);
        await registrar(p, d, pre + '01', false);
        await autorizar(p, d, pre + '02', false);
        await p.goto(URL + '/registro/certificacion', { waitUntil: 'networkidle' });
        await p.fill('#numero_certificado_anterior', d.certificado);
        await p.click('button:has-text("Consultar")');
        await p.waitForTimeout(1800);
        await shot(p, pre + '03_certificado_encontrado', 'Certificación · consulta del certificado histórico', d.rec);
        await p.locator('.opciones-organismo label', { hasText: 'ANFECA' }).click();
        await p.selectOption('#tipo_personal', { index: 1 }).catch(() => {});
        await shot(p, pre + '04_certificacion_refrendo', 'Certificación · refrendo con certificado verificado', d.rec);
        await Promise.all([p.waitForNavigation(), p.click('button.boton[type=submit]')]);
        await shot(p, pre + '05_datos_refrendo', 'Datos de refrendo', d.rec);
        await p.selectOption('#aplica_articulo_14', art14 ? '1' : '0');
        await p.waitForTimeout(500);
        if (art14) await p.selectOption('#inciso_articulo_14', '14.1');
        await shot(p, pre + '06_datos_refrendo_llenos', art14 ? 'Datos de refrendo · artículo 14, inciso 14.1' : 'Datos de refrendo · refrendo ordinario', d.rec);
        await Promise.all([p.waitForNavigation(), p.click('button.boton[type=submit]')]);
        await formacion(p, d, pre + '07', false);
        const docs = art14 ? { constancia_antiguedad_archivo: pdf('constancia'), solicitud_articulo_14_archivo: pdf('solicitud_art14'), constancia_articulo_14_archivo: pdf('constancia_art14'), comprobante_pago_archivo: pdf('pago') }
            : { constancia_antiguedad_archivo: pdf('constancia'), comprobante_pago_archivo: pdf('pago') };
        return finalizar(p, d, pre + '08', docs, false);
    };
    let folioB = '', folioC = '';
    await paso('B', async () => { folioB = await refrendo(B, 'B', false); });
    await paso('C', async () => { folioC = await refrendo(C, 'C', true); });

    await nav.close();
    fs.writeFileSync(path.join(DIR, 'indice.json'), JSON.stringify({ indice, mensajes, fallas, folios: { A: folioA, B: folioB, C: folioC } }, null, 1));
    console.log(`\n${indice.length} capturas · ${mensajes.length} mensajes · ${fallas.length} fallas`);
    fallas.forEach((f) => console.log('  ' + f));
})().catch((e) => { console.error('ERROR', e); process.exit(2); });
