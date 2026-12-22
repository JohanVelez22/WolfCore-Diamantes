/**
 * WCD-UX-003. Prueba aislada del script de caja con Chrome, playwright-core y jQuery del laboratorio.
 * Desde la raíz del proyecto: node --test tests/Paridad/cierre-navegador.test.mjs
 * JQUERY_LAB permite indicar otro archivo local cuando se usa un árbol de trabajo separado.
 */
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {chromium} from 'playwright-core';

test('arqueo y reapertura cuentan el mismo texto normalizado sin escribir en caja', async t => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    t.after(() => browser.close());
    const page = await browser.newPage({viewport:{width:390,height:844}});
    await page.route('**/*', route => route.abort());
    const errores = [];
    page.on('pageerror', error => errores.push(error.message));
    await page.setContent(`
        <style>.table-responsive{overflow:auto}.d-none{display:none}table{width:720px}</style>
        <div class="container-fluid">
          <form id="formFechaCierre"></form>
          <form id="formArqueo">
            <div class="card"><div class="card-header">Arqueo</div>
              <div class="table-responsive"><table><tr>
                <td id="ccEsperado" data-esperado="100"></td><td id="ccContado"></td><td id="ccDiferencia"></td>
              </tr></table></div>
            </div>
            <input id="ccOtros"><textarea id="ccObservacion"></textarea><small id="ccObsEstado"></small>
            <button type="submit" id="guardar">Cerrar</button>
          </form>
          <button id="btnReabrir" data-id="1">Reabrir</button>
        </div>`);
    await page.addScriptTag({path:process.env.JQUERY_LAB || '.lab/proyectodiamantes/vendor/jquery/dist/jquery.js'});
    await page.evaluate(() => {
        window.base_url = () => '/';
        window.avisos = [];
        window.envios = [];
        window.swal = async opcion => {
            avisos.push(opcion.title || opcion);
            return opcion.content === 'input' ? window.motivo : false;
        };
        $.ajax = opciones => {
            envios.push(opciones.url);
            return $.Deferred().promise();
        };
    });
    const vista = readFileSync(new URL('../../resources/views/movimientos/cierre_script.blade.php', import.meta.url),'utf8');
    const bloque = vista.match(/<script[^>]*>([\s\S]*?)<\/script>/);
    assert.ok(bloque);
    await page.addScriptTag({content:bloque[1]});
    const obs = page.locator('#ccObservacion');
    const tabla = page.locator('.table-responsive');
    await page.waitForSelector('[aria-required="true"]',{timeout:4000});
    await page.keyboard.press('Tab');
    assert.ok(await tabla.evaluate(el => document.activeElement === el));
    assert.equal(await tabla.getAttribute('aria-label'),'Arqueo');
    for (const [valor,valido] of [['',false],['   ',false],['1234   5678',false],['12345678😀',false],
        ['1234   56789',true],['123456789😀',true],['12345678ß',true]]) {
        await page.evaluate(texto => { window.motivo=texto; avisos.length=0; envios.length=0; },valor);
        await obs.fill(valor);
        assert.equal(await obs.getAttribute('aria-invalid'),String(!valido),valor);
        await page.click('#guardar');
        assert.deepEqual(await page.evaluate(()=>avisos),valido ? ['¿Cerrar la caja?'] : [],valor);
        await page.click('#btnReabrir');
        assert.deepEqual(await page.evaluate(()=>envios),valido ? ['/cierre_caja_reabrir'] : [],valor);
    }
    await obs.fill('');
    await page.fill('#ccOtros','100');
    assert.equal(await obs.getAttribute('aria-invalid'),null);
    assert.ok(await obs.evaluate(el=>el.validity.valid));
    await page.fill('#ccOtros','101');
    assert.equal(await obs.getAttribute('aria-invalid'),'true');
    await page.setViewportSize({width:1366,height:768});
    await page.waitForFunction(()=>!document.querySelector('.table-responsive').hasAttribute('tabindex'),null,{timeout:4000});
    assert.deepEqual(errores,[]);
});
