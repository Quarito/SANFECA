// ANFECA 1.1.1 · Plan D · NAVEGADOR (Chromium) sobre el TAR empaquetado: todo el ciclo desde el navegador, sin Artisan, SQL, scripts, llaves ni JSON.
const { chromium } = require('playwright'); const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8099'; const REL = process.env.REL; const EVID = process.env.EVID;
const PWO = 'Operador#2026-Lab'; let total = 0, fallos = 0;
const ver = (id, nombre, ok, det = '') => { total++; if (!ok) fallos++; console.log(`${ok ? 'OK   ' : 'FALLA'} | ${id} | ${nombre} | ${det}`); };
const log = () => fs.readFileSync(`${REL}/storage/logs/laravel.log`, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=');
const ultimaLiga = (para) => { const t = log(); const bloques = t.split(/\[\d{4}-\d\d-\d\d[^\]]*\]/); for (let i = bloques.length - 1; i >= 0; i--) { if (bloques[i].includes(`To: ${para}`) || bloques[i].includes(`<${para}>`)) { const m = [...bloques[i].matchAll(/invitacion-administrativa#(inv-[a-f0-9]{32})\.([a-f0-9]{64})/g)].pop(); if (m) return { id: m[1], token: m[2] }; } } return null; };
const esperarLiga = async (para, previa) => { for (let i = 0; i < 20; i++) { const l = ultimaLiga(para); if (l && (!previa || l.token !== previa.token)) return l; await new Promise(r => setTimeout(r, 400)); } return null; };
const shot = async (p, n) => p.screenshot({ path: `${EVID}/${n}.png`, fullPage: true });
async function entrar(p, id, pw, destino) { await p.goto(`${BASE}/login`); await p.fill('input[name=email]', id); await p.fill('input[name=password]', pw); await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => null), p.click('button[type=submit]')]); await p.waitForTimeout(600); }
async function enviarForm(p, datos, boton) {
  for (const [k, v] of Object.entries(datos)) { const el = p.locator(`[name="${k}"]`).first(); const tipo = await el.getAttribute('type'); if (tipo === 'checkbox') await el.check(); else if ((await el.evaluate(n => n.tagName)) === 'SELECT') await el.selectOption(String(v)); else await el.fill(String(v)); }
  await p.click(boton); await p.waitForTimeout(1500);
}
(async () => {
  const b = await chromium.launch(); const errs = [];
  const nuevo = async () => { const c = await b.newContext({ viewport: { width: 1280, height: 1000 } }); const p = await c.newPage(); p.on('pageerror', e => errs.push(String(e))); p.on('console', m => { if (m.type() === 'error' && !/favicon|419|422|429|403|401|net::ERR|Failed to load resource/.test(m.text())) errs.push(m.text()); }); return p; };
  // ---------------------------------------------------------------- operador
  const op = await nuevo(); await entrar(op, 'nacional@lab.invalid', PWO);
  ver('W01', 'El superusuario emisor inicia sesión; en Coordinación aparece «Altas administrativas» en el menú', (await op.locator('a:has-text("Altas administrativas")').count()) > 0, op.url());
  await op.click('a:has-text("Altas administrativas")'); await op.waitForLoadState('networkidle'); await op.waitForTimeout(800); await shot(op, 'w01_panel');
  ver('W02', 'Panel Altas administrativas: formulario con correo, alias, vigencia y confirmación con su contraseña', (await op.locator('input[name=email]').count()) === 1 && (await op.locator('input[name=alias]').count()) === 1 && (await op.locator('input[name=horas]').count()) === 1 && (await op.locator('input[name=password]').count()) >= 1);
  // alta 1 (persona nueva)
  await enviarForm(op, { email: 'primera.web@lab.invalid', alias: 'primera.web', horas: 72, password: PWO, confirmar: true }, 'button:has-text("Enviar invitación")'); await shot(op, 'w03_creada');
  const l1 = await esperarLiga('primera.web@lab.invalid');
  ver('W03', 'Se envía automáticamente el correo con el enlace y la invitación aparece en la lista como pendiente', !!l1 && (await op.locator('tr[data-estado=pendiente]').count()) >= 1, l1 ? 'enlace recibido' : 'sin enlace');
  if (!l1) { await b.close(); console.log('ABORTA'); process.exit(1); }
  const dest = await nuevo(); await dest.goto(`${BASE}/invitacion-administrativa#${l1.id}.${l1.token}`); await dest.waitForLoadState('networkidle'); await dest.waitForTimeout(1200);
  ver('W04', 'Destinatario: pantalla pública válida; el secreto se retira de la URL/historial', (await dest.locator('form[data-estado=valida]').count()) === 1 && !dest.url().includes('#'), dest.url());
  await shot(dest, 'w04_destinatario');
  await dest.fill('input[name=email]', 'primera.web@lab.invalid'); await dest.fill('input[name=curp]', 'PRWE900101HDFRRN21'); await dest.fill('input[name=rfc]', 'PRWE900101AB1');
  await dest.fill('input[name=nombre]', 'Primera'); await dest.fill('input[name=apellido]', 'Web'); await dest.fill('input[name=password]', 'Primera-Web#2026-pd'); await dest.fill('input[name=password_confirmation]', 'Primera-Web#2026-pd');
  await dest.click('button[type=submit]'); await dest.waitForTimeout(2000); await shot(dest, 'w05_alta_completada');
  ver('W05', 'El destinatario confirma su correo y datos, establece su contraseña y el alta se concluye', (await dest.locator('[data-estado=terminada]').count()) === 1 && /primera\.web/.test((await dest.textContent('body')) || ''));
  const adm = await nuevo(); await entrar(adm, 'primera.web', 'Primera-Web#2026-pd'); await shot(adm, 'w06_admin');
  ver('W06', 'Ingresa con sus propias credenciales a Administración técnica (Usuarios); ve «Emisores de invitaciones»', /\/admin/.test(adm.url()) && (await adm.locator('a:has-text("Emisores de invitaciones")').count()) > 0, adm.url());
  const re = await nuevo(); await re.goto(`${BASE}/invitacion-administrativa#${l1.id}.${l1.token}`); await re.waitForTimeout(1500);
  ver('W07', 'Reutilización del enlace consumido: pantalla de enlace no válido', (await re.locator('[data-estado=invalida]').count()) === 1, ((await re.textContent('body')) || '').replace(/\s+/g, ' ').slice(-160));
  // ---------------------------------------------------------------- renovar / reenviar / revocar
  await op.reload(); await op.waitForLoadState('networkidle'); await op.waitForTimeout(600);
  await enviarForm(op, { email: 'segunda.web@lab.invalid', horas: 24, password: PWO, confirmar: true }, 'button:has-text("Enviar invitación")');
  const l2a = await esperarLiga('segunda.web@lab.invalid'); if (!l2a) { await shot(op, 'w08_error'); console.log('AVISO:', await op.locator('[data-aviso]').allTextContents()); }
  await op.waitForTimeout(61000);   // intervalo mínimo entre envíos (60 s)
  await op.fill('input[name=password_accion]', PWO); await op.locator('tr[data-estado=pendiente]').first().locator('button:has-text("Renovar")').click(); await op.waitForTimeout(1500);
  const l2b = await esperarLiga('segunda.web@lab.invalid', l2a); await shot(op, 'w08_renovada'); console.log('AVISO:', JSON.stringify(await op.locator('[data-aviso]').allTextContents()), 'l2a=', !!l2a, 'l2b=', !!l2b);
  const v2 = await nuevo(); await v2.goto(`${BASE}/invitacion-administrativa#${l2a.id}.${l2a.token}`); await v2.waitForTimeout(1500);
  ver('W08', 'Renovación: llega un enlace nuevo y el anterior queda invalidado', !!l2b && l2b.token !== l2a.token && (await v2.locator('[data-estado=invalida]').count()) === 1);
  await op.fill('input[name=password_accion]', PWO); await op.locator('tr[data-estado=pendiente]').first().locator('button:has-text("Revocar")').click(); await op.waitForTimeout(1500); await shot(op, 'w09_revocada');
  const v3 = await nuevo(); await v3.goto(`${BASE}/invitacion-administrativa#${l2b.id}.${l2b.token}`); await v3.waitForTimeout(1500);
  ver('W09', 'Revocación desde el navegador: el enlace deja de funcionar y la invitación se muestra revocada', (await v3.locator('[data-estado=invalida]').count()) === 1 && (await op.locator('tr[data-estado=revocada]').count()) >= 1);
  // ---------------------------------------------------------------- recuperación controlada de cuenta existente
  await op.reload(); await op.waitForLoadState('networkidle'); await op.waitForTimeout(600);
  await op.selectOption('select[name=operacion]', 'recuperar'); await op.waitForTimeout(300);
  const opciones = await op.locator('select[name=usuario] option').allTextContents();
  ver('W10', 'Recuperación controlada: solo se ofrecen cuentas admin existentes sin vínculo (la histórica no aparece; la manual sí)', opciones.some(t => /manual\.web/.test(t)) && !opciones.some(t => /hist\.web/.test(t)), opciones.join(' | '));
  await op.selectOption('select[name=usuario]', { label: opciones.find(t => /manual\.web/.test(t)) }); await op.fill('input[name=email]', 'manual.web@lab.invalid'); await op.fill('input[name=horas]', '24'); await op.fill('input[name=password]', PWO); await op.check('input[name=confirmar]');
  await op.click('button:has-text("Enviar invitación")'); await op.waitForTimeout(1500);
  console.log('AVISO4:', JSON.stringify(await op.locator('[data-aviso]').allTextContents())); await shot(op, 'w10_recuperacion');
  const l4 = await esperarLiga('manual.web@lab.invalid');
  const d4 = await nuevo(); d4.on('response', async r => { if (r.url().includes('/estado')) console.log('ESTADO4:', r.status(), (await r.text()).slice(0, 120)); }); await d4.goto(`${BASE}/invitacion-administrativa#${l4.id}.${l4.token}`); await d4.waitForTimeout(1200);
  console.log('D4:', ((await d4.textContent('body')) || '').replace(/\s+/g, ' ').slice(0, 200)); await shot(d4, 'w11_destinatario_recuperacion');
  ver('W11', 'La pantalla del destinatario distingue la recuperación (no pide nombre) y exige CURP/RFC de la persona', (await d4.locator('input[name=nombre]').count()) === 0 && (await d4.locator('input[name=curp]').count()) === 1);
  await d4.fill('input[name=email]', 'manual.web@lab.invalid'); await d4.fill('input[name=curp]', 'PWMA900101HDFRRN02'); await d4.fill('input[name=rfc]', 'PWMA900101AB2'); await d4.fill('input[name=password]', 'Manual-Web#2026-pd'); await d4.fill('input[name=password_confirmation]', 'Manual-Web#2026-pd');
  await d4.click('button[type=submit]'); await d4.waitForTimeout(2000);
  const m = await nuevo(); await entrar(m, 'manual.web', 'Manual-Web#2026-pd');
  ver('W12', 'Cuenta existente recuperada: la MISMA cuenta ingresa con la contraseña nueva a Administración técnica', (await d4.locator('[data-estado=terminada]').count()) === 1 && /\/admin/.test(m.url()), m.url());
  // ---------------------------------------------------------------- facultad de emisión desde Administración técnica
  await adm.goto(`${BASE}/admin/emisores`); await adm.waitForLoadState('networkidle'); await adm.waitForTimeout(800); await shot(adm, 'w13_emisores');
  const filaN2 = adm.locator('tr[data-emisor]', { hasText: 'nac2.web@lab.invalid' });
  ver('W13', 'El administrador técnico ve a los superusuarios nacionales y su situación (nac2 con facultad por rol, sin que nadie se la haya otorgado)', (await filaN2.count()) === 1 && /por rol/.test((await filaN2.textContent()) || ''));
  const n2 = await nuevo(); await entrar(n2, 'nac2.web@lab.invalid', 'Nac2-Pass#2026-Lab'); await n2.goto(`${BASE}/coordinacion/altas-administrativas`); await n2.waitForTimeout(800);
  ver('W14', 'OBS-D02: nac2 (superusuario nacional) abre Altas administrativas por su rol, sin otorgamiento previo', (await n2.locator('input[name=email]').count()) === 1, n2.url());
  // OBS-E01: invitación emitida por nac2 ANTES del retiro; el retiro la invalida y rehabilitar NO la reactiva; solo una renovación autorizada genera un enlace nuevo
  await enviarForm(n2, { email: 'obs.web@lab.invalid', horas: 24, password: 'Nac2-Pass#2026-Lab', confirmar: true }, 'button:has-text("Enviar invitación")');
  const lObs = await esperarLiga('obs.web@lab.invalid');
  ver('W14b', 'nac2 emite una invitación antes de perder la facultad', !!lObs);
  await adm.reload(); await adm.waitForTimeout(800); const fN2 = adm.locator('tr[data-emisor]', { hasText: 'nac2.web@lab.invalid' });
  await fN2.locator('input[type=password]').fill('Primera-Web#2026-pd'); await fN2.locator('button:has-text("Retirar")').click(); await adm.waitForTimeout(1500);
  const r403 = await n2.goto(`${BASE}/coordinacion/altas-administrativas`);
  ver('W15', 'Al retirar la facultad, nac2 pierde el acceso (403)', r403.status() === 403, String(r403.status()));
  const fR = adm.locator('tr[data-emisor]', { hasText: 'nac2.web@lab.invalid' }); await adm.reload(); await adm.waitForTimeout(800);
  await adm.locator('tr[data-emisor]', { hasText: 'nac2.web@lab.invalid' }).locator('input[type=password]').fill('Primera-Web#2026-pd'); await adm.locator('tr[data-emisor]', { hasText: 'nac2.web@lab.invalid' }).locator('button:has-text("Otorgar")').click(); await adm.waitForTimeout(1500);
  const vObs = await nuevo(); await vObs.goto(`${BASE}/invitacion-administrativa#${lObs.id}.${lObs.token}`); await vObs.waitForTimeout(1500);
  ver('W15b', 'OBS-E01: tras RETIRAR y REHABILITAR al emisor, el enlace anterior NO se reactiva (pantalla de enlace no válido)', (await vObs.locator('[data-estado=invalida]').count()) === 1);
  await n2.goto(`${BASE}/coordinacion/altas-administrativas`); await n2.waitForTimeout(1200); await shot(n2, 'w15c_invalidada');
  ver('W15c', 'La lista del emisor rehabilitado muestra la invitación «invalidada» (puede renovarse; no está vigente)', (await n2.locator('tr[data-estado=invalidada]').count()) === 1);
  await n2.waitForTimeout(61000); await n2.fill('input[name=password_accion]', 'Nac2-Pass#2026-Lab'); await n2.locator('tr[data-estado=invalidada]').first().locator('button:has-text("Renovar")').click(); await n2.waitForTimeout(1500);
  const lObs2 = await esperarLiga('obs.web@lab.invalid', lObs); const vObs2 = await nuevo(); await vObs2.goto(`${BASE}/invitacion-administrativa#${lObs2.id}.${lObs2.token}`); await vObs2.waitForTimeout(1500);
  const vObs3 = await nuevo(); await vObs3.goto(`${BASE}/invitacion-administrativa#${lObs.id}.${lObs.token}`); await vObs3.waitForTimeout(1500);
  ver('W15d', 'La renovación autorizada genera un token NUEVO que sí vale; el anterior sigue inutilizable', !!lObs2 && lObs2.token !== lObs.token && (await vObs2.locator('form[data-estado=valida]').count()) === 1 && (await vObs3.locator('[data-estado=invalida]').count()) === 1);
  // ---------------------------------------------------------------- denegaciones, CSRF y limitación de intentos
  const s = await nuevo(); const rs = await s.goto(`${BASE}/coordinacion/altas-administrativas`);
  ver('W16', 'Sin sesión no se accede al panel (redirige a acceso)', /\/login/.test(s.url()), s.url());
  const rcsrf = await op.context().request.post(`${BASE}/coordinacion/altas-administrativas`, { data: { accion: 'crear' }, headers: { Accept: 'application/json' }, failOnStatusCode: false }); const csrf = rcsrf.status();   // misma sesión y cookies, SIN token CSRF
  ver('W17', 'CSRF: una operación sin token se rechaza (419)', csrf === 419, String(csrf));
  const cod = await op.evaluate(async () => { const t = document.querySelector('meta[name=csrf-token]')?.content; let n429 = 0; for (let i = 0; i < 14; i++) { const r = await fetch('/coordinacion/altas-administrativas', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': t }, body: JSON.stringify({ accion: 'crear', operacion: 'alta', email: `thr${i}@lab.invalid`, password: 'mala', confirmar: true }) }); if (r.status === 429) n429++; } return n429; });
  ver('W18', 'Limitación de intentos: tras 10 operaciones por minuto el panel responde 429', cod > 0, String(cod));
  const p429 = await dest.evaluate(async () => { let n = 0; for (let i = 0; i < 14; i++) { const r = await fetch('/invitacion-administrativa', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' }, body: JSON.stringify({ id: 'inv-' + '0'.repeat(32), token: 'a'.repeat(64), email: 'x@lab.invalid', curp: 'AAAA900101HDFRRN01', rfc: 'AAAA900101AB1', password: 'x'.repeat(12), password_confirmation: 'x'.repeat(12) }) }); if (r.status === 429) n++; if (r.status === 419) return -419; } return n; });
  ver('W19', 'La pantalla pública también limita intentos (o exige token CSRF)', p429 !== 0, String(p429));
  const h = await nuevo(); await entrar(h, 'hist.web@lab.invalid', 'Historica#2026-Lab');
  ver('W20', 'Administrador histórico (plan C): conserva su acceso a Administración técnica tras todo el ciclo', /\/admin/.test(h.url()), h.url());
  const rv = await nuevo(); await entrar(rv, 'rev.web@lab.invalid', 'Historica#2026-Lab'); const rrv = await rv.goto(`${BASE}/admin/usuarios`);
  ver('W20b', 'Revocación HISTÓRICA respetada: el administrador revocado (plan C) sigue SIN acceso tras todo el ciclo de Plan D; el cierre del Plan A permanece', (rrv.status() >= 300 || !/\/admin\/usuarios$/.test(rv.url())) && fs.existsSync(`${process.env.ALM}/admin_inicializacion/cierre.json`), `${rrv.status()} ${rv.url()}`);
  ver('W21', 'Sin errores de consola/JS durante todo el recorrido', errs.length === 0, errs.slice(0, 2).join(' | '));
  await b.close(); console.log(`RESUMEN PLAND-NAVEGADOR: ${total} verificaciones, ${fallos} fallas`); process.exit(fallos ? 1 : 0);
})().catch(e => { console.log('ERROR', e.message); process.exit(2); });
