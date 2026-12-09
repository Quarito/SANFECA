// ANFECA · C01 · Navegador (Chromium/Playwright, laboratorio, datos ficticios): activación inicial del perfil técnico desde el navegador.
// Requiere el servidor de laboratorio en 127.0.0.1:8099 iniciado con ANFECA_ADMIN_INICIAL_CORREO=responsable.tecnico@lab.invalid y MAIL_MAILER=log
// (SOLO laboratorio: el registro de correo simulado permite leer el enlace; en producción la activación se niega con transporte simulado).
const { chromium } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = 'http://127.0.0.1:8099'; const APP = '/tmp/claude-0/labc5'; const OUT = process.env.OUT || '/tmp/claude-0/f17/shots_act'; const DB = 'certificacion_anfeca_lab_c5';
const AUT = 'responsable.tecnico@lab.invalid';
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | ${n}${d ? ' | ' + String(d).slice(0, 170) : ''}`); };
const limpiar = () => {
  q(`delete from comunicacion where comu_id_persona in (select usua_id_persona from usuario where usua_nombre='${AUT}')`);
  const per = q(`select usua_id_persona from usuario where usua_nombre='${AUT}'`);
  q(`delete from usuario where usua_nombre='${AUT}'`); if (per) q(`delete from persona where pers_id_persona=${per}`);
  q(`delete from rol_privilegio where ropr_id_rol in (select rol_id_rol from rol where rol_nombre='admin')`); q(`delete from rol where rol_nombre='admin'`); q(`delete from privilegio where priv_nombre in ('admin_tecnico','admin_usuarios')`);
};
(async () => {
  execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore' }); execSync('mkdir -p ' + OUT + ' && rm -rf ' + (process.env.ANFECA_ALMACEN_PRIVADO || '/tmp/claude-0/f17/almacen_act') + '/admin_inicializacion');
  limpiar();
  for (const [t, c] of [['rol', 'rol_id_rol'], ['privilegio', 'priv_id_privilegio'], ['rol_privilegio', 'ropr_id_rol_privilegio'], ['persona', 'pers_id_persona'], ['usuario', 'usua_id_usuario'], ['comunicacion', 'comu_id_comunicacion']]) q(`select setval(pg_get_serial_sequence('${t}','${c}'), greatest((select coalesce(max(${c}),1) from ${t}),1))`);
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-MX' }); const p = await ctx.newPage();
  const errores = []; p.on('console', m => { if (m.type() === 'error') errores.push(m.text()); }); p.on('pageerror', e => errores.push('pageerror: ' + e.message));
  // 1) Sin catálogo del perfil admin (la institución aún no lo registró y no hay autorización expresa): no disponible
  await p.goto(BASE + '/activacion-admin'); await p.waitForSelector('#vue-admin-activacion *');
  ok('F17A-01', 'Sin catálogo del perfil admin la pantalla informa que la activación no está disponible (sin formulario)', await p.isVisible('#activacion-no-disponible') && !(await p.$('#formulario-solicitud-activacion')));
  await p.screenshot({ path: OUT + '/01_no_disponible.png' });
  // 2) La institución registra el catálogo (fixture de laboratorio)
  q(`insert into rol(rol_nombre) values ('admin')`); q(`insert into privilegio(priv_nombre,priv_descripcion) values ('admin_tecnico','lab'),('admin_usuarios','lab')`);
  q(`insert into rol_privilegio(ropr_id_rol,ropr_id_privilegio) select r.rol_id_rol,p.priv_id_privilegio from rol r, privilegio p where r.rol_nombre='admin' and p.priv_nombre in ('admin_tecnico','admin_usuarios')`);
  await p.goto(BASE + '/activacion-admin'); await p.waitForSelector('#formulario-solicitud-activacion');
  ok('F17A-02', 'Con catálogo registrado aparece el formulario de solicitud (solo correo institucional)', true); await p.screenshot({ path: OUT + '/02_solicitud.png' });
  // 3) Un correo distinto: misma respuesta, sin enlace
  const marca = fs.existsSync(APP + '/storage/logs/laravel.log') ? fs.statSync(APP + '/storage/logs/laravel.log').size : 0;
  await p.fill('#email', 'otra.persona@lab.invalid'); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]);
  const igual1 = (await p.innerText('#activacion-enviada')).slice(0, 60);
  await p.waitForTimeout(800); const log1 = fs.readFileSync(APP + '/storage/logs/laravel.log').slice(marca).toString();
  ok('F17A-03', 'Un correo no autorizado recibe la MISMA pantalla de confirmación y no se emite ningún enlace', /solicitud-recibida/.test(p.url()) && !/completar#t=/.test(log1), p.url());
  // 4) Correo autorizado
  await p.goto(BASE + '/activacion-admin'); await p.fill('#email', AUT); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Enviar enlace")')]);
  ok('F17A-04', 'El correo autorizado recibe la misma pantalla (sin revelar si coincide)', (await p.innerText('#activacion-enviada')).slice(0, 60) === igual1);
  await p.screenshot({ path: OUT + '/03_enviada.png' }); await p.waitForTimeout(1500);
  const log2 = fs.readFileSync(APP + '/storage/logs/laravel.log').slice(marca).toString().replace(/=\r?\n/g, '').replace(/=3D/g, '=');
  const m = log2.match(/activacion-admin\/completar#t=([A-Za-z0-9_.-]+)&(?:amp;)?e=([^\s"<&]+)/);
  ok('F17A-05', 'El enlace llega por correo (transporte de laboratorio) con el token en el fragmento', !!m);
  const enlace = `${BASE}/activacion-admin/completar#t=${m[1]}&e=${m[2]}`;
  // 5) Enlace manipulado
  await p.goto(BASE + '/activacion-admin/completar#t=' + m[1].slice(0, -3) + 'abc&e=' + m[2]); await p.waitForSelector('#enlace-invalido');
  ok('F17A-06', 'Un enlace manipulado muestra «inválido» y no ofrece el formulario', !(await p.$('#formulario-activacion')));
  // 6) Enlace válido: el fragmento se retira de la URL
  await p.goto('about:blank'); await p.goto(enlace); await p.waitForSelector('#formulario-activacion');
  ok('F17A-07', 'Con el enlace válido se muestra el formulario y el token se retira de la barra de direcciones', !/#t=/.test(p.url()) && !p.url().includes(m[1]), p.url());
  await p.screenshot({ path: OUT + '/04_formulario.png' });
  // 7) Validaciones del formulario (contraseñas distintas)
  await p.fill('#nombre', 'Responsable'); await p.fill('#apellido', 'Tecnica'); await p.fill('#curp', 'retf900101mdfrrn01'); await p.fill('#rfc', 'retf900101ab1');
  await p.fill('#password', 'Activacion#2026-Lab'); await p.fill('#password_confirmation', 'Otra#Clave2026xx');
  ok('F17A-08', 'Contraseñas distintas: aviso visible y botón deshabilitado', await p.isVisible('.error-password') && await p.isDisabled('button:has-text("Activar perfil técnico")'));
  ok('F17A-09', 'CURP y RFC se normalizan a mayúsculas en el navegador', (await p.inputValue('#curp')) === 'RETF900101MDFRRN01' && (await p.inputValue('#rfc')) === 'RETF900101AB1');
  await p.fill('#password_confirmation', 'Activacion#2026-Lab'); await p.screenshot({ path: OUT + '/05_formulario_lleno.png' });
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Activar perfil técnico")')]);
  ok('F17A-10', 'La activación redirige al inicio de sesión con el mensaje de éxito', /\/login/.test(p.url()) && (await p.content()).includes('Perfil técnico activado'), p.url());
  ok('F17A-11', 'En la base: una persona, una cuenta con rol admin y correo registrado; sin solicitudes', q(`select count(*) from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_nombre='${AUT}' and r.rol_nombre='admin'`) === '1' && q(`select count(*) from solicitud where soli_id_persona=(select usua_id_persona from usuario where usua_nombre='${AUT}')`) === '0');
  // 8) Inicio de sesión y módulo
  await p.fill('input[name=email]', AUT); await p.fill('input[name=password]', 'Activacion#2026-Lab'); await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.waitForSelector('.adm .coord-tabla tbody tr');
  const menu = await p.$$eval('.coord-menu-item span:last-child', n => n.map(x => x.textContent.trim()));
  ok('F17A-12', 'El Admin activado inicia sesión y llega a su módulo con las CUATRO secciones', /\/admin\/usuarios$/.test(p.url()) && menu.join('|') === 'Usuarios|Seguimiento|Diagnóstico|Auditoría', menu.join('|'));
  await p.screenshot({ path: OUT + '/06_modulo.png' });
  const out = await b.newContext(); const p2 = await out.newPage();
  // 9) Cierre persistente: ni el enlace ni la pantalla vuelven a funcionar
  await p2.goto('about:blank'); await p2.goto(enlace); await p2.waitForSelector('#enlace-invalido');
  ok('F17A-13', 'El mismo enlace ya no sirve (uso único) tras la activación', !(await p2.$('#formulario-activacion')));
  await p2.goto(BASE + '/activacion-admin'); await p2.waitForSelector('#activacion-no-disponible');
  ok('F17A-14', 'La pantalla de activación queda cerrada (no disponible) de forma persistente', true); await p2.screenshot({ path: OUT + '/07_cerrada.png' });
  q(`update usuario set usua_estatus='INACTIVO' where usua_nombre='${AUT}'`); await p2.goto(BASE + '/activacion-admin'); await p2.waitForSelector('#activacion-no-disponible');
  ok('F17A-15', 'Con el Admin INACTIVO la activación NO se reabre', true);
  ok('F17A-16', 'Sin errores de consola ni de página', errores.length === 0, errores.join(' | '));
  q(`update usuario set usua_estatus='ACTIVO' where usua_nombre='${AUT}'`);
  limpiar(); await b.close();
  const f = res.filter(x => !x).length; console.log(`\nRESUMEN F17-ACTIVACION-NAVEGADOR: ${res.length} verificaciones, ${f} fallas`); process.exit(f ? 1 : 0);
})().catch(e => { console.error('FALLA | excepción |', e.message); try { limpiar(); } catch {} process.exit(1); });
