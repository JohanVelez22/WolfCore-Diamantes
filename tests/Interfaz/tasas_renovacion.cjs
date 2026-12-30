/**
 * WCD-FIX-018 y 022: lo que la pantalla cobra al renovar es lo que liquida el servidor, con cada tasa permitida (4 a 10 %) y con
 * la de un contrato antiguo (3 %).
 * Por cada tasa renueva un contrato por 1 mes y después por 2, y al final dos contratos juntos. Compara la lista, el total,
 * la caja, la factura, el vencimiento y el comprobante. También que un contrato nuevo solo acepta enteros del 4 al 10.
 *
 *   node tests/Interfaz/tasas_renovacion.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/tasas_renovacion.cjs   diseño de siempre (BASE=http://127.0.0.1:8204/ para CodeIgniter)
 *   FOTOS=/carpeta
 *
 * Crea un cliente y contratos ficticios: usar solo en una copia _prueba. Necesita pdftotext.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs');
const PDF = require('path').join(require('os').tmpdir(), 'wc_tasas.pdf');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
const miles = (n) => String(n).replace(/\B(?=(\d{3})+$)/g, '.');
const comoTexto = (n) => String(n).replace('.', ',');
(async () => {
    const nueva = !process.env.ACTUAL,
        dir = process.env.FOTOS;
    const s = await abrir({ alto: 1000, nueva, escala: dir ? 2 : 1 });
    const p = s.p;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const foto = async (n, sel) => {
        if (!dir) return;
        if (sel) await p.evaluate((q) => document.querySelector(q).scrollIntoView({ block: 'center' }), sel);
        await p.waitForTimeout(400);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const ced = '99015' + String(Date.now()).slice(-6);
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('${ced}','CLIENTE','TASAS',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    let numero = +sql(`select greatest(max(compra_compra), 10000200) from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10000200;
    const crear = (tasa, valor) => {
        numero++;
        const id = sql(
            `select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},1,(current_date - interval '3 months')::date,4,${valor},${tasa},'PRUEBA TASAS','47',1,null,false,0)`,
        );
        sql(
            `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,${valor},${valor},true,${valor})`,
        );
        return { id, numero: String(numero), tasa, valor };
    };
    // Lo que liquida el servidor, sin pasar por la pantalla
    const liquida = (c, n) => +sql(`select round(valor_mes*${n}) from dipei.fn_compra_liquidacion(${c.id}, current_date)`);
    const vence = (c, n) => sql(`select to_char(dipei.fn_vencimiento_mover(compra_fechaco, compra_fecvenci, ${n}),'DD/MM/YYYY') from dipei.compra where compra_id=${c.id}`);
    const quieto = () => p.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const aviso = async () => (await p.innerText('.swal-overlay--show-modal', { timeout: 1000 }).catch(() => '')).replace(/\s+/g, ' ');
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(300);
    };
    const cargar = async (c, n) => {
        if (nueva) {
            await p.fill('#rnTexto', c.numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
            const boton = p.locator(`.rn-mes:has-text("Pagar ${n} mes")`).first();
            const dice = (await boton.innerText()).replace(/\s+/g, ' ');
            const ficha = (await p.innerText('#rnContrato')).replace(/\s+/g, ' ');
            const bien = dice.includes('$' + miles(liquida(c, n))) && ficha.includes(`(${comoTexto(c.tasa)} %)`);
            if (!bien) ver(`${comoTexto(c.tasa)} %: el botón dice lo que liquida el servidor`, false, dice + ' / ' + ficha);
            await boton.click();
        } else {
            await p.fill('#compra_compra', c.numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
            await quieto();
            const visto = await p.inputValue('#porcentaje');
            if (visto !== String(c.tasa)) ver(`${comoTexto(c.tasa)} %: la ficha muestra el porcentaje`, false, visto);
            await p.fill('#mesesRenovar', String(n));
            await p.click('#btnAgregar');
        }
        await p.waitForTimeout(250);
    };
    const enviar = async () => {
        const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        const boton = p.locator('.card-footer button[type=submit]:visible').last();
        await boton.click();
        if (nueva) await p.locator('dialog[open] [data-wc-confirmar]').click();
        await nav;
        await p.waitForTimeout(700);
    };
    const renovar = async (t, pares, retrato) => {
        await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
        const espera = pares.map(([c, n]) => ({ valor: liquida(c, n), vence: vence(c, n) }));
        const total = espera.reduce((a, e) => a + e.valor, 0);
        for (const [c, n] of pares) await cargar(c, n);
        const v = await p.evaluate(() => ({
            valores: [...document.querySelectorAll('#datosRenovacion [name^=valor_]')].map((e) => Math.round(+e.value)),
            fechas: [...document.querySelectorAll('#datosRenovacion [data-titulo=Vencimiento]')].map((e) => e.textContent.trim()),
            total: document.querySelector('#Total').value,
            pie: [...document.querySelectorAll('#conteoContratos strong')].map((e) => e.textContent).join('|'),
        }));
        const debe = { valores: espera.map((e) => e.valor), fechas: espera.map((e) => e.vence), total: miles(total).replace(/\./g, ','), pie: `${pares.length}|$ ${miles(total)}` };
        ver(t + ': la lista y el total son los del servidor', JSON.stringify(v) === JSON.stringify(debe), JSON.stringify(v) + ' / ' + JSON.stringify(debe));
        if (retrato) await foto(retrato, nueva ? '#rnContrato' : '#porcentaje');
        if (retrato) await foto(retrato + '-total', '#conteoContratos');
        await enviar();
        const ids = pares.map(([c]) => c.id).join(',');
        const g = sql(
            `select string_agg(round(p.prorroga_valor)||'|'||round(k.caja_ingreso)||'|'||to_char(c.compra_fecvenci,'DD/MM/YYYY'), ';' order by p.prorroga_id) || '#' || max(round(f.factura_total)) || '#' || max(f.factura_id) from (select distinct on (fk_compra) * from dipei.prorroga where fk_compra in (${ids}) order by fk_compra, prorroga_id desc) p join dipei.compra c on c.compra_id=p.fk_compra join dipei.caja k on k.caja_id=p.fk_caja join dipei.factura f on f.factura_id=p.fk_factura`,
        );
        const guardado = espera.map((e) => `${e.valor}|${e.valor}|${e.vence}`).join(';') + '#' + total;
        ver('  caja, prórroga, factura y vencimiento', g.startsWith(guardado + '#'), g + ' / ' + guardado + ' ' + (await aviso()));
        const papel = await s.c.request.get(B + 'comprobantePOS?' + new URL(p.url()).searchParams.toString().replace(/clase=[^&]*&/, '') + '&tico=1');
        const cuerpo = await papel.body();
        let texto = cuerpo.toString('utf8');
        if (cuerpo.slice(0, 4).toString() === '%PDF') {
            fs.writeFileSync(PDF, cuerpo);
            texto = execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', PDF, '-']).toString();
        }
        ver('  comprobante', papel.status() === 200 && espera.every((e) => texto.includes(miles(e.valor)) || texto.includes(miles(e.valor).replace(/\./g, ','))), papel.status() + texto.slice(0, 600));
        await cerrar();
    };

    const tasas = [10, 9, 8, 7, 6, 5, 4, 3];
    const contratos = tasas.map((t) => crear(t, 1000000));
    for (const c of contratos) await renovar(`${comoTexto(c.tasa)} %, 1 mes`, [[c, 1]], c.tasa === 8 ? 'renovar-8' : '');
    for (const c of contratos) await renovar(`${comoTexto(c.tasa)} %, 2 meses`, [[c, 2]]);
    // Una multiplicación en coma flotante puede dar 40599.99999: el total no puede perder un peso
    await renovar('dos contratos juntos', [[crear(7, 580000), 1], [crear(5, 1234567), 2]], 'renovar-dos');

    // La cuenta del navegador con los formatos que puede traer el formulario, sin guardar
    await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
    for (const [valor, tasa, meses, debe] of [
        ['1000000', '7.5', 1, 75000],
        ['1,000,000', '7.5', 1, 75000],
        ['1.000.000', '7,5', 1, 75000],
        ['1.000.000', '7,5', 2, 150000],
        ['1.000.000', '10', 2, 200000],
        ['800.000', '8,25', 1, 66000],
        ['1,234,567', '7', 3, 259259],
        ['1,000,000', '7', 3, 210000],
        ['400,000', '0.25', 1, 1000],
    ]) {
        const da = await p.evaluate(
            ([v, t, m]) => {
                const poner = (id, x) => (document.getElementById(id).value = x);
                document.getElementById('btnLimpiar').click();
                poner('compra_id', '1'), poner('compra_compra', '1'), poner('cedula', '1'), poner('valor', v), poner('porcentaje', t);
                poner('renova_debe', '9,999,999'), poner('mesesVencidos', '9'), poner('vencimiento', '2027-01-31'), poner('mesesRenovar', String(m));
                document.getElementById('vencimiento').setAttribute('data-fechaco', '2026-08-31');
                document.getElementById('btnAgregar').click();
                return Math.round(+(document.querySelector('[name=valor_1]') || {}).value);
            },
            [valor, tasa, meses],
        );
        ver(`${valor} al ${tasa} % por ${meses}: ${miles(debe)}`, da === debe, da + ' ' + (await aviso()) + JSON.stringify(await p.evaluate(() => ['compra_id', 'compra_compra', 'cedula', 'valor', 'porcentaje', 'mesesVencidos', 'vencimiento'].map((x) => document.getElementById(x).value))));
    }
    await p.evaluate(() => document.getElementById('btnLimpiar').click());

    // Contrato nuevo: el campo solo acepta enteros del 4 al 10 (WCD-FIX-022)
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    const acepta = [];
    for (const t of ['3', '4', '5', '5.4', '6', '7', '7.5', '8', '9', '10', '10.5', '11', '']) {
        await p.fill('#porcentaje', t);
        if (await p.evaluate(() => document.querySelector('#porcentaje').checkValidity())) acepta.push(t);
    }
    ver('contrato nuevo: el campo solo acepta 4, 5, 6, 7, 8, 9 y 10', acepta.join() === '4,5,6,7,8,9,10', acepta);
    const errores = s.err.filter((e) => !/Failed to load/.test(e));
    console.log(malas ? malas + ' fallas' : 'TODO OK', errores.slice(0, 5));
    await s.b.close();
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
