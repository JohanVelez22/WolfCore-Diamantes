/**
 * WCD-FIX-016: si el servidor no acepta una modificación, no cambia nada en la base y lo escrito vuelve a la pantalla;
 * corregido, se guarda. Crea un cliente y un contrato ficticios: usar solo en una copia _prueba.
 *
 *   node tests/Interfaz/modificar_conserva.cjs       diseño nuevo
 *   ACTUAL=1   diseño de siempre (BASE=http://127.0.0.1:8204/ para CodeIgniter)      FOTOS=/carpeta
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 500)));
};
(async () => {
    const dir = process.env.FOTOS;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99015${String(Date.now()).slice(-6)}','CLIENTE','MODIFICAR',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const numero = sql(
        `select greatest(max(compra_compra), 10000100) + 1 from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`,
    );
    const id = sql(
        `select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero || 10000101},1,current_date,4,600000,10,'PRUEBA MODIFICAR','47',1,null,false,0)`,
    );
    for (const [i, v] of [100000, 200000, 300000].entries())
        sql(
            `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (${i + 1},${id},47,'ANILLO ${i + 1}',5,5,${v},${v},true,${v})`,
        );
    const base = () =>
        sql(
            `select compra_valactual::int||'|'||(select string_agg(deco_descrip||' '||deco_valor::int, ', ' order by deco_conse) from dipei.deco where fk_compra=compra_id and deco_estado)||'|'||(select persona_telefono from dipei.persona where persona_id=fk_persona) from dipei.compra where compra_id=${id}`,
        );
    const antes = base();
    const s = await abrir({ nueva: !process.env.ACTUAL, escala: dir ? 2 : 1, alto: 1000 });
    const p = s.p;
    await p.goto(B + 'modificar_compras', { waitUntil: 'networkidle' });
    await p.fill('#compra_compra', numero || '10000101');
    await p.press('#compra_compra', 'Tab');
    await p.waitForSelector('#inactivarDetalles2', { state: 'attached' });
    await p.waitForFunction(() => !window.jQuery.active);
    await p.evaluate(() => document.querySelector('#inactivarDetalles2').click());
    await p.fill('#detalle2', 'ANILLO CON ESMERALDA');
    await p.fill('#valor2', '250000');
    await p.press('#valor2', 'Tab');
    await p.locator('[name=Observacion_Modifiacion]').fill('PRUEBA DE LABORATORIO');
    // El cliente va en la misma operación: si se rechaza, tampoco cambia (WCD-FIX-038)
    await p.locator('[name=Telefono_Cliente]').fill('3109876543');
    const enviar = async () => {
        const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        await p.evaluate(() => {
            const f = document.querySelector('form[action*="actualizar_compras"]');
            f.requestSubmit(f.querySelector('button[type=submit]'));
        });
        await nav;
        await p.waitForTimeout(500);
    };
    ver('cada artículo muestra su subgrupo', await p.evaluate(() => [1, 2, 3].every((n) => document.querySelector('#subgrupo' + n).value === '47')));
    const total = await p.inputValue('#valor');
    ver('el total escrito es 650.000', total.replace(/\D/g, '') === '650000', total);
    await p.evaluate(() => (document.querySelector('#valor').value = '999,000'));
    await enviar();
    ver('el servidor no acepta un total que no cuadra', (await p.locator('.swal-overlay--show-modal').innerText().catch(() => '')).length > 10, p.url());
    ver('la base queda igual', base() === antes, base());
    await p.waitForFunction(() => document.querySelector('#inactivarDetalles2')?.checked, null, { timeout: 15000 }).catch(() => {});
    await p.waitForFunction(() => !window.jQuery.active);
    if (dir) await p.screenshot({ path: `${dir}/modificar-1-aviso.png` });
    for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
    const v = await p.evaluate(() => {
        const q = (x) => document.querySelector(x)?.value;
        return [q('#compra_compra'), document.querySelector('#inactivarDetalles2')?.checked, q('#detalle2'), q('#valor2'), q('#valor'), q('[name=Observacion_Modifiacion]')].join('|').replace(/,/g, '');
    });
    ver('lo escrito vuelve a la pantalla', v === `${numero || 10000101}|true|ANILLO CON ESMERALDA|250000|650000|PRUEBA DE LABORATORIO`, v);
    if (dir) {
        await p.locator('#detalle2').scrollIntoViewIfNeeded();
        await p.waitForTimeout(400);
        await p.screenshot({ path: `${dir}/modificar-2-recuperado.png` });
    }
    await enviar();
    ver('corregido, se guarda', /^650000\|/.test(base()) && /ANILLO CON ESMERALDA 250000/.test(base()) && /\|3109876543$/.test(base()), base());
    await p.goto(B + 'modificar_compras', { waitUntil: 'networkidle' });
    await p.waitForTimeout(800);
    ver('al volver, la pantalla está limpia', (await p.inputValue('#compra_compra')) === '');
    console.log(malas ? `${malas} fallas` : 'TODO OK', s.err.slice(0, 3));
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 600));
    process.exit(1);
});
