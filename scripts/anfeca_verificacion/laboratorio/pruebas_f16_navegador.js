// ANFECA · Fase 16 · Navegador (Chromium/Playwright, laboratorio, datos ficticios): Dictámenes (menú tras Evaluaciones, tarjetas,
// filtro, seis vistas previas, emisión bloqueada, sin errores de consola) y regresión visual de Seguimiento/Evaluaciones.
// Requiere el servidor de laboratorio con ANFECA_DICTAMENES_DEMO=true.
const { chromium } = require('playwright'); const { execSync } = require('child_process');
const BASE = 'http://127.0.0.1:8099'; const APP = '/tmp/claude-0/labc5'; const OUT = '/tmp/claude-0/c6/shots';
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | ${n}${d ? ' | ' + String(d).slice(0, 160) : ''}`); };
(async () => {
  execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore' });
  const b = await chromium.launch(); const p = await (await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-MX' })).newPage();
  const errores = []; const recursos = [];
  p.on('console', m => { if (m.type() === 'error') errores.push(m.text()); }); p.on('pageerror', e => errores.push('pageerror: ' + e.message));
  p.on('response', r => { if (r.status() >= 400 && /\/build\//.test(r.url())) recursos.push(r.status() + ' ' + r.url()); });
  await p.goto(BASE + '/coordinacion/dictamenes-demo');
  ok('F16-N01', 'Sin sesión se redirige al acceso (no se muestra Dictámenes)', /login|acceso/i.test(p.url()), p.url());
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', 'nacional@lab.invalid'); await p.fill('input[name=password]', 'LabUI#2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.goto(BASE + '/coordinacion');
  const items = await p.$$eval('.coord-menu-item', n => n.map(x => x.textContent.replace(/\s+/g, ' ').trim().replace(/^\S+\s/, '')));
  const i = items.indexOf('Evaluaciones');
  ok('F16-N02', 'Menú: «Dictámenes» inmediatamente después de Evaluaciones, una sola vez', i >= 0 && items[i + 1] === 'Dictámenes' && items.filter(x => x === 'Dictámenes').length === 1, items.join('|'));
  await p.click('.coord-menu-item:has-text("Dictámenes")'); await p.waitForSelector('.dic-demo');
  ok('F16-N03', 'La interfaz Vue de Dictámenes se monta (sin «Cargando…»)', !(await p.innerText('#vue-dictamenes-demo')).includes('Cargando dictámenes'));
  ok('F16-N04', 'Aviso de datos ficticios y emisión bloqueada visibles', (await p.innerText('.dic-aviso')).includes('datos ficticios') && await p.$eval('.dic-demo > button[disabled]', e => e.textContent.includes('Emitir dictamen')));
  const tarjetas = await p.$$eval('.dic-tarjetas button', n => n.map(x => x.innerText.replace(/\s+/g, ' ').trim()));
  ok('F16-N05', 'Tarjetas: Favorable 3, No favorable 2, Improcedencia 1', tarjetas.join('|') === 'Favorable 3|No favorable 2|Improcedencia 1', tarjetas.join('|'));
  ok('F16-N06', 'Seis formatos en la tabla', (await p.$$('.dic-tabla tbody tr')).length === 6);
  await p.click('.dic-tarjetas button:has-text("No favorable")');
  ok('F16-N07', 'El filtro por tarjeta deja DIC-02 y DIC-05', (await p.$$eval('.dic-tabla tbody tr td:first-child', n => n.map(x => x.textContent.trim()))).join() === 'DIC-02,DIC-05');
  await p.selectOption('.dic-panel select', ''); 
  ok('F16-N08', 'El selector «Todos» restablece los seis formatos', (await p.$$('.dic-tabla tbody tr')).length === 6);
  let vistas = 0;
  for (const f of ['DIC-01', 'DIC-02', 'DIC-03', 'DIC-04', 'DIC-05', 'DIC-06']) {
    await p.click(`.dic-tabla tr:has(td:text-is("${f}")) button`); await p.waitForSelector('iframe');
    const src = await p.getAttribute('iframe', 'src'); const r = await p.request.get(src);
    if (r.status() === 200 && (await r.body()).subarray(0, 5).toString() === '%PDF-' && src.includes(f)) vistas++;
  }
  ok('F16-N09', 'Las seis vistas previas apuntan a un PDF válido', vistas === 6, vistas + '/6');
  await p.screenshot({ path: OUT + '/F16_dictamenes.png' });
  await p.waitForTimeout(900);   // hallazgo 02: el visor queda a la vista inmediatamente (sobre la tabla), con altura útil y botón Cerrar
  const g = await p.evaluate(() => { const i = document.querySelector('.dic-visor iframe'), t = document.querySelector('.dic-tabla'), c = document.querySelector('.dic-barra button'); const r = i.getBoundingClientRect(); return { top: r.top, h: r.height, vh: innerHeight, antes: !!(i.compareDocumentPosition(t) & Node.DOCUMENT_POSITION_FOLLOWING), cerrar: c && c.textContent.trim() === 'Cerrar' && c.getBoundingClientRect().top >= 0 && c.getBoundingClientRect().bottom <= innerHeight }; });
  ok('F16-N09b', 'Ver PDF: el visor aparece sobre la tabla, dentro de la ventana (sin desplazarse hasta el final), con altura útil ≥ 520 px y botón Cerrar visible', g.antes && g.top >= 0 && g.top < g.vh * 0.5 && g.h >= 520 && g.cerrar, JSON.stringify(g));
  await p.click('.dic-barra button'); ok('F16-N10', 'La vista previa se cierra', (await p.$$('iframe')).length === 0);
  await p.goto(BASE + '/coordinacion/evaluaciones'); await p.waitForSelector('.ev-tabla');
  ok('F16-N11', 'Regresión: Evaluaciones sigue montando con la capa homologada (OBS-04)', await p.$('table.ev-tabla.coord-tabla') !== null);
  await p.goto(BASE + '/coordinacion/seguimiento'); await p.waitForSelector('.coord-bandeja .coord-tabla tbody tr');
  ok('F16-N12', 'Regresión: Seguimiento muestra «Estado de solicitud» (OBS-01)', (await p.$$eval('.coord-tabla thead th', n => n.map(x => x.textContent.trim()))).includes('Estado de solicitud'));
  ok('F16-N13', 'Recursos de public/build sin respuestas ≥ 400', recursos.length === 0, recursos.join(' | '));
  ok('F16-N90', 'Sin errores de consola ni excepciones de página', errores.length === 0, errores.join(' | '));
  await b.close(); const f = res.filter(x => !x).length; console.log(`\nTOTAL ${res.length} · FALLAS ${f}`); process.exit(f ? 1 : 0);
})();
