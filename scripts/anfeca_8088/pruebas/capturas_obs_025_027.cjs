// OBS-025 y OBS-027 · Capturas reales (Chromium, 1366×657 efectivo, 100 %) con datos ficticios de laboratorio.
// Uso: node capturas_obs_025_027.cjs <URL> <cuentas.json> <salida> <obs025|vigente|sin|futura|vencida>
const { chromium } = require('playwright');
const fs = require('fs');
const [URL, CUENTAS, SALIDA, MODO] = process.argv.slice(2);
const c = JSON.parse(fs.readFileSync(CUENTAS, 'utf8'));
const espera = (ms) => new Promise((r) => setTimeout(r, ms));
(async () => {
    fs.mkdirSync(SALIDA, { recursive: true });
    const b = await chromium.launch();
    const ctx = await b.newContext({ viewport: { width: 1366, height: 657 } });
    const p = await ctx.newPage();
    const entrar = async (cuenta) => {
        await p.goto(URL + '/login'); await p.fill('#email', c[cuenta]); await p.fill('#password', 'ClaveFicticia#2026');
        await Promise.all([p.waitForNavigation(), p.click('.botones button[type=submit]')]);
    };
    if (MODO === 'obs025') {
        await entrar('formacion');
        const casos = [['solo_nombre', '0000101'], ['con_escuela', '0000102'], ['con_campus', '0000103'], ['con_sede', '0000104'],
            ['todos_los_campos_ceros_iniciales', '0704058'], ['nombre_extenso', '0000106'], ['inexistente', '0999999']];
        const res = [];
        for (const [nombre, numero] of casos) {
            await p.goto(URL + '/registro/formacion-academica', { waitUntil: 'networkidle' });
            await p.fill('#numero_afiliacion', numero); await espera(1500);
            const caja = p.locator('.procedencia');
            await caja.scrollIntoViewIfNeeded();
            await caja.screenshot({ path: `${SALIDA}/obs025_${nombre}.png` });
            res.push(await p.evaluate((n) => ({ caso: n, valor_capturado: document.querySelector('#numero_afiliacion').value,
                institucion: document.querySelector('.procedencia-nombre')?.textContent.trim() || null,
                zona: document.querySelector('.procedencia-zona')?.textContent.trim() || null,
                complementarios: [...document.querySelectorAll('.procedencia-dato dt')].map((d) => d.textContent.trim()),
                aviso: document.querySelector('#aviso-afiliacion')?.textContent.trim(),
                alto: Math.round(document.querySelector('.procedencia').getBoundingClientRect().height) }), nombre));
        }
        await p.setViewportSize({ width: 390, height: 844 });
        await p.goto(URL + '/registro/formacion-academica', { waitUntil: 'networkidle' });
        await p.fill('#numero_afiliacion', '0704058'); await espera(1500);
        await p.locator('.procedencia').screenshot({ path: `${SALIDA}/obs025_movil_390.png` });
        fs.writeFileSync(`${SALIDA}/obs025_resultados.json`, JSON.stringify(res, null, 1));
        console.log(JSON.stringify(res, null, 1));
    } else {
        await entrar('certificacion');
        await p.goto(URL + '/registro/certificacion', { waitUntil: 'networkidle' });
        await p.screenshot({ path: `${SALIDA}/obs027_${MODO}.png` });
        console.log(MODO, await p.evaluate(() => (document.querySelector('#aviso-convocatoria')?.innerText || 'formulario: ' +
            [...document.querySelectorAll('input[name=certificacion]')].map((i) => i.value).join(','))));
    }
    await b.close();
})();
