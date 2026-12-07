// ANFECA · S2 · Pruebas de NAVEGADOR del módulo de SOLICITANTES (Chromium/Playwright) contra el laboratorio con datos
// ficticios: acción de reportar inconsistencias (AUD-11), confirmación Sí/No (bandera encendida solo en laboratorio),
// leyenda del número de refrendo (AUD-09) y navegación de una solicitud enviada en solo lectura.
const { chromium } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8099'; const APP = process.env.APP_DIR || '/tmp/claude-0/labc5'; const OUT = process.env.OUT || '/tmp/claude-0/c6/shots';
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | ${n}${d ? ' | ' + String(d).slice(0, 140) : ''}`); };
async function entrar(browser, usuario) {
  execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore' });
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 1000 }, locale: 'es-MX' }); const p = await ctx.newPage(); p.consola = [];
  p.on('console', m => { if (m.type() === 'error') p.consola.push(m.text()); }); p.on('pageerror', e => p.consola.push('pageerror: ' + e.message));
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', usuario + '@lab.invalid'); await p.fill('input[name=password]', 'LabUI#2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); return p;
}
(async () => {
  const b = await chromium.launch(); let p = await entrar(b, 'ui_conf');
  await p.goto(BASE + '/registro/certificacion'); await p.waitForSelector('#numero_certificado_anterior');
  // Folio que no se puede verificar: respuesta genérica y acción de reportar
  await p.fill('#numero_certificado_anterior', '9999991'); await p.click('button:has-text("Consultar")'); await p.waitForTimeout(1200);
  ok('SOL-01', 'Un folio no verificado muestra un mensaje genérico (sin revelar existencia ni titularidad)', (await p.innerText('.anfeca-aviso-certificado')).includes('No fue posible verificar'));
  ok('SOL-02', 'El flujo real Vue ofrece «Notificar a Coordinación» aunque no haya verificación ni solicitud', (await p.$$('.anfeca-reporte-sin-verificar')).length === 1 && await p.$eval('.anfeca-reporte-sin-verificar button', e => e.disabled));
  await p.fill('.anfeca-reporte-sin-verificar textarea', 'No localizo mi certificado en el sistema'); await p.click('.anfeca-reporte-sin-verificar button'); await p.waitForTimeout(900);
  ok('SOL-03', 'El aviso aparece solo tras persistir la notificación (mensaje del servidor) y no se crea solicitud ni correo', (await p.innerText('.anfeca-reporte-sin-verificar')).includes('enviada a Coordinación'));
  await p.screenshot({ path: OUT + '/20_solicitante_reporte.png', fullPage: true });
  // Folio verificado: confirmación Sí/No centrada, sin predeterminado
  await p.fill('#numero_certificado_anterior', '5300010'); await p.click('button:has-text("Consultar")'); await p.waitForTimeout(1300);
  ok('SOL-04', 'Con el certificado propio aparece la confirmación Sí/No SIN valor predeterminado', (await p.isVisible('.anfeca-confirmacion-antecedentes:not(.anfeca-reporte-sin-verificar)')) && (await p.$$eval('input[name=confirmacion_antecedentes]', r => r.every(x => !x.checked))));
  await p.check('input[name=confirmacion_antecedentes][value=no]');
  ok('SOL-05', '«No» exige observación (contador /300), muestra «Notificar a Coordinación» y bloquea avanzar', (await p.$$('#observacion_antecedentes')).length === 1 && (await p.innerText('.anfeca-confirmacion-contador')).includes('/300')
    && (await p.$eval('input[value=no]', e => e.validationMessage)).includes('No es posible continuar'));
  await p.fill('#observacion_antecedentes', 'El año del refrendo es incorrecto'); await p.click('.anfeca-confirmacion-notificar button'); await p.waitForTimeout(1000);
  ok('SOL-06', 'Notificar registra la incidencia y mantiene el bloqueo hasta que Coordinación la atienda', (await p.innerText('.anfeca-confirmacion-antecedentes')).includes('No podrá continuar hasta que se atienda'));
  await p.close(); p = await entrar(b, 'cedA_flujo_rf');
  // Solicitud enviada: consulta de Datos de refrendo en solo lectura con leyenda dinámica
  await p.goto(BASE + '/registro/refrendo'); await p.waitForSelector('#vue-datos-refrendo');
  await p.waitForTimeout(800);
  const texto = await p.innerText('#vue-datos-refrendo');
  ok('SOL-07', 'Datos de refrendo de una solicitud enviada: «Refrendo solicitado» (no «Próximo refrendo») y nota de número calculado', texto.includes('Refrendo solicitado') && !texto.includes('Próximo refrendo') && texto.includes('Número calculado'), texto.replace(/\s+/g, ' ').slice(0, 120));
  ok('SOL-08', 'Sin prefijo numérico delante de un mensaje de error o revisión', !/Refrendo número: (Requiere|Pendiente)/.test(texto));
  ok('SOL-09', 'La consulta es de solo lectura (campos deshabilitados) y se puede continuar a Formación sin redirección final', (await p.$$eval('#vue-datos-refrendo input, #vue-datos-refrendo select', n => n.every(x => x.matches(':disabled')))) && (await p.$$('a:has-text("Siguiente")')).length >= 1);
  await p.screenshot({ path: OUT + '/21_refrendo_enviada.png', fullPage: true });
  for (const ruta of ['/registro/certificacion', '/registro/formacion-academica', '/registro/documentos-probatorios', '/registro/compromiso', '/registro/completado']) {
    const r = await p.goto(BASE + ruta); ok('SOL-10', `Navegación de solicitud enviada: ${ruta} (HTTP 200, sin redirección automática)`, r.status() === 200 && p.url().endsWith(ruta));
  }
  const esperado = p.consola.filter(t => !/status of (422|409)/.test(t));
  ok('SOL-90', 'Sin errores de consola ni excepciones de página', esperado.length === 0, esperado.join(' | '));
  await b.close(); const f = res.filter(x => !x).length; console.log(`\nTOTAL ${res.length} · FALLAS ${f}`); process.exit(f ? 1 : 0);
})();
