/**
 * WCD-UX-016 y WCD-FIX-016: renovación de varios contratos. Se agregan cinco, se quita el del medio (se puede deshacer) y
 * los otros cuatro conservan sus datos y el total por pagar se recalcula. Pago mixto, banco y efectivo, doble clic, un
 * total que no coincide, un pago por banco mayor que lo cobrado, caja, historial y comprobante.
 *
 *   node tests/Interfaz/renovar_varios.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/renovar_varios.cjs   diseño de siempre (BASE=http://127.0.0.1:8204/ para CodeIgniter)
 *   FOTOS=/carpeta
 *
 * Crea un cliente y contratos ficticios: usar solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
const miles = (n) => String(n).replace(/\B(?=(\d{3})+$)/g, '.');
(async () => {
    const nueva = !process.env.ACTUAL,
        dir = process.env.FOTOS;
    const s = await abrir({ alto: 1000, nueva, escala: dir ? 2 : 1 });
    const p = s.p;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const foto = async (n) => {
        if (!dir) return;
        await p.evaluate(() => (document.querySelector('#avisoQuitado') || document.querySelector('#conteoContratos')).scrollIntoView({ block: 'center' }));
        await p.waitForTimeout(300);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const ced = '99014' + String(Date.now()).slice(-6);
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('${ced}','CLIENTE','VARIOS',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const primero = +sql(`select greatest(max(compra_compra), 10000100) + 1 from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10000101;
    const con = [];
    for (let i = 0; i < 5; i++) {
        const valor = 100000 * (i + 1);
        const id = sql(
            `select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${primero + i},1,(current_date - interval '3 months')::date,4,${valor},10,'PRUEBA VARIOS','47',1,null,false,0)`,
        );
        sql(
            `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA ${i + 1}',5,5,${valor},${valor},true,${valor})`,
        );
        con.push({ id, numero: String(primero + i), valor, mes: valor / 10, vence: sql(`select compra_fecvenci from dipei.compra where compra_id=${id}`) });
    }
    const quieto = () => p.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const cargar = async (c) => {
        if (nueva) {
            await p.fill('#rnTexto', c.numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
            await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        } else {
            await p.fill('#compra_compra', c.numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
            await quieto();
            await p.fill('#mesesRenovar', '1');
            await p.click('#btnAgregar');
        }
        await p.waitForTimeout(250);
    };
    const lista = () =>
        p.evaluate(() => ({
            filas: [...document.querySelectorAll('#datosRenovacion tr')].map((t) =>
                ['numContrato_', 'numMeses_', 'valor_'].map((k) => t.querySelector(`[name^="${k}"]`).value).concat(t.querySelector('[name^=valor_]').name.slice(6)).join('|'),
            ),
            n: document.querySelector('[name=numeroContratos]')?.value,
            total: document.querySelector('#Total').value,
            pie: [...document.querySelectorAll('#conteoContratos strong')].map((e) => e.textContent).join('|'),
            guardado: Object.keys(JSON.parse(sessionStorage.getItem('renovacionCompra') || '{}')).length,
        }));
    const debe = (cs) => {
        const t = cs.reduce((a, c) => a + c.mes, 0);
        return JSON.stringify({ filas: cs.map((c, i) => [c.id, 1, c.mes, i + 1].join('|')), n: String(cs.length), total: miles(t).replace(/\./g, ','), pie: `${cs.length}|$ ${miles(t)}`, guardado: cs.length });
    };
    const igual = async (t, cs) => {
        const v = JSON.stringify(await lista());
        ver(t, v === debe(cs), v + ' / ' + debe(cs));
    };
    const enviar = async (doble) => {
        const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        const boton = p.locator('.card-footer button[type=submit]:visible').last();
        if (nueva) {
            await boton.click();
            await p.locator('dialog[open] [data-wc-confirmar]')[doble ? 'dblclick' : 'click']();
        } else await boton[doble ? 'dblclick' : 'click']();
        await nav;
        await p.waitForTimeout(700);
    };
    const pagos = () => sql(`select count(*)||'|'||coalesce(sum(prorroga_valor),0)::int from dipei.prorroga where fk_compra in (${con.map((c) => c.id)}) and prorroga_activa`);
    const medios = () =>
        sql(
            `select coalesce(sum(caja_ingreso),0)::int||'|'||coalesce(sum(caja_valor_banco),0)::int from dipei.caja where fk_compra in (${con.map((c) => c.id)}) and fk_caja_tipo=15 and caja_activa`,
        );
    const aviso = async () => (await p.innerText('.swal-overlay--show-modal').catch(() => '')).replace(/\s+/g, ' ');
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(300);
    };

    await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
    for (const c of con) await cargar(c);
    await igual('cinco contratos por 150.000', con);
    await foto('1-cinco-contratos-150000');
    const quitar = (i) => p.locator('#datosRenovacion .btnEliminarFila').nth(i).click();
    await quitar(2);
    const cuatro = con.filter((_, i) => i !== 2);
    await igual('quitar el del medio: cuatro por 120.000', cuatro);
    await foto('2-sin-el-tercero-120000');
    await p.click('#avisoQuitado button');
    await igual('deshacer: vuelve a su lugar, 150.000', con);
    await quitar(0);
    await quitar(3);
    await igual('quitar el primero y el último: tres por 90.000', con.slice(1, 4));
    await p.click('#avisoQuitado button');
    await p.click('#avisoQuitado button');
    await igual('deshacer los dos: 150.000', con);
    await quitar(2);
    await p.reload({ waitUntil: 'networkidle' });
    await p.waitForFunction((n) => document.querySelectorAll('#datosRenovacion .btnEliminarFila').length >= n, cuatro.length, { timeout: 15000 }).catch(() => {}); // Vuelve sola, contrato por contrato
    await igual('la lista sigue igual al recargar', cuatro);

    await p.waitForFunction(() => document.querySelector('#nombres').value !== '', null, { timeout: 10000 }); // La ficha vuelve a cargarse sola
    // Un total distinto y un banco mayor que lo cobrado no guardan nada
    await p.evaluate(() => (document.querySelector('#Total').value = '150,000'));
    await enviar();
    let a = await aviso();
    ver('un total que no coincide no guarda nada', pagos() === '0|0' && /Encontramos una diferencia/.test(a), pagos() + a);
    await cerrar();
    await igual('  y la lista se conserva', cuatro);
    const mixto = async (v) => {
        await p.locator('.dl-medio-opcion:has([value=MIXTO])').click();
        await p.fill('#dlValorBanco', v);
    };
    await mixto('130000');
    await enviar();
    a = await aviso();
    ver('un banco mayor que lo cobrado no guarda nada', pagos() === '0|0' && /banco/i.test(a), pagos() + a);
    await cerrar();
    await igual('  y la lista se conserva', cuatro);

    // Mixto con doble clic
    await mixto('50000');
    await foto('3-pago-mixto');
    await enviar(true);
    ver('doble clic: cuatro renovaciones por 120.000', pagos() === '4|120000', pagos() + (await aviso()));
    ver('caja: 120.000, de ellos 50.000 por banco', medios() === '120000|50000', medios());
    for (const c of cuatro) {
        const v = sql(`select compra_fecvenci||'|'||(dipei.fn_vencimiento_mover(compra_fechaco, '${c.vence}'::date, 1)) from dipei.compra where compra_id=${c.id}`).split('|');
        if (v[0] !== v[1]) ver('vencimiento del contrato ' + c.numero, false, v);
    }
    ver('el contrato que se quitó no cambió', sql(`select compra_fecvenci||'|'||compra_valpro::int from dipei.compra where compra_id=${con[2].id}`).startsWith(con[2].vence + '|0'), sql(`select compra_fecvenci||'|'||coalesce(compra_valpro,0)::int from dipei.compra where compra_id=${con[2].id}`));
    ver('la lista queda vacía después de guardar', (await lista()).filas.length === 0);
    const papel = await s.c.request.get(B + 'comprobantePOS?' + new URL(p.url()).searchParams.toString().replace('tipo=Renovaci%C3%B3n', 'tipo=PRORROGA') + '&tico=1');
    ver('comprobante', papel.status() === 200 && (await papel.body()).length > 1000, papel.status());

    // Banco y efectivo
    for (const [medio, banco] of [
        ['BANCO', 30000],
        ['EFECTIVO', 0],
    ]) {
        const antes = medios().split('|').map(Number);
        const c = con[2];
        await cerrar();
        await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
        await cargar(c);
        await p.locator(`.dl-medio-opcion:has([value=${medio}])`).click();
        await enviar();
        ver(`pago en ${medio.toLowerCase()} de 30.000`, medios() === [antes[0] + 30000, antes[1] + banco].join('|'), medios());
    }
    const errores = s.err.filter((e) => !/Failed to load/.test(e));
    console.log(malas ? malas + ' fallas' : 'TODO OK', errores.slice(0, 5));
    await s.b.close();
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
