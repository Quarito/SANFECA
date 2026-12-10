// ANFECA · Fase 18 · NAVEGADOR (Chromium/Playwright, laboratorio, datos ficticios) de la RENOVACIÓN DE LIGAS de activación sobre un DESPLIEGUE SIMULADO del paquete (sin directorios
// adicionales: la autorización viaja en config/anfeca_institucional.php). Recorrido: solicitar → liga → contador/aviso → vencimiento (marca privada de laboratorio) → «Solicitar nuevo enlace»
// → nueva liga → activar → login. Sin guardar nada sensible en localStorage/sessionStorage. El servidor lo prepara pruebas_f18_activacion_navegador.sh.
const { chromium } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = 'http://127.0.0.1:8099'; const SIM = process.env.SIM || '/tmp/claude-0/despliegue_sim'; const OUT = process.env.OUT || '/tmp/claude-0/f18out/shots_act'; const DB = 'certificacion_anfeca_lab_c5';
const ROL = 'admin'; const AUT = 'responsable.tecnico@lab.invalid'; const LOG = SIM + '/storage/logs/laravel.log'; const ALM = SIM + '/storage/app/private/anfeca/admin_inicializacion';
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | ${n}${d ? ' | ' + String(d).slice(0, 170) : ''}`); };
const enlaces = () => { const t = (fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8') : '').replace(/=\r?\n/g, '').replace(/=3D/g, '='); const vistos = new Map(); for (const m of t.matchAll(/activacion-admin\/completar#t=([A-Za-z0-9_-]{43})&(?:amp;)?e=([^"\s<&]+)/g)) { vistos.set(m[1], decodeURIComponent(m[2])); } return [...vistos.entries()]; };
const marca = () => JSON.parse(fs.readFileSync(ALM + '/enlace.json', 'utf8'));
(async () => {
  execSync('mkdir -p ' + OUT);
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-MX' }); const p = await ctx.newPage();
  const errores = []; p.on('console', m => { if (m.type() === 'error') errores.push(m.text()); }); p.on('pageerror', e => errores.push('pageerror: ' + e.message));
  ok('F18N-00', 'Despliegue sin directorios adicionales: no existen autorizacion_admin/autorizacion.json ni config/institucional', !fs.existsSync(SIM + '/autorizacion_admin/autorizacion.json') && !fs.existsSync(SIM + '/config/institucional'));
  await p.goto(BASE + '/activacion-admin');
  if (process.env.TRES_ROLES === '1') {
    const componente = p.locator('#vue-admin-activacion');
    ok('F18N-R3', 'Tres roles: activación cerrada por ausencia del rol Admin sin crear cuenta', await componente.getAttribute('data-motivo') === 'rol_admin_no_existe'
      && !(await p.isVisible('#formulario-solicitud-activacion'))
      && q(`select count(*) from usuario where usua_nombre='${AUT}'`) === '0');
    await b.close();
    process.exitCode = res.every(Boolean) ? 0 : 1;
    return;
  }
  await p.waitForSelector('#formulario-solicitud-activacion');
  ok('F18N-01', 'Con la autorización incorporada en config la pantalla ofrece solicitar el enlace (sin «sin_autorizacion_en_el_paquete»)', await p.isVisible('#activacion-vence'));
  await p.fill('#email', AUT); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]); await p.waitForTimeout(1500);
  const [[t1, e1]] = enlaces(); ok('F18N-02', 'Se recibe UN enlace de activación', !!t1);
  await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t1}&e=${e1}`); await p.waitForSelector('#formulario-activacion');
  const c0 = await p.innerText('#contador-enlace'); ok('F18N-03', 'El formulario muestra el contador de 30 minutos (hora del servidor)', /2[89]:\d\d|30:00/.test(c0), c0);
  ok('F18N-04', 'Sin aviso de vencimiento todavía (faltan más de 5 minutos) y el token salió de la barra de direcciones', !(await p.$('#aviso-vencimiento')) && !p.url().includes(t1));
  const sw = await p.evaluate(() => JSON.stringify([Object.keys(localStorage), Object.keys(sessionStorage)]));
  ok('F18N-05', 'Nada se guarda en localStorage ni sessionStorage', sw === '[[],[]]', sw);
  // aviso a 5 minutos: la marca privada pasa a vencer en 4 minutos (laboratorio); se recarga el enlace
  const m = marca(); m.expira = Math.floor(Date.now() / 1000) + 240; fs.writeFileSync(ALM + '/enlace.json', JSON.stringify(m));
  await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t1}&e=${e1}`); await p.waitForSelector('#formulario-activacion');
  ok('F18N-06', 'A 5 minutos o menos se muestra el aviso de vencimiento con el tiempo restante', await p.isVisible('#aviso-vencimiento'), await p.innerText('#aviso-vencimiento')); await p.screenshot({ path: OUT + '/01_aviso.png' });
  // se escriben datos y luego vence el enlace mientras el formulario sigue abierto: el contador cierra el formulario y borra lo sensible
  await p.fill('#password', 'Activacion#2026-Lab'); await p.fill('#curp', 'SIMT900101MDFRRN01');
  const m2 = marca(); m2.expira = Math.floor(Date.now() / 1000) + 2; fs.writeFileSync(ALM + '/enlace.json', JSON.stringify(m2));
  await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t1}&e=${e1}`); await p.waitForSelector('#formulario-activacion');
  await p.fill('#password', 'Activacion#2026-Lab'); await p.waitForSelector('#enlace-vencido', { timeout: 9000 });
  ok('F18N-07', 'Al vencer el contador se oculta el formulario, se limpian los datos sensibles y aparece el mensaje de vencimiento con «Solicitar nuevo enlace»', !(await p.$('#formulario-activacion')) && (await p.innerText('#enlace-vencido')).includes('Tu enlace de activación ha vencido. Puedes solicitar uno nuevo para continuar con tu registro administrativo.') && await p.isVisible('#solicitar-nuevo-enlace'));
  ok('F18N-08', 'La activación NO se cerró por el vencimiento: la ventana de 24 h sigue abierta y no hay marca de cierre ni cuenta', !fs.existsSync(ALM + '/cierre.json') && q(`select count(*) from usuario where usua_nombre='${AUT}'`) === '0');
  await p.screenshot({ path: OUT + '/02_vencido.png' });
  ok('F18N-09', 'Hay navegación de retorno al inicio de sesión', await p.isVisible('#volver-login'));
  await p.waitForTimeout(61000);   // respeta la frecuencia mínima de 1 minuto entre solicitudes
  await p.click('#solicitar-nuevo-enlace'); await p.waitForSelector('#nuevo-enlace-solicitado'); await p.waitForTimeout(1500);
  const ls = enlaces(); ok('F18N-10', 'Solicitar nuevo enlace desde la pantalla de vencimiento envía una liga NUEVA y confirma sin revelar si el correo existe', ls.length === 2 && (await p.innerText('#nuevo-enlace-solicitado')).includes('Si el correo corresponde'));
  const [t2, e2] = ls[1];
  await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t1}&e=${e1}`); await p.waitForSelector('[data-estado-enlace]');
  ok('F18N-11', 'La liga anterior queda invalidada (sustituida) y la pantalla lo explica', ['sustituido', 'vencido', 'invalido'].includes(await p.getAttribute('[data-estado-enlace]', 'data-estado')) && !(await p.$('#formulario-activacion')), await p.getAttribute('[data-estado-enlace]', 'data-estado'));
  await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t2}&e=${e2}`); await p.waitForSelector('#formulario-activacion');
  await p.fill('#nombre', 'Responsable'); await p.fill('#apellido', 'Tecnica'); await p.fill('#apellido_materno', 'Lab'); await p.fill('#curp', 'SIMT900101MDFRRN01'); await p.fill('#rfc', 'SIMT900101AB1'); await p.fill('#password', 'Activacion#2026-Lab'); await p.fill('#password_confirmation', 'Activacion#2026-Lab');
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Activar perfil técnico")')]);
  ok('F18N-12', 'Con la liga nueva la activación se concluye y redirige al inicio de sesión con el mensaje de éxito', /\/login/.test(p.url()) && (await p.content()).includes('Perfil técnico activado'), p.url());
  ok('F18N-13', 'Sin SQL, sin borrar JSON, sin Artisan ni .env: cuenta con rol admin en PostgreSQL y vínculo técnico en el almacén', q(`select count(*) from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_nombre='${AUT}' and r.rol_nombre='${ROL}'`) === '1' && fs.readdirSync(SIM + '/storage/app/private/anfeca/admin_tecnico').some(f => /^cuenta_\d+\.json$/.test(f)));
  await p.fill('input[name=email]', AUT); await p.fill('input[name=password]', 'Activacion#2026-Lab'); await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); await p.waitForSelector('.adm .coord-tabla tbody tr');
  const menu = await p.$$eval('.coord-menu-item span:last-child', n => n.map(x => x.textContent.trim()));
  ok('F18N-14', 'Login habitual → Administración técnica con Usuarios, Seguimiento, Diagnóstico y Auditoría (sin acceso académico)', /\/admin\/usuarios$/.test(p.url()) && menu.join('|') === 'Usuarios|Seguimiento|Diagnóstico|Auditoría', menu.join('|'));
  await p.goto(BASE + '/admin/diagnostico'); await p.waitForSelector('.adm'); await p.waitForTimeout(1500); const txt = await p.innerText('.adm');
  ok('F18N-16', 'Diagnóstico muestra el estado de la activación y de la autorización técnica sin secretos', txt.includes('Activación y autorización técnica') && txt.includes('Estado de la activación administrativa') && !txt.includes('Activacion#2026') && !txt.includes('PRIVATE KEY')); await p.screenshot({ path: OUT + '/03_diagnostico.png' });
  await p.goto(BASE + '/coordinacion'); ok('F18N-15', 'La cuenta técnica no entra al módulo de coordinación', !/\/coordinacion\/?$/.test(p.url()) || (await p.content()).includes('403') || /\/admin|login/.test(p.url()), p.url());
  ok('F18N-99', 'Sin errores de consola ni de página', errores.length === 0, errores.join(' | '));
  await b.close(); const f = res.filter(x => !x).length; console.log(`\nRESUMEN F18-ACTIVACION-NAVEGADOR: ${res.length} verificaciones, ${f} fallas`); process.exit(f ? 1 : 0);
})().catch(e => { console.error('FALLA | excepción |', e.message); process.exit(1); });
