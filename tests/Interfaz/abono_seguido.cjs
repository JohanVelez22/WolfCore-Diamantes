/**
 * WCD-QA-033 en la pantalla: segundo abono de un contrato cuyo mes tiene centavos (WCD-FIX-060), tiquete, anulación y abono otra vez.
 *
 *   node tests/Interfaz/abono_seguido.cjs   (MOVIL=1 en celular, FOTOS=/carpeta)
 *
 * Crea un cliente y un contrato ficticios: usar solo en una copia _prueba, con los usuarios prueba.admin y prueba.cajero en la misma sede.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 500)));
};
const plata = (s) => s.replace(/[^0-9]/g, '');
(async () => {
    const dir = process.env.FOTOS,
        opciones = { alto: 1000, nueva: true, movil: !!process.env.MOVIL, escala: dir ? 2 : 1 };
    const foto = (p, n) => (dir ? p.screenshot({ path: `${dir}/${n}.png` }) : null);
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99018${String(Date.now()).slice(-6)}','CLIENTE','SEGUIDO',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const numero = Math.max(10000400, +sql(`select coalesce(max(compra_compra),0) from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`)) + 1;
    // $540.000 al 5 % de hace 8 meses y 10 días; abonó $77.777 al primer corte y renovó siete meses a $23.111 (el mes vale $23.111,15)
    const inicio = "(current_date - interval '8 months 10 days')::date";
    const id = sql(`select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},1,${inicio},4,540000,5,'PRUEBA ABONOS','47',1,null,false,0)`);
    sql(
        `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,540000,540000,true,540000)`,
    );
    sql(`select dipei.fn_abono_capital_nuevo(${id},${negocio},${usuario},(${inicio} + interval '1 month')::date,77777)`);
    for (let i = 2; i <= 8; i++) sql(`select dipei.fn_prorroga_nueva(${id},${negocio},${usuario},(${inicio} + interval '${i} months')::date,23111,1)`);
    const estado = () =>
        sql(
            `select compra_compra||'|'||compra_fechaco||'|'||compra_valactual::int||'|'||compra_valorico::int||'|'||round(compra_valpro/(compra_valactual*compra_sobre),3)||'|'||(select sum(deco_valor)::int from dipei.deco where fk_compra=compra_id) from dipei.compra where compra_id=${id}`,
        );
    const caja = () => +sql(`select coalesce(sum(caja_ingreso-caja_egreso),0)::bigint from dipei.caja where caja_activa and fk_negocio=${negocio}`);
    const { b, p, err } = await abrir({ ...opciones, usuario: 'prueba.cajero' });
    const abonar = async () => {
        await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
        await p.fill('#rnTexto', String(numero));
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`);
        await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('button:has-text("Pagar los meses y abonar a capital")')]);
        await p.waitForSelector('#abonoGuia:visible');
        await p.waitForFunction(() => !window.jQuery.active);
        const guia = await p.innerText('#agMeses');
        const interes = plata(await p.innerText('#agInteres'));
        await p.fill('#abono', '100000');
        await p.click('#btnAgregar');
        await p.waitForFunction(() => document.getElementById('abTotal').textContent !== '');
        const total = plata(await p.innerText('#abTotal'));
        const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 });
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        await p.waitForSelector('dialog[open]');
        await foto(p, 'seguido-1-confirmar');
        await p.click('dialog[open] button.btn-success');
        await nav;
        return { guia, interes, total };
    };
    const antes = [estado(), caja()];
    const uno = await abonar();
    ver('tras siete renovaciones de un mes con centavos, cobra un solo mes', /\(1 mes\)/.test(uno.guia) && uno.interes === '23111', JSON.stringify(uno));
    ver('el total es el mes más el abono, y es lo que entra a la caja', uno.total === '123111' && caja() - antes[1] === 123111, `${uno.total} ${caja() - antes[1]}`);
    const despues = estado().split('|');
    ver('baja solo el capital: mismo número, misma fecha, artículos por el capital nuevo', despues.slice(0, 2).join() === antes[0].split('|').slice(0, 2).join() && [despues[2], despues[3], despues[5]].join() === '362223,362223,362223', despues);

    const admin = await abrir({ ...opciones, usuario: 'prueba.admin' });
    const a = admin.p;
    await a.goto(B + 'abonos_capital?contrato=' + numero, { waitUntil: 'networkidle' });
    ver('la lista muestra los dos abonos y solo deja anular el último', (await a.locator('.ac-tabla tbody tr').count()) === 2 && (await a.locator('form[action$="abono_capital_anular"]').count()) === 1);
    await foto(a, 'seguido-2-lista');
    const enlace = await a.locator('.ac-acciones a').first().getAttribute('href');
    const t = await admin.c.newPage();
    await t.goto(enlace);
    const tiquete = (await t.innerText('body')).replace(/\s+/g, ' ');
    ver('el tiquete trae contrato, abono, interés y capital nuevo', [String(numero), '100.000', '23.111', '362.223'].every((x) => tiquete.replace(/,/g, '.').includes(x)), tiquete);
    await foto(t, 'seguido-3-tiquete');
    await t.close();
    await a.click('.ac-acciones summary');
    await a.fill('.ac-acciones input[name=motivo]', 'PRUEBA DE ANULACION');
    await Promise.all([a.waitForNavigation({ waitUntil: 'load' }), a.click('.ac-acciones button.btn-danger')]);
    const anulado = estado().split('|');
    ver('anular devuelve el capital y los artículos, y saca de caja solo el abono', [anulado[2], anulado[3], anulado[5]].join() === '462223,462223,462223' && caja() - antes[1] === 23111, `${anulado} ${caja() - antes[1]}`);
    const dos = sql(`select meses_cobrar from dipei.fn_abono_capital_interes(${id}, current_date)`);
    ver('el mes ya pagado no se vuelve a cobrar', dos === '0', dos);
    const errores = [...err, ...admin.err].filter((x) => !/Failed to load resource|favicon/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    await b.close();
    await admin.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA se detuvo: ' + String(e).slice(0, 700));
    process.exit(1);
});
