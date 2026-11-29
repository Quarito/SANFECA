// Se ejecuta desde la prueba HTTP con cookies de un usuario ficticio del laboratorio.
const { chromium } = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const [url, directorio, etapa] = process.argv.slice(2);
const cookies = JSON.parse(fs.readFileSync(0, 'utf8'));

const resoluciones = [
    ['1280x720', 1280, 609],
    ['1366x768', 1366, 657],
    ['1440x900', 1440, 789],
    ['1920x1080', 1920, 969],
];

(async () => {
    fs.mkdirSync(directorio, { recursive: true });
    const browser = await chromium.launch();
    const publico = await browser.newContext({ deviceScaleFactor: 1 });
    const solicitante = await browser.newContext({ deviceScaleFactor: 1 });
    await solicitante.addCookies(cookies.map(({ name, value }) => ({ name, value, url })));
    try {
        for (const [nombre, width, height] of resoluciones) {
            if (etapa === 'borrador') {
                const registro = await publico.newPage({ viewport: { width, height } });
                await registro.setViewportSize({ width, height });
                await registro.goto(url + '/registro/datos-personales');
                const cancelar = registro.getByRole('link', { name: 'Cancelar', exact: true });
                await cancelar.scrollIntoViewIfNeeded();
                if (nombre === '1366x768') await registro.screenshot({ path: directorio + '/registro_cancelar.png' });
                await cancelar.click();
                await registro.waitForURL('**/login');
                await registro.close();
            }

            const pagina = await solicitante.newPage({ viewport: { width, height } });
            await pagina.setViewportSize({ width, height });
            await pagina.goto(url + (etapa === 'borrador' ? '/registro/formacion-academica' : '/registro/documentos-probatorios'));
            if (etapa === 'borrador') {
                const selector = pagina.locator('button#titulo_origen');
                await selector.click();
                const buscar = pagina.getByPlaceholder('Buscar título…');
                await buscar.fill('ficticia');
                await pagina.getByRole('option', { name: 'Licenciatura Ficticia en Administración', exact: true }).waitFor();
                await pagina.getByRole('option', { name: 'No encuentro mi título', exact: true }).click();
                const captura = pagina.locator('input[name="titulo_origen_manual"]');
                await captura.fill('Licenciatura ficticia de interfaz');
                if (nombre === '1366x768') await pagina.screenshot({ path: directorio + '/titulo_manual.png' });
                await pagina.getByRole('button', { name: 'Volver al catálogo', exact: true }).click();
                await selector.waitFor();
                assert.equal(await captura.count(), 0);
                const guardar = pagina.getByRole('button', { name: 'Guardar', exact: true });
                await guardar.waitFor();
            } else {
                const leyendas = pagina.locator('.ayuda-documento');
                await leyendas.first().waitFor();
                const controles = pagina.locator('input.archivo-oculto[type=file]');
                assert.equal(await leyendas.count(), await controles.count());
                assert.ok((await leyendas.allTextContents()).every(t => t.trim() === 'PDF, JPG o PNG. Máximo 5 MB.'));
                if (nombre === '1366x768') {
                    await leyendas.first().scrollIntoViewIfNeeded();
                    await pagina.screenshot({ path: directorio + '/documentos_leyenda.png' });
                }
            }
            assert.ok(await pagina.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            console.log('APROBADA ' + etapa + ' ' + nombre + ' a 100 %');
            await pagina.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
