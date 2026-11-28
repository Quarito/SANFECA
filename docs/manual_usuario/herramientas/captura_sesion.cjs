const { chromium } = require('playwright');
const D = process.env.DIR, U = 'http://127.0.0.1:8189';
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1366, height: 768 } });
  await p.goto(U + '/login'); await p.fill('#email', process.env.CORREO); await p.fill('#password', 'ManualFicticio#2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.goto(U + '/panel', { waitUntil: 'networkidle' });
  await p.waitForSelector('#anfeca-sesion-aviso:not([hidden])', { state: 'visible', timeout: 90000 });
  await p.waitForTimeout(3000);
  await p.screenshot({ path: D + '/S38_sesion_aviso_inactividad.png', fullPage: false });
  console.log('aviso:', (await p.textContent('#anfeca-sesion-aviso')).replace(/\s+/g, ' ').trim());
  await p.waitForURL(/sesion-finalizada|login/, { timeout: 90000 });
  await p.waitForLoadState('networkidle');
  await p.screenshot({ path: D + '/S39_sesion_finalizada.png', fullPage: true });
  console.log('final:', p.url(), (await p.textContent('body')).replace(/\s+/g, ' ').trim().slice(0, 300));
  await b.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
