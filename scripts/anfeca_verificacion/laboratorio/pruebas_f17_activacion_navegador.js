// ANFECA · Fase 17.1 final · Navegador (Chromium/Playwright, laboratorio, datos ficticios): ACTIVACIÓN del Admin desde el navegador sobre un DESPLIEGUE SIMULADO del paquete (sin .env, SQL ni Artisan).
// MODO=activacion (recorrido completo con reintento tras un fallo) | MODO=ventana (vencimiento de la ventana de 24 h; el paso del tiempo se simula reescribiendo la marca privada de laboratorio).
// El servidor lo prepara pruebas_f17_activacion_navegador.sh. El correo de laboratorio se lee del registro (MAIL_MAILER=log solo en laboratorio; en producción se enmascara y la activación se niega con transporte simulado).
const { chromium } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = 'http://127.0.0.1:8099'; const SIM = process.env.SIM || '/tmp/claude-0/despliegue_sim'; const OUT = process.env.OUT || '/tmp/claude-0/f17/shots_act'; const DB = 'certificacion_anfeca_lab_c5'; const MODO = process.env.MODO || 'activacion';
const AUT = 'responsable.tecnico@lab.invalid'; const LOG = SIM + '/storage/logs/laravel.log'; const ALM = SIM + '/storage/app/private/anfeca/admin_inicializacion';
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | [${MODO}] ${n}${d ? ' | ' + String(d).slice(0, 170) : ''}`); };
const enlaces = () => { const t = (fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8') : '').replace(/=\r?\n/g, '').replace(/=3D/g, '='); const vistos = new Map(); for (const m of t.matchAll(/activacion-admin\/completar#t=([A-Za-z0-9_-]{43})&(?:amp;)?e=([^\s"<&]+)/g)) { vistos.set(m[1], [m[1], m[2]]); } return [...vistos.values()]; };
(async () => {
  execSync('mkdir -p ' + OUT);
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-MX' }); const p = await ctx.newPage();
  const errores = []; p.on('console', m => { if (m.type() === 'error') errores.push(m.text()); }); p.on('pageerror', e => errores.push('pageerror: ' + e.message));
  await p.goto(BASE + '/activacion-admin'); await p.waitForSelector('#formulario-solicitud-activacion');
  ok('F17A-01', 'Tras el despliegue la pantalla ofrece la solicitud de enlace y muestra el vencimiento de la ventana de 24 h', await p.isVisible('#activacion-vence'), (await p.innerText('#activacion-vence')).trim());
  await p.screenshot({ path: OUT + `/${MODO}_01_solicitud.png` });
  if (MODO === 'ventana') {
    await p.fill('#email', AUT); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]); await p.waitForTimeout(1500); const e1 = enlaces();
    ok('F17A-02', 'Dentro de la ventana se recibe el enlace', e1.length === 1);
    const v = JSON.parse(fs.readFileSync(ALM + '/ventana.json', 'utf8')); v.inicio -= 90000; v.expira = Math.floor(Date.now() / 1000) - 1; fs.writeFileSync(ALM + '/ventana.json', JSON.stringify(v));   // simula 24 h + 1 s transcurridas
    await p.goto(BASE + '/activacion-admin'); await p.waitForSelector('#activacion-no-disponible');
    ok('F17A-03', 'Vencidas las 24 h la pantalla informa que la ventana concluyó y ya no ofrece el formulario', (await p.innerText('#activacion-no-disponible')).includes('concluyó') && !(await p.$('#formulario-solicitud-activacion')), (await p.innerText('#activacion-no-disponible')).trim());
    await p.screenshot({ path: OUT + '/ventana_02_vencida.png' });
    await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${e1[0][0]}&e=${e1[0][1]}`); await p.waitForSelector('#enlace-invalido');
    ok('F17A-04', 'El enlace emitido dentro de la ventana ya no activa tras el vencimiento', !(await p.$('#formulario-activacion'))); await p.screenshot({ path: OUT + '/ventana_03_enlace_vencido.png' });
    ok('F17A-05', 'No se creó ninguna cuenta ni catálogo y no hay marca de cierre por activación', q(`select count(*) from usuario where usua_nombre='${AUT}'`) === '0' && !fs.existsSync(ALM + '/cierre.json'));
  } else {
    // otro correo: misma respuesta, sin enlace
    await p.fill('#email', 'otra.persona@lab.invalid'); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]); const igual = (await p.innerText('#activacion-enviada')).slice(0, 60); await p.waitForTimeout(800);
    ok('F17A-02', 'Un correo no autorizado recibe la MISMA pantalla de confirmación y no se emite ningún enlace', /solicitud-recibida/.test(p.url()) && enlaces().length === 0);
    await p.goto(BASE + '/activacion-admin'); await p.fill('#email', AUT); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]); await p.waitForTimeout(1500);
    ok('F17A-03', 'El correo autorizado recibe la misma pantalla y UN enlace (titularidad del buzón por correo)', (await p.innerText('#activacion-enviada')).slice(0, 60) === igual && enlaces().length === 1);
    await p.screenshot({ path: OUT + '/activacion_02_enviada.png' });
    await p.goto(BASE + '/activacion-admin'); await p.fill('#email', AUT); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]); await p.waitForTimeout(800);
    ok('F17A-04', 'Reenvío inmediato: se limita la frecuencia (no se emite un segundo enlace en menos de 1 minuto) con la misma pantalla', enlaces().length === 1);
    const [t1, e1] = enlaces()[0];
    await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t1.slice(0, -3)}abc&e=${e1}`); await p.waitForSelector('#enlace-invalido');
    ok('F17A-05', 'Un enlace manipulado muestra «inválido» y no ofrece el formulario', !(await p.$('#formulario-activacion')));
    await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t1}&e=${e1}`); await p.waitForSelector('#formulario-activacion');
    ok('F17A-06', 'Con el enlace válido se muestra el formulario y el token se retira de la barra de direcciones', !/#t=/.test(p.url()) && !p.url().includes(t1), p.url());
    await p.screenshot({ path: OUT + '/activacion_03_formulario.png' });
    // Intento FALLIDO: CURP ya registrada → mensaje claro, nada se escribe y el enlace NO se consume
    q(`insert into persona(pers_nombre,pers_apellido_paterno,pers_curp,pers_rfc,pers_activo) values ('F17ACT','Previa','SIMT900101MDFRRN01','SIMT900101ZZ9',true)`);
    await p.fill('#nombre', 'Responsable'); await p.fill('#apellido', 'Tecnica'); await p.fill('#curp', 'simt900101mdfrrn01'); await p.fill('#rfc', 'simt900101ab1'); await p.fill('#password', 'Activacion#2026-Lab'); await p.fill('#password_confirmation', 'Otra#Clave2026xx');
    ok('F17A-07', 'Contraseñas distintas: aviso visible y botón deshabilitado; CURP y RFC se normalizan', await p.isVisible('.error-password') && await p.isDisabled('button:has-text("Activar perfil técnico")') && (await p.inputValue('#curp')) === 'SIMT900101MDFRRN01');
    await p.fill('#password_confirmation', 'Activacion#2026-Lab'); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Activar perfil técnico")')]);
    const msg = await p.innerText('#errores-activacion'); await p.screenshot({ path: OUT + '/activacion_04_fallo.png' });
    ok('F17A-08', 'Intento fallido: mensaje claro con indicación de reintentar; no se creó el Admin ni se consumió la activación', msg.includes('reintentar') && q(`select count(*) from usuario where usua_nombre='${AUT}'`) === '0' && !fs.existsSync(ALM + '/cierre.json'), msg.trim());
    q(`delete from persona where pers_nombre='F17ACT'`);
    await p.goto('about:blank'); await p.goto(`${BASE}/activacion-admin/completar#t=${t1}&e=${e1}`); await p.waitForSelector('#formulario-activacion');
    ok('F17A-09', 'Reintento: el MISMO enlace sigue vigente tras el fallo (no se consumió)', true);
    await p.fill('#nombre', 'Responsable'); await p.fill('#apellido', 'Tecnica'); await p.fill('#apellido_materno', 'Lab'); await p.fill('#curp', 'SIMT900101MDFRRN01'); await p.fill('#rfc', 'SIMT900101AB1'); await p.fill('#password', 'Activacion#2026-Lab'); await p.fill('#password_confirmation', 'Activacion#2026-Lab');
    await p.screenshot({ path: OUT + '/activacion_05_formulario_lleno.png' }); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Activar perfil técnico")')]);
    ok('F17A-10', 'La activación redirige al inicio de sesión habitual con el mensaje de éxito', /\/login/.test(p.url()) && (await p.content()).includes('Perfil técnico activado'), p.url());
    ok('F17A-11', 'En la base: una cuenta con rol institucional admin (ID 4) y correo registrado; sin solicitudes; NINGUNA escritura en catálogos (rol, privilegio y rol_privilegio con los mismos conteos que la plantilla); vínculo técnico en el almacén privado', q(`select count(*) from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_nombre='${AUT}' and r.rol_nombre='admin'`) === '1' && q(`select count(*) from solicitud where soli_id_persona=(select usua_id_persona from usuario where usua_nombre='${AUT}')`) === '0' && q(`select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)`) === (process.env.TPL_CONTEOS || '4/0/0') && fs.readdirSync(ALM + '/../admin_tecnico').some(f => /^cuenta_\d+\.json$/.test(f)));
    await p.fill('input[name=email]', AUT); await p.fill('input[name=password]', 'Activacion#2026-Lab'); await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); await p.waitForSelector('.adm .coord-tabla tbody tr');
    const menu = await p.$$eval('.coord-menu-item span:last-child', n => n.map(x => x.textContent.trim()));
    ok('F17A-12', 'Login habitual → dashboard Admin con las CUATRO secciones', /\/admin\/usuarios$/.test(p.url()) && menu.join('|') === 'Usuarios|Seguimiento|Diagnóstico|Auditoría', menu.join('|')); await p.screenshot({ path: OUT + '/activacion_06_modulo.png' });
    await p.click('.coord-menu-item:has-text("Diagnóstico")'); await p.waitForSelector('.adm'); await p.waitForTimeout(1200);
    ok('F17A-13', 'Admin → Diagnóstico muestra el estado de la activación inicial sin la identidad', (await p.innerText('.adm')).includes('Activación inicial del Admin') && !(await p.innerText('.adm')).includes(AUT)); await p.screenshot({ path: OUT + '/activacion_07_diagnostico.png' });
    const c2 = await b.newContext(); const p2 = await c2.newPage();
    await p2.goto(`${BASE}/activacion-admin/completar#t=${t1}&e=${e1}`); await p2.waitForSelector('#enlace-invalido'); ok('F17A-14', 'El mismo enlace ya no sirve (uso único tras activar)', !(await p2.$('#formulario-activacion')));
    await p2.goto(BASE + '/activacion-admin'); await p2.waitForSelector('#activacion-no-disponible'); ok('F17A-15', 'La activación queda cerrada de forma persistente', (await p2.innerText('#activacion-no-disponible')).includes('cerrada')); await p2.screenshot({ path: OUT + '/activacion_08_cerrada.png' });
    q(`update usuario set usua_estatus='INACTIVO' where usua_nombre='${AUT}'`); await p2.goto(BASE + '/activacion-admin'); await p2.waitForSelector('#activacion-no-disponible');
    ok('F17A-16', 'Con el Admin INACTIVO la activación NO se reabre', !(await p2.$('#formulario-solicitud-activacion'))); q(`update usuario set usua_estatus='ACTIVO' where usua_nombre='${AUT}'`);
  }
  ok('F17A-99', 'Sin errores de consola ni de página', errores.length === 0, errores.join(' | '));
  await b.close(); const f = res.filter(x => !x).length; console.log(`\nRESUMEN F17-ACTIVACION-NAVEGADOR[${MODO}]: ${res.length} verificaciones, ${f} fallas`); process.exit(f ? 1 : 0);
})().catch(e => { console.error('FALLA | excepción |', e.message); process.exit(1); });
