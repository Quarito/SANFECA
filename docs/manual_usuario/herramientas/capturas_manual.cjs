// ANFECA · Capturas para los manuales de usuario (laboratorio, datos FICTICIOS, 1366 × 768).
// Recorre el sistema funcional del candidato (commit d45c046) servido en APP_ENV=production: solicitante de primera
// vez desde cero, refrendo con dos certificados históricos, artículo 14, coordinación nacional y regional.
// Las transiciones que dependen de cargar archivos se hacen con la misma sesión del navegador (POST con CSRF), igual
// que lo haría el formulario; cada pantalla se captura tal como la muestra el sistema.
// Uso: ANFECA_URL=… ANFECA_CAPTURAS=<dir> ANFECA_CREDENCIALES=<tsv> PSQL=… PG*=… node capturas_manual.cjs
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const URL = (process.env.ANFECA_URL || 'http://127.0.0.1:8189').replace(/\/$/, '');
const DIR = process.env.ANFECA_CAPTURAS || 'capturas';
const CORREOS = process.env.ANFECA_CORREOS || '';
const CRED = Object.fromEntries(fs.readFileSync(process.env.ANFECA_CREDENCIALES, 'utf8').trim().split('\n').map((l) => l.split('\t')));
const CLAVE = 'ManualFicticio#2026';
fs.mkdirSync(DIR, { recursive: true });
const indice = []; const mensajes = []; const fallas = [];
const sql = (q) => execFileSync(process.env.PSQL || 'psql', ['-X', '-At', '-c', q], { encoding: 'utf8' }).trim();
const espera = (ms) => new Promise((r) => setTimeout(r, ms));

const pdf = (n) => ({ name: n + '.pdf', mimeType: 'application/pdf', buffer: ficticio(n, 'pdf') || Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/MediaBox[0 0 612 792]/Parent 2 0 R>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n% ' + n + '\n') });
const png = (n) => ({ name: n + '.png', mimeType: 'image/png', buffer: ficticio(n, 'png') || Buffer.from('89504e470d0a1a0a0000000d4948445200000001000000010806000000' + '1f15c4890000000d49444154789c6360000002000154a24f5d0000000049454e44ae426082', 'hex') });

// Documentos ficticios legibles (ANFECA_FIXTURES): PDF/PNG con la leyenda «DOCUMENTO FICTICIO»; si no hay, uno mínimo.
const FIX = process.env.ANFECA_FIXTURES || '';
const BASES = [['pago', 'comprobante_pago'], ['solicitud_art14', 'solicitud_art14'], ['constancia_art14', 'constancia_art14'], ['constancia', 'constancia_antiguedad'],
    ['titulo_lic', 'titulo_licenciatura'], ['cedula_lic', 'cedula_licenciatura'], ['titulo_mae', 'titulo_maestria'], ['cedula_mae', 'cedula_maestria']];
function ficticio(n, ext) {
    const base = (BASES.find(([k]) => n.includes(k)) || [])[1];
    const f = FIX && base ? path.join(FIX, `${base}.${ext}`) : '';
    return f && fs.existsSync(f) ? fs.readFileSync(f) : null;
}
async function shot(p, archivo, pantalla, perfil, nota = '') {
    await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(DIR, archivo + '.png'), fullPage: true });
    indice.push({ archivo: archivo + '.png', pantalla, perfil, ruta: new globalThis.URL(p.url()).pathname, nota });
    console.log('captura', archivo);
}
async function mensaje(p, pantalla, campo, origen, selector = '.errores, .alert, .anfeca-aviso--error, .error, .mensaje-error, .errores-recuperacion, .invalid-feedback, [role=alert]') {
    const textos = await p.$$eval(selector, (n) => n.map((x) => x.innerText.trim()).filter(Boolean)).catch(() => []);
    for (const t of [...new Set(textos)]) mensajes.push({ pantalla, campo, origen, mensaje: t.replace(/\s+/g, ' ') });
}
async function token(p) {
    return p.evaluate(() => document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value);
}
async function enviar(p, ruta, datos, archivos = {}, desde = null) {   // POST como el formulario, con la sesión del navegador
    if (desde) await p.goto(URL + desde, { waitUntil: 'networkidle' });
    const multipart = { _token: await token(p), ...datos, ...archivos };
    const r = await p.request.post(URL + ruta, { multipart, maxRedirects: 0, headers: desde ? { Referer: URL + desde } : {} });
    const destino = r.headers().location || '';
    await p.goto(destino || URL + (desde || ruta), { waitUntil: 'networkidle' });
    return r.status();
}
async function paso(nombre, f) { try { await f(); } catch (e) { fallas.push(`${nombre}: ${e.message.split('\n')[0]}`); console.log('FALLA', nombre, e.message.split('\n')[0]); } }
async function entrar(p, correo, clave) {
    await p.goto(URL + '/login', { waitUntil: 'networkidle' });
    await p.fill('#email', correo); await p.fill('#password', clave);
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
}
async function salir(p) { await p.context().clearCookies(); }
async function registrarUI(p, d, prefijo, capturar) {
    await p.goto(URL + '/registro/datos-personales', { waitUntil: 'networkidle' });
    if (capturar) await shot(p, `${prefijo}_01_registro_vacio`, 'Registro de datos personales', 'Solicitante (sin cuenta)');
    await p.fill('#codigo_postal', d.cp);
    await p.waitForFunction(() => document.getElementById('municipio').value !== '', null, { timeout: 8000 });
    if (capturar) await shot(p, `${prefijo}_02_sepomex_autocompletado`, 'Registro · código postal: entidad y municipio automáticos', 'Solicitante (sin cuenta)');
    await p.fill('#colonia', d.colonia);
    for (const [k, v] of Object.entries({ curp: d.curp, rfc: d.curp.slice(0, 10) + 'AB1', nombres: d.nombres, apellido_paterno: d.ap, apellido_materno: d.am,
        calle: d.calle, numero_exterior: '25', numero_interior: '3', correo_electronico: d.correo, telefono_celular: d.tel })) await p.fill('#' + k, v);
    await p.selectOption('#genero', d.genero);
    await p.fill('input[name=password]', CLAVE); await p.fill('input[name=password_confirmation]', CLAVE);
    if (capturar) await shot(p, `${prefijo}_04_registro_lleno`, 'Registro de datos personales completo', 'Solicitante (sin cuenta)');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
}
const ep = (nombre) => 'EP-' + sql(`select espr_id_estudio_profesional from estudio_profesional where espr_nombre = '${nombre}' and espr_estado = 'ACT' limit 1`);

(async () => {
    const nav = await chromium.launch({ args: ['--lang=es-MX'] });
    const ctx = await nav.newContext({ viewport: { width: 1366, height: 768 }, locale: 'es-MX' });
    const p = await ctx.newPage();
    const suf = String(Date.now()).slice(-5);
    const sol = { curp: `FICM9${suf.slice(0, 1)}0101MDFNNL0${suf.slice(-1)}`.slice(0, 18), nombres: 'María Fernanda', ap: 'Manual', am: 'Ficticia',
        calle: 'Avenida Universidad', cp: '04510', colonia: 'Universidad Nacional Autónoma de México', genero: 'Femenino', tel: '5512345678',
        correo: `solicitante.manual.${suf}@example.test` };

    let folio = '', folioRef = '';
    const SOLO = process.env.ANFECA_SOLO_COORDINACION === '1';   // reutiliza folios ya creados (ANFECA_FOLIO, ANFECA_FOLIO_REF, ANFECA_CORREO_SOL)
    if (SOLO) { sol.correo = process.env.ANFECA_CORREO_SOL; }
    if (!SOLO) {
    // ======================= A. Autenticación y registro (solicitante)
    await paso('login', async () => {
        await p.goto(URL + '/login', { waitUntil: 'networkidle' });
        await shot(p, 'S01_login', 'Inicio de sesión', 'Público');
        await p.fill('#email', 'no.registrado@example.test'); await p.fill('#password', 'ClaveIncorrecta#1');
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        await shot(p, 'S02_login_error', 'Inicio de sesión · credenciales incorrectas', 'Público');
        await mensaje(p, 'Inicio de sesión', 'Correo / contraseña', 'Servidor');
    });
    await paso('registro y SEPOMEX', async () => {
        await p.goto(URL + '/registro/datos-personales', { waitUntil: 'networkidle' });
        await shot(p, 'S03_registro_vacio', 'Registro de datos personales', 'Público');
        await p.fill('#codigo_postal', '99999');
        await p.waitForFunction(() => document.getElementById('codigo_postal').validationMessage !== '', null, { timeout: 8000 });
        mensajes.push({ pantalla: 'Registro', campo: 'Código postal', origen: 'Navegador (consulta a PostgreSQL)', mensaje: await p.$eval('#codigo_postal', (e) => e.validationMessage) });
        await shot(p, 'S04_sepomex_cp_inexistente', 'Registro · código postal inexistente', 'Público', 'El mensaje aparece al intentar continuar: ' + mensajes.at(-1).mensaje);
        await p.fill('#codigo_postal', '44130');
        await p.waitForFunction(() => document.getElementById('municipio').value === 'Guadalajara', null, { timeout: 8000 });
        await p.click('#colonia'); await p.fill('#colonia', '');
        const opciones = await p.$$eval('#colonias-codigo-postal option', (o) => o.map((x) => x.value));
        await shot(p, 'S05_sepomex_varias_colonias', 'Registro · código postal con varias colonias', 'Público', 'Colonias ofrecidas: ' + opciones.join(', '));
        await p.fill('#colonia', 'Colonia Inventada');
        mensajes.push({ pantalla: 'Registro', campo: 'Colonia', origen: 'Navegador', mensaje: await p.$eval('#colonia', (e) => e.validationMessage) });
        await p.fill('#colonia', 'Arcos Vallarta');
        await shot(p, 'S06_sepomex_colonia_seleccionada', 'Registro · selección de colonia', 'Público');
        await p.fill('#codigo_postal', '04510');
        await p.waitForFunction(() => document.getElementById('municipio').value === 'Coyoacán', null, { timeout: 8000 });
        await shot(p, 'S07_sepomex_cambio_cp', 'Registro · cambio de código postal (campos dependientes actualizados)', 'Público');
        // Contraseñas distintas: validación del servidor
        for (const [k, v] of Object.entries({ curp: sol.curp, rfc: sol.curp.slice(0, 10) + 'AB1', nombres: sol.nombres, apellido_paterno: sol.ap,
            calle: sol.calle, numero_exterior: '25', correo_electronico: sol.correo, telefono_celular: sol.tel })) await p.fill('#' + k, v);
        await p.selectOption('#genero', sol.genero);
        await p.fill('input[name=password]', 'Corta1'); await p.fill('input[name=password_confirmation]', 'Distinta2');
        await p.$eval('form', (f) => f.setAttribute('novalidate', ''));
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        await shot(p, 'S08_registro_validaciones', 'Registro · validaciones del servidor', 'Público');
        await mensaje(p, 'Registro', 'Varios', 'Servidor');
    });
    await paso('registro completo', async () => {
        await registrarUI(p, sol, 'S09', false);
        await shot(p, 'S10_mis_datos_antes_autorizar', 'Mis datos · antes de autorizar', 'Solicitante');
    });
    await paso('modificar y autorizar', async () => {
        await p.click('button:has-text("Modificar datos")');
        await shot(p, 'S11_mis_datos_modificar', 'Mis datos · modificar (revalidar código postal)', 'Solicitante');
        await p.fill('#actualizar-calle', 'Avenida Universidad 3000');
        await p.fill('#actualizar-codigo_postal', '04510');
        await p.waitForFunction(() => document.getElementById('actualizar-municipio').value === 'Coyoacán', null, { timeout: 8000 });
        await Promise.all([p.waitForNavigation(), p.click('button:has-text("Guardar cambios")')]);
        await shot(p, 'S12_mis_datos_guardado', 'Mis datos · cambios guardados', 'Solicitante');
        await mensaje(p, 'Mis datos', '—', 'Servidor (confirmación)', '.alert, .anfeca-aviso, .exito, .mensaje-exito, [role=status]');
        await p.click('button:has-text("Autorizar y continuar")').catch(() => {});
        await p.waitForTimeout(600);
        await shot(p, 'S13_autorizacion_sin_confirmar', 'Autorización · sin marcar la confirmación', 'Solicitante');
        mensajes.push({ pantalla: 'Mis datos · autorización', campo: 'Confirmación', origen: 'Navegador', mensaje: await p.$eval('input[name=confirmacion_datos]', (e) => e.validationMessage).catch(() => '') });
        await p.check('input[name=confirmacion_datos]');
        await shot(p, 'S14_autorizacion_confirmada', 'Autorización de datos personales', 'Solicitante');
        await Promise.all([p.waitForNavigation(), p.click('button:has-text("Autorizar y continuar")')]);
        await shot(p, 'S15_certificacion', 'Selección de certificación (primera vez)', 'Solicitante');
    });
    await paso('panel', async () => { await p.goto(URL + '/panel', { waitUntil: 'networkidle' }); await shot(p, 'S16_panel', 'Panel principal', 'Solicitante'); });
    await paso('mis datos bloqueado', async () => { await p.goto(URL + '/mis-datos', { waitUntil: 'networkidle' }); await shot(p, 'S17_mis_datos_autorizados', 'Mis datos · autorizados (solo consulta)', 'Solicitante'); });

    // ======================= B. Primera vez: certificación → formación → documentos → compromiso → envío → acuse
    folio = '';
    await paso('certificación primera vez', async () => {
        await p.goto(URL + '/registro/certificacion', { waitUntil: 'networkidle' });
        await p.check('input[name=certificacion][value=ANFECA]').catch(() => p.click('text=ANFECA'));
        await p.selectOption('#tipo_personal', 'Profesoras y profesores de Tiempo Completo').catch(() => {});
        await p.selectOption('#area_certificacion', 'Administración').catch(() => {});
        await shot(p, 'S18_certificacion_primera_vez_llena', 'Selección de certificación · primera vez', 'Solicitante');
        await Promise.all([p.waitForNavigation(), p.click('button.boton[type=submit]')]);   // no el «Cerrar sesión» de la barra
        folio = sql(`select max(soli_id_solicitud) from solicitud s join persona pe on pe.pers_id_persona = s.soli_id_persona where pe.pers_curp = '${sol.curp}'`);
        await shot(p, 'S19_formacion_vacia', 'Formación académica', 'Solicitante', 'Folio ' + folio);
    });
    await paso('formación', async () => {
        await enviar(p, '/registro/formacion-academica/autorizar', { confirmacion_formacion: '1' }, {}, '/registro/formacion-academica');
        await shot(p, 'S20_formacion_autorizar_incompleta', 'Formación académica · autorizar sin completar', 'Solicitante');
        await mensaje(p, 'Formación académica', 'Autorización', 'Servidor');
        await p.goto(URL + '/registro/formacion-academica', { waitUntil: 'networkidle' });
        await p.fill('#numero_afiliacion', 'LAB0002');
        await p.waitForTimeout(1500);
        await shot(p, 'S21_institucion_procedencia', 'Formación · institución de procedencia (ficha)', 'Solicitante');
        await p.click('#titulo_origen');
        await p.fill('input.selector-busqueda', 'Administración');
        await p.waitForTimeout(1800);
        await shot(p, 'S22_estudios_licenciatura_busqueda', 'Formación · búsqueda de licenciatura (estudios profesionales)', 'Solicitante');
        await p.keyboard.press('Escape');
        await enviar(p, '/registro/formacion-academica', { nivel_origen: 'Licenciatura', clave_licenciatura_catalogo: ep('Licenciatura Ficticia en Administración'),
            numero_afiliacion: 'LAB0002', cuenta_con_posgrado: '1', nivel_ultimo_grado: 'Maestría', titulo_ultimo_grado: 'Administración',
            clave_posgrado_catalogo: ep('Maestría Ficticia en Dirección de Empresas') },
            { titulo_origen_archivo: pdf('titulo_licenciatura'), cedula_origen_archivo: pdf('cedula_licenciatura'),
              titulo_ultimo_grado_archivo: pdf('titulo_maestria'), cedula_ultimo_grado_archivo: png('cedula_maestria') }, '/registro/formacion-academica');
        await shot(p, 'S23_formacion_guardada', 'Formación académica · licenciatura y posgrado guardados', 'Solicitante');
        await enviar(p, '/registro/formacion-academica/autorizar', { confirmacion_formacion: '1' }, {}, '/registro/formacion-academica');
        await shot(p, 'S24_documentos_vacio', 'Documentación probatoria', 'Solicitante');
    });
    await paso('documentos', async () => {
        await enviar(p, '/registro/documentos-probatorios', {}, { constancia_antiguedad_archivo: pdf('constancia') }, '/registro/documentos-probatorios');
        await shot(p, 'S25_documentos_incompletos', 'Documentación probatoria · falta el comprobante de pago', 'Solicitante');
        await mensaje(p, 'Documentación probatoria', 'Comprobante de pago', 'Servidor');
        await enviar(p, '/registro/documentos-probatorios', { link: 'https://evidencias.example/anfeca/manual' },
            { constancia_antiguedad_archivo: pdf('constancia_antiguedad'), comprobante_pago_archivo: png('comprobante_pago') }, '/registro/documentos-probatorios');
        await p.goto(URL + '/registro/documentos-probatorios', { waitUntil: 'networkidle' });
        await shot(p, 'S26_documentos_pago_registrados', 'Documentación probatoria y pago registrados', 'Solicitante');
    });
    await paso('compromiso y envío', async () => {
        await p.goto(URL + '/registro/compromiso', { waitUntil: 'networkidle' });
        await shot(p, 'S27_compromiso', 'Aceptación y compromiso', 'Solicitante');
        await enviar(p, '/registro/compromiso/guardar', {}, {}, '/registro/compromiso');
        await shot(p, 'S28_compromiso_sin_aceptar', 'Aceptación y compromiso · sin aceptar', 'Solicitante');
        await mensaje(p, 'Aceptación y compromiso', 'Compromiso', 'Servidor');
        await enviar(p, '/registro/compromiso/guardar', { compromiso_aceptado: '1' }, {}, '/registro/compromiso');
        await p.goto(URL + '/registro/completado', { waitUntil: 'networkidle' });
        await shot(p, 'S29_finalizacion_previa', 'Finalización · revisión antes del envío', 'Solicitante');
        await enviar(p, '/registro/completado/confirmar', {}, {}, '/registro/completado');
        await shot(p, 'S30_finalizacion_enviada', 'Finalización · solicitud enviada (folio)', 'Solicitante', 'Folio ' + folio);
        const acuse = await p.request.get(`${URL}/registro/acuse/${folio}`);
        fs.writeFileSync(path.join(DIR, 'S31_acuse.pdf'), await acuse.body());
        indice.push({ archivo: 'S31_acuse.pdf → S31_acuse-1.png', pantalla: 'Acuse de recepción (PDF)', perfil: 'Solicitante', ruta: `/registro/acuse/${folio}`, nota: '' });
        await p.goto(URL + '/registro/formacion-academica', { waitUntil: 'networkidle' });
        await shot(p, 'S32_formacion_solo_consulta', 'Formación académica · solicitud enviada (solo consulta)', 'Solicitante');
    });

    // ======================= C. Recuperación de contraseña
    await paso('recuperación', async () => {
        await salir(p);
        await p.goto(URL + '/recuperar', { waitUntil: 'networkidle' });
        await shot(p, 'S33_recuperar', 'Recuperación de contraseña', 'Público');
        await p.fill('#curp', 'ABC123'); await p.fill('#email', sol.correo);
        await p.$eval('form', (f) => f.setAttribute('novalidate', ''));
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        await shot(p, 'S34_recuperar_curp_invalida', 'Recuperación · CURP inválida', 'Público');
        await mensaje(p, 'Recuperación de contraseña', 'CURP', 'Servidor');
        await p.fill('#curp', sol.curp); await p.fill('#email', sol.correo);
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        await shot(p, 'S35_recuperacion_enviada', 'Recuperación · solicitud enviada', 'Público');
        await espera(1500);
        const texto = CORREOS ? fs.readFileSync(CORREOS, 'utf8') : '';
        const m = [...texto.matchAll(/\/restablecer#t=([A-Za-z0-9._-]+)&(?:amp;)?e=([A-Za-z0-9%._@+-]+)/g)].filter((x) => decodeURIComponent(x[2]) === sol.correo).pop();
        if (m) {
            await p.goto(`${URL}/restablecer#t=${m[1]}&e=${m[2]}`, { waitUntil: 'networkidle' });
            await p.waitForSelector('#formulario-nueva-password:not([hidden])', { timeout: 8000 });
            await shot(p, 'S36_nueva_contrasena', 'Recuperación · nueva contraseña (enlace válido)', 'Público');
        }
        await p.goto(URL + '/restablecer', { waitUntil: 'networkidle' });
        await shot(p, 'S37_enlace_invalido', 'Recuperación · enlace inválido o vencido', 'Público');
        await mensaje(p, 'Restablecer contraseña', 'Enlace', 'Navegador', '#enlace-invalido');
    });

    // ======================= D. Refrendo con dos certificados históricos y artículo 14
    const ref = { curp: process.env.ANFECA_CURP_REFRENDO || 'FICR850505HDFRFR05', nombres: 'Roberto', ap: 'Refrendo', am: 'Manual', calle: 'Calle Morelos', cp: '44130', colonia: 'Arcos Vallarta',
        genero: 'Masculino', tel: '3312345678', correo: `refrendo.manual.${suf}@example.test` };
    folioRef = '';
    await paso('refrendo', async () => {
        await salir(p);
        await registrarUI(p, ref, 'R', false);
        await p.check('input[name=confirmacion_datos]');
        await Promise.all([p.waitForNavigation(), p.click('button:has-text("Autorizar y continuar")')]);
        await p.check('input[name=certificacion][value=ANFECA]').catch(() => {});
        await p.selectOption('#tipo_personal', 'Profesoras y profesores de Medio Tiempo').catch(() => {});
        await p.selectOption('#area_certificacion', 'Administración').catch(() => {});
        await p.fill('#numero_certificado_anterior', '1003');
        await p.click('button:has-text("Consultar")').catch(() => p.evaluate(() => document.querySelector('[id=numero_certificado_anterior]')?.dispatchEvent(new Event('change'))));
        await p.waitForTimeout(1500);
        await shot(p, 'R01_certificado_ajeno', 'Certificación · certificado histórico de otra persona', 'Solicitante (refrendo)');
        await mensaje(p, 'Certificación (refrendo)', 'Número de certificado', 'Servidor', '.anfeca-aviso, .alert, [role=alert], .error');
        await p.fill('#numero_certificado_anterior', process.env.ANFECA_FOLIO_1 || '4001');
        await p.click('button:has-text("Consultar")').catch(() => {});
        await p.waitForTimeout(1500);
        await shot(p, 'R02_certificados_historicos', 'Certificación · certificado histórico encontrado (refrendo)', 'Solicitante (refrendo)');
        await Promise.all([p.waitForNavigation(), p.click('button.boton[type=submit]')]);
        await shot(p, 'R03_refrendo_articulos', 'Datos de refrendo · artículos 13 y 14', 'Solicitante (refrendo)');
        await p.selectOption('#aplica_articulo_14', '1').catch(async () => p.check('#aplica_articulo_14'));
        await p.waitForTimeout(500);
        await p.selectOption('#inciso_articulo_14', '14.1').catch(() => {});
        await shot(p, 'R04_refrendo_articulo14', 'Datos de refrendo · artículo 14, inciso 14.1', 'Solicitante (refrendo)');
        await Promise.all([p.waitForNavigation(), p.click('button.boton[type=submit]')]);
        folioRef = sql(`select max(soli_id_solicitud) from solicitud s join persona pe on pe.pers_id_persona = s.soli_id_persona where pe.pers_curp = '${ref.curp}'`);
        await enviar(p, '/registro/formacion-academica', { nivel_origen: 'Licenciatura', clave_licenciatura_catalogo: ep('Licenciatura Ficticia en Administración'),
            numero_afiliacion: 'LAB0003', cuenta_con_posgrado: '1', nivel_ultimo_grado: 'Maestría', titulo_ultimo_grado: 'Administración',
            clave_posgrado_catalogo: ep('Maestría Ficticia en Dirección de Empresas') },
            { titulo_origen_archivo: pdf('titulo_lic_ref'), cedula_origen_archivo: pdf('cedula_lic_ref'), titulo_ultimo_grado_archivo: pdf('titulo_mae_ref'),
              cedula_ultimo_grado_archivo: pdf('cedula_mae_ref') }, '/registro/formacion-academica');
        await enviar(p, '/registro/formacion-academica/autorizar', { confirmacion_formacion: '1' }, {}, '/registro/formacion-academica');
        await shot(p, 'R05_documentos_articulo14', 'Documentación probatoria · documentos del artículo 14', 'Solicitante (refrendo)');
        await enviar(p, '/registro/documentos-probatorios', {}, { constancia_antiguedad_archivo: pdf('constancia_ref'), comprobante_pago_archivo: pdf('pago_ref'),
            solicitud_articulo_14_archivo: pdf('solicitud_art14'), constancia_articulo_14_archivo: pdf('constancia_art14') }, '/registro/documentos-probatorios');
        await enviar(p, '/registro/compromiso/guardar', { compromiso_aceptado: '1' }, {}, '/registro/compromiso');
        await enviar(p, '/registro/completado/confirmar', {}, {}, '/registro/completado');
        await shot(p, 'R06_refrendo_enviado', 'Finalización · refrendo enviado', 'Solicitante (refrendo)', 'Folio ' + folioRef);
        const acuse = await p.request.get(`${URL}/registro/acuse/${folioRef}`);
        fs.writeFileSync(path.join(DIR, 'R07_acuse_refrendo.pdf'), await acuse.body());
        indice.push({ archivo: 'R07_acuse_refrendo.pdf → R07_acuse_refrendo-1.png', pantalla: 'Acuse de recepción · refrendo artículo 14', perfil: 'Solicitante (refrendo)', ruta: `/registro/acuse/${folioRef}`, nota: '' });
        await p.goto(URL + '/registro/certificacion', { waitUntil: 'networkidle' });
        await p.fill('#numero_certificado_anterior', process.env.ANFECA_FOLIO_2 || '4002').catch(() => {});
        await p.click('button:has-text("Consultar")').catch(() => {});
        await p.waitForTimeout(1500);
        await shot(p, 'R08_segundo_certificado_caceca', 'Certificación · segundo certificado histórico (CACECA)', 'Solicitante (refrendo)');
    });

    } // fin de solicitantes
    if (SOLO) { folio = process.env.ANFECA_FOLIO; folioRef = process.env.ANFECA_FOLIO_REF; }
    // ======================= E. Coordinación nacional
    await paso('coordinación nacional', async () => {
        await salir(p);
        await entrar(p, 'coord.nacional@example.test', CRED['coord.nacional@example.test']);
        await p.goto(URL + '/coordinacion', { waitUntil: 'networkidle' }); await p.waitForSelector('.coord-tarjeta');
        await shot(p, 'N01_dashboard', 'Coordinación · inicio (tarjetas y distribuciones)', 'Coordinación nacional');
        await p.goto(URL + '/coordinacion/solicitudes', { waitUntil: 'networkidle' }); await p.waitForSelector('.coord-tabla tbody tr');
        await shot(p, 'N02_bandeja', 'Coordinación · bandeja de solicitudes', 'Coordinación nacional');
        for (const s of await p.$$('select')) {
            const etiquetas = await s.$$eval('option', (o) => o.map((x) => x.textContent.trim()));
            if (etiquetas.includes('Refrendo')) { await s.selectOption({ label: 'Refrendo' }); break; }
        }
        await p.waitForTimeout(2000);
        await shot(p, 'N03_bandeja_filtro_refrendo', 'Coordinación · bandeja filtrada (refrendo)', 'Coordinación nacional');
        await p.goto(`${URL}/coordinacion/solicitudes/${folio}`, { waitUntil: 'networkidle' });
        await shot(p, 'N04_expediente', 'Coordinación · detalle del expediente', 'Coordinación nacional', 'Folio ' + folio);
        await p.click('a[data-ver="comprobante_pago_archivo"]');
        await p.waitForTimeout(2500);
        await shot(p, 'N05_visor_documental', 'Coordinación · visor documental (comprobante de pago)', 'Coordinación nacional');
        await p.keyboard.press('Escape');
        await p.goto(URL + '/coordinacion/seguimiento', { waitUntil: 'networkidle' }); await p.waitForSelector('.coord-tabla');
        await shot(p, 'N06_seguimiento', 'Coordinación · seguimiento de registros', 'Coordinación nacional');
        const usuario = sql(`select usua_id_usuario from usuario where lower(usua_nombre) = '${sol.correo}'`);
        await p.goto(`${URL}/coordinacion/seguimiento/${usuario}`, { waitUntil: 'networkidle' });
        await shot(p, 'N07_seguimiento_detalle', 'Coordinación · seguimiento: etapas y avance de una persona', 'Coordinación nacional');
        await p.goto(URL + '/coordinacion/seguimiento?estado=borrador', { waitUntil: 'networkidle' });
        await shot(p, 'N08_seguimiento_borradores', 'Coordinación · seguimiento: solicitudes en borrador', 'Coordinación nacional');
    });

    // ======================= F. Coordinación regional (zona 7 ve la solicitud de primera vez; zona 6, la de refrendo)
    await paso('coordinación regional', async () => {
        await salir(p);
        await entrar(p, 'coord.zona7@example.test', CRED['coord.zona7@example.test']);
        await p.goto(URL + '/coordinacion', { waitUntil: 'networkidle' }); await p.waitForSelector('.coord-tarjeta');
        await shot(p, 'Z01_dashboard_zona7', 'Coordinación regional · inicio (zona 7)', 'Coordinación regional');
        await p.goto(URL + '/coordinacion/solicitudes', { waitUntil: 'networkidle' }); await p.waitForSelector('.coord-tabla');
        await shot(p, 'Z02_bandeja_zona7', 'Coordinación regional · bandeja (solo su zona)', 'Coordinación regional');
        await p.goto(`${URL}/coordinacion/solicitudes/${folio}`, { waitUntil: 'networkidle' });
        await shot(p, 'Z03_expediente_zona7', 'Coordinación regional · expediente de su zona', 'Coordinación regional');
        await p.goto(`${URL}/coordinacion/solicitudes/${folioRef}`, { waitUntil: 'networkidle' });
        await shot(p, 'Z04_fuera_de_zona', 'Coordinación regional · expediente de otra zona (no disponible)', 'Coordinación regional', 'Respuesta 404');
        await p.goto(URL + '/coordinacion/seguimiento', { waitUntil: 'networkidle' });
        await shot(p, 'Z05_seguimiento_zona7', 'Coordinación regional · seguimiento de su zona', 'Coordinación regional');
    });

    await nav.close();
    fs.writeFileSync(path.join(DIR, 'indice.json'), JSON.stringify({ indice, mensajes, fallas, folio, folioRef, solicitante: sol.correo, refrendo: process.env.ANFECA_CURP_REFRENDO || null }, null, 1));
    console.log(`\n${indice.length} capturas · ${mensajes.length} mensajes · ${fallas.length} fallas`);
    fallas.forEach((f) => console.log('  ' + f));
})().catch((e) => { console.error('ERROR', e); process.exit(2); });
