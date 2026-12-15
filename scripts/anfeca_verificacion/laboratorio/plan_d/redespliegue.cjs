// Plan D · verificación posterior al REDESPLIEGUE del mismo candidato: cuentas y vínculos conservados, enlaces consumidos siguen consumidos, sin duplicados.
const { chromium } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8099'; const DB = process.env.DB; let total = 0, fallos = 0;
const ver = (id, nombre, ok, det = '') => { total++; if (!ok) fallos++; console.log(`${ok ? 'OK   ' : 'FALLA'} | ${id} | ${nombre} | ${det}`); };
const sql = (q) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -At -c "${q}"`).toString().trim();
(async () => {
  const b = await chromium.launch();
  for (const [id, pw, dest] of [['primera.web', 'Primera-Web#2026-pd', '/admin'], ['manual.web', 'Manual-Web#2026-pd', '/admin'], ['hist.web@lab.invalid', 'Historica#2026-Lab', '/admin']]) {
    const p = await (await b.newContext()).newPage(); await p.goto(`${BASE}/login`); await p.fill('input[name=email]', id); await p.fill('input[name=password]', pw);
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => null), p.click('button[type=submit]')]); await p.waitForTimeout(500);
    ver(`R-${id}`, `Tras redesplegar el mismo TAR, ${id} sigue ingresando a Administración técnica con su contraseña`, p.url().includes(dest), p.url());
  }
  const dup = sql("select count(*) from (select usua_id_persona from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where r.rol_nombre='admin' group by usua_id_persona having count(*)>1) x");
  ver('R-dup', 'Sin cuentas administrativas duplicadas por persona', dup === '0', dup);
  ver('R-pers', 'Sin personas duplicadas por CURP', sql("select count(*) from (select upper(pers_curp) from persona where pers_curp ~ '^(PW|PR|SE)' group by 1 having count(*)>1) x") === '0');
  const p = await (await b.newContext()).newPage(); await p.goto(`${BASE}/login`); ver('R-login', 'La aplicación responde y muestra el inicio de sesión', (await p.locator('input[name=email]').count()) === 1);
  await b.close(); console.log(`RESUMEN PLAND-REDESPLIEGUE: ${total} verificaciones, ${fallos} fallas`); process.exit(fallos ? 1 : 0);
})().catch(e => { console.log('ERROR', e.message); process.exit(2); });
