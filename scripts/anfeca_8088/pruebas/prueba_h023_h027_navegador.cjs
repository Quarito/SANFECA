// H-023 a H-027 en Chromium al 100 % de zoom. Sesiones ficticias por stdin: {certificacion, formacion, documentos, compromiso, enviada}.
const { chromium } = require('playwright');
const fs = require('node:fs');
const [url, dir] = process.argv.slice(2);
const sesiones = JSON.parse(fs.readFileSync(0, 'utf8'));
let fallas = 0;
const prueba = (id, nombre, ok, detalle = '') => { if (!ok) fallas++; console.log(`${ok ? 'APROBADA' : 'FALLIDA '} [${id}] ${nombre}${detalle ? ' — ' + detalle : ''}`); };
const RES = [[1366, 657, '1366x768'], [1440, 789, '1440x900'], [1536, 753, '1536x864'], [1920, 969, '1920x1080']];

async function pagina(b, sesion, w = 1366, h = 657) {
    const ctx = await b.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: 1 });
    await ctx.addCookies(sesiones[sesion].map(({ name, value }) => ({ name, value, url })));
    const p = await ctx.newPage(); p.errores = [];
    p.on('pageerror', e => p.errores.push(String(e))); p.on('console', m => m.type() === 'error' && p.errores.push(m.text()));
    return p;
}
const medir = p => p.evaluate(() => { const f = document.querySelector('footer')?.getBoundingClientRect();
    return { v: Math.max(0, document.documentElement.scrollHeight - innerHeight), h: Math.max(0, document.documentElement.scrollWidth - innerWidth),
        pie: f ? Math.abs(Math.round(f.bottom + scrollY) - Math.max(document.documentElement.scrollHeight, innerHeight)) <= 1 : false }; });

(async () => {
    fs.mkdirSync(dir, { recursive: true });
    const b = await chromium.launch();
    try {
        // H-023 / H-024 captura
        let p = await pagina(b, 'certificacion');
        await p.goto(url + '/registro/certificacion'); await p.waitForTimeout(400);
        const org = await p.evaluate(() => ({ titulo: [...document.querySelectorAll('.seccion-certificacion-vue h2')].map(e => e.textContent.trim()),
            texto: document.querySelector('.seccion-certificacion-vue .descripcion-certificacion')?.textContent.trim(),
            opciones: [...document.querySelectorAll('input[name=organismo]')].map(i => [i.parentElement.textContent.trim(), i.checked, i.disabled]),
            filas: new Set([...document.querySelectorAll('input[name=organismo]')].map(i => Math.round(i.getBoundingClientRect().top))).size,
            personal: [...document.querySelectorAll('#tipo_personal option')].slice(1).map(o => [o.textContent.trim(), o.disabled]) }));
        prueba('N-H023.1', 'Sección «Organismo» con el texto exacto y ANFECA, CACECA, CACSLA horizontales sin preselección',
            org.titulo[0] === 'Organismo' && org.texto === 'Seleccione el organismo al que pertenece'
            && JSON.stringify(org.opciones) === JSON.stringify([['ANFECA', false, false], ['CACECA', false, false], ['CACSLA', false, false]]) && org.filas === 1, JSON.stringify(org));
        prueba('N-H024.1', 'Tipo de personal: tres opciones visibles; PAES inhabilitado sin convocatoria vigente',
            org.personal.length === 3 && org.personal[0][1] === false && org.personal[1][1] === false && org.personal[2][1] === true, JSON.stringify(org.personal));
        await p.getByText('CACECA', { exact: true }).click();
        prueba('N-H023.2', 'Selección única con clic real', await p.locator('input[name=organismo]:checked').count() === 1);
        prueba('N-VITE.1', 'Certificación: Vue montado sin errores de consola', p.errores.length === 0, p.errores.join(' | '));
        for (const [w, h, n] of RES) { await p.setViewportSize({ width: w, height: h }); const m = await medir(p);
            prueba(`N-H021.cert.${n}`, `Certificación (captura) ${n}: sin desbordamiento y pie al fondo`, m.v === 0 && m.h === 0 && m.pie, JSON.stringify(m));
            await p.screenshot({ path: `${dir}/certificacion_captura_${n}.png`, fullPage: true }); }
        await p.context().close();

        // H-025 / H-027 Formación (captura)
        p = await pagina(b, 'formacion');
        await p.goto(url + '/registro/formacion-academica'); await p.waitForTimeout(400);
        const areas = await p.evaluate(() => [...document.querySelectorAll('#area_origen_filtro option')].map(o => o.textContent.trim()));
        prueba('N-H025.1', 'Formación de origen: áreas con las descripciones institucionales', areas.includes('Contaduría Pública')
            && areas.includes('Otras Disciplinas Vinculadas al Ámbito Económico Administrativo') && areas.includes('Informática Administrativa'), JSON.stringify(areas));
        await p.locator('#cuenta_con_posgrado_casilla').check();
        const ultimo = await p.evaluate(() => [...document.querySelectorAll('#titulo_ultimo_grado option')].slice(1).map(o => o.textContent.trim()));
        prueba('N-H025.2', 'Último grado: mismas descripciones institucionales', JSON.stringify(ultimo) === JSON.stringify(areas), JSON.stringify(ultimo));
        const leyendas = await p.locator('.ayuda-documento').allTextContents();
        prueba('N-H027.1', 'Leyenda «PDF. Máximo 5 MB.» en cada carga y selector solo PDF', leyendas.length >= 2 && leyendas.every(t => t.trim() === 'PDF. Máximo 5 MB.')
            && (await p.locator('input[type=file]').evaluateAll(es => es.every(e => e.accept === '.pdf,application/pdf'))));
        await p.locator('input[type=file][name="titulo_origen_archivo"]').setInputFiles({ name: 'titulo.png', mimeType: 'image/png', buffer: Buffer.from('89504e47', 'hex') });
        const error = await p.locator('.error-documento').first().textContent().catch(() => '');
        const vacio = await p.locator('input[type=file][name="titulo_origen_archivo"]').evaluate(e => e.files.length);
        prueba('N-H027.2', 'Navegador: un PNG se rechaza con mensaje claro y se descarta', /Solo se admiten archivos PDF/.test(error) && vacio === 0, error);
        for (const [w, h, n] of RES) { await p.setViewportSize({ width: w, height: h }); await p.screenshot({ path: `${dir}/formacion_captura_${n}.png`, fullPage: true }); }
        await p.context().close();

        // H-027 Documentos (captura)
        p = await pagina(b, 'documentos');
        await p.goto(url + '/registro/documentos-probatorios'); await p.waitForTimeout(400);
        const ley = await p.locator('.ayuda-documento').allTextContents();
        await p.locator('input[type=file]').first().setInputFiles({ name: 'grande.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(5 * 1024 * 1024 + 1, 37) });
        const err2 = await p.locator('.error-documento').first().textContent().catch(() => '');
        prueba('N-H027.3', 'Documentos: leyenda «PDF. Máximo 5 MB.» y rechazo de un PDF mayor de 5 MB en el navegador',
            ley.length >= 2 && ley.every(t => t.trim() === 'PDF. Máximo 5 MB.') && /5 MB/.test(err2), err2);
        for (const [w, h, n] of RES) { await p.setViewportSize({ width: w, height: h }); await p.screenshot({ path: `${dir}/documentos_captura_${n}.png`, fullPage: true }); }
        await p.context().close();

        // H-026 Compromiso (captura)
        p = await pagina(b, 'compromiso');
        await p.goto(url + '/registro/compromiso'); await p.waitForTimeout(400);
        const c = await p.evaluate(() => ({ titulo: document.querySelector('.aceptacion-compromiso h3')?.textContent.trim(),
            parrafos: [...document.querySelectorAll('.aceptacion-compromiso .texto-compromiso')].map(e => e.textContent.replace(/\s+/g, ' ').trim()),
            fecha: document.querySelector('.fecha-destacada')?.textContent.trim(), peso: getComputedStyle(document.querySelector('.fecha-destacada') ?? document.body).fontWeight,
            leyenda: document.querySelector('.casilla-compromiso span')?.textContent.replace(/\s+/g, ' ').trim() }));
        prueba('N-H026.1', 'Compromiso: encabezado, dos párrafos exactos, fecha 26/02/2027 destacada y leyenda original',
            c.titulo === 'Compromiso de entrega de documentación'
            && c.parrafos[0] === 'Para completar su solicitud, deberá entregar las fotografías y el comprobante de pago conforme a lo estipulado en la convocatoria.'
            && c.parrafos[1] === 'La fecha límite de entrega de esta documentación será el 26/02/2027.' && c.fecha === '26/02/2027' && Number(c.peso) >= 700
            && c.leyenda === 'He leído la información y acepto el compromiso de entregar la documentación indicada.', JSON.stringify(c));
        for (const [w, h, n] of RES) { await p.setViewportSize({ width: w, height: h }); const m = await medir(p);
            prueba(`N-H021.comp.${n}`, `Compromiso ${n}: sin desbordamiento y pie al fondo`, m.v === 0 && m.h === 0 && m.pie, JSON.stringify(m));
            await p.screenshot({ path: `${dir}/compromiso_captura_${n}.png`, fullPage: true }); }
        await p.context().close();

        // Consulta de expediente enviado (seis etapas)
        p = await pagina(b, 'enviada');
        for (const ruta of ['/mis-datos', '/registro/certificacion', '/registro/formacion-academica', '/registro/documentos-probatorios', '/registro/compromiso', '/registro/completado']) {
            await p.goto(url + ruta); await p.waitForTimeout(350);
            const nombre = ruta.split('/').pop();
            if (ruta === '/registro/certificacion') {
                const bloq = await p.evaluate(() => ({ marcado: document.querySelector('input[name=organismo]:checked')?.parentElement.textContent.trim(),
                    habilitados: [...document.querySelectorAll('#vue-seleccion-certificacion input, #vue-seleccion-certificacion select')].filter(x => !x.matches(':disabled')).length }));
                prueba('N-H023.3', 'Expediente enviado: organismo registrado marcado y todos los controles bloqueados', bloq.marcado === 'ANFECA' && bloq.habilitados === 0, JSON.stringify(bloq));
            }
            for (const [w, h, n] of RES) { await p.setViewportSize({ width: w, height: h }); const m = await medir(p);
                prueba(`N-H021.${nombre}.${n}`, `Consulta ${nombre} ${n}: sin desbordamiento horizontal y pie al fondo`, m.h === 0 && m.pie, JSON.stringify(m));
                await p.screenshot({ path: `${dir}/consulta_${nombre}_${n}.png`, fullPage: true }); }
        }
        prueba('N-VITE.2', 'Consulta: sin errores de consola en las seis etapas', p.errores.length === 0, p.errores.join(' | '));
        await p.context().close();
    } finally { await b.close(); }
    process.exit(fallas ? 1 : 0);
})().catch(e => { console.log('FALLIDA  [N-error] ' + e.message.split('\n')[0]); process.exit(1); });
