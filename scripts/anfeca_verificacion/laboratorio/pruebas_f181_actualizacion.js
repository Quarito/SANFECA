// ANFECA · Fase 18.1 · NAVEGADOR de la ACTUALIZACIÓN 1.0.9 → 1.1.0 (ver pruebas_f181_actualizacion.sh). FASE=1: recuperación, nueva liga, alta, login, Reportes, evidencia. FASE=2: tras el reinicio.
const { chromium } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const U = process.env.U; const FASE = process.env.FASE; const BASE = 'http://127.0.0.1:8099'; const DB = 'certificacion_anfeca_lab_c5';
const ALM = U + '/persist/storage/app/private/anfeca'; const LOG = U + '/persist/storage/logs/laravel.log'; const AUT = 'responsable.tecnico@lab.invalid'; const OUT = '/tmp/claude-0/f18out/shots_up';
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(9)} | F${FASE} ${n}${d ? ' | ' + String(d).slice(0, 170) : ''}`); };
const liga = (desde) => { const t = (fs.readFileSync(LOG, 'utf8').slice(desde)).replace(/=\r?\n/g, '').replace(/=3D/g, '='); const m = [...t.matchAll(/activacion-admin\/completar#t=([A-Za-z0-9_-]{43})&(?:amp;)?e=([^"\s<&]+)/g)]; return m.length ? [m[m.length - 1][1], decodeURIComponent(m[m.length - 1][2])] : null; };
const entrar = async (p, u, c) => { await p.goto(BASE + '/login'); await p.fill('input[name=email]', u); await p.fill('input[name=password]', c); await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); };
(async () => {
  execSync('mkdir -p ' + OUT);
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-MX', acceptDownloads: true }); const p = await ctx.newPage();
  const errores = []; p.on('console', m => { if (m.type() === 'error' && !/403|404|409|422|401/.test(m.text())) errores.push(m.text()); }); p.on('pageerror', e => errores.push('pageerror: ' + e.message));
  const csrf = () => p.evaluate(() => document.querySelector('meta[name="csrf-token"]')?.content || '');
  if (FASE === '1') {
    const folio = execSync(`php ${process.env.REPO || '/home/user/cierrewt'}/scripts/anfeca_verificacion/laboratorio/up_fixture.php`, { cwd: process.env.LAB || '/tmp/claude-0/labc5' }).toString().trim().split('\n').pop();
    const antes = fs.readFileSync(U + '/paso1.txt', 'utf8');
    ok('UP-01', 'Reproducción en 1.0.9: alta revertida (0 usuarios), vínculo JSON huérfano (1) y activación NO abierta', /USUARIOS=0 VINCULOS=1 ABIERTA=false/.test(antes), antes.trim().slice(0, 120));
    ok('UP-02', 'Estado de partida: autorización original vencida (marcas desplazadas), sin marca de cierre legítima y sin cuenta administrativa', !fs.existsSync(ALM + '/admin_inicializacion/cierre.json') && q(`select count(*) from usuario where usua_nombre='${AUT}'`) === '0');
    const uidH = Number((fs.readdirSync(ALM + '/admin_tecnico').find(f => /^cuenta_\d+\.json$/.test(f)) || '').replace(/\D/g, ''));
    const marca = fs.readFileSync(LOG, 'utf8').length;
    await p.goto(BASE + '/activacion-admin'); await p.waitForSelector('#formulario-solicitud-activacion');
    ok('UP-03', 'Tras actualizar (autorización renovada incorporada en config, sin directorios extra) la pantalla de activación está disponible', await p.isVisible('#activacion-vence'));
    ok('UP-04', 'Recuperación segura: el vínculo huérfano de 1.0.9 se RESGUARDÓ (no se borró) con evidencia, y se archivó la ventana de la autorización anterior', fs.existsSync(ALM + '/admin_inicializacion/ventanas_previas.json') && fs.readdirSync(ALM + '/admin_inicializacion/resguardo').length === 1 && !fs.existsSync(ALM + `/admin_tecnico/cuenta_${uidH}.json`) && JSON.parse(fs.readFileSync(ALM + '/admin_inicializacion/recuperaciones.json')).eventos.some(e => e.resultado === 'recuperada'), '');
    await p.fill('#email', AUT); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]); await p.waitForTimeout(1500);
    const l = liga(marca); ok('UP-05', 'Se solicita la liga desde el navegador y se RECIBE el correo (liga nueva)', !!l);
    await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${l[0]}&e=${l[1]}`); await p.waitForSelector('#formulario-activacion');
    await p.fill('#nombre', 'Responsable'); await p.fill('#apellido', 'Tecnica'); await p.fill('#apellido_materno', 'Lab'); await p.fill('#curp', 'FIRT900101HDFRRN01'); await p.fill('#rfc', 'FIRT900101AB1'); await p.fill('#password', 'Activacion#2026-Lab'); await p.fill('#password_confirmation', 'Activacion#2026-Lab');
    await Promise.all([p.waitForNavigation(), p.click('button:has-text("Activar perfil técnico")')]);
    ok('UP-06', 'Registro completado: redirige al inicio de sesión con el mensaje de éxito', /\/login/.test(p.url()) && (await p.content()).includes('Perfil técnico activado'));
    ok('UP-07', 'Alta en PostgreSQL: UNA cuenta con rol admin e identificador distinto del vínculo huérfano', q(`select count(*) from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_nombre='${AUT}' and r.rol_nombre='admin'`) === '1' && Number(q(`select usua_id_usuario from usuario where usua_nombre='${AUT}'`)) !== uidH);
    await p.fill('input[name=email]', AUT); await p.fill('input[name=password]', 'Activacion#2026-Lab'); await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); await p.waitForSelector('.adm .coord-tabla tbody tr');
    const menu = await p.$$eval('.coord-menu-item span:last-child', n => n.map(x => x.textContent.trim()));
    ok('UP-08', 'Inicio de sesión → módulo administrativo con sus cuatro secciones (facultades técnicas y de usuarios)', menu.join('|') === 'Usuarios|Seguimiento|Diagnóstico|Auditoría', menu.join('|'));
    await p.goto(BASE + '/coordinacion'); ok('UP-09', 'Sin facultades académicas: coordinación denegada para la cuenta técnica', !/\/coordinacion\/?$/.test(p.url()), p.url());
    await p.goto(BASE + '/activacion-admin'); await p.waitForSelector('#activacion-no-disponible', { timeout: 8000 }).catch(() => {});
    ok('UP-10', 'Cierre definitivo: la activación ya no está disponible', !(await p.$('#formulario-solicitud-activacion')));
    const cierre = fs.existsSync(ALM + '/admin_inicializacion/cierre.json');
    // conservación
    ok('UP-11', 'Conservación: .env y APP_KEY sin cambios; acuse centinela intacto; evaluación histórica intacta; catálogos sin cambios', execSync(`sha256sum ${U}/v110/.env | cut -d' ' -f1`).toString().trim() === fs.readFileSync(U + '/env.sha256', 'utf8').trim() && fs.existsSync(ALM + '/acuses/centinela.json') && q(`select count(*) from evaluacion where eval_puntuacion=2100 and eval_fecha_evaluacion='2026-01-10'`) === '1' && q(`select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)||'/'||(select count(*) from evaluacion)||'/'||(select count(*) from solicitud)`) === process.env.CAT0, cierre ? 'con marca de cierre' : 'cierre derivado de la base');
    // coordinación: reportes y evidencias
    const c2 = await b.newContext({ viewport: { width: 1366, height: 900 }, acceptDownloads: true, locale: 'es-MX' }); const n = await c2.newPage();
    await entrar(n, 'nacional@lab.invalid', 'LabUI#2026'); await n.goto(BASE + '/coordinacion/reportes'); await n.waitForSelector('.reportes-coordinacion [data-total]');
    const tot = Number((await n.innerText('[data-total]')).replace(/\D/g, ''));
    ok('UP-12', 'Reportes nacional: carga la tabla con el total de solicitudes de PostgreSQL', tot === Number(q('select count(*) from solicitud s join usuario u on u.usua_id_persona=s.soli_id_persona join rol r on r.rol_id_rol=u.usua_id_rol where r.rol_nombre=\'solicitante\'')), String(tot));
    const [dl] = await Promise.all([n.waitForEvent('download', { timeout: 20000 }), n.click('.reportes-exportar')]); const ruta = OUT + '/export_nacional.xlsx'; await dl.saveAs(ruta);
    const sig = fs.readFileSync(ruta).slice(0, 4).toString('latin1');
    ok('UP-13', 'Descarga XLSX nacional: archivo real (ZIP/OOXML) con nombre institucional', sig === 'PK\u0003\u0004' && /^ANFECA_Reporte_Solicitudes_\d{8}_\d{6}\.xlsx$/.test(dl.suggestedFilename()), dl.suggestedFilename());
    const c3 = await b.newContext({ locale: 'es-MX' }); const r = await c3.newPage(); await entrar(r, 'coord@lab.invalid', 'LabUI#2026'); await r.goto(BASE + '/coordinacion/reportes'); await r.waitForSelector('.reportes-coordinacion [data-total]');
    const totR = Number((await r.innerText('[data-total]')).replace(/\D/g, '')); const zona = await r.evaluate(async () => (await fetch('/coordinacion/api/reportes/solicitudes?zona=z7', { headers: { Accept: 'application/json' } })).status);
    ok('UP-14', 'Reportes regional: solo su zona (total menor que el nacional) y una zona ajena se rechaza con 403', totR > 0 && totR < tot && zona === 403, `${totR}<${tot} zona=${zona}`);
    // evaluación con Excel obligatorio sobre la aplicación actualizada
    const T = await n.evaluate(() => document.querySelector('meta[name="csrf-token"]')?.content || '');
    const api = (m, u, body, esForm) => n.evaluate(async ([m, u, body, T, esForm]) => { const h = { Accept: 'application/json', 'X-CSRF-TOKEN': T }; let b; if (esForm) { b = new FormData(); for (const [k, v] of Object.entries(body)) { b.append(k, v.__archivo ? new Blob([Uint8Array.from(atob(v.b64), c => c.charCodeAt(0))], { type: 'application/octet-stream' }) : v, v.__archivo ? v.nombre : undefined); } } else if (body) { h['Content-Type'] = 'application/json'; b = JSON.stringify(body); } const r = await fetch(u, { method: m, headers: h, body: b, credentials: 'same-origin' }); return [r.status, (await r.text()).slice(0, 400)]; }, [m, u, body, T, esForm]);
    await n.goto(BASE + '/coordinacion/evaluaciones'); const T2 = await n.evaluate(() => document.querySelector('meta[name="csrf-token"]')?.content || '');
    const rec = await n.evaluate(async ([f, T]) => { const r = await fetch(`/coordinacion/solicitudes/${f}/recepcion`, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': T }, body: JSON.stringify({ fotografias: '1', pago_original: '1', confirmacion: '1' }) }); return r.status; }, [folio, T2]);
    const sinExcel = await api('POST', `/coordinacion/evaluaciones/${folio}`, { puntuacion: '2300', confirmacion: '1' });
    ok('UP-15', 'Evaluación con puntaje SIN Excel: rechazada por el servidor con el mensaje institucional y sin guardar nada', sinExcel[0] === 422 && sinExcel[1].includes('Debes cargar el archivo Excel') && q(`select count(*) from evaluacion where eval_id_solicitud=${folio}`) === '0', `recepcion=${rec} ` + sinExcel[0] + ' ' + sinExcel[1].replace(/\s+/g, ' ').slice(0, 200));
    const xlsx = fs.readFileSync(ruta); const malo = await api('POST', `/coordinacion/evaluaciones/${folio}/evidencia`, { excel: { __archivo: true, b64: Buffer.from('no es excel').toString('base64'), nombre: 'x.xlsx' } }, true);
    const bueno = await api('POST', `/coordinacion/evaluaciones/${folio}/evidencia`, { excel: { __archivo: true, b64: xlsx.toString('base64'), nombre: 'respaldo.xlsx' } }, true); const tok = JSON.parse(bueno[1] || '{}').evidencia?.token;
    ok('UP-16', 'Archivo inválido rechazado (422); archivo válido aceptado y validado en el servidor', malo[0] === 422 && bueno[0] === 200 && !!tok, `${malo[0]}/${bueno[0]}`);
    const gok = await api('POST', `/coordinacion/evaluaciones/${folio}`, { puntuacion: '2300', confirmacion: '1', evidencia: tok });
    const ev = JSON.parse(fs.existsSync(ALM + '/evaluaciones/solicitud_' + folio + '/evidencias') ? fs.readFileSync(ALM + '/evaluaciones/solicitud_' + folio + '/evidencias/' + fs.readdirSync(ALM + '/evaluaciones/solicitud_' + folio + '/evidencias').find(f => /^ev_\d+\.json$/.test(f)), 'utf8') : '{}');
    ok('UP-17', 'Evaluación CON Excel: se confirma (PostgreSQL + evidencia confirmada en el almacén persistente)', gok[0] === 200 && ev.estado === 'confirmada' && q(`select eval_puntuacion from evaluacion where eval_id_solicitud=${folio}`) === '2300', gok[0] + ' ' + gok[1].slice(0, 80));
    await n.goto(BASE + '/coordinacion/evaluaciones'); await n.waitForSelector('[data-vue="EvaluacionesIndicadores"][data-vue-montado]');
    const ind = await n.$$eval('.ev-indicador strong', x => x.map(y => Number(y.textContent.trim())));
    ok('UP-18', 'Indicadores correctos tras la evaluación confirmada (con evaluación = 1; la histórica no se cuenta por no tener expediente completo)', ind.length === 3 && ind[1] === 1, JSON.stringify(ind));
    fs.writeFileSync(U + '/folio.txt', String(folio));
  } else {
    const folio = fs.readFileSync(U + '/folio.txt', 'utf8').trim();
    await entrar(p, AUT, 'Activacion#2026-Lab'); await p.waitForSelector('.adm .coord-tabla tbody tr');
    ok('UP-20', 'Tras el REINICIO: la cuenta administrativa inicia sesión y conserva sus facultades', /\/admin\/usuarios$/.test(p.url()));
    await p.goto(BASE + '/admin/diagnostico'); await p.waitForSelector('.adm'); await p.waitForTimeout(1500); const dx = await p.innerText('.adm');
    ok('UP-21', 'Diagnóstico: activación cerrada, autorización incorporada, intento recuperado y almacenamiento privado sin secretos', dx.includes('Activación y autorización técnica') && dx.includes('Intentos de activación recuperados') && !dx.includes('PRIVATE KEY') && !dx.includes('Activacion#2026'));
    const c2 = await b.newContext({ locale: 'es-MX', acceptDownloads: true }); const n = await c2.newPage(); await entrar(n, 'nacional@lab.invalid', 'LabUI#2026');
    const st = await n.evaluate(async (f) => (await fetch(`/coordinacion/evaluaciones/${f}/evidencia`)).status, folio);
    ok('UP-22', 'Tras el reinicio la evidencia Excel sigue disponible (descarga autorizada 200) y la evaluación persiste', st === 200 && q(`select count(*) from evaluacion where eval_id_solicitud=${folio}`) === '1');
    await n.goto(BASE + '/coordinacion/reportes'); await n.waitForSelector('.reportes-coordinacion [data-total]'); ok('UP-23', 'Reportes operativos tras el reinicio', Number((await n.innerText('[data-total]')).replace(/\D/g, '')) > 0);
    ok('UP-24', 'Evaluación histórica intacta tras el reinicio', q(`select count(*) from evaluacion where eval_puntuacion=2100 and eval_fecha_evaluacion='2026-01-10'`) === '1');
  }
  ok('UP-99', 'Sin errores de consola ni de página', errores.length === 0, errores.join(' | '));
  await b.close(); const f = res.filter(x => !x).length; console.log(`\nRESUMEN F181-ACTUALIZACION[fase ${FASE}]: ${res.length} verificaciones, ${f} fallas`); process.exit(f ? 1 : 0);
})().catch(e => { console.error('FALLA | excepción |', e.message); process.exit(1); });
