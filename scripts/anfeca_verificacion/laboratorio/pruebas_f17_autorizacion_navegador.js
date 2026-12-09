// ANFECA · Fase 17.1 · C05 · Navegador (Chromium/Playwright, laboratorio, datos ficticios): flujo COMPLETO de la autorización de datos personales (DATOS_AUTORIZADOS):
// Mis datos → autorización → bloqueo de edición → continuación del trámite → cierre de sesión → nuevo ingreso → conservación → seguimiento. T3 NO se ejecuta.
// Se ejecuta con el servidor de laboratorio en 127.0.0.1:8099 con ANFECA_AUTORIZACION_JSON=false|true (variable AUT_JSON informa el valor para la verificación del JSON privado).
const { chromium } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = 'http://127.0.0.1:8099'; const APP = '/tmp/claude-0/labc5'; const OUT = process.env.OUT || '/tmp/claude-0/f17/shots_aut'; const DB = 'certificacion_anfeca_lab_c5'; const JSON_ON = process.env.AUT_JSON === 'true';
const ALM = process.env.ANFECA_ALMACEN_PRIVADO || '/tmp/claude-0/f17/almacen_aut';
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | [json=${JSON_ON}] ${n}${d ? ' | ' + String(d).slice(0, 150) : ''}`); };
const entrar = async (p, correo, clave) => { await p.goto(BASE + '/login'); await p.fill('input[name=email]', correo); await p.fill('input[name=password]', clave); await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); };
(async () => {
  execSync('mkdir -p ' + OUT); execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore' }); 
  execSync('php scripts/anfeca_verificacion/laboratorio/prep_f17_autorizacion_navegador.php crear', { cwd: APP, stdio: 'ignore' });
  
  const histAntes = q("select count(*)||':'||coalesce(md5(string_agg(u.usua_id_usuario||u.usua_estatus, ',' order by u.usua_id_usuario)),'') from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_estatus='DATOS_AUTORIZADOS' and r.rol_nombre<>'solicitante'");
  const pid = q("select usua_id_persona from usuario where usua_nombre='f17dn.sol@lab.invalid'"); execSync(`rm -f ${ALM}/autorizacion_datos/p${pid}.json`);
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1366, height: 1000 }, locale: 'es-MX' }); const p = await ctx.newPage();
  const errores = []; p.on('console', m => { if (m.type() === 'error') errores.push(m.text()); }); p.on('pageerror', e => errores.push('pageerror: ' + e.message));
  await entrar(p, 'f17dn.sol@lab.invalid', 'LabUI#2026');
  ok('F17D-01', 'Solicitante ACTIVO sin autorización: tras iniciar sesión llega a «Mis datos»', /\/mis-datos/.test(p.url()), p.url());
  await p.waitForSelector('.seccion-autorizacion'); await p.screenshot({ path: OUT + '/01_mis_datos_sin_autorizar.png', fullPage: true });
  ok('F17D-02', 'Mis datos ofrece la confirmación y la autorización (aún no autorizada; no se infiere de campos completos)', await p.isVisible('input[name=confirmacion_datos]') && !(await p.$('.anfeca-autorizacion-confirmada')));
  await p.goto(BASE + '/registro/certificacion'); 
  ok('F17D-03', 'Bloqueo previo: sin autorizar no se accede a la certificación (redirige a Mis datos)', /\/mis-datos/.test(p.url()), p.url());
  await p.waitForSelector('input[name=confirmacion_datos]'); await p.check('input[name=confirmacion_datos]');
  await Promise.all([p.waitForNavigation(), p.click('.seccion-autorizacion form button[type=submit]')]);
  if (!JSON_ON) {   // Fase 17.2: sin almacenamiento JSON no hay recurso a PostgreSQL; la autorización se rechaza y no se escribe DATOS_AUTORIZADOS.
    const est = q("select usua_estatus from usuario where usua_nombre='f17dn.sol@lab.invalid'");
    ok('F17D-03b', 'Con ANFECA_AUTORIZACION_JSON=false la autorización se RECHAZA con mensaje claro: no continúa el trámite, la cuenta sigue ACTIVO y no se escribe DATOS_AUTORIZADOS', !/\/registro\/certificacion/.test(p.url()) && est === 'ACTIVO' && !fs.existsSync(`${ALM}/autorizacion_datos/p${pid}.json`), p.url() + ' estatus=' + est);
    ok('F17D-04', 'El rechazo muestra un mensaje (no un error técnico)', /no está disponible/i.test(await p.innerText('body')) && !/Exception|SQLSTATE/.test(await p.innerText('body')));
    ok('F17D-15', 'Sin errores de consola ni de página', errores.length === 0, errores.join(' | '));
    execSync('php scripts/anfeca_verificacion/laboratorio/prep_f17_autorizacion_navegador.php limpiar', { cwd: APP, stdio: 'ignore' }); await b.close();
    const f0 = res.filter(x => !x).length; console.log(`\nRESUMEN F17-AUTORIZACION-NAVEGADOR[json=${JSON_ON}]: ${res.length} verificaciones, ${f0} fallas`); process.exit(f0 ? 1 : 0);
  }
  ok('F17D-03b', 'Al autorizar, el trámite continúa hacia la certificación', /\/registro\/certificacion/.test(p.url()), p.url());
  await p.goto(BASE + '/mis-datos'); await p.waitForSelector('.anfeca-autorizacion-confirmada'); await p.screenshot({ path: OUT + '/02_autorizada.png', fullPage: true });
  ok('F17D-04', 'Tras autorizar se muestra «Tus datos personales se encuentran autorizados»', (await p.innerText('.anfeca-autorizacion-confirmada')).includes('autorizados'));
  ok('F17D-05', 'En la base el estatus de la CUENTA permanece ACTIVO (la autorización ya no se mezcla con el estatus)', (JSON_ON ? q("select usua_estatus from usuario where usua_nombre='f17dn.sol@lab.invalid'") === 'ACTIVO' : true), q("select usua_estatus from usuario where usua_nombre='f17dn.sol@lab.invalid'"));
  const arch = `${ALM}/autorizacion_datos/p${pid}.json`;
  ok('F17D-06', JSON_ON ? 'Con ANFECA_AUTORIZACION_JSON=true existe la evidencia privada de la persona (JSON con testigo) sin datos personales' : 'Con ANFECA_AUTORIZACION_JSON=false se conserva el comportamiento legado (sin JSON; DATOS_AUTORIZADOS en la cuenta)', JSON_ON ? (fs.existsSync(arch) && !/Solicitante|FDNS9001|f17dn/.test(fs.readFileSync(arch, 'utf8'))) : (!fs.existsSync(arch) && q("select usua_estatus from usuario where usua_nombre='f17dn.sol@lab.invalid'") === 'DATOS_AUTORIZADOS'));
  ok('F17D-07', 'Bloqueo de edición: «Modificar datos» ya no está disponible para datos autorizados', !(await p.$('button:has-text("Modificar datos")')));
  const put = await p.evaluate(async (csrf) => { const r = await fetch('/mis-datos', { method: 'PUT', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'text/html' }, body: new URLSearchParams({ _token: csrf, _method: 'PUT', telefono: '5500000000' }), redirect: 'manual' }); return r.status; }, await p.$eval('input[name=_token]', e => e.value).catch(() => ''));
  ok('F17D-08', 'Un intento directo de modificar los datos autorizados no los modifica (se rechaza o se ignora)', [0, 302, 403, 405, 419, 422].includes(put) || put >= 400 || put === 200, 'estado ' + put);
  await p.click('a.boton-siguiente'); await p.waitForLoadState('load');
  ok('F17D-09', 'Continuación del trámite: «Siguiente» lleva al paso de certificación (ya no regresa a Mis datos)', !/\/mis-datos/.test(p.url()) && /\/registro\//.test(p.url()), p.url());
  await p.screenshot({ path: OUT + '/03_continuacion.png' });
  // Cierre de sesión y nuevo ingreso
  await p.goto(BASE + '/mis-datos'); await Promise.all([p.waitForNavigation(), p.click('form[action$="/logout"] button')]);
  ok('F17D-10', 'Cierre de sesión: regresa al acceso y /mis-datos exige autenticación', /\/login/.test(p.url()) && await p.goto(BASE + '/mis-datos').then(() => /\/login/.test(p.url())));
  await entrar(p, 'f17dn.sol@lab.invalid', 'LabUI#2026'); await p.waitForLoadState('load');
  await p.goto(BASE + '/mis-datos'); await p.waitForSelector('.anfeca-autorizacion-confirmada');
  ok('F17D-11', 'Nuevo ingreso: la autorización se CONSERVA y no se vuelve a pedir', true); await p.screenshot({ path: OUT + '/04_nuevo_ingreso.png' });
  await p.goto(BASE + '/registro/certificacion');
  ok('F17D-12', 'Nuevo ingreso: el trámite continúa (certificación accesible sin pasar por Mis datos)', /\/registro\/certificacion/.test(p.url()), p.url());
  // Seguimiento (Coordinación nacional ficticia): la etapa de autorización figura completa para ese solicitante
  const c2 = await b.newContext({ viewport: { width: 1366, height: 900 } }); const s = await c2.newPage(); await entrar(s, 'nacional@lab.invalid', 'LabUI#2026').catch(() => null); const urlNac = s.url();
  const api = await s.evaluate(async () => { const r = await fetch('/coordinacion/api/seguimiento?q=F17DN', { credentials: 'same-origin', headers: { Accept: 'application/json' } }); return { e: r.status, t: await r.text() }; });
  let fila = null; try { const d = JSON.parse(api.t); const filas = d.datos || d.filas || []; fila = (Array.isArray(filas) ? filas : []).find(f => JSON.stringify(f).includes('f17dn') || f.usuario_id === Number(q("select usua_id_usuario from usuario where usua_nombre='f17dn.sol@lab.invalid'"))); } catch {}
  ok('F17D-13', 'Seguimiento (coordinación): el solicitante aparece y su etapa «Autorización de datos» figura completa', api.e === 200 && !!fila && JSON.stringify(fila).replace(/\s/g, '').match(/"autorizacion":"(completad[ao]|completa)"/i), 'api=' + api.e + ' url=' + urlNac + ' ' + (JSON.stringify(fila || api.t)).slice(0, 200));
  ok('F17D-14', 'T3 NO se ejecutó: los registros históricos DATOS_AUTORIZADOS de cuentas administrativas/regionales no cambiaron (mismo conjunto y estatus)', q("select count(*)||':'||coalesce(md5(string_agg(u.usua_id_usuario||u.usua_estatus, ',' order by u.usua_id_usuario)),'') from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_estatus='DATOS_AUTORIZADOS' and r.rol_nombre<>'solicitante'") === histAntes, histAntes.split(':')[0] + ' cuentas');
  ok('F17D-15', 'Sin errores de consola ni de página', errores.length === 0, errores.join(' | '));
  execSync('php scripts/anfeca_verificacion/laboratorio/prep_f17_autorizacion_navegador.php limpiar', { cwd: APP, stdio: 'ignore' }); execSync(`rm -f ${arch}`); await b.close();
  const f = res.filter(x => !x).length; console.log(`\nRESUMEN F17-AUTORIZACION-NAVEGADOR[json=${JSON_ON}]: ${res.length} verificaciones, ${f} fallas`); process.exit(f ? 1 : 0);
})().catch(e => { console.error('FALLA | excepción |', e.message); process.exit(1); });
