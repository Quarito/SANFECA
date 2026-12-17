// ANFECA 1.1.1 · RC4 · PRUEBA PRINCIPAL DE ACEPTACIÓN (OBS-D02) en NAVEGADOR REAL contra el TAR instalado con APP_ENV=production: superusuario nacional → alta de un administrador técnico
// SIN administrador previo, sin facultad otorgada, sin emisores y con el Plan A cerrado; segunda alta sin intervención del primer administrador.
const { chromium } = require('playwright'); const fs = require('fs'); const { execSync } = require('child_process');
const BASE = process.env.BASE; const REL = process.env.REL; const EVID = process.env.EVID; const DB = process.env.DB; const ALM = process.env.ALM;
const PWS = 'Superusuario#2026-Lab'; let total = 0, fallos = 0;
const ver = (id, nombre, ok, det = '') => { total++; if (!ok) fallos++; console.log(`${ok ? 'OK   ' : 'FALLA'} | ${id} | ${nombre} | ${det}`); };
const sql = (q) => execSync(`psql -h ${process.env.PGHOST || '127.0.0.1'} -p ${process.env.PGPORT || 54329} -U ${process.env.PGUSER || 'postgres'} -d ${DB} -At -c "${q}"`).toString().trim();
const log = () => fs.readFileSync(`${REL}/storage/logs/laravel.log`, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=');
const liga = async (para, previa) => { for (let i = 0; i < 25; i++) { const t = log(); const bl = t.split(/\[\d{4}-\d\d-\d\d[^\]]*\]/); for (let k = bl.length - 1; k >= 0; k--) { if (bl[k].includes(`<${para}>`) || bl[k].includes(`To: ${para}`)) { const m = [...bl[k].matchAll(/invitacion-administrativa#(inv-[a-f0-9]{32})\.([a-f0-9]{64})/g)].pop(); if (m && (!previa || m[2] !== previa.token)) return { id: m[1], token: m[2] }; } } await new Promise(r => setTimeout(r, 400)); } return null; };
const shot = (p, n) => p.screenshot({ path: `${EVID}/${n}.png`, fullPage: true });
const archivos = (d) => { try { return fs.readdirSync(`${ALM}/${d}`).filter(f => f.endsWith('.json')); } catch { return []; } };
async function entrar(p, id, pw) { await p.goto(`${BASE}/login`); await p.fill('input[name=email]', id); await p.fill('input[name=password]', pw); await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => null), p.click('button[type=submit]')]); await p.waitForTimeout(700); }
async function invitar(p, correo, alias) {
  await p.goto(`${BASE}/coordinacion/altas-administrativas`); await p.waitForLoadState('networkidle'); await p.waitForTimeout(700);
  await p.fill('input[name=email]', correo); if (alias) await p.fill('input[name=alias]', alias); await p.fill('input[name=horas]', '72'); await p.fill('input[name=password]', PWS); await p.check('input[name=confirmar]');
  await p.click('button:has-text("Enviar invitación")'); await p.waitForTimeout(1500);
}
async function completar(b, l, correo, curp, rfc, nombre, apellido, pw) {
  const c = await b.newContext({ viewport: { width: 1280, height: 1000 } }); const p = await c.newPage(); await p.goto(`${BASE}/invitacion-administrativa#${l.id}.${l.token}`); await p.waitForLoadState('networkidle'); await p.waitForTimeout(1200);
  const form = (await p.locator('form[data-estado=valida]').count()) === 1;
  await p.fill('input[name=email]', correo); await p.fill('input[name=curp]', curp); await p.fill('input[name=rfc]', rfc); await p.fill('input[name=nombre]', nombre); await p.fill('input[name=apellido]', apellido); await p.fill('input[name=password]', pw); await p.fill('input[name=password_confirmation]', pw);
  await p.click('button[type=submit]'); await p.waitForTimeout(2000); const fin = (await p.locator('[data-estado=terminada]').count()) === 1; return { p, form, fin };
}
(async () => {
  const b = await chromium.launch(); const errs = []; const nuevo = async () => { const c = await b.newContext({ viewport: { width: 1280, height: 1000 } }); const p = await c.newPage(); p.on('pageerror', e => errs.push(String(e))); p.on('console', m => { if (m.type() === 'error' && !/favicon|419|422|429|403|401|net::ERR|Failed to load resource/.test(m.text())) errs.push(m.text()); }); return p; };
  // -------- estado inicial exacto del escenario de producción
  const supAntes = sql("select usua_id_usuario||'|'||usua_nombre||'|'||usua_estatus||'|'||usua_id_rol||'|'||md5(usua_contrasenia) from usuario where usua_nombre='nacional@lab.invalid'"); const persAntes = sql("select md5(p::text) from persona p where pers_id_persona=(select usua_id_persona from usuario where usua_nombre='nacional@lab.invalid')");
  ver('P0', 'Escenario: superusuario nacional operativo, 0 administradores técnicos, 0 vínculos, 0 facultades de emisión (sin emisores.json), Plan A cerrado, destinatario inexistente',
    sql("select count(*) from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where r.rol_nombre='admin'") === '0' && archivos('admin_tecnico').filter(f => f.startsWith('cuenta_')).length === 0 && !fs.existsSync(`${ALM}/admin_invitaciones/emisores.json`) && fs.existsSync(`${ALM}/admin_inicializacion/cierre.json`)
    && sql("select count(*) from persona where upper(pers_curp)='RCUA900101HDFRRN01'") === '0');
  const env = fs.readFileSync(`${REL}/.env`, 'utf8'); ver('P1', 'Configuración equivalente a producción: APP_ENV=production, APP_DEBUG=false, sin variables ni facilidades de laboratorio (ANFECA_*_LAB, llaves de prueba, emisores)', /^APP_ENV=production$/m.test(env) && /^APP_DEBUG=false$/m.test(env) && !/ANFECA_.*_LAB|EMISOR/i.test(env));
  // -------- 1–5 superusuario
  const su = await nuevo(); await su.goto(`${BASE}/login`); await su.waitForLoadState('networkidle'); await shot(su, 'p01_login');
  await entrar(su, 'nacional@lab.invalid', PWS); await shot(su, 'p02_superusuario_inicio');
  ver('A1', 'Paso 1–3: autenticación real del superusuario y acceso a Coordinación Nacional', /\/coordinacion/.test(su.url()), su.url());
  ver('A2', 'Paso 4: aparece «Altas administrativas» en el menú sin administrador técnico previo', (await su.locator('a:has-text("Altas administrativas")').count()) > 0);
  await su.click('a:has-text("Altas administrativas")'); await su.waitForLoadState('networkidle'); await su.waitForTimeout(900); await shot(su, 'p03_altas_vacia');
  ver('A3', 'Paso 5: la pantalla Altas administrativas abre y ofrece generar invitación', (await su.locator('input[name=email]').count()) === 1 && (await su.locator('button:has-text("Enviar invitación")').count()) === 1);
  // -------- 6–8 invitación
  await invitar(su, 'primer.admin@lab.invalid', 'primer.admin'); await shot(su, 'p04_invitacion_creada');
  const l1 = await liga('primer.admin@lab.invalid'); ver('A4', 'Pasos 6–8: invitación generada con la contraseña del superusuario; el correo (transporte de prueba) contiene el enlace', !!l1 && (await su.locator('tr[data-estado=pendiente]').count()) === 1);
  if (!l1) { await b.close(); process.exit(1); }
  // -------- 9–11 destinatario inexistente
  const r1 = await completar(b, l1, 'primer.admin@lab.invalid', 'RCUA900101HDFRRN01', 'RCUA900101AB1', 'Primer', 'Administrador', 'Primer-Admin#2026-pd'); await shot(r1.p, 'p05_destinatario_completado');
  ver('A5', 'Pasos 9–11: el destinatario (inexistente como persona y usuario) abre el enlace, registra sus datos y establece su contraseña', r1.form && r1.fin && sql("select count(*) from persona where upper(pers_curp)='RCUA900101HDFRRN01'") === '1');
  // -------- 12–13 nuevo administrador accede efectivamente
  const a1 = await nuevo(); await entrar(a1, 'primer.admin', 'Primer-Admin#2026-pd'); await shot(a1, 'p06_primer_admin_dentro');
  const r = await a1.goto(`${BASE}/admin/usuarios`); const rd = await a1.goto(`${BASE}/admin/diagnostico`);
  ver('A6', 'Pasos 12–13: el nuevo administrador inicia sesión y accede efectivamente a Administración técnica (Usuarios y Diagnóstico)', r.status() === 200 && rd.status() === 200 && /\/admin/.test(a1.url()), a1.url());
  // -------- 14 el superusuario conserva su perfil
  const supDesp = sql("select usua_id_usuario||'|'||usua_nombre||'|'||usua_estatus||'|'||usua_id_rol||'|'||md5(usua_contrasenia) from usuario where usua_nombre='nacional@lab.invalid'"); const persDesp = sql("select md5(p::text) from persona p where pers_id_persona=(select usua_id_persona from usuario where usua_nombre='nacional@lab.invalid')");
  const sx = await nuevo(); await entrar(sx, 'nacional@lab.invalid', PWS); const rt = await sx.goto(`${BASE}/admin/usuarios`);
  ver('A7', 'Paso 14: el superusuario conserva rol, contraseña, estatus y datos; NO adquirió acceso a Administración técnica', supAntes === supDesp && persAntes === persDesp && (rt.status() >= 300 || !/\/admin/.test(sx.url()) || sx.url().includes('login')), `${rt.status()} ${sx.url()}`);
  // -------- 15–17 segunda alta sin el primer administrador
  const su2 = await nuevo(); await entrar(su2, 'nacional@lab.invalid', PWS); ver('A8', 'Paso 15: el superusuario inicia sesión de nuevo y sigue viendo Altas administrativas', (await su2.locator('a:has-text("Altas administrativas")').count()) > 0 && !fs.existsSync(`${ALM}/admin_invitaciones/emisores.json`));
  await invitar(su2, 'segundo.admin@lab.invalid', 'segundo.admin'); const l2 = await liga('segundo.admin@lab.invalid');
  ver('A9', 'Paso 16: segunda invitación generada desde el mismo superusuario, sin intervención del primer administrador', !!l2 && l2.id !== l1.id);
  const r2 = await completar(b, l2, 'segundo.admin@lab.invalid', 'RCUB900101HDFRRN02', 'RCUB900101AB2', 'Segundo', 'Administrador', 'Segundo-Admin#2026-pd');
  ver('A10', 'Paso 17: alta del segundo administrador completada', r2.form && r2.fin);
  // -------- 18 cuentas independientes
  const a2 = await nuevo(); await entrar(a2, 'segundo.admin', 'Segundo-Admin#2026-pd'); const rs2 = await a2.goto(`${BASE}/admin/usuarios`); await shot(a2, 'p07_segundo_admin_dentro');
  const a1b = await nuevo(); await entrar(a1b, 'primer.admin', 'Primer-Admin#2026-pd'); const rs1 = await a1b.goto(`${BASE}/admin/usuarios`);
  const cruz = await nuevo(); await entrar(cruz, 'segundo.admin', 'Primer-Admin#2026-pd');
  ver('A11', 'Paso 18: ambas cuentas funcionan de forma independiente (cada una con su contraseña; no se cruzan) y el superusuario conserva la facultad', rs1.status() === 200 && rs2.status() === 200 && /login/.test(cruz.url()) && (await su2.goto(`${BASE}/coordinacion/altas-administrativas`)).status() === 200);
  ver('A12', 'Consumo único: los dos enlaces ya no pueden reutilizarse', await (async () => { const x = await nuevo(); await x.goto(`${BASE}/invitacion-administrativa#${l1.id}.${l1.token}`); await x.waitForTimeout(1500); const y = await nuevo(); await y.goto(`${BASE}/invitacion-administrativa#${l2.id}.${l2.token}`); await y.waitForTimeout(1500); return (await x.locator('[data-estado=invalida]').count()) === 1 && (await y.locator('[data-estado=invalida]').count()) === 1; })());
  ver('A13', 'Sin comandos, scripts ni archivos manuales: no existen mandatos, JSON de autorización ni emisores preconfigurados; solo los vínculos y estados generados por la aplicación', archivos('admin_tecnico').filter(f => f.startsWith('cuenta_')).length === 2 && archivos('admin_invitaciones').filter(f => f.startsWith('inv-')).length === 2 && !fs.existsSync(`${ALM}/admin_invitaciones/emisores.json`));
  ver('A14', 'Sin errores de JavaScript relevantes durante todo el recorrido', errs.length === 0, errs.slice(0, 2).join(' | '));
  await b.close(); console.log(`RESUMEN RC4-ACEPTACION-PRODUCCION: ${total} verificaciones, ${fallos} fallas`); process.exit(fallos ? 1 : 0);
})().catch(e => { console.log('ERROR', e.message); process.exit(2); });
