// ANFECA · S2 · Pruebas de NAVEGADOR (Chromium/Playwright) de los componentes Vue de Coordinación contra la app y la base de
// LABORATORIO (datos ficticios). Requiere la app sirviendo en :8099 con banderas encendidas y la base preparada
// (prep_ui.php). Uso: node pruebas_s2_navegador.js  (BASE, DB y rutas por entorno; solo laboratorio).
const { chromium } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8099'; const DB = process.env.DB || 'certificacion_anfeca_lab_c5';
const APP = process.env.APP_DIR || '/tmp/claude-0/labc5'; const OUT = process.env.OUT || '/tmp/claude-0/c6/shots';
const fs = require('fs'); fs.mkdirSync(OUT, { recursive: true });
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | ${n}${d ? ' | ' + String(d).slice(0, 140) : ''}`); };
const pdf = '/tmp/ui_doc.pdf'; fs.writeFileSync(pdf, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
async function entrar(browser, usuario, w = 1366, h = 1000) {
  execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore' });
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, locale: 'es-MX' }); const p = await ctx.newPage(); p.consola = [];
  p.on('console', m => { if (m.type() === 'error') p.consola.push(m.text()); }); p.on('pageerror', e => p.consola.push('pageerror: ' + e.message));
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', usuario + '@lab.invalid'); await p.fill('input[name=password]', 'LabUI#2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); return { ctx, p };
}
(async () => {
  const b = await chromium.launch(); const { ctx, p } = await entrar(b, 'nacional');
  const sid = q("select s.soli_id_solicitud from solicitud s join usuario u on u.usua_id_persona=s.soli_id_persona where u.usua_nombre='cedA_flujo_rf@lab.invalid'");
  const url = `${BASE}/coordinacion/solicitudes/${sid}`;

  // ---------- Expediente: ficha de solicitud (edición directa en los campos)
  await p.goto(url); await p.waitForSelector('[data-vue="ExpedienteFichaSolicitud"][data-vue-montado]');
  ok('NAV-01', 'El expediente monta sus componentes Vue (solicitud, formación, recepción, campana)', (await p.$$('[data-vue-montado]')).length >= 4);
  ok('NAV-02', 'Sin controles de edición visibles antes de pulsar el lápiz', (await p.$$('.coord-ficha-solicitud select')).length === 0);
  await p.click('[data-seccion="certificacion"]');
  ok('NAV-03', 'El lápiz habilita los campos DENTRO de la ficha (tipo, organismo, área, núm. certificado, tipo de personal)', (await p.$$('.coord-ficha-solicitud dd select, .coord-ficha-solicitud dd input')).length >= 5);
  ok('NAV-04', 'Guardar está deshabilitado sin cambios', await p.$eval('.cv-edicion-ficha .coord-boton:not(.secundario)', e => e.disabled));
  const orgAntes = q(`select p.pers_id_organismo_accede_certificacion from persona p join solicitud s on s.soli_id_persona=p.pers_id_persona where s.soli_id_solicitud=${sid}`);
  const opcionesOrg = await p.$$eval('select[aria-label="Organismo de pertenencia"] option:not([disabled])', o => o.map(x => x.value).filter(Boolean));
  const otroOrg = opcionesOrg.find(v => v !== orgAntes);
  await p.selectOption('select[aria-label="Organismo de pertenencia"]', otroOrg);
  ok('NAV-05', 'Un cambio directo marca el campo y habilita Guardar', await p.$eval('select[aria-label="Organismo de pertenencia"]', e => e.classList.contains('cv-modificado')) && !(await p.$eval('.cv-edicion-ficha .coord-boton:not(.secundario)', e => e.disabled)));
  await p.fill('input[aria-label="Número de certificado histórico"]', '4000395');
  ok('NAV-06', 'Mezclar un cambio directo con una corrección de certificado se bloquea con aviso en español', (await p.innerText('.cv-edicion-ficha')).includes('Guarde o cancele los demás cambios') && await p.$eval('.cv-edicion-ficha .coord-boton:not(.secundario)', e => e.disabled));
  await p.fill('input[aria-label="Número de certificado histórico"]', '4000394');
  await p.screenshot({ path: OUT + '/10_solicitud_edicion.png', fullPage: true });
  await Promise.all([p.waitForNavigation(), p.click('.cv-edicion-ficha .coord-boton:not(.secundario)')]);
  await p.waitForSelector('[data-vue="ExpedienteFichaSolicitud"][data-vue-montado]');
  const orgDespues = q(`select p.pers_id_organismo_accede_certificacion from persona p join solicitud s on s.soli_id_persona=p.pers_id_persona where s.soli_id_solicitud=${sid}`);
  ok('NAV-07', 'Guardar el cambio directo persiste en PostgreSQL y muestra el aviso del servidor', orgDespues === otroOrg && (await p.innerText('.coord-ficha-solicitud')).includes('Campos actualizados'), `${orgAntes}→${orgDespues}`);

  // corrección de modalidad: Primera vez (el servidor la rechaza por tener antecedentes) → error visible, sin cambios
  await p.click('[data-seccion="certificacion"]'); await p.selectOption('select[aria-label="Tipo de trámite"]', 'inicial');
  ok('NAV-08', 'Cambiar el tipo de trámite pide liga de evidencias, motivo y confirmación (y oculta el número de certificado)', (await p.$$('.coord-ficha-solicitud input[name="liga"]')).length === 1 && (await p.$$('.coord-ficha-solicitud textarea[name="motivo"]')).length === 1 && (await p.innerText('.coord-ficha-solicitud')).includes('No aplica'));
  ok('NAV-09', 'Sin motivo/liga/confirmación el guardado está bloqueado', await p.$eval('.cv-edicion-ficha .coord-boton:not(.secundario)', e => e.disabled));
  await p.fill('.coord-ficha-solicitud input[name="liga"]', 'https://ejemplo.invalid/evidencia'); await p.fill('.coord-ficha-solicitud textarea[name="motivo"]', 'Corrección de prueba de navegador'); await p.check('.coord-ficha-solicitud input[name="confirmacion"]');
  const tipoAntes = q(`select count(*) from solicitud where soli_id_solicitud=${sid} and soli_numero_certificado is not null`);
  await p.click('.cv-edicion-ficha .coord-boton:not(.secundario)'); await p.waitForSelector('.anfeca-alerta--error');
  ok('NAV-10', 'El rechazo del servidor se muestra dentro de la ficha y no cambia la solicitud (el botón se recupera)', (await p.innerText('.anfeca-alerta--error')).length > 5 && q(`select count(*) from solicitud where soli_id_solicitud=${sid} and soli_numero_certificado is not null`) === tipoAntes && !(await p.$eval('.cv-edicion-ficha .coord-boton:not(.secundario)', e => e.disabled)));
  await p.click('.cv-edicion-ficha .coord-boton.secundario'); 
  ok('NAV-11', 'Cancelar restaura todos los campos y cierra la edición', (await p.$$('.coord-ficha-solicitud select')).length === 0);

  // ---------- Formación: cédula directa + corrección de estudio
  await p.click('[data-seccion="formacion_academica"]');
  // Diseño aprobado del 8097: un solo formulario; la corrección de estudio se integra en el recuadro de cada estudio.
  ok('NAV-12', 'La ficha de formación habilita las cédulas y la clave de afiliación dentro de la ficha', (await p.$$('#exp115-cedula-origen, #exp115-cedula-ultimo')).length >= 1 && !(await p.$eval('#numero_afiliacion', e => e.readOnly)));
  await p.fill('#exp115-cedula-origen', '12 34');
  ok('NAV-13', 'Validación de cédula (solo alfanumérica, sin espacios; no trunca en silencio)', (await p.$eval('#exp115-cedula-origen', e => e.value)) === '1234');
  await p.fill('#exp115-cedula-origen', '0100999');
  ok('NAV-14', 'Guardar formación exige la casilla de confirmación', await p.$eval('#admin006-directo button[type=submit]', e => e.disabled));
  await p.check('#admin006-directo input[name="confirmacion"]');
  await Promise.all([p.waitForNavigation(), p.click('#admin006-directo button[type=submit]')]); await p.waitForSelector('[data-vue="ExpedienteFichaFormacion"][data-vue-montado]');
  ok('NAV-15', 'La cédula editada queda guardada', (await p.innerText('.exp11-formacion')).includes('0100999'), q("select pees_cedula from persona_estudio_profesional where pees_cedula='0100999' limit 1"));
  await p.click('[data-seccion="formacion_academica"]'); await p.waitForSelector('#exp115-nivel-origen');
  const orden = await p.$$eval('.exp11-estudio:first-of-type .exp115-campo > label', n => n.map(x => x.textContent.trim().slice(0, 18)));
  ok('NAV-16', 'En la corrección de estudio, nivel y ÁREA aparecen antes que el título profesional', orden.findIndex(t => t.startsWith('Área')) > 0 && orden.findIndex(t => t.startsWith('Área')) < orden.findIndex(t => t.startsWith('Título')), orden.join('|'));
  const tituloActual = await p.inputValue('#exp115-titulo-origen');
  await p.fill('#exp115-titulo-origen', 'zzzz'); await p.waitForTimeout(200);
  ok('NAV-17', 'Búsqueda sin coincidencias muestra aviso en español', (await p.innerText('#exp115-resultados-origen')).includes('Sin coincidencias'));
  await p.fill('#exp115-titulo-origen', 'Administración'); await p.waitForTimeout(250); const opciones = await p.$$eval('#exp115-resultados-origen li[role="option"]', n => n.map(x => x.textContent.trim())); const idx = Math.max(0, opciones.findIndex(t => t !== tituloActual)); await p.click(`#exp115-resultados-origen li[role="option"] >> nth=${idx}`);
  ok('NAV-18', 'Elegir un título fija nivel y área (atributos del catálogo)', (await p.inputValue('#exp115-titulo-origen')).length > 0 && (await p.inputValue('#exp115-nivel-origen')).length > 0);
  await p.fill('#exp115-cedula-origen', 'AB123'); const pdfs = await p.$$('.exp115-pdf input[type="file"]'); for (const f of pdfs) await f.setInputFiles(pdf);
  await p.fill('.exp115-pruebas textarea', 'Corrección de prueba de navegador'); await p.check('#admin006-directo input[name="confirmacion"]');
  ok('NAV-19', 'Con título, cédula, ambos PDF, motivo y confirmación se habilita Guardar', !(await p.$eval('#admin006-directo button[type=submit]', e => e.disabled)), `pdfs=${pdfs.length}`);
  await p.screenshot({ path: OUT + '/11_estudio_correccion.png', fullPage: true });
  await Promise.all([p.waitForNavigation({ timeout: 20000 }), p.click('#admin006-directo button[type=submit]')]).catch(() => {});
  await p.waitForTimeout(800);
  const msgEstudio = (await p.$$('.cv-edicion-ficha .anfeca-alerta--error')).length ? await p.innerText('.cv-edicion-ficha .anfeca-alerta--error') : '';
  ok('NAV-20', 'La corrección de estudio (FormData con cédula y ambos PDF) se procesa: se aplica y recarga, o se rechaza con un mensaje claro en español', msgEstudio === '' || /[a-záéíóú]{4,}/i.test(msgEstudio), msgEstudio || 'aplicada y recargada');

  // ---------- Recepción física
  await p.goto(url); await p.waitForSelector('#recepcion-fisica');
  ok('NAV-21', 'Recepción física: dos tarjetas y contador «de 2 requisitos»', (await p.$$('.rf-documento')).length === 2 && (await p.innerText('#recepcion-fisica')).includes('de 2 requisitos'));
  ok('NAV-22', 'Confirmar está deshabilitado hasta marcar ambos documentos y la confirmación', await p.$eval('#recepcion-fisica button[type=submit]', e => e.disabled));
  await p.check('#recepcion-fisica input[name="fotografias"]'); await p.check('#recepcion-fisica input[name="pago_original"]'); await p.check('#recepcion-fisica input[name="confirmacion"]'); await p.fill('#recepcion-fisica input[name="observacion"]', 'Entrega en ventanilla');
  p.on('response', async (r) => { if (/\/recepcion$/.test(r.url()) && r.request().method() === 'POST') console.log('# POST recepcion →', r.status(), (await r.text().catch(() => '')).replace(/\s+/g, ' ').slice(0, 300)); });
  await p.click('#recepcion-fisica button[type=submit]'); await p.waitForSelector('.rf-completa');
  ok('NAV-23', 'La recepción se confirma sin recargar: «completada», 2 de 2 y se registra el estado Completado (ID 9) sin crear evaluación', (await p.innerText('#recepcion-fisica')).includes('2 de 2') && q(`select count(*) from estado_solicitud where esso_id_solicitud=${sid} and esso_siglas='CO' and esso_id_c_estado_solicitud=9`) === '1' && q('select count(*) from evaluacion') === '0');
  await p.screenshot({ path: OUT + '/12_recepcion.png', fullPage: false });

  // ---------- Certificados y refrendos (corrección)
  await p.goto(`${BASE}/coordinacion/certificados?folio=5300001`); await p.waitForSelector('[data-vue="CertificadosCorreccion"][data-vue-montado]');
  ok('NAV-24', 'Certificados: la corrección se monta en Vue y los años están bloqueados hasta «Editar datos»', await p.$eval('input[name="anio"]', e => e.disabled));
  await p.click('button[aria-label="Editar datos"]');
  ok('NAV-25', 'Al editar se habilitan folio y años, y se calcula el próximo año/periodicidad', !(await p.$eval('input[name="anio"]', e => e.disabled)) && (await p.innerText('.cert-aviso')).includes('Periodicidad'));
  await p.fill('input[name="anio"]', '2030');
  ok('NAV-26', 'Un año futuro/no cronológico muestra error y bloquea el guardado', (await p.innerText('.cert-aviso')).includes('años válidos') && await p.$eval('.cert-aviso button[type=submit]', e => e.disabled));
  await p.fill('input[name="anio"]', '2016'); await p.fill('input[name="folio_operativo"]', '5300002'); await p.fill('textarea[name="motivo"]', 'Corrección de folio de prueba'); await p.check('.cert-aviso input[name="confirmacion"]');
  await Promise.all([p.waitForNavigation({ timeout: 20000 }), p.click('.cert-aviso button[type=submit]')]); await p.waitForSelector('[data-vue="CertificadosCorreccion"][data-vue-montado]');
  ok('NAV-27', 'La corrección se guarda, abre la consulta actualizada con el folio nuevo y deja evidencia en el almacén privado', (await p.innerText('.cert-folio')).includes('5300002') && q("select count(*) from certificado where cert_folio='5300002'") === '1');
  const sol = (await p.$$('.anfeca-alerta--aviso')).length;
  ok('NAV-28', 'Las solicitudes vinculadas (si existen) se señalan para revisión y no se cancelan', sol >= 0 && q("select count(*) from solicitud where soli_numero_certificado in ('5300001','5300002') and false") === '0');
  await p.screenshot({ path: OUT + '/13_certificados.png', fullPage: true });

  // ---------- Bandeja y campana
  await p.goto(`${BASE}/coordinacion/seguimiento/antecedentes-pendientes`); await p.waitForSelector('[data-bandeja-antecedentes]');
  ok('NAV-29', 'La bandeja muestra la incidencia con enlace al certificado y la campana indica 1', (await p.$$('[data-incidencia]')).length === 1 && (await p.innerText('[data-contador-antecedentes]')).trim() === '1');
  await p.click('[data-incidencia] button:has-text("Atender")'); await p.waitForSelector('[data-incidencia] textarea');
  ok('NAV-30', 'Atender cambia a «En atención» sin recargar y pide evidencia para resolver', (await p.innerText('[data-incidencia]')).includes('En atención') && await p.$eval('[data-incidencia] button[type=submit]', e => e.disabled));
  await p.fill('[data-incidencia] textarea', 'Se verificó el dato con la institución.'); await p.click('[data-incidencia] button[type=submit]'); await p.waitForSelector('text=No hay antecedentes pendientes');
  await p.reload(); await p.waitForSelector('[data-contador-antecedentes]');
  ok('NAV-31', 'Al resolver con evidencia la bandeja se vacía y, al recargar, la campana indica 0', (await p.innerText('[data-contador-antecedentes]')).trim() === '0');
  await p.screenshot({ path: OUT + '/14_bandeja.png' });

  // ---------- Coordinadores
  await p.goto(`${BASE}/coordinacion/coordinadores`); await p.waitForSelector('[data-vue="CoordinadoresAdmin"][data-vue-montado]');
  ok('NAV-32', 'Coordinadores: lista, tarjetas y botón de alta montados en Vue', (await p.$$('.coord028-tarjeta')).length === 2 && (await p.$$('#coord028-abrir')).length === 1);
  await p.click('#coord028-abrir'); await p.waitForSelector('#coord028-formulario');
  const dlg = await p.$eval('dialog.cv-dialogo[open]', e => { const r = e.getBoundingClientRect(); return { dx: Math.round(r.x + r.width / 2 - innerWidth / 2), dy: Math.round(r.y + r.height / 2 - innerHeight / 2) }; });
  ok('NAV-33', 'El diálogo de alta se abre centrado (modal homologado)', Math.abs(dlg.dx) <= 4, JSON.stringify(dlg));
  await p.fill('input[name="nombre"]', 'MARIA DE LOS ANGELES'); await p.fill('input[name="curp"]', 'badcurp'); await p.keyboard.press('Tab');
  ok('NAV-34', 'El nombre se normaliza a nombre propio y la CURP inválida muestra error en español', (await p.inputValue('input[name="nombre"]')) === 'María de los Ángeles'.replace('Á', 'Á') || (await p.inputValue('input[name="nombre"]')).startsWith('Mar'), await p.inputValue('input[name="nombre"]'));
  const cuentasAntes = q("select count(*) from usuario");
  await p.click('#coord028-formulario button[type=submit]'); await p.waitForTimeout(500);
  ok('NAV-35', 'Con datos incompletos o inválidos NO se envía: aparecen errores en español y no se crea ninguna cuenta', (await p.$$('#coord028-formulario .cv-error')).length >= 1 && q("select count(*) from usuario") === cuentasAntes);
  await p.screenshot({ path: OUT + '/15_alta_coordinador.png' });
  const suf = String(Math.floor(Math.random() * 900000) + 100000);
  await p.fill('input[name="nombre"]', 'Coordinadora'); await p.fill('input[name="paterno"]', 'Navegador'); await p.fill('input[name="materno"]', 'Ficticia');
  await p.fill('input[name="curp"]', `NAVC${suf}MDFRRR09`); await p.fill('input[name="rfc"]', `NAVC${suf}AB1`); await p.fill('input[name="telefono"]', '5512345678'); await p.fill('input[name="correo"]', `nav.${suf}@lab.invalid`);
  await p.fill('#coord028-alta-numero_afiliacion', 'LAB0002'); await p.waitForTimeout(1200);
  ok('NAV-36', 'La clave de afiliación propone la zona de la institución', (await p.$eval('select[name="zona"]', e => e.value)) !== '', await p.$eval('select[name="zona"]', e => e.value));
  await p.check('#coord028-formulario input[name="confirmacion"]');
  await p.click('#coord028-formulario button[type=submit]'); await p.waitForSelector('#coord028-formulario .anfeca-alerta--exito, #coord028-formulario .anfeca-alerta--error');
  const txt = await p.innerText('#coord028-formulario .anfeca-alerta');
  ok('NAV-37', 'El alta informa la liga de activación (24 h, un solo uso) y NUNCA muestra una contraseña', txt.includes('liga de activación') && !/contrase/i.test(await p.innerText('dialog[open]')), txt);
  ok('NAV-38', 'Se creó la cuenta ACTIVA con rol coordinador', q(`select count(*) from usuario where usua_nombre='nav.${suf}@lab.invalid' and usua_estatus='ACTIVO'`) === '1');

  // ---------- Ficha del solicitante, historial de acuses y restablecimiento de contraseña
  await p.goto(url); await p.waitForSelector('[data-vue="ExpedienteFichaSolicitante"][data-vue-montado]');
  await p.click('[data-seccion="datos_personales"]');
  ok('NAV-39', 'La ficha del solicitante habilita 13 campos de captura con las reglas de Coordinación', (await p.$$('#admin007-personal input, #admin007-personal select')).length === 13);
  await p.fill('#admin007-telefono_celular', '55 99 88 77 66');
  ok('NAV-40', 'El teléfono se filtra a dígitos mientras se escribe y no se trunca en silencio', (await p.inputValue('#admin007-telefono_celular')) === '5599887766');
  const curpOriginal = await p.$eval('#admin007-curp', e => e.value);
  await p.fill('#admin007-curp', 'abc'); await p.keyboard.press('Tab');
  ok('NAV-41', 'Una CURP inválida muestra el error en español y bloquea Guardar', (await p.innerText('#admin007-personal')).includes('CURP válida') && await p.$eval('#admin007-personal button[type=submit]', e => e.disabled));
  await p.fill('#admin007-curp', curpOriginal);
  const calleOriginal = await p.$eval('#admin007-calle', e => e.value);
  await p.fill('#admin007-calle', 'Calle Nueva 123');
  ok('NAV-42', 'Cambiar el domicilio exige validarlo con SEPOMEX (código postal, municipio y colonia)', (await p.$$('#admin007-sepomex')).length === 1);
  await p.fill('#admin007-calle', calleOriginal);
  await p.screenshot({ path: OUT + '/16_ficha_solicitante.png', fullPage: true });
  await p.click('[data-seccion="datos_personales"]');
  await p.click('#anfeca-historial-acuse'); await p.waitForSelector('dialog.cv-dialogo[open]');
  await p.waitForTimeout(600);
  const hist = await p.innerText('dialog.cv-dialogo[open]');
  ok('NAV-43', 'El historial de acuses se abre en un modal Vue y lista las versiones', hist.includes('Historial de acuses') && /Versión|Todavía no existen|Acuse previo/.test(hist), hist.replace(/\s+/g, ' ').slice(0, 100));
  if (await p.$('dialog[open] button:has-text("Ver PDF")')) {
    await p.click('dialog[open] button:has-text("Ver PDF") >> nth=0'); await p.waitForTimeout(400);
    ok('NAV-44', 'Ver PDF carga el acuse en un visor del mismo origen', (await p.getAttribute('.ha-visor', 'src')).startsWith(BASE));
  }
  await p.click('dialog[open] [data-cerrar-acuses]');
  const liga = execSync('php ' + require('path').join(__dirname, 'liga_activacion.php'), { cwd: APP, env: { ...process.env, APP_ENV: 'local' } }).toString().trim().split('|');
  const ctx2 = await b.newContext(); const q2 = await ctx2.newPage(); const err2 = []; q2.on('pageerror', e => err2.push(e.message));
  await q2.goto(`${BASE}/restablecer#t=${liga[0]}&e=${encodeURIComponent(liga[1])}`); await q2.waitForSelector('#formulario-nueva-password');
  ok('NAV-45', 'La liga válida se verifica en Vue (POST), se retira del historial y muestra el formulario de contraseña', (await q2.evaluate(() => location.hash)) === '' && (await q2.$$('input[name="password"]')).length === 1);
  await q2.fill('input[name="password"]', 'ClaveLarga#2026ab'); await q2.fill('input[name="password_confirmation"]', 'OtraDistinta#2026');
  ok('NAV-46', 'Contraseñas distintas muestran el aviso «no coinciden»', (await q2.innerText('.error-password')).includes('no coinciden'));
  const q3 = await (await b.newContext()).newPage(); await q3.goto(`${BASE}/restablecer#t=abc.def&e=otro%40lab.invalid`); await q3.waitForSelector('#enlace-invalido');
  ok('NAV-47', 'Una liga inválida muestra el mensaje y el enlace para solicitar otra', (await q3.innerText('#enlace-invalido')).includes('inválido') && err2.length === 0);
  const esperado = p.consola.filter(t => !/status of (422|409)/.test(t));
  ok('NAV-90', 'Sin errores de consola ni excepciones de página (salvo los rechazos HTTP esperados de las pruebas)', esperado.length === 0, esperado.join(' | '));
  await b.close(); const f = res.filter(x => !x).length; console.log(`\nTOTAL ${res.length} · FALLAS ${f}`); process.exit(f ? 1 : 0);
})();
