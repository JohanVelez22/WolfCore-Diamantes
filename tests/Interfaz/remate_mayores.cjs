/**
 * WCD-QA-019: orden del 29-dic-2026, sección 5, en el navegador. Los diez motivos de aplazamiento con fecha de revisión, cambiar de sucursal desde el
 * Centro, y un contrato mayor vencido de punta a punta: el Centro lo lista, abre su retiro ya escrito y después se compra para el almacén.
 *
 *   node tests/Interfaz/remate_mayores.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/remate_mayores.cjs   diseño de siempre      FOTOS=/carpeta
 *
 * Crea un cliente y dos contratos ficticios: solo en una copia _prueba, sin remate abierto en la sede de prueba.admin.
 */
const L = require('./laboratorio.cjs');
const fs = require('fs');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS;
let fallas = 0,
    hechas = 0;
const ver = (nombre, obtenido, esperado = true) => {
    const cumple = JSON.stringify(obtenido) === JSON.stringify(esperado);
    hechas++;
    fallas += cumple ? 0 : 1;
    console.log((cumple ? 'OK     ' : 'FALLA  ') + nombre + (cumple ? '' : `  esperado ${JSON.stringify(esperado)}, obtenido ${JSON.stringify(obtenido)}`.slice(0, 700)));
};
const uno = (q) => L.sql(q).split('\n')[0];
const cifra = (t) => +String(t).replace(/\D/g, '');

(async () => {
    const [usuario, sede] = uno("SELECT usuario_id, fk_negocio_id FROM dipei.usuario WHERE usuario_usuario = 'prueba.admin'").split('|');
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const persona = uno(`INSERT INTO dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email)
        VALUES ('99041${String(Date.now()).slice(-6)}', 'CLIENTE', 'FICTICIO', 66001, 'CALLE 1', '3001234567', 'cliente@prueba.local') RETURNING persona_id`);
    const avaluador = uno(`SELECT min(avaluador_id) FROM dipei.avaluador WHERE fk_negocio = ${sede} AND avaluador_estado`);
    const crear = (tipo, valor) => {
        const numero = Number(uno(`SELECT GREATEST(COALESCE(max(compra_compra), 0), 10004000) + 1 FROM dipei.compra WHERE fk_negocio = ${sede} AND compra_compra BETWEEN 10000001 AND 10099999`));
        const id = uno(`SELECT dipei.fn_compra_nueva(${persona}, ${sede}, ${usuario}, ${avaluador}, ${numero}, ${tipo}, (current_date - interval '5 months')::date, 4, ${valor}, 5, 'PRUEBA REMATES', '47', 1, null, false, 0)`);
        L.sql(`INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) VALUES (1, ${id}, 47, 'LOTE FICTICIO', 50, 50, ${valor}, ${valor}, true, ${valor})`);
        return { id, numero: String(numero) };
    };
    const normal = crear(1, 1000000),
        mayor = crear(3, 6000000);
    const estado = (id) => uno(`SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ${id}`);
    const caja = () => uno(`SELECT count(*) FILTER (WHERE caja_activa), COALESCE(sum(caja_ingreso) FILTER (WHERE caja_activa), 0)::bigint, COALESCE(sum(caja_egreso) FILTER (WHERE caja_activa), 0)::bigint FROM dipei.caja WHERE fk_negocio = ${sede}`).split('|').map(Number);
    const resta = (a, b) => a.map((v, i) => v - b[i]);

    const s = await L.abrir({ alto: 1000, nueva, escala: dir ? 2 : 1 });
    const p = s.p;
    p.setDefaultTimeout(60000);
    const foto = async (n) => {
        if (!dir) return;
        await p.waitForTimeout(500);
        // En la captura solo salen los clientes ficticios de esta prueba
        const filas = (oculta) =>
            p.$$eval('#rmFilas tr, #rmOtrosF tr', (t, o) => t.forEach((f) => (f.style.display = o && !f.innerText.includes('FICTICIO') ? 'none' : '')), oculta);
        await filas(true);
        await p.screenshot({ path: `${dir}/${nueva ? 'nuevo' : 'siempre'}-${n}.png` });
        await filas(false);
    };
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(300);
    };
    const envia = async (boton) => {
        const n = p.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        await boton.click();
        await p.waitForTimeout(500);
        if (await p.isVisible('dialog[open] [data-wc-confirmar]')) await p.dblclick('dialog[open] [data-wc-confirmar]', { timeout: 10000 }).catch(() => {});
        await n;
        await p.waitForTimeout(900);
    };

    // ---------- Motivos ----------
    await p.goto(L.B + 'centro_remates', { waitUntil: 'networkidle' });
    await p.selectOption('#rmVer', 'TODOS');
    await p.fill('#rmBuscar', normal.numero);
    // La lista se filtra un momento después de escribir: sin esperarla se aplaza el primero de la lista anterior
    await p.waitForFunction((n) => { const f = [...document.querySelectorAll('#rmFilas tr')]; return f.length === 1 && f[0].innerText.includes(n); }, normal.numero);
    await p.locator('#rmFilas button', { hasText: 'Aplazar' }).first().click();
    const motivos = (await p.locator('.rm-motivos label').allInnerTexts()).map((t) => t.trim());
    const pedidos = ['Compromiso de pago', 'Visita programada', 'Renovación reciente', 'Pago en otra sucursal', 'Autorización de gerencia', 'Caso especial', 'Verificación pendiente', 'Acuerdo con el cliente', 'Otro motivo'];
    ver('están los motivos de la orden y «Otro motivo» va de último', [pedidos.filter((m) => !motivos.includes(m)), motivos.at(-1)], [[], 'Otro motivo']);
    const sinFecha = [];
    for (const m of pedidos) {
        await p.locator('.rm-motivos label', { hasText: m }).locator('input').check();
        if (!(await p.isVisible('#rmAFechaI'))) sinFecha.push(m);
    }
    ver('todos piden fecha', sinFecha, []);
    await p.locator('.rm-motivos label', { hasText: 'Renovación reciente' }).locator('input').check();
    ver('al verificar pregunta qué día se revisa', await p.innerText('#rmAFechaT'), '¿Qué día se revisa?');
    await foto('1-motivos');
    await p.click('#rmAGuardar');
    await p.waitForSelector('#rmVAplazar', { state: 'hidden' });
    ver('queda con texto, fecha, responsable y autorización, y no se puede rematar', uno(`SELECT a.motivo, a.texto LIKE 'Se debe verificar una renovación reciente. Se revisa el __/__/____.', a.fecha_compromiso - current_date, a.fk_usuario = ${usuario}, a.fk_usuario_autoriza = ${usuario},
        (SELECT codigo FROM dipei.fn_remate_evaluar(${sede}, current_date) e WHERE e.compra_id = a.fk_compra) FROM dipei.remate_aplazamiento a WHERE a.fk_compra = ${normal.id} AND a.estado = 'VIGENTE'`), 'Renovación reciente|t|1|t|t|POR_VERIFICAR');

    // ---------- Contrato mayor: retiro desde el Centro y compra ----------
    await p.click('#rmOtrosT');
    const fila = p.locator('#rmOtrosF tr', { hasText: mayor.numero });
    ver('el Centro lista el contrato mayor vencido con su capital', /Mayores[\s\S]*CLIENTE FICTICIO[\s\S]*\$6\.000\.000/.test(await fila.innerText()));
    await fila.scrollIntoViewIfNeeded();
    await foto('2-mayores-vencidos');
    let antes = caja();
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), fila.locator('a').click()]);
    await p.waitForFunction(() => document.getElementById('nombres').value !== '');
    ver('su pantalla abre con el contrato ya escrito', [await p.inputValue('#compra_compra'), await p.inputValue('#nombres')], [mayor.numero, 'CLIENTE']);
    await p.waitForFunction(() => !window.jQuery.active);
    await cerrar();
    await p.click('#btnAgregar');
    await p.waitForTimeout(600);
    const total = cifra(await p.inputValue('[name=Total_Retroventa]'));
    await foto('3-retiro-mayor');
    await envia(p.locator('.card-footer button[type=submit]:visible').last());
    ver('se retira una sola vez: entra a caja el total de la pantalla y el contrato queda retirado', [resta(caja(), antes), estado(mayor.id), total > 6000000], [[1, total, 0], '2', true]);
    await cerrar();
    antes = caja();
    await p.goto(L.B + 'vencidas_compras_almacen_mayores', { waitUntil: 'networkidle' });
    await p.fill('#contrato', mayor.numero);
    await p.press('#contrato', 'Tab');
    await p.waitForTimeout(900);
    await cerrar();
    await p.evaluate(() => {
        const o = [...document.querySelector('#avaluador').options].find((x) => +x.value > 0);
        $('#avaluador').val(o.value).trigger('change');
    });
    const datos = { detalle1: 'LOTE FICTICIO', peso1: '50', valor1: '6000000', valorMinimo1: '8000000' };
    for (const k in datos) await p.fill('#' + k, datos[k]);
    await p.press('#valorMinimo1', 'Tab');
    await foto('4-compra-mayor');
    await envia(p.locator('.card-footer button[type=submit]:visible, button[type=submit]:has-text("Aceptar")').last());
    const texto = (await p.locator('.swal-overlay--show-modal, #wcFalla').allInnerTexts()).join(' ');
    if (process.env.VER) console.log(texto, s.err);
    const nuevo = uno(`SELECT count(*), max(fk_tipo_compra), max(fk_estado_compra), max(compra_valorico)::int FROM dipei.compra WHERE compra_id > ${mayor.id} AND fk_negocio = ${sede} AND compra_tipo = 'R'`);
    ver('se compra una sola vez: sale de caja el costo y el lote queda para la venta en mayores', [resta(caja(), antes), nuevo, texto.includes('rror')], [[1, 0, 6000000], '1|5|3|6000000', false]);

    // ---------- Vehículo vencido (de los que ya trae la copia) y cambio de sucursal ----------
    await p.goto(L.B + 'centro_remates', { waitUntil: 'networkidle' });
    await p.click('#rmOtrosT');
    const vehiculo = p.locator('#rmOtrosF tr', { hasText: 'Vehículo' }).first();
    const numero = (await vehiculo.locator('td, th').first().innerText()).trim();
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), vehiculo.locator('a').click()]);
    await p.waitForFunction(() => document.getElementById('nombres').value !== '');
    ver('un vehículo vencido abre su propia pantalla, también escrito', [/vehiculo/.test(p.url()), await p.inputValue('#compra_compra')], [true, numero]);
    await p.goto(L.B + 'centro_remates', { waitUntil: 'networkidle' });
    const era = await p.innerText('.rm-titulo strong');
    await p.click('.rm-sede');
    await p.waitForSelector('#Modal_Nego.show');
    const otra = await p.evaluate(() => [...document.querySelector('#idNegocio').options].map((o) => o.value).find((v) => v && v !== document.querySelector('#idNegocio').value));
    await p.selectOption('#idNegocio', otra);
    await foto('5-cambiar-sucursal');
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.click('#btnCambiarNegocio')]);
    ver('«Cambiar sucursal» deja el Centro abierto en la otra sucursal', [p.url().endsWith('centro_remates'), (await p.innerText('.rm-titulo strong')) !== era], [true, true]);
    ver('sin errores en el navegador ni en el servidor', s.err, []);
    await s.b.close();

    const c = await L.abrir({ usuario: 'prueba.cajero', nueva });
    await c.p.goto(L.B + 'centro_remates', { waitUntil: 'networkidle' });
    ver('la cajera no cambia de sucursal', await c.p.locator('.rm-sede').count(), 0);
    await c.b.close();
    console.log(`\n${fallas ? 'HAY FALLAS' : 'TODO CUADRA'} (${nueva ? 'diseño nuevo' : 'diseño de siempre'}): ${hechas} comprobaciones, ${fallas} fallas`);
    process.exit(fallas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA  ' + e.message.slice(0, 900));
    process.exit(1);
});
