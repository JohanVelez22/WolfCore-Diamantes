/**
 * WCD-FIX-041 (caso preparado por Codex, avance 69): el resultado que se muestra antes de cobrar corresponde siempre a la lista,
 * la sucursal, la fecha y los meses del momento. Aislada, con respuestas controladas: tardías, incompletas, en otro orden y con
 * otros meses.
 *
 *   JQUERY_PATH=/ruta/vendor/jquery/dist/jquery.js node tests/Interfaz/resumen_renovacion.cjs   (CAPTURAS=/carpeta)
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { chromium } = require(process.env.PLAYWRIGHT_PACKAGE || 'playwright');
const vista = fs.readFileSync(path.resolve(__dirname, '../../resources/views/compras/renovaciones/resultado.blade.php'), 'utf8');
const html = vista.slice(vista.indexOf('<style'), vista.indexOf('<script'));
const js = vista
    .split(/<script[^>]*>/)[1]
    .split('</script>')[0]
    .replace('@json((int) $tipo_compra)', '1');
const fila = (id, pagados) => ({
    id,
    numero: id + 1000,
    debidos: 5,
    pagados,
    pendientes: 5 - pagados,
    habiles: 5 - pagados,
    valor_mes: 70000,
    valor: 70000 * pagados,
    estado_antes: 'REMATE',
    estado_antes_nombre: 'En remate',
    estado_despues: 'DESBLOQUEADO',
    estado_despues_nombre: 'Desbloqueado',
    sale_remate: true,
    remate_desde: '2027-04-10',
});
(async () => {
    const browser = await chromium.launch({ channel: process.env.CHROME_CHANNEL || undefined });
    try {
        const page = await browser.newPage();
        const errores = [];
        page.on('pageerror', (e) => errores.push(e.message));
        await page.setContent(
            '<style>body{font-family:Arial,sans-serif;color:#19334a;margin:16px}h4{margin-top:0}*{box-sizing:border-box}</style>' +
                '<div hidden><input id="fechaProrroga" value="2026-12-10"><input id="negocio_id" value="13">' +
                '<div id="datosRenovacion"><input name="numContrato_1" value="7"><input name="numMeses_1" value="1"></div></div>' +
                html,
        );
        await page.addScriptTag({ path: process.env.JQUERY_PATH });
        await page.evaluate(() => {
            window.base_url = (ruta) => '/' + ruta;
            window.peticiones = [];
            window.fetch = (url) => new Promise((resolve) => peticiones.push({ url, resolve }));
        });
        await page.addScriptTag({ content: js });
        const panel = page.locator('#resultadoRenovacion');
        const responder = async (i, contratos) => {
            await page.waitForFunction((n) => window.peticiones.length > n, i, { timeout: 3000 });
            await page.evaluate(([n, lista]) => peticiones[n].resolve({ ok: true, json: () => ({ contratos: lista }) }), [i, contratos]);
        };
        const cambiar = (selector, v) => page.evaluate(([s, valor]) => $(s).val(valor).trigger('change'), [selector, v]);
        await responder(0, [fila(7, 1)]);
        assert.match(await panel.innerText(), /4 meses/);
        await cambiar('#negocio_id', '16');
        assert.ok(await panel.isHidden());
        await page.waitForFunction(() => peticiones.length === 2, null, { timeout: 3000 });
        assert.match(await page.evaluate(() => peticiones[1].url), /negocio_id=16/);
        await cambiar('[name=numMeses_1]', '2');
        await responder(1, [fila(7, 1)]);
        assert.ok(await panel.isHidden());
        await responder(2, [fila(7, 2)]);
        assert.match(await panel.innerText(), /3 meses/);
        await page.evaluate(() => $('#datosRenovacion').append('<input name="numContrato_2" value="9"><input name="numMeses_2" value="1">'));
        for (const [i, datos] of [
            [3, [fila(7, 2)]],
            [4, [fila(9, 1), fila(7, 2)]],
            [5, [fila(7, 1), fila(9, 1)]],
        ]) {
            if (i > 3) await cambiar('#fechaProrroga', '2026-12-1' + i);
            await responder(i, datos);
            assert.match(await panel.innerText(), /lista completa/);
            assert.equal(await panel.locator('.rr-contrato').count(), 0);
        }
        await cambiar('#fechaProrroga', '2026-12-16');
        await responder(6, [fila(7, 2), fila(9, 1)]);
        assert.equal(await panel.locator('.rr-contrato').count(), 2);
        assert.match(await panel.innerText(), /Fecha estimada/);
        for (const width of [1366, 768, 390, 360, 240]) {
            await page.setViewportSize({ width, height: 1200 });
            assert.equal(await panel.evaluate((el) => el.scrollWidth <= el.clientWidth + 1 && document.documentElement.scrollWidth <= innerWidth), true);
            if (process.env.CAPTURAS && [1366, 390].includes(width)) await panel.screenshot({ path: path.join(process.env.CAPTURAS, 'Resumen-' + width + '.png') });
        }
        await page.evaluate(() => $('#datosRenovacion').empty());
        assert.ok(await panel.isHidden());
        assert.deepEqual(errores, []);
        console.log('OK    cambio de sucursal, respuesta tardía, meses, lista parcial, orden, fecha, dos contratos, lista vacía y cinco anchos');
        console.log('TODO CUMPLE');
    } finally {
        await browser.close();
    }
})().catch((e) => {
    console.error('FALLA', e);
    process.exitCode = 1;
});
