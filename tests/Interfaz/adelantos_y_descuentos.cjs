/**
 * WCD-FIN-013 y WCD-FIN-014 en la pantalla: renovar con meses adelantados (aviso, lista, confirmación y recibo) y pedir, aprobar
 * y usar el descuento de un retiro con dos usuarios, un cajero y un administrador.
 *
 *   node tests/Interfaz/adelantos_y_descuentos.cjs            diseño nuevo (MOVIL=1 en celular)
 *   ACTUAL=1 node tests/Interfaz/adelantos_y_descuentos.cjs   diseño de siempre (BASE=http://127.0.0.1:8204/ para CodeIgniter)
 *   FOTOS=/carpeta
 *
 * Crea un cliente y contratos ficticios: usar solo en una copia _prueba con las migraciones de 2026-12 y los usuarios prueba.admin
 * y prueba.cajero en la misma sede.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs');
const PDF = require('path').join(require('os').tmpdir(), 'wc_adelantos.pdf');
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
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99016${String(Date.now()).slice(-6)}','CLIENTE','ADELANTOS',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    let numero = +sql(`select greatest(max(compra_compra), 10000400) from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10000400;
    // Contrato de $1.000.000 al 10 % hecho hace un mes: debe un mes
    const crear = () => {
        numero++;
        const id = sql(
            `select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},1,(current_date - interval '1 month')::date,4,1000000,10,'PRUEBA ADELANTOS','47',1,null,false,0)`,
        );
        sql(
            `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,1000000,1000000,true,1000000)`,
        );
        return { id, numero: String(numero) };
    };
    const quieto = (pag) => pag.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const aviso = async (pag = p) => (await pag.innerText('.swal-overlay--show-modal').catch(() => '')).replace(/\s+/g, ' ');
    const boton = async (texto, pag = p) => {
        await pag.locator(`.swal-overlay--show-modal .swal-button:has-text("${texto}")`).click();
        await pag.waitForTimeout(500);
    };
    const cerrar = async (pag = p) => {
        for (const b of await pag.$$('.swal-overlay--show-modal .swal-button')) await b.click().catch(() => {});
        await pag.waitForTimeout(400);
    };
    const enviar = async (pag = p) => {
        const nav = pag.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        await pag.locator('.card-footer button[type=submit]:visible').last().click();
        const confirmar = pag.locator('dialog[open] [data-wc-confirmar]');
        if (await confirmar.count()) await confirmar.click();
        await nav;
        await pag.waitForTimeout(700);
    };
    const enLista = (pag = p) => pag.locator('input[name^="numContrato_"]').count();

    // ------------------------------------------------------------ 1. meses adelantados
    const c = crear();
    await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
    const elegir = async (meses) => {
        if (nueva) {
            await p.fill('#rnTexto', c.numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
            await p.locator(`.rn-mes:has-text("Pagar ${meses} mes")`).first().click();
        } else {
            await p.fill('#compra_compra', c.numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
            await quieto(p);
            await p.fill('#mesesRenovar', String(meses));
            await p.click('#btnAgregar');
        }
        await p.waitForTimeout(500);
    };
    if (nueva) {
        await p.fill('#rnTexto', c.numero);
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
        const dice = (await p.innerText('#rnContrato')).replace(/\s+/g, ' ');
        ver('debe 1 mes: ofrece de 1 a 4 y dice cuáles son adelantados', (await p.locator('.rn-mes').count()) === 4 && dice.includes('Incluye 3 meses adelantados: no se devuelven') && dice.includes('Puede pagar hasta 3 meses adelantados'), dice);
        ver('resalta la opción que deja el contrato al día', /Pagar 1 mes.*Queda al día/s.test(await p.innerText('.rn-mes-aldia')) && (await p.locator('.rn-mes-aldia').count()) === 1);
        ver('muestra los datos con los nombres de siempre', /Meses transcurridos.*Renovaciones pagadas \$0 Renovaciones por pagar \$100\.000 Total si retira hoy \$1\.100\.000/.test(dice), dice);
        ver('los meses se eligen de una sola manera a la vista', (await p.isHidden('#mesesRenovar')) && (await p.isHidden('#btnAgregar')));
        await foto(p, '1-opciones', '.rn-meses');
    } else {
        await elegir(5);
        ver('5 meses: dice el máximo y no agrega', /máximo 4 mes/.test(await aviso()) && !(await enLista()), await aviso());
        await cerrar();
    }
    await elegir(3);
    ver('antes de agregar avisa que lo adelantado no se devuelve', /no se devuelve/i.test(await aviso()) && /2 meses por adelantado/.test(await aviso()), await aviso());
    await foto(p, '2-aviso');
    await boton('No, corregir');
    ver('si el cliente no acepta, no se agrega', (await enLista()) === 0);
    await elegir(3);
    await boton('Sí, agregar');
    ver('si acepta, queda en la lista con el aviso', (await enLista()) === 1 && /Incluye 2 meses por adelantado\. Los meses adelantados no se devuelven/.test(await p.innerText('#avisoAdelanto')), await enLista());
    await p.reload({ waitUntil: 'networkidle' });
    ver('al recargar la página el aviso sigue', (await p.locator('#avisoAdelanto').count()) === 1);
    await foto(p, '3-lista', '#avisoAdelanto');
    if (nueva) {
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        const dialogo = (await p.innerText('dialog[open]')).replace(/\s+/g, ' ');
        ver('la confirmación dice 2 meses adelantados, no se devuelven', /Meses adelantados 2 meses\. No se devuelven/.test(dialogo), dialogo);
        await foto(p, '4-confirmar');
        await p.locator('dialog[open] [data-wc-volver]').click();
    }
    await enviar();
    const guardado = sql(`select round(c.compra_valpro)||'|'||a.meses||'|'||round(a.valor) from dipei.compra c join dipei.prorroga p on p.fk_compra=c.compra_id join dipei.prorroga_adelanto a on a.fk_prorroga=p.prorroga_id where c.compra_id=${c.id}`);
    ver('se guardan 3 meses, 2 de ellos adelantados', guardado === '300000|2|200000', guardado + ' ' + (await aviso()));
    const datos = new URL(p.url()).searchParams;
    const ruta = datos.get('clase') === 'factura' ? 'facturaPOS?idFactura=' + datos.get('idFactura') + '&tipo=PRORROGA' : 'comprobantePOS?idTipo=' + datos.get('idTipo') + '&tipo=PRORROGA&tico=1';
    const cuerpo = await (await caja.c.request.get(B + ruta)).body();
    let papel = cuerpo.toString('utf8');
    if (cuerpo.slice(0, 4).toString() === '%PDF') {
        fs.writeFileSync(PDF, cuerpo);
        papel = execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', PDF, '-']).toString();
    }
    ver('el recibo dice los meses adelantados y que no se devuelven', /MESES ADELANTADOS/.test(papel) && papel.includes(`Contrato ${c.numero}: 2 meses ($200.000)`) && /no se devuelven/.test(papel), papel.slice(0, 900));
    if (dir) {
        const r = await caja.c.newPage();
        await r.setContent(papel.replace(/<script[\s\S]*?<\/script>/g, ''));
        await r.setViewportSize({ width: 330, height: 900 });
        await r.screenshot({ path: dir + '/5-recibo.png', fullPage: true });
        await r.close();
    }
    await cerrar();
    await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
    await elegir(1);
    ver('después solo cabe uno más', /1 mes por adelantado/.test(await aviso()) && (!nueva || (await p.locator('.rn-mes').count()) === 1), await aviso());
    await boton('No, corregir');

    // ------------------------------------------------------------ 2. retirar con meses adelantados
    const cargar = async (pag, k) => {
        await pag.goto(B + 'retroventa_compras', { waitUntil: 'networkidle' });
        await pag.fill('#compra_compra', k.numero);
        await pag.press('#compra_compra', 'Tab');
        await pag.waitForTimeout(600);
        await quieto(pag);
        await pag.waitForTimeout(500);
    };
    const estado = (k) => sql(`select fk_estado_compra from dipei.compra where compra_id=${k.id}`);
    await cargar(p, c);
    ver('el retiro muestra sobrecosto 0 y el capital completo', (await p.inputValue('#sobrecosto')) === '0' && (await p.inputValue('#retroventa')) === '1,000,000', (await p.inputValue('#sobrecosto')) + ' ' + (await p.inputValue('#retroventa')));
    await p.click('#btnAgregar');
    await p.waitForTimeout(300);
    await enviar();
    ver('y se guarda por el capital, sin devolver lo adelantado', sql(`select round(retiro_valor_total) from dipei.retiro where fk_compra=${c.id} and retiro_estado`) === '1000000', await aviso());
    await cerrar();

    // ------------------------------------------------------------ 3. descuento en un retiro
    const d = crear();
    const jefe = await abrir({ ...opciones, usuario: 'prueba.admin' });
    const q = jefe.p;
    await cargar(p, d);
    if (nueva) {
        const texto = () => p.innerText('#dtoTexto');
        ver('el cajero no puede escribir el descuento y ve quién lo aprueba', (await p.locator('#descuento').evaluate((e) => e.readOnly)) && /lo aprueba un administrador/.test(await texto()), await texto());
        await p.click('#dtoPedir summary');
        await p.fill('#dtoValor', '20000');
        await p.click('#dtoEnviar');
        await quieto(p);
        ver('pide el motivo', /motivo/i.test(await p.innerText('#dtoFalla')), await p.innerText('#dtoFalla'));
        await p.fill('#dtoMotivo', 'Cliente de varios años');
        await foto(p, '6-pedir', '#descuentoRetiro');
        await p.click('#dtoEnviar');
        await p.waitForFunction(() => /en revisión/.test(document.getElementById('dtoTexto').textContent), null, { timeout: 10000 }).catch(() => 0);
        ver('queda en revisión', /en revisión: descuento de \$20\.000/.test(await texto()), await texto());
        await foto(p, '7-en-revision', '#descuentoRetiro');
        const peticion = sql(`select max(peticion_id) from dipei.peticion where peticion_tipo='descuento_retiro'`);
        await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
        const tarjeta = q.locator(`article[aria-labelledby="pet-${peticion}"]`);
        const pide = (await tarjeta.innerText()).replace(/\s+/g, ' ');
        ver('el administrador ve contrato, descuento, sobrecosto, motivo y quién pide', pide.includes(d.numero) && /descuento de \$ 20\.000/.test(pide) && /pagaría \$ 80\.000/.test(pide) && /varios años/.test(pide) && /prueba\.cajero/.test(pide), pide);
        await foto(q, '8-aprobar', `#pet-${peticion}`);
        const nav = q.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        await tarjeta.locator('button:has-text("Aprobar")').click();
        await q.waitForTimeout(500);
        const si = q.locator('.swal-overlay--show-modal .swal-button--confirm, dialog[open] .btn-success');
        if (await si.count()) await si.first().click();
        await nav;
        ver('aprobada', sql(`select peticion_estado from dipei.peticion where peticion_id=${peticion}`) === 'aprobada', await aviso(q));
        // Sin tocar nada, la pantalla del cajero pregunta cada 20 segundos
        await p.waitForFunction(() => /Descuento aprobado/.test(document.getElementById('dtoTexto').textContent), null, { timeout: 30000 }).catch(() => 0);
        ver('al cajero le aparece aprobado y puesto, sin recargar', /Descuento aprobado: \$20\.000/.test(await texto()) && (await p.inputValue('#descuento')).replace(/\D/g, '') === '20000', (await texto()) + (await p.inputValue('#descuento')));
        await foto(p, '9-aprobado', '#descuentoRetiro');
        await p.click('#btnAgregar');
        await p.waitForTimeout(300);
        ver('el total descuenta lo aprobado', (await p.inputValue('#Total')) === '1,080,000', await p.inputValue('#Total'));
        await enviar();
        ver('el retiro queda guardado con el descuento y quién lo aprobó', sql(`select descontado::integer||'|'||fk_usuario_aprueba||'|'||(fk_retiro is not null) from dipei.retiro_descuento where fk_compra=${d.id}`) === `20000|${usuario}|true` && estado(d) === '2', estado(d) + (await aviso()));
        await cerrar();
    } else {
        await p.fill('#descuento', '20000');
        await p.click('#btnAgregar');
        await p.waitForTimeout(300);
        await enviar();
        ver('un cajero no guarda un retiro con descuento, y la lista no se pierde', /lo debe aprobar un administrador/.test(await aviso()) && estado(d) === '1' && (await enLista()) === 1, estado(d) + (await aviso()));
        await foto(p, '6-rechazo');
        await cerrar();
    }
    const e = crear();
    if (nueva) {
        await cargar(p, e);
        await p.click('#dtoPedir summary');
        await p.fill('#dtoValor', '30000');
        await p.fill('#dtoMotivo', 'Pide rebaja en el retiro');
        await p.click('#dtoEnviar');
        await p.waitForFunction(() => /en revisión/.test(document.getElementById('dtoTexto').textContent), null, { timeout: 10000 }).catch(() => 0);
        const otra = sql(`select max(peticion_id) from dipei.peticion where peticion_tipo='descuento_retiro'`);
        await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
        const tarjeta = q.locator(`article[aria-labelledby="pet-${otra}"]`);
        await tarjeta.locator('[placeholder="Motivo del rechazo"]').fill('Ya tuvo un descuento');
        const nav = q.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        await tarjeta.locator('button:has-text("Rechazar")').click();
        await q.waitForTimeout(500);
        const si = q.locator('.swal-overlay--show-modal .swal-button--confirm');
        if (await si.count()) await si.first().click();
        await nav;
        await cargar(p, e);
        const dice = await p.innerText('#dtoTexto');
        ver('rechazada: el cajero ve el motivo y el retiro sigue sin descuento', /Ya tuvo un descuento/.test(dice) && ['', '0'].includes(await p.inputValue('#descuento')) && sql(`select count(*) from dipei.retiro_descuento where fk_compra=${e.id}`) === '0', dice);
        await foto(p, '10-rechazada', '#descuentoRetiro');
    }
    await cargar(q, e);
    if (nueva) ver('al administrador le dice que queda a su nombre', /aprobado por usted/.test(await q.innerText('#dtoTexto')), await q.innerText('#dtoTexto'));
    await q.fill('#descuento', '15000');
    await q.click('#btnAgregar');
    await q.waitForTimeout(300);
    await enviar(q);
    ver('un administrador descuenta directamente', sql(`select descontado::integer||'|'||fk_usuario_aprueba from dipei.retiro_descuento where fk_compra=${e.id}`) === `15000|${usuario}` && estado(e) === '2', estado(e) + (await aviso(q)));

    const errores = [...caja.err, ...jefe.err].filter((x) => !/Failed to load resource|favicon/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    const ancho = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    ver('sin desplazamiento horizontal', ancho <= 1, ancho);
    await caja.b.close();
    await jefe.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})();
