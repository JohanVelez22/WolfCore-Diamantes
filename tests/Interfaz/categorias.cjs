/**
 * WCD-QA-013: un artículo de cada categoría en un mismo contrato. Comprueba el total en pantalla, que cada artículo se
 * guarde con su categoría, su detalle y su valor, que se pueda quitar uno sin tocar los demás y que todos salgan impresos.
 *
 *   node tests/Interfaz/categorias.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/categorias.cjs   diseño de siempre
 *
 * Crea un cliente y un contrato ficticios: usar solo en una copia _prueba. Necesita pdftotext.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs');
const PDF = require('path').join(require('os').tmpdir(), 'wc_contrato_categorias.pdf');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + ' ' + (ok && !process.env.V ? '' : d));
};
const pesos = (n) => String(n).replace(/\B(?=(\d{3})+$)/g, '.');
(async () => {
    const s = await abrir({ alto: 1000, nueva: !process.env.ACTUAL });
    const p = s.p;
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(250);
    };
    const pie = async () => {
        await p.waitForTimeout(150);
        return (await p.innerText('#conteoArticulos')).replace(/\s+/g, ' ') + ' ';
    };
    const cedula = '99014' + String(Date.now()).slice(-6);
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await p.fill('#cedula', cedula);
    await p.press('#cedula', 'Tab');
    await p.waitForTimeout(800);
    await cerrar();
    for (const [campo, valor] of Object.entries({
        telefono: '3001234567',
        nombres: 'CLIENTE',
        apellidos: 'FICTICIO',
        direccion: 'CALLE 1',
        email: 'cliente@prueba.local',
    }))
        await p.fill('#' + campo, valor);
    await p.evaluate(() => {
        const o = [...document.querySelector('#avaluador').options].find((o) => +o.value > 0);
        $('#avaluador').val(o.value).trigger('change');
        if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
    });
    const fila = (i) => p.locator('#tablaArticulos tbody tr').nth(i);
    const grupos = await fila(0)
        .locator('[name^=Grupo_Articulo]')
        .evaluate((e) => [...e.options].filter((o) => +o.value > 0).map((o) => [o.value, o.textContent.trim()]));
    console.log('Categorías en la pantalla:', grupos.map((g) => g[1]).join(', '));
    let total = 0;
    const esperado = [];
    for (const [i, [grupo, nombre]] of grupos.entries()) {
        if (i) {
            await p.click('#Agregar');
            await p.waitForTimeout(600);
        }
        const f = fila(i);
        if ((await f.locator('[name^=Grupo_Articulo]').inputValue()) !== grupo) {
            await f.locator('[name^=Grupo_Articulo]').selectOption(grupo);
            await p.waitForTimeout(800);
        }
        await f.locator('[name^=Grupo_Articulo]').dispatchEvent('focusout');
        await f.locator('[name^=Subgrupo_Articulo]').evaluate((e) => {
            e.value = e.options[Math.min(1, e.options.length - 1)].value;
        });
        await f.locator('[name^=Subgrupo_Articulo]').dispatchEvent('focusout');
        const valor = 100000 + i * 10000;
        await f.locator('[name^=Detalle_Articulo]').fill('ARTICULO ' + grupo);
        for (const campo of ['Peso_Articulo', 'Precioso_Oro']) {
            const x = f.locator(`[name^=${campo}]`);
            if (await x.isEnabled()) await x.fill('5');
        }
        await f.locator('[name^=Valor_Articulo]').fill(String(valor));
        total += valor;
        esperado.push([grupo, 'ARTICULO ' + grupo, valor].join('|'));
        const t = await pie();
        ver(`${nombre}: ${i + 1} por $${pesos(total)}`, t.includes(`Artículos registrados ${i + 1} Valor total $ ${pesos(total)} Todos`), t);
    }
    // Quitar uno del medio y volver a ponerlo
    await fila(3).locator('[id=EliminarFila]').click();
    let t = await pie();
    ver('quitar el cuarto: baja solo su valor', t.includes(`$ ${pesos(total - 130000)} `), t);
    await p.click('#avisoQuitado button');
    await p.waitForTimeout(500);
    t = await pie();
    ver('deshacer: vuelve el total', t.includes(`$ ${pesos(total)} `), t);

    const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
    await p.click('#guardarContrato');
    await p.waitForTimeout(600);
    if (await p.isVisible('[data-wc-confirmar]')) await p.click('[data-wc-confirmar]');
    await p.waitForTimeout(400);
    const sinFoto = p.locator('button:has-text("sin foto")').first();
    if (await sinFoto.waitFor({ timeout: 5000 }).then(() => 1, () => 0)) await sinFoto.click().catch(() => {});
    await nav;
    await p.waitForTimeout(1000);
    // En un equipo lento el guardado puede terminar después de la espera de la navegación
    for (let i = 0; i < 60 && sql(`select count(*) from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${cedula}'`) === '0'; i++) await p.waitForTimeout(500);
    await p.waitForLoadState('load').catch(() => {});
    const [id, valor] = sql(
        `select compra_id||'|'||round(compra_valactual) from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${cedula}'`,
    ).split('|');
    ver('se guarda un contrato por el total', +valor === total, `${id} ${valor} ` + (await p.innerText('body')).slice(0, 300));
    const guardado = sql(
        `select string_agg(s.fk_grupo||'|'||trim(d.deco_descrip)||'|'||round(d.deco_valor), ',' order by d.deco_conse) from dipei.deco d join dipei.subgrupo s on s.subgrupo_id=d.fk_subgrupo where d.fk_compra=${id}`,
    );
    ver('cada artículo con su categoría, detalle y valor', guardado === esperado.join(','), guardado);
    ver('una sola salida de caja', sql(`select count(*)||'|'||round(sum(caja_egreso)) from dipei.caja where fk_compra=${id}`) === `1|${total}`);
    const papel = await (await s.c.request.get(B + 'contrato?idCompra=' + id)).body();
    let texto = papel.toString('utf8');
    if (papel.slice(0, 4).toString() === '%PDF') {
        fs.writeFileSync(PDF, papel);
        texto = execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', PDF, '-']).toString();
    }
    ver('el contrato impreso trae todas', grupos.every(([g]) => texto.includes('ARTICULO ' + g)), p.url() + ' ' + texto.slice(0, 500));
    console.log(malas ? malas + ' FALLAS' : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})();
