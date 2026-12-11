// ANFECA 1.1.1 · Escenario C en navegador (Chromium): solicitud de la liga, correo, formulario solo de contraseña, login y acceso a Administración técnica.
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = 'http://127.0.0.1:8099'; const REL = process.env.REL; const EVID = process.env.EVID;
const PW = 'Mi-Clave-Propia#2026-Nav';
let total = 0, fallos = 0;
const ver = (id, nombre, ok, det = '') => { total++; if (!ok) fallos++; console.log(`${ok ? 'OK   ' : 'FALLA'} | ${id} | ${nombre} | ${det}`); };
const ligaDelCorreo = () => {
  const t = fs.readFileSync(`${REL}/storage/logs/laravel.log`, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=');
  const m = [...t.matchAll(/recuperar-cuenta\/completar#t=([a-f0-9]{64})&(?:amp;)?e=([A-Za-z0-9._%+-]+)/g)].pop();
  return m ? { t: m[1], e: decodeURIComponent(m[2]) } : null;
};
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } }); const p = await ctx.newPage();
  const errs = []; p.on('pageerror', e => errs.push(String(e))); p.on('console', m => { if (m.type() === 'error') errs.push(m.text()); });
  await p.goto(`${BASE}/activacion-admin/recuperar-cuenta`); await p.waitForLoadState('networkidle');
  const txt0 = (await p.textContent('body')) || '';
  ver('N01', 'La pantalla de recuperación administrativa está disponible en el TAR desplegado (ruta + recursos Vite)', /correo|recuper/i.test(txt0) && (await p.locator('input').count()) > 0, `${(await p.locator('input').count())} campos`);
  await p.screenshot({ path: `${EVID}/n01_solicitud.png`, fullPage: true });
  await p.fill('input[type=email], input[name=email]', 'resp.nav@lab.invalid');
  await Promise.all([p.waitForLoadState('networkidle'), p.click('button[type=submit]')]);
  await p.waitForTimeout(800);
  ver('N02', 'Respuesta neutra tras solicitar la liga (sin revelar si la cuenta existe)', !/no existe|inexistente|no se encontr/i.test((await p.textContent('body')) || ''), p.url());
  await p.screenshot({ path: `${EVID}/n02_enviada.png`, fullPage: true });
  await new Promise(r => setTimeout(r, 1500));
  const l = ligaDelCorreo();
  ver('N03', 'El correo (registro de laboratorio) contiene una liga de un solo uso con token hex64 en el fragmento', !!l, l ? 'token presente' : 'sin liga');
  if (!l) { await b.close(); process.exit(1); }
  await p.goto(`${BASE}/activacion-admin/recuperar-cuenta/completar#t=${l.t}&e=${encodeURIComponent(l.e)}`); await p.waitForLoadState('networkidle'); await p.waitForTimeout(1000);
  const camposPw = await p.locator('input[type=password]').count();
  const nombre = await p.locator('input[name=nombre]').count();
  ver('N04', 'Formulario de recuperación: solo contraseña (y confirmación); sin nombre/apellidos de persona nueva', camposPw >= 2 && nombre === 0, `pw=${camposPw} nombre=${nombre}`);
  await p.screenshot({ path: `${EVID}/n04_formulario.png`, fullPage: true });
  await p.locator('input[type=password]').nth(0).fill(PW); await p.locator('input[type=password]').nth(1).fill(PW);
  await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => null), p.click('button[type=submit]')]);
  await p.waitForTimeout(1200);
  ver('N05', 'Recuperación completada: redirige al inicio de sesión', /\/login/.test(p.url()), p.url());
  await p.screenshot({ path: `${EVID}/n05_login.png`, fullPage: true });
  await p.fill('input[name=email]', 'resp.nav'); await p.fill('input[name=password]', PW);
  await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => null), p.click('button[type=submit]')]);
  await p.waitForTimeout(1200);
  ver('N06', 'Login con el alias y la contraseña propia: ingresa a Administración técnica', /\/admin/.test(p.url()), p.url());
  await p.screenshot({ path: `${EVID}/n06_admin.png`, fullPage: true });
  const r = await p.goto(`${BASE}/admin/usuarios`); ver('N07', 'Gestión de usuarios (facultad `usuarios`) disponible', r.status() === 200, String(r.status()));
  const r2 = await p.goto(`${BASE}/coordinacion`); ver('N08', 'Sin acceso a Coordinación (facultades académicas)', r2.status() >= 300 || !/coordinaci[oó]n/i.test(p.url()) || /login|\/admin|403/.test(p.url()), p.url() + ' ' + r2.status());
  // la liga es de un solo uso
  const p2 = await ctx.newPage(); await ctx.clearCookies();
  await p2.goto(`${BASE}/activacion-admin/recuperar-cuenta/completar#t=${l.t}&e=${encodeURIComponent(l.e)}`); await p2.waitForLoadState('networkidle'); await p2.waitForTimeout(1200);
  ver('N09', 'La liga ya usada no vuelve a funcionar (mensaje de enlace no válido/ya utilizado)', /ya fue utiliz|ya se utiliz|no es v[aá]lid|vencid|sustituid|consumid|expir/i.test((await p2.textContent('body')) || ''));
  await p2.screenshot({ path: `${EVID}/n09_reuso.png`, fullPage: true });
  ver('N10', 'Sin errores de consola/JS durante el flujo', errs.filter(e => !/favicon|net::ERR/i.test(e)).length === 0, errs.slice(0, 2).join(' | '));
  await b.close();
  console.log(`RESUMEN F111-NAVEGADOR: ${total} verificaciones, ${fallos} fallas`); process.exit(fallos ? 1 : 0);
})().catch(e => { console.log('ERROR', e.message); process.exit(2); });
