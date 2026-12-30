/**
 * WCD-QA-025: el guion de la demostración, tal como se muestra, sobre una base recién preparada con
 * `php artisan wolfcore:demostracion --desde-cero`.
 *
 *  Renueva el 1001, abona a capital en el 1002, renueva desde esta sucursal el 2001 y manda el dinero a la suya, compra un artículo
 *  directo, lo vende, remata el 1003, devuelve la prenda del 1002, cierra la caja y abre los informes. Compara cada paso con la caja.
 *
 *   node tests/Interfaz/recorrido_desde_cero.cjs      FOTOS=/carpeta para guardar una foto de cada paso
 *
 * Solo en una copia _prueba, y una sola vez por base: al terminar, los contratos ya no están como al principio.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
const dir = process.env.FOTOS;
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 900)));
};
if (dir) fs.mkdirSync(dir, { recursive: true });
(async () => {
    const propia = sql("select fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'");
    const otra = sql('select fk_negocio from dipei.compra where compra_compra=2001');
    const id = (n) => sql(`select compra_id from dipei.compra where compra_compra=${n} and fk_tipo_compra=1`);
    const saldo = (n = propia) => +sql(`select coalesce(sum(caja_ingreso-caja_egreso),0)::int from dipei.caja where fk_negocio=${n} and caja_activa`);
    const s = await abrir({ nueva: true, alto: 860, escala: dir ? 2 : 1 });
    const p = s.p;
    p.setDefaultTimeout(15000);
    let n = 0;
    const foto = async (nombre) => {
        n++;
        await p.waitForTimeout(500);
        if (dir) await p.screenshot({ path: `${dir}/${String(n).padStart(2, '0')}-${nombre}.png` });
    };
    const ir = (r) => p.goto(B + r, { waitUntil: 'networkidle' });
    const quieto = () => p.waitForFunction(() => !window.jQuery || !window.jQuery.active);
    const aviso = async () => {
        const t = limpio(await p.innerText('.swal-overlay--show-modal', { timeout: 1500 }).catch(() => ''));
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button')) await b.click({ timeout: 800 }).catch(() => {});
        await p.waitForTimeout(300);
        return t;
    };
    const envia = async (accion) => {
        const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        await accion();
        await nav;
        await p.waitForTimeout(800);
    };
    const buscar = async (numero, sede) => {
        await ir('renovacion_compras');
        if (sede) await p.selectOption('#rnSede', sede);
        await p.fill('#rnTexto', String(numero));
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`);
        await quieto();
    };
    const renovar = async (numero, meses, sede) => {
        await buscar(numero, sede);
        await foto(`renovar-${numero}`);
        await p.locator(`.rn-mes:has-text("Pagar ${meses} mes")`).first().click();
        await p.waitForTimeout(400);
        await envia(async () => {
            await p.locator('.card-footer button[type=submit]:visible').last().click();
            await p.waitForSelector('dialog[open] [data-wc-confirmar]');
            await foto(`confirmar-${numero}`);
            await p.locator('dialog[open] [data-wc-confirmar]').click();
        });
        await foto(`listo-${numero}`);
        return aviso();
    };
    await ir('dashboard');
    await foto('panel');

    // ---------- 1001: renovar los dos meses ----------
    let antes = saldo();
    let dice = await renovar(1001, 2);
    ver('1001: renovar dos meses de $100.000 entra $200.000 a la caja', saldo() - antes === 200000, `${saldo() - antes} ${dice}`);

    // ---------- 1002: abono a capital ----------
    antes = saldo();
    await ir('retroventa_compras');
    await p.fill('#compra_compra', '1002');
    await p.press('#compra_compra', 'Tab');
    await p.waitForTimeout(900);
    await quieto();
    await p.evaluate(() => document.getElementById('toggleAbono').checked || document.getElementById('toggleAbono').click());
    await p.fill('#abono', '500000');
    await p.click('#btnAgregar');
    await p.waitForFunction(() => document.getElementById('abTotal').textContent !== '');
    await p.locator('#abonoPanel').evaluate((e) => e.scrollIntoView({ block: 'center' }));
    await foto('abono-1002');
    await envia(async () => {
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        await p.click('dialog[open] button.btn-success');
    });
    dice = await aviso();
    ver('1002: abona $500.000 y el capital queda en $3.000.000 con el mismo número', saldo() - antes === 500000 && sql(`select compra_valactual::int from dipei.compra where compra_id=${id(1002)}`) === '3000000', `${saldo() - antes} ${dice}`);

    await ir('consulta_compras?numero=1002');
    await p.locator('button:has-text("Ver la ficha anterior")').click();
    await p.locator('a[href="#historial"]').click();
    const abono = limpio(await p.locator('#bodyAbonosCapital tr').innerText());
    ver('  la ficha muestra el abono con el capital antes y después', /^1002 \d{4}-\d\d-\d\d 3\.500\.000 500\.000 3\.000\.000 Activo$/.test(abono), abono);
    // ---------- 2001: renovar aquí un contrato de otra sucursal ----------
    const inicio = [saldo(), saldo(otra)];
    const cambio = () => `${saldo() - inicio[0]}|${saldo(otra) - inicio[1]}`;
    dice = await renovar(2001, 1, otra);
    ver('2001: el dinero entra a la caja que cobró', cambio() === '120000|0', `${cambio()} ${dice}`);
    await ir('cuentas_sedes?ver=entregar');
    await foto('por-entregar');
    const f = p.locator('form.ds-entrega').filter({ hasText: '2001' }).first();
    await f.locator('[name=mensajero]').fill('PEDRO MENSAJERO');
    await envia(() => f.locator('button[type=submit]').click());
    await aviso();
    ver('  entregado al mensajero: sale de esta caja', cambio() === '0|0', cambio());
    await p.evaluate((x) => $.post(base_url('cambiar_negocio'), { negocio: x }).then(() => 1), otra).catch(() => {});
    await p.waitForTimeout(1000);
    await ir('cuentas_sedes?ver=recibir');
    await foto('por-recibir');
    await envia(() => p.locator('form[action*=traslado_recibir]').first().locator('button[type=submit]').click());
    await aviso();
    ver('  recibido: entra a la caja de la sucursal del contrato', cambio() === '0|120000', cambio());
    await p.evaluate((x) => $.post(base_url('cambiar_negocio'), { negocio: x }).then(() => 1), propia).catch(() => {});
    await p.waitForTimeout(1000);

    // ---------- Compra directa y venta ----------
    antes = saldo();
    await ir('compras_almacen');
    await p.evaluate(() => $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change'));
    await p.fill('#detalle1', 'ARETES EN ORO 18K');
    await p.fill('#peso1', '3.5');
    await p.fill('#valor1', '600000');
    await p.fill('#valorMinimo1', '900000');
    await p.press('#valorMinimo1', 'Tab');
    await foto('compra-directa');
    await envia(async () => {
        await p.locator('.card-footer button:has-text("Aceptar")').click();
        await p.waitForTimeout(700);
        await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 2000 }).catch(() => {});
        await p.locator('button:has-text("sin foto")').first().click({ timeout: 4000 }).catch(() => {});
    });
    dice = await aviso();
    const articulo = sql('select max(compra_compra) from dipei.compra where fk_tipo_compra=2');
    ver('compra directa de $600.000: sale de la caja', saldo() - antes === -600000, `${saldo() - antes} ${dice}`);
    antes = saldo();
    await ir('venta_compras_almacen');
    await p.fill('#compra_compra', articulo || '1');
    await p.press('#compra_compra', 'Tab');
    await p.waitForTimeout(900);
    await quieto();
    await p.fill('#cedula', '1000000005');
    await p.press('#cedula', 'Tab');
    await p.waitForTimeout(900);
    await aviso();
    for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: 'SOFIA', apellidos: 'HERRERA GIL', direccion: 'CALLE 5 # 6-7', email: 'sofia@prueba.local' })) await p.fill('#' + k, v);
    await p.evaluate(() => +$('#idCiudad').val() || $('#idCiudad').val('66001').trigger('change'));
    await p.fill('#valor_venta', '900000');
    await p.click('#btnAgregar');
    await p.waitForTimeout(600);
    ver('  al agregar el valor no sale ningún aviso', (dice = await aviso()) === '', dice);
    await p.evaluate(() => window.scrollTo(0, 1e5));
    await foto('venta');
    await envia(async () => {
        await p.locator('.card-footer button:has-text("Terminar")').click();
        await p.waitForTimeout(700);
        await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 2000 }).catch(() => {});
    });
    dice = await aviso();
    ver('venta del mismo artículo: entra $900.000', saldo() - antes === 900000, `${saldo() - antes} ${dice}`);

    // ---------- Retroventa del 1002 ----------
    antes = saldo();
    await ir('retroventa_compras');
    await p.fill('#compra_compra', '1002');
    await p.press('#compra_compra', 'Tab');
    await p.waitForTimeout(900);
    await quieto();
    await p.click('#btnAgregar');
    await p.waitForTimeout(600);
    await aviso();
    await p.evaluate(() => window.scrollTo(0, 1e5));
    await foto('retroventa-1002');
    await envia(async () => {
        await p.locator('.card-footer button:has-text("Terminar")').click();
        await p.waitForTimeout(700);
        await p.locator('dialog[open] :is([data-wc-confirmar], button.btn-success)').first().click({ timeout: 2000 }).catch(() => {});
    });
    dice = await aviso();
    ver('retroventa del 1002: paga el capital y queda retirado', saldo() - antes >= 3000000 && sql(`select fk_estado_compra from dipei.compra where compra_id=${id(1002)}`) !== '1', `${saldo() - antes} ${dice}`);

    // ---------- Cierre de caja ----------
    await ir('cierre_caja');
    await foto('cierre-de-caja');
    const pantalla = limpio(await p.innerText('.content-wrapper'));
    ver('cierre: el saldo del sistema es el de la caja', pantalla.replace(/\./g, '').includes(String(saldo())), pantalla.slice(0, 500));
    await ir('eventos');
    await foto('eventos');
    await ir('centro_remates');
    await foto('centro-de-remates');
    ver('1003 espera en el Centro de Remates', /1003/.test(await p.innerText('#rmFilas')));
    const errores = s.err.filter((e) => !/Failed to load|favicon|cámara/.test(e));
    ver('sin errores de la página ni del servidor', !errores.length, errores.join(' | '));
    console.log(malas ? malas + ' FALLAS' : 'TODO OK');
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA se detuvo: ' + String(e.stack || e).slice(0, 900));
    process.exit(1);
});
