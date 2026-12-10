// ANFECA · Fase 14 · Pruebas de NAVEGADOR (Chromium/Playwright, laboratorio, datos ficticios): menú, Evaluaciones, bandeja y visor.
const { chromium } = require('playwright'); const { execSync } = require('child_process');
const BASE = 'http://127.0.0.1:8099'; const APP = '/tmp/claude-0/labc5'; const OUT = '/tmp/claude-0/c6/shots';
const DB = 'certificacion_anfeca_lab_c5';
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | ${n}${d ? ' | ' + String(d).slice(0, 160) : ''}`); };
(async () => {
  execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore' });
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-MX', deviceScaleFactor: 1 }); const p = await ctx.newPage();
  const errores = []; p.on('console', m => { if (m.type() === 'error') errores.push(m.text()); }); p.on('pageerror', e => errores.push('pageerror: ' + e.message));
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', 'nacional@lab.invalid'); await p.fill('input[name=password]', 'LabUI#2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.goto(BASE + '/coordinacion');
  // ---------- H-01 / H-02 menú
  const items = await p.$$eval('.coord-menu-item', n => n.map(x => x.textContent.replace(/\s+/g, ' ').trim()));
  ok('F14-N01', 'Menú: exactamente 7 opciones (con Reportes, Fase 18), sin «Pendiente» ni las 7 opciones retiradas', items.length === 7 && items.join('|').includes('Reportes') && !items.join('|').includes('Pendiente') && !/Expedientes|Nuevo registro|Actas|Historial|Configuración/.test(items.join('|')), items.join(' | '));
  const aside = await p.$eval('.coord-menu', e => e.getBoundingClientRect().width);
  ok('F14-N02', 'Menú ampliado (≥ 280 px) y textos completos sin recortes ni desplazamiento horizontal', aside >= 280 && await p.$$eval('.coord-menu-item', n => n.every(x => x.scrollWidth <= x.clientWidth + 1)) && await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), `ancho=${Math.round(aside)}`);
  await p.screenshot({ path: OUT + '/30_menu_despues.png', fullPage: false });
  // ---------- H-12 bandeja con tres estados
  await p.goto(BASE + '/coordinacion/solicitudes'); await p.waitForSelector('.coord-bandeja .coord-tabla tbody tr');
  const opts = await p.$$eval('select option', n => n.map(x => x.textContent.trim()));
  ok('F14-N03', 'Filtro Estado de la bandeja: En borrador, Enviada y Completada (sin estados nuevos)', ['En borrador', 'Enviada', 'Completada'].every(t => opts.includes(t)), opts.join('|'));
  const chips = await p.innerText('.coord-resumen');
  ok('F14-N04', 'Resumen con En borrador / Enviadas / Completadas', /En borrador: \d+/.test(chips) && /Completadas: \d+/.test(chips), chips.replace(/\s+/g, ' '));
  const badges = await p.$$eval('.col-estado .coord-insignia', n => [...new Set(n.map(x => x.textContent.trim()))]);
  ok('F14-N05', 'La tabla distingue Completada de Enviada y En borrador', badges.includes('Completada') && badges.includes('En borrador'), badges.join('|'));
  await p.screenshot({ path: OUT + '/31_bandeja_estados.png', fullPage: false });
  // ---------- Evaluaciones
  await p.goto(BASE + '/coordinacion/evaluaciones'); await p.waitForSelector('[data-vue="EvaluacionesTabla"][data-vue-montado]');
  const cab = await p.$$eval('.ev-tabla th', n => n.map(x => x.textContent.trim()));
  ok('F14-N06', 'Tabla de Evaluaciones: Núm. al inicio, columnas Evaluación y Resultado', cab[0] === 'Núm.' && cab.includes('Evaluación') && cab.includes('Resultado'), cab.join('|'));
  const filtro = await p.$$eval('select[name=estado] option', n => n.map(x => x.textContent.trim()));
  ok('F14-N07', 'Filtro Estado: Todos, Pendientes de evaluación, Con evaluación', filtro.join('|') === 'Todos|Pendientes de evaluación|Con evaluación', filtro.join('|'));
  ok('F14-N08', 'La captura es numérica: no hay selectores Cumple/No cumple ni Aprobado/No aprobado', (await p.$$('.ev-tabla select')).length === 0 && !(await p.content()).includes('Cumple'));
  const entrada = await p.$('.ev-entrada');
  if (entrada) {
    const folio = await p.$eval('.ev-entrada', e => e.closest('tr').children[1].textContent.trim());
    await p.fill('.ev-entrada', '12.5');
    ok('F14-N09', 'Decimal: se rechaza con mensaje, sin transformarlo en silencio', (await p.inputValue('.ev-entrada')) === '12.5' && (await p.innerText('.ev-error-campo')).includes('enteros') && await p.$eval('.ev-tabla .ev-guardar', e => e.disabled));
    for (const v of ['-5', '1e3', 'abc', '5001']) { await p.fill('.ev-entrada', v); if (!(await p.$('.ev-error-campo'))) { ok('F14-N10', `Entrada inválida «${v}» sin mensaje`, false); } }
    ok('F14-N10', 'Negativo, notación científica, letras y fuera de rango muestran error y bloquean Guardar', await p.$eval('.ev-tabla .ev-guardar', e => e.disabled));
    await p.fill('.ev-entrada', '1999');
    ok('F14-N11', '1999 → resultado «No aprobado» (calculado en pantalla, no capturado)', (await p.innerText('.ev-resultado')).trim() === 'No aprobado');
    await p.fill('.ev-entrada', '2000');
    ok('F14-N12', '2000 → «Aprobado»', (await p.innerText('.ev-resultado')).trim() === 'Aprobado');
    await p.fill('.ev-entrada', ''); ok('F14-N13', 'Vacío → «Pendiente» (distinto de cero)', (await p.innerText('.ev-resultado')).trim() === 'Pendiente');
    await p.fill('.ev-entrada', '2350'); await p.screenshot({ path: OUT + '/32_evaluaciones_captura.png', fullPage: false });
    // ---- Fase 18 · evidencia Excel obligatoria (E): sin archivo no se guarda; archivo hostil se rechaza; con archivo validado se habilita Guardar
    execSync(`php -r 'require "vendor/autoload.php"; require "scripts/anfeca_verificacion/laboratorio/ayuda_evidencias.php"; lab_xlsx("/tmp/claude-0/f17/evid_ok.xlsx", [["Folio","Puntos"],[1,2350]]); file_put_contents("/tmp/claude-0/f17/evid_mal.xlsx","no es excel");'`, { cwd: APP });
    ok('F18-E01', 'Junto al puntaje hay un icono de carga Excel accesible (botón con nombre accesible y ayuda) y no se agregó una columna', await p.isVisible('.ev-icono-excel') && (await p.getAttribute('.ev-icono-excel', 'aria-label')).includes('Excel') && (await p.$$eval('.ev-tabla thead th', n => n.length)) === 7);
    ok('F18-E02', 'Sin archivo: Guardar está inhabilitado y se informa el requisito', await p.$eval('.ev-tabla .ev-guardar', e => e.disabled) && (await p.innerText('[data-requisito-evidencia]')).includes('Debes cargar el archivo Excel que respalda la evaluación antes de guardar el puntaje'));
    await p.focus('.ev-icono-excel'); ok('F18-E03', 'El icono es alcanzable por teclado (foco visible)', await p.evaluate(() => document.activeElement.classList.contains('ev-icono-excel')));
    await p.setInputFiles('.ev-archivo-oculto', '/tmp/claude-0/f17/evid_mal.xlsx'); await p.waitForSelector('.ev-ea-rechazado');
    ok('F18-E04', 'Un archivo que no es Excel se rechaza con mensaje y Guardar sigue inhabilitado', (await p.innerText('.ev-ea-rechazado')).length > 10 && await p.$eval('.ev-tabla .ev-guardar', e => e.disabled) && (await p.getAttribute('.ev-icono-excel', 'data-estado-archivo')) === 'rechazado');
    await p.setInputFiles('.ev-archivo-oculto', '/tmp/claude-0/f17/evid_ok.xlsx'); await p.waitForSelector('.ev-ea-cargado');
    ok('F18-E05', 'Un .xlsx válido queda «cargado y validado» con su nombre y Guardar se habilita', (await p.innerText('.ev-ea-cargado')).includes('evid_ok.xlsx') && !(await p.$eval('.ev-tabla .ev-guardar', e => e.disabled)));
    await p.click('.ev-ea-cargado .ev-enlace'); ok('F18-E06', 'Quitar el archivo antes de guardar regresa al estado sin archivo e inhabilita Guardar', (await p.getAttribute('.ev-icono-excel', 'data-estado-archivo')) === 'sin_archivo' && await p.$eval('.ev-tabla .ev-guardar', e => e.disabled));
    await p.setInputFiles('.ev-archivo-oculto', '/tmp/claude-0/f17/evid_ok.xlsx'); await p.waitForSelector('.ev-ea-cargado');
    await p.screenshot({ path: OUT + '/33_evidencia_cargada.png', fullPage: false });
    const ind = () => p.$$eval('.ev-indicador strong', (n) => n.map((x) => Number(x.textContent.trim())));
    const i0 = await ind();
    await p.click('.ev-tabla .ev-guardar'); await p.waitForSelector('dialog[open]');
    await p.click('dialog[open] button:has-text("Cancelar")'); await p.waitForFunction(() => !document.querySelector('dialog[open]'));
    ok('F14-N14b', 'OBS-17.2-08: una cancelación NO mueve los indicadores (ni se guarda nada)', JSON.stringify(await ind()) === JSON.stringify(i0) && q(`select count(*) from evaluacion where eval_id_solicitud=${folio}`) === '0', JSON.stringify([i0, await ind()]));
    await p.click('.ev-tabla .ev-guardar'); await p.waitForSelector('dialog[open]');
    ok('F14-N14', 'Guardar pide confirmación antes de persistir', (await p.innerText('dialog[open]')).includes('2,350') || (await p.innerText('dialog[open]')).includes('2 350') || (await p.innerText('dialog[open]')).includes('2350'), (await p.innerText('dialog[open]')).replace(/\s+/g, ' ').slice(0, 100));
    ok('F14-N15', 'Antes de confirmar no hay evaluación en PostgreSQL', q(`select count(*) from evaluacion where eval_id_solicitud=${folio}`) === '0');
    await Promise.all([p.waitForResponse(r => /\/coordinacion\/evaluaciones\/\d+/.test(r.url()) && r.request().method() === 'POST'), p.click('dialog[open] button:has-text("Confirmar")')]); await p.waitForSelector('.ev-puntos');   // espera la respuesta del servidor (con una fila ya evaluada, .ev-puntos existe antes de guardar)
    const i1 = await ind();
    ok('F14-N16b', 'OBS-17.2-08: al guardar con éxito los indicadores se actualizan DE INMEDIATO (sin F5): pendientes −1, con evaluación +1, expedientes completos sin cambio', i1.length === 3 && i1[0] === i0[0] - 1 && i1[1] === i0[1] + 1 && i1[2] === i0[2], JSON.stringify([i0, i1]));
    ok('F14-N16', 'Tras confirmar se persiste en PostgreSQL con la puntuación exacta', q(`select eval_puntuacion from evaluacion where eval_id_solicitud=${folio}`) === '2350');
    ok('F18-E07', 'Tras confirmar la evidencia queda registrada (archivo definitivo en el almacén privado, no en public) y la fila ofrece su descarga', (await p.innerText('tr:has(.ev-puntos)')).includes('Evidencia Excel registrada') && !require('fs').existsSync(APP + '/public/storage'));
    await p.reload(); await p.waitForSelector('.ev-puntos');
    ok('F14-N17b', 'OBS-17.2-08: tras recargar (F5) los indicadores coinciden con los que ya mostraba la pantalla (PostgreSQL)', JSON.stringify(await ind()) === JSON.stringify(i1), JSON.stringify([i1, await ind()]));
    ok('F14-N17', 'Al recargar se muestra el dato real (2,350 · Aprobado) y la fila deja de ser editable', (await p.innerText('.ev-puntos')).replace(/\D/g, '') === '2350' && (await p.innerText('.ev-resultado')).trim() === 'Aprobado' && (await p.$$(`tr:has(td:text-is("${folio}")) .ev-entrada`)).length === 0);
    ok('F14-N18', 'No se emitieron dictámenes ni certificados por aprobar', q('select count(*) from dictamen') === '0');
    await p.screenshot({ path: OUT + '/33_evaluaciones_guardada.png', fullPage: false });
  } else {
    ok('F14-N09', 'Hay al menos un expediente evaluable en el laboratorio de navegador', false, 'sin filas evaluables');
  }
  // ---------- Fase 15.2 · OBS-01 (seguimiento) y OBS-04 (homologación visual de Evaluaciones)
  await p.goto(BASE + '/coordinacion/seguimiento'); await p.waitForSelector('.coord-bandeja .coord-tabla tbody tr');
  const cabSeg = await p.$$eval('.coord-tabla thead th', n => n.map(x => x.textContent.trim()));
  ok('F152-O01a', 'OBS-01: columna «Estado de solicitud» y filtro «Situación del registro»', cabSeg.includes('Estado de solicitud') && !cabSeg.includes('Estado del trámite') && (await p.innerText('.coord-filtros')).includes('Situación del registro'), cabSeg.join('|'));
  const insig = await p.$$eval('.coord-tabla tbody tr td:nth-child(8) .coord-insignia, .coord-tabla tbody .coord-insignia', n => [...new Set(n.map(x => x.textContent.trim()))]);
  ok('F152-O01b', 'OBS-01: insignias solo del estado general (En borrador / Enviado / Completado / Sin solicitud)', insig.length > 0 && insig.every(t => ['En borrador', 'Enviado', 'Completado', 'Sin solicitud'].includes(t)), insig.join('|'));
  await p.screenshot({ path: OUT + '/F152_obs01_seguimiento.png', fullPage: false });
  await p.goto(BASE + '/coordinacion/evaluaciones'); await p.waitForSelector('.ev-tabla');
  const estructura = await p.evaluate(() => ({ raiz: !!document.querySelector('.ev-homologada'), tabla: !!document.querySelector('table.ev-tabla.coord-tabla'), botones: document.querySelectorAll('.ev-acciones .coord-boton').length, insignia: !!document.querySelector('.coord-insignia.ev-resultado') }));
  ok('F152-O04', 'OBS-04: encabezado/acciones/botones/insignias homologados (coord-tabla, coord-boton, coord-insignia)', estructura.raiz && estructura.tabla && estructura.botones > 0 && estructura.insignia, JSON.stringify(estructura));
  await p.screenshot({ path: OUT + '/F152_obs04_evaluaciones.png', fullPage: false });
  const esperado = errores.filter(t => !/status of (409|422|403)/.test(t));
  // ---------- Fase 18 · Reportes (R)
  await p.goto(BASE + '/coordinacion/reportes'); await p.waitForSelector('.reportes-coordinacion [data-total]');
  ok('F18-R01', 'REPORTES: encabezado, selector Registros/Solicitudes/Evaluaciones, filtros, tabla numerada y botón «Exportar a Excel» con icono', (await p.innerText('.coord-titulo-seccion h1')).trim() === 'REPORTES' && (await p.$$('.reportes-selector button')).length === 3 && await p.isVisible('.reportes-exportar svg') && (await p.innerText('.reportes-exportar')).includes('Exportar a Excel') && (await p.$$eval('.coord-tabla th', n => n[0].textContent.trim())) === 'Núm.');
  const total0 = Number((await p.innerText('[data-total]')).replace(/\D/g, '')); await p.screenshot({ path: OUT + '/40_reportes.png', fullPage: false });
  await p.selectOption('.coord-filtros select >> nth=2', { index: 1 }).catch(() => {}); await p.click('.coord-filtros button:has-text("Buscar")'); await p.waitForTimeout(800);
  await p.click('.coord-filtros button:has-text("Limpiar")'); await p.waitForTimeout(800);
  ok('F18-R02', 'Buscar y Limpiar: tras limpiar se recupera el total original', Number((await p.innerText('[data-total]')).replace(/\D/g, '')) === total0);
  for (const t of ['registros', 'evaluaciones', 'solicitudes']) { await p.click(`.reportes-selector [data-tipo="${t}"]`); await p.waitForTimeout(900); }
  ok('F18-R03', 'El selector cambia de reporte sin recargar y conserva la tabla funcional', Number((await p.innerText('[data-total]')).replace(/\D/g, '')) === total0);
  const rx = p.waitForResponse(r => /reportes\/solicitudes\/exportar/.test(r.url())).then(r => r.status() + ' ' + r.headers()['content-type'] + ' ' + (r.headers()['content-disposition'] || '')).catch(e => 'sin respuesta'); const [dl] = await Promise.all([p.waitForEvent('download', { timeout: 15000 }).catch(async () => ({ suggestedFilename: () => 'NO_DESCARGA ' })), p.click('.reportes-exportar')]); console.log('  exportación:', await rx);
  ok('F18-R04', 'La exportación descarga un .xlsx con el nombre institucional', /^ANFECA_Reporte_Solicitudes_\d{8}_\d{6}\.xlsx$/.test(dl.suggestedFilename()), dl.suggestedFilename());
  await p.fill('.coord-filtros input[type=number]', '99999999'); await p.click('.coord-filtros button:has-text("Buscar")'); await p.waitForSelector('[data-sin-resultados]');
  ok('F18-R05', 'Sin resultados: mensaje claro y exportación inhabilitada', await p.$eval('.reportes-exportar', e => e.disabled));
  ok('F14-N90', 'Sin errores de consola ni excepciones de página', esperado.length === 0, esperado.join(' | '));
  await b.close(); const f = res.filter(x => !x).length; console.log(`\nTOTAL ${res.length} · FALLAS ${f}`); process.exit(f ? 1 : 0);
})();
