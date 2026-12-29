/**
 * WCD-FIX-041: en el asistente de Renovaciones, al cambiar la fecha de pago los meses y valores anteriores se quitan mientras llega
 * la cuenta nueva; así no se cobra con lo que debía en otra fecha. Si la consulta falla, no queda nada para pulsar.
 *
 *   node tests/Interfaz/renovacion_fecha.cjs   (solo el diseño nuevo; MOVIL=1 en celular)
 *
 * Crea un cliente y un contrato ficticios. Solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).replace(/\s+/g, ' ').slice(0, 600)));
};
(async () => {
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99018${String(Date.now()).slice(-6)}','CLIENTE','FECHAS',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const numero = +sql(`select max(compra_compra)+1 from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10000701;
    // Hecho hace tres meses y un día: hoy empezó el cuarto mes y anteayer debía tres
    const id = sql(`select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},1,(current_date - interval '3 months' - interval '1 day')::date,4,1000000,10,'PRUEBA FECHA','47',1,null,false,0)`);
    sql(
        `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,1000000,1000000,true,1000000)`,
    );
    const [hoy, antes] = sql("select current_date||'|'||(current_date-2)").split('|');
    const debe = (f) => +sql(`select round(debe/valor_mes) from dipei.fn_compra_liquidacion(${id}, '${f}')`);
    const s = await abrir({ movil: !!process.env.MOVIL });
    const p = s.p;
    await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
    await p.fill('#rnTexto', String(numero));
    await p.press('#rnTexto', 'Enter');
    await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`);
    const dice = () => p.innerText('#rnContrato');
    const meses = (n) => new RegExp(`Debe ${n} ${n === 1 ? 'mes' : 'meses'}`);
    ver(`hoy debe ${debe(hoy)} meses`, debe(hoy) === debe(antes) + 1 && meses(debe(hoy)).test(await dice()), await dice());
    const fecha = (f) =>
        p.evaluate((v) => {
            const c = document.getElementById('fechaProrroga');
            c.value = v;
            $(c).trigger('change');
        }, f);
    let modo = 'lento';
    await p.route('**/renovacion_liquidar**', async (r) => {
        if (modo === 'falla') return r.abort();
        await new Promise((f) => setTimeout(f, 1200));
        await r.continue();
    });
    await fecha(antes);
    await p.waitForTimeout(300);
    ver('mientras consulta no queda ningún mes para pulsar', (await p.locator('.rn-mes:visible').count()) === 0 && /fecha nueva/.test(await p.innerText('#rnAviso')), await p.innerText('#rnAviso'));
    await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`, { timeout: 8000 });
    ver(`dos días antes debía ${debe(antes)}`, meses(debe(antes)).test(await dice()) && (await p.innerText('#rnAviso')) === '', await dice());
    // Dos cambios seguidos: manda el último
    await fecha(hoy);
    await p.waitForTimeout(200);
    await fecha(antes);
    await p.waitForTimeout(3200);
    ver('dos cambios seguidos: vale el último', meses(debe(antes)).test(await dice()), await dice());
    modo = 'falla';
    await fecha(hoy);
    await p.waitForTimeout(600);
    ver('sin conexión: lo dice y no deja meses para pulsar', /No se pudo consultar/.test(await p.innerText('#rnAviso')) && (await p.locator('.rn-mes:visible').count()) === 0, await p.innerText('#rnAviso'));
    modo = 'lento';
    await fecha(hoy);
    await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`, { timeout: 8000 });
    ver('al volver la conexión, vuelve con la fecha de hoy', meses(debe(hoy)).test(await dice()), await dice());
    const errores = s.err.filter((x) => !/Failed to load resource|favicon/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    await s.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})();
