/**
 * WCD-FIX-028: el precontrato es de una sola persona y se guarda una sola vez.
 *
 *  · Doble clic en Guardar precontrato, con el servidor lento: uno solo, también con un cliente nuevo.
 *  · Con un cliente ya escrito se abre el precontrato de otro: el contrato queda a nombre del dueño del precontrato.
 *  · Dos precontratos elegidos seguidos: quedan los datos del último, aunque la respuesta del primero llegue después.
 *
 *   node tests/Interfaz/precontrato_cliente.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/precontrato_cliente.cjs   diseño de siempre (BASE=... para CodeIgniter)
 *
 * Crea clientes, precontratos y un contrato ficticios. Solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const nueva = !process.env.ACTUAL;
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 500)));
};
(async () => {
    const s = await abrir({ nueva, alto: 1000 });
    const p = s.p;
    const quieto = () => p.waitForFunction(() => !window.jQuery || !window.jQuery.active, null, { timeout: 15000 });
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click({ timeout: 800 }).catch(() => {});
        await p.waitForTimeout(300);
    };
    const sello = String(Date.now()).slice(-6);
    const precontratos = (ced) => +sql(`select count(*) from dipei.compra_tmp join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`);
    const cliente = async (ced, nombre) => {
        await p.fill('#cedula', ced);
        await p.press('#cedula', 'Tab');
        await p.waitForTimeout(700);
        await quieto();
        await cerrar();
        if (nombre) {
            for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: nombre, apellidos: 'PRECONTRATO', direccion: 'CALLE 1', email: 'cliente@prueba.local' })) await p.fill('#' + k, v);
            await p.evaluate(() => {
                if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
            });
        }
    };
    const articulo = async (detalle, valor) => {
        const c = (n) => p.locator(`#tablaArticulos > tbody > tr [name^="${n}"]`).first();
        await p.evaluate(() => $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change'));
        await c('Grupo_Articulo').selectOption('1');
        await quieto();
        await c('Subgrupo_Articulo').evaluate((e) => {
            e.value = e.options[1].value;
            for (const t of ['change', 'focusout']) e.dispatchEvent(new Event(t, { bubbles: true }));
        });
        await c('Detalle_Articulo').fill(detalle);
        await c('Valor_Articulo').fill(String(valor));
    };
    /** Demora las respuestas de una ruta, como una red lenta. */
    const demorar = (ruta, ms) =>
        p.route('**/' + ruta, async (r) => {
            const espera = typeof ms === 'function' ? ms(r.request()) : ms;
            await new Promise((x) => setTimeout(x, espera));
            await r.continue();
        });

    // Dos clientes nuevos, cada uno con su precontrato
    const [a, b] = ['99018' + sello, '99019' + sello];
    await demorar('compras/C_Compras/compraTemporal', 700);
    await demorar('compras/C_GuardarCompras/crearPersonaPreContrato', 700);
    for (const [ced, nombre, detalle, valor] of [[a, 'ANA', 'TELEVISOR DE ANA', 200000], [b, 'BERTA', 'NEVERA DE BERTA', 300000]]) {
        await p.goto(B + 'compras', { waitUntil: 'networkidle' });
        await cliente(ced, nombre);
        await articulo(detalle, valor);
        await p.locator('#btnPrecontrato').dblclick();
        await p.waitForTimeout(3200);
        await quieto();
        ver(`doble clic con un cliente nuevo: un precontrato de ${nombre}`, precontratos(ced) === 1, precontratos(ced));
        await cerrar();
    }
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await cliente(a);
    await articulo('RADIO DE ANA', 100000);
    await p.locator('#btnPrecontrato').dblclick();
    await p.waitForTimeout(2200);
    await quieto();
    ver('doble clic con un cliente registrado: uno más', precontratos(a) === 2, precontratos(a) + ' ' + (await p.locator('.swal-modal').innerText().catch(() => '')));
    if (process.env.FOTO) await p.screenshot({ path: process.env.FOTO });
    await cerrar();

    const temporal = (ced) => sql(`select max(compra_tmp_id) from dipei.compra_tmp join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`);
    const [ta, tb] = [temporal(a), temporal(b)];
    const elegir = (id) =>
        p.evaluate((x) => {
            const l = $('#listaPreContratos');
            if (!l.find(`option[value="${x}"]`).length) l.append(new Option(x, x));
            l.val(x).trigger('change');
        }, id);

    // La respuesta del primero llega después que la del segundo
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await demorar('compras/C_Compras/listarPreContrato', (r) => ((r.postData() || '').includes(`compraTmpId=${ta}`) ? 1500 : 0));
    await elegir(ta);
    await elegir(tb);
    await p.waitForTimeout(3000);
    await quieto();
    const visto = await p.evaluate(() => [$('#cedula').val().trim(), $('#detalle1').val(), $('#tablaArticulos > tbody > tr').length, $('#idPreContrato').val()].join('|'));
    ver('dos precontratos elegidos seguidos: quedan los datos del último', visto === `${b}|NEVERA DE BERTA|1|${tb}`, visto);

    // Mientras se guarda uno no se abre otro: al terminar quedaría a medias
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await cliente(b);
    await articulo('LICUADORA DE BERTA', 50000);
    await p.click('#btnPrecontrato');
    await elegir(ta);
    await p.waitForTimeout(3500);
    await quieto();
    const libre = await p.evaluate(() => [$('#cedula').val(), $('#idCliente').val(), $('#idPreContrato').val(), $('#listaPreContratos').prop('disabled'), $('#btnPrecontrato').prop('disabled')].join('|'));
    ver('no se abre otro mientras se guarda, y al terminar queda libre', libre === '||0|false|false' && precontratos(b) === 2, libre + ' ' + precontratos(b));
    await cerrar();

    // Ana está escrita y se abre el precontrato de Berta
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await cliente(a);
    await elegir(tb);
    await p.waitForTimeout(1500);
    await quieto();
    const n = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
    await p.click('#guardarContrato');
    await p.waitForTimeout(700);
    if (nueva) await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 20000 });
    await p.locator('button:has-text("sin foto")').first().click({ timeout: 12000 }).catch(() => {});
    await n;
    await p.waitForTimeout(700);
    const deQuien = sql(`select string_agg(persona_cedula||' '||trim(persona_nombre)||' '||compra_valactual::int, ',') from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula in ('${a}','${b}')`);
    ver('el contrato queda a nombre del dueño del precontrato', deQuien === `${b} BERTA 300000`, deQuien);
    const nombres = sql(`select string_agg(trim(persona_nombre), ',' order by persona_cedula) from dipei.persona where persona_cedula in ('${a}','${b}')`);
    ver('y no cambian los datos del otro cliente', nombres === 'ANA,BERTA', nombres);
    ver('el precontrato usado sale de la lista', precontratos(b) === 1 && precontratos(a) === 2, `${precontratos(a)} ${precontratos(b)}`);

    const errores = s.err.filter((e) => !/Failed to load|cámara/.test(e));
    console.log(malas ? malas + ' FALLAS' : 'TODO OK', errores.slice(0, 5));
    await s.b.close();
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
