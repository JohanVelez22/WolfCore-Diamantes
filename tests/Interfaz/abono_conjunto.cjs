/**
 * WCD-FIN-016 y WCD-FIN-017 en la pantalla: el cliente trae una sola suma, se pagan primero los meses que debe y el resto baja el
 * capital, con el abono mínimo y el capital mínimo de Configuración.
 *
 *   node tests/Interfaz/abono_conjunto.cjs            diseño nuevo (MOVIL=1 en celular)
 *   ACTUAL=1 node tests/Interfaz/abono_conjunto.cjs   diseño de siempre
 *   FOTOS=/carpeta
 *
 * Crea un cliente y contratos ficticios: usar solo en una copia _prueba con las migraciones de 2026-12 y los usuarios prueba.admin
 * y prueba.cajero en la misma sede.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
(async () => {
    const nueva = !process.env.ACTUAL,
        movil = !!process.env.MOVIL,
        dir = process.env.FOTOS;
    const opciones = { alto: 1000, nueva, movil, escala: dir ? 2 : 1 };
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const caja = await abrir({ ...opciones, usuario: 'prueba.cajero' });
    const p = caja.p;
    const foto = async (pag, n, sel) => {
        if (!dir) return;
        if (sel) await pag.evaluate((q) => document.querySelector(q).scrollIntoView({ block: 'center' }), sel);
        await pag.waitForTimeout(400);
        await pag.screenshot({ path: `${dir}/${n}.png` });
    };
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99017${String(Date.now()).slice(-6)}','CLIENTE','ABONOS',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    let numero = +sql(`select greatest(max(compra_compra), 10000400) from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10000400;
    // Contrato de $1.000.000 al 10 % hecho hace 20 días: debe el mes empezado (hace «un mes» fallaría los días 31)
    const crear = () => {
        numero++;
        const id = sql(
            `select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},1,current_date - 20,4,1000000,10,'PRUEBA ABONOS','47',1,null,false,0)`,
        );
        sql(
            `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,1000000,1000000,true,1000000)`,
        );
        return { id, numero: String(numero) };
    };
    const quieto = (pag) => pag.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const aviso = async (pag = p) => (await pag.innerText('.swal-overlay--show-modal').catch(() => '')).replace(/\s+/g, ' ');
    const falla = async () => (await p.innerText('#wcFalla').catch(() => '')).replace(/\s+/g, ' ');
    const plata = (s) => s.replace(/[^0-9]/g, '');
    const ajuste = (clave, valor) => sql(`update dipei.configuracion set valor='${valor}' where clave='${clave}'`);
    ajuste('abono_capital_minimo', 10000);
    ajuste('abono_capital_restante_min', 10000);
    const c = crear();
    if (nueva) {
        await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
        await p.fill('#rnTexto', c.numero);
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
        ver('Renovaciones ofrece pagar los meses y abonar en una sola operación', /en una sola operación/.test(await p.innerText('#rnContrato')));
        const nav = p.waitForNavigation({ waitUntil: 'load' });
        await p.click('button:has-text("Pagar los meses y abonar a capital")');
        await nav;
        await p.waitForSelector('#abonoGuia:visible');
        await quieto(p);
        ver('la guía dice cuánto debe', /Intereses que debe \(1 mes\)/.test(await p.innerText('#agMeses')) && plata(await p.innerText('#agInteres')) === '100000', await p.innerText('#abonoGuia'));
        ver('la guía dice los mínimos', /mínimo es de \$\s?10\.000\. Deben quedar al menos \$\s?10\.000/.test(await p.innerText('#abonoLimites')), await p.innerText('#abonoLimites'));
        await foto(p, '1-guia', '#abonoGuia');
        const intentar = async (total) => {
            await p.fill('#abonoTrae', String(total));
            await p.click('#btnAgregar');
            await p.waitForTimeout(300);
            return (await p.locator('input[name^="numContrato_"]').count()) ? 'AGREGADO' : falla();
        };
        ver('trae menos que el interés: lo explica y no agrega', /no queda nada para abonar/.test(await intentar(70000)), await falla());
        await foto(p, '2-no-alcanza', '#abonoGuia');
        ver('abono menor que el mínimo: lo explica y no agrega', /mínimo es de \$\s?10\.000/.test(await intentar(105000)), await falla());
        ver('dejaría muy poco capital: lo explica y no agrega', /al menos \$\s?10\.000 de capital/.test(await intentar(1095000)), await falla());
        await p.fill('#abono', '250000');
        ver('escribir el abono calcula lo que debe traer', plata(await p.inputValue('#abonoTrae')) === '350000', await p.inputValue('#abonoTrae'));
        await p.fill('#abonoTrae', '350000');
        ver('reparte: $250.000 a capital y quedan $750.000', plata(await p.innerText('#agAbono')) === '250000' && plata(await p.innerText('#agQueda')) === '750000', await p.innerText('#abonoGuia'));
        await foto(p, '3-reparto', '#abonoGuia');
    } else {
        await p.goto(B + 'retroventa_compras', { waitUntil: 'networkidle' });
        await p.fill('#compra_compra', c.numero);
        await p.press('#compra_compra', 'Tab');
        await p.waitForTimeout(500);
        await quieto(p);
        await p.check('#toggleAbono');
        ver('un contrato con un mes por pagar permite el abono', await p.isEnabled('#abono'));
        await p.fill('#abono', '250000');
    }
    await p.click('#btnAgregar');
    await p.waitForSelector('#abonoDetalle:visible');
    await p.waitForFunction(() => document.getElementById('abTotal').textContent !== '');
    ver('antes de guardar: paga $350.000 y el capital queda en $750.000', plata(await p.innerText('#abTotal')) === '350000' && plata(await p.innerText('#abDespues')) === '750000', await p.innerText('#abonoPanel'));
    if (nueva) ver('la guía se cierra al agregar', await p.isHidden('#abonoGuia'));
    await foto(p, '4-lista', '#abonoPanel');
    const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 });
    await p.locator('.card-footer button[type=submit]:visible').last().click();
    if (nueva) {
        await p.waitForSelector('dialog[open]');
        await foto(p, '5-confirmar');
        await p.click('dialog[open] button.btn-success');
    }
    await nav;
    await p.waitForTimeout(700);
    const guardado = sql(`select count(*)||'|'||sum(abono_valor)::int||'|'||sum(interes_cobrado)::int||'|'||sum(meses_cobrados)||'|'||min(capital_despues)::int from dipei.abono_capital where fk_compra=${c.id} and abono_activo`);
    ver('queda un abono de $250.000 con $100.000 de interés de 1 mes', guardado === '1|250000|100000|1|750000', guardado);
    const contrato = sql(`select compra_compra||'|'||compra_valactual::int||'|'||fk_estado_compra||'|'||(select count(*) from dipei.prorroga where fk_compra=compra_id) from dipei.compra where compra_id=${c.id}`);
    ver('el contrato sigue vigente con su número y una sola renovación', contrato === `${c.numero}|750000|1|1`, contrato);
    const errores = caja.err.filter((x) => !/Failed to load resource|favicon/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    const ancho = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    ver('sin desplazamiento horizontal', ancho <= 1, ancho);
    await caja.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA se detuvo: ' + String(e).slice(0, 700));
    process.exit(1);
});
