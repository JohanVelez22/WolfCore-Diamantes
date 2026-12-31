/**
 * WCD-FIN-019 en la pantalla: el cajero pide el descuento por días de gracia al renovar, el administrador dice cuántos días da, y
 * el descuento sale en los meses, la lista, la confirmación y el recibo. También en el retiro y dado por un administrador.
 *
 *   node tests/Interfaz/dias_gracia.cjs   (MOVIL=1 en celular; FOTOS=/carpeta)
 *
 * Crea un cliente y contratos ficticios: usar solo en una copia _prueba con las migraciones de 2026-12 y los usuarios prueba.admin
 * y prueba.cajero en la misma sede.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs');
const PDF = require('path').join(require('os').tmpdir(), 'wc_gracia.pdf');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
(async () => {
    const movil = !!process.env.MOVIL,
        dir = process.env.FOTOS;
    const opciones = { alto: 1000, movil, escala: dir ? 2 : 1 };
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
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99021${String(Date.now()).slice(-6)}','CLIENTE','GRACIA',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    let numero = +sql(`select greatest(max(compra_compra), 10000700) from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10000700;
    // Contrato de $1.000.000 al 10 % que se pasó del corte: debe dos meses
    // El corte se evita en 29 a 31 para que un mes antes exista el mismo día
    const [CORTE, INICIO, LLEVA] = sql(
        "select c||'|'||(c - interval '1 month')::date||'|'||(current_date - c) from (select case when extract(day from current_date - 5) > 28 then current_date - 8 else current_date - 5 end as c) x",
    ).split('|');
    const DIAS = +LLEVA + 3,
        dma = (f) => f.split('-').reverse().join('/'),
        HASTA = dma(sql(`select date '${CORTE}' + ${DIAS}`));
    const crear = () => {
        numero++;
        const id = sql(
            `select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},1,'${INICIO}',4,1000000,10,'PRUEBA GRACIA','47',1,null,false,0)`,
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

    // Espera hasta 5 s a que la base tenga el valor: con el equipo ocupado, la página puede terminar de guardar después
    const llega = async (consulta, valor) => {
        for (let i = 0; i < 25; i++) {
            if (sql(consulta) === valor) return true;
            await q.waitForTimeout(200);
        }
        return false;
    };

    const buscar = async (pag, k) => {
        await pag.goto(B + 'renovacion_compras?limpiarSessionStorage=ok', { waitUntil: 'networkidle' });
        await pag.fill('#rnTexto', k.numero);
        await pag.press('#rnTexto', 'Enter');
        await pag.waitForSelector(`#rnContrato h2:has-text("${k.numero}")`);
        await pag.waitForSelector('#rnGracia:not([hidden])', { timeout: 8000 }).catch(() => 0);
        await pag.waitForTimeout(300);
    };
    const texto = async (pag, sel) => (await pag.innerText(sel).catch(() => '')).replace(/\s+/g, ' ');
    const aprobar = async (peticion, n) => {
        const tarjeta = q.locator(`article[aria-labelledby="pet-${peticion}"]`);
        await tarjeta.locator('[name=dias]').fill(String(n));
        await tarjeta.locator('button:has-text("Aprobar")').click();
        await q.waitForTimeout(500);
    };
    const confirmarAprobar = async () => {
        const nav = q.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        await q.locator('.swal-overlay--show-modal .swal-button--confirm').click();
        await nav;
        await q.waitForLoadState('networkidle'); // con el equipo ocupado, la carga de la página anterior también contaba
        await q.waitForTimeout(300);
    };
    const jefe = await abrir({ ...opciones, usuario: 'prueba.admin' });
    const q = jefe.p;

    // ------------------------------------------------------------ 1. el cajero lo pide y el administrador da los días
    const c = crear();
    await buscar(p, c);
    ver('dice desde cuándo y cuántos días lleva, y quién lo aprueba', (await texto(p, '#rnGraciaTexto')).includes(`empezó el ${dma(CORTE)} y el cliente lleva ${LLEVA} días`) && /lo aprueba un administrador/.test(await texto(p, '#rnGracia')), await texto(p, '#rnGracia'));
    ver('al cajero no le pide los días', await p.isHidden('#rnGraciaDias'));
    await p.locator('#rnGraciaValor').pressSequentially('250000');
    ver('más de lo que debe: lo dice antes de enviar', /no puede pasar de lo que debe: \$\s?200\.000/.test(await texto(p, '#rnGraciaPaga')), await texto(p, '#rnGraciaPaga'));
    await p.fill('#rnGraciaValor', '');
    await p.locator('#rnGraciaValor').pressSequentially('40000');
    ver('hace la cuenta', /Debe \$\s?200\.000, se le descuentan \$\s?40\.000 y paga \$\s?160\.000/.test(await texto(p, '#rnGraciaPaga')), await texto(p, '#rnGraciaPaga'));
    await p.fill('#rnGraciaMotivo', 'Avisó por teléfono');
    await foto(p, '1-pedir', '#rnGracia');
    await p.click('#rnGraciaEnviar');
    await p.waitForFunction(() => /en revisión/.test(document.getElementById('rnGraciaTexto').textContent), null, { timeout: 10000 }).catch(() => 0);
    ver('queda en revisión y puede renovar sin esperar', /en revisión: descuento de \$\s?40\.000/.test(await texto(p, '#rnGracia')) && (await p.isHidden('#rnGraciaPedir')) && (await p.locator('.rn-mes:not(:disabled)').count()) > 0, await texto(p, '#rnGracia'));
    await foto(p, '2-en-revision', '#rnGracia');
    const peticion = sql(`select max(peticion_id) from dipei.peticion where peticion_tipo='descuento_gracia'`);
    await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
    const pide = await texto(q, `article[aria-labelledby="pet-${peticion}"]`);
    ver('el administrador ve la cuenta, el corte, los días que lleva y el motivo', pide.includes(c.numero) && /descuento de \$ 40\.000/.test(pide) && /pagaría \$ 160\.000/.test(pide) && pide.includes(`El corte fue el ${dma(CORTE)}: lleva ${LLEVA} días`) && /Avisó por teléfono/.test(pide), pide);
    await aprobar(peticion, LLEVA - 1);
    ver('con menos días de los que lleva no deja aprobar', (await q.locator('.swal-overlay--show-modal').count()) === 0 && sql(`select peticion_estado from dipei.peticion where peticion_id=${peticion}`) === 'pendiente');
    await aprobar(peticion, DIAS);
    ver('dice hasta qué día servirá', (await texto(q, `#vence-${peticion}`)).includes(HASTA), await texto(q, `#vence-${peticion}`));
    await cerrar(q).catch(() => 0);
    await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
    await q.fill(`#dias-${peticion}`, String(DIAS));
    await foto(q, '3-dar-dias', `#pet-${peticion}`);
    const fuera = await q.locator('.wc-pet').first().evaluate((t) => [...t.querySelectorAll('button, input:not([type=hidden])')].filter((e) => e.getBoundingClientRect().right > t.getBoundingClientRect().right + 1).length);
    ver('la petición cabe completa en la pantalla', fuera === 0, fuera);
    await aprobar(peticion, DIAS);
    await confirmarAprobar();
    ver('aprobada', sql(`select peticion_estado from dipei.peticion where peticion_id=${peticion}`) === 'aprobada', await aviso(q));

    // ------------------------------------------------------------ 2. lo usa el cajero
    await p.waitForFunction(() => /Descuento aprobado/.test(document.getElementById('rnGraciaTexto').textContent), null, { timeout: 30000 }).catch(() => 0);
    ver('al cajero le aparece sin recargar, con el último día', (await texto(p, '#rnGraciaTexto')).replace(/\$\s/g, '$').includes(`$40.000. Sirve hasta el ${HASTA}`), await texto(p, '#rnGraciaTexto'));
    ver('los meses muestran lo que paga con el descuento', /Pagar 2 meses \$\s?200\.000 Con el descuento: \$\s?160\.000/.test(await texto(p, '.rn-mes-aldia')) && !/descuento/.test(await p.locator('.rn-mes').first().innerText()), await texto(p, '.rn-meses'));
    await foto(p, '4-aprobado', '#rnGracia');
    await p.locator('.rn-mes').first().click();
    await p.waitForTimeout(400);
    ver('un solo mes no lleva descuento', await p.isHidden('#wcMenosGracia'));
    await p.locator('#datosRenovacion button, #datosRenovacion .btn').first().click();
    await p.waitForTimeout(500);
    if (await p.locator('.swal-overlay--show-modal .swal-button--confirm').count()) await p.locator('.swal-overlay--show-modal .swal-button--confirm').click();
    await p.waitForTimeout(500);
    await p.locator('.rn-mes-aldia').click();
    await p.waitForTimeout(500);
    ver('la lista dice el descuento y lo que paga', /−\$\s?40\.000\. El cliente paga \$\s?160\.000/.test(await texto(p, '#wcMenosGracia')), await texto(p, '#wcMenosGracia'));
    await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
    await p.waitForTimeout(500);
    ver('al recargar la página sigue', /160\.000/.test(await texto(p, '#wcMenosGracia')), await texto(p, '#wcMenosGracia'));
    await foto(p, '5-lista', '#wcMenosGracia');
    await p.locator('.card-footer button[type=submit]:visible').last().click();
    const dialogo = await texto(p, 'dialog[open]');
    ver('la confirmación muestra valor, descuento y total', /Valor de los meses \$\s?200\.000 Descuento por días de gracia −\$\s?40\.000 Total a pagar \$\s?160\.000/.test(dialogo), dialogo);
    await foto(p, '6-confirmar');
    await p.locator('dialog[open] [data-wc-volver]').click();
    await enviar();
    const guardado = sql(`select round(p.prorroga_valor)||'|'||round(d.descontado)||'|'||round(k.caja_ingreso) from dipei.prorroga p join dipei.prorroga_descuento d on d.fk_prorroga=p.prorroga_id join dipei.caja k on k.caja_id=p.fk_caja where p.fk_compra=${c.id}`);
    ver('se guarda completa, con el descuento aparte', guardado === '200000|40000|200000', guardado + ' ' + (await aviso()));
    const datos = new URL(p.url()).searchParams;
    const ruta = datos.get('clase') === 'factura' ? 'facturaPOS?idFactura=' + datos.get('idFactura') + '&tipo=PRORROGA' : 'comprobantePOS?idTipo=' + datos.get('idTipo') + '&tipo=PRORROGA&tico=1';
    const cuerpo = await (await caja.c.request.get(B + ruta)).body();
    let papel = cuerpo.toString('utf8');
    if (cuerpo.slice(0, 4).toString() === '%PDF') {
        fs.writeFileSync(PDF, cuerpo);
        papel = execFileSync('pdftotext', ['-layout', PDF, '-']).toString();
    }
    ver('el recibo dice el descuento y lo que pagó', /gracia: -\$\s?40\.000/.test(papel) && /Pagó: \$\s?160\.000/.test(papel), papel.replace(/<[^>]+>/g, ' ').slice(-900));
    if (dir) {
        const r = await caja.c.newPage();
        await r.setContent(papel.replace(/<script[\s\S]*?<\/script>/g, ''));
        await r.setViewportSize({ width: 330, height: 900 });
        await r.screenshot({ path: dir + '/7-recibo.png', fullPage: true });
        await r.close();
    }
    await cerrar();
    await buscar(p, c);
    await p.locator('#rnContrato details summary').click();
    ver('el historial lo muestra y ya no hay nada que descontar', /Descuento \$\s?40\.000/.test(await texto(p, '.rn-tabla')) && (await p.isHidden('#rnGracia')), await texto(p, '.rn-tabla'));

    // ------------------------------------------------------------ 3. rechazado, y dado por un administrador
    const d = crear();
    await buscar(p, d);
    await p.fill('#rnGraciaValor', '30000');
    await p.click('#rnGraciaEnviar');
    await p.waitForFunction(() => /en revisión/.test(document.getElementById('rnGraciaTexto').textContent), null, { timeout: 10000 }).catch(() => 0);
    const otra = sql(`select max(peticion_id) from dipei.peticion where peticion_tipo='descuento_gracia'`);
    await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
    const tarjeta = q.locator(`article[aria-labelledby="pet-${otra}"]`);
    await tarjeta.locator('[name=respuesta]').fill('Ya tuvo un descuento');
    const nav = q.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
    await tarjeta.locator('button:has-text("Rechazar")').click();
    await nav;
    await buscar(p, d);
    ver('rechazado: el cajero ve por qué', /Ya tuvo un descuento/.test(await texto(p, '#rnGraciaTexto')), await texto(p, '#rnGraciaTexto'));
    await buscar(q, d);
    await q.fill('#rnGraciaValor', '30000');
    await q.fill('#rnGraciaDias', String(DIAS));
    ver('el administrador escribe los días y ve hasta cuándo sirve', (await texto(q, '#rnGraciaPaga')).includes('Sirve hasta el ' + HASTA) && /Dar el descuento/.test(await texto(q, '#rnGraciaEnviar')), await texto(q, '#rnGraciaPaga'));
    await foto(q, '8-administrador', '#rnGracia');
    await q.click('#rnGraciaEnviar');
    await q.waitForFunction(() => /Descuento aprobado/.test(document.getElementById('rnGraciaTexto').textContent), null, { timeout: 10000 }).catch(() => 0);
    ver('y queda aprobado de una vez', /Descuento aprobado: \$\s?30\.000/.test(await texto(q, '#rnGraciaTexto')), await texto(q, '#rnGracia'));
    // Por banco: lo descontado no entró al banco
    await q.locator('.rn-mes-aldia').click();
    await q.waitForTimeout(400);
    await q.locator('label:has(input[name="medio_pago"][value="BANCO"])').first().click();
    await enviar(q);
    ver('por banco: al banco entran $170.000', await llega(`select round(k.caja_valor_banco) from dipei.prorroga p join dipei.caja k on k.caja_id=p.fk_caja where p.fk_compra=${d.id}`, '170000'), await aviso(q));
    await cerrar(q);

    // ------------------------------------------------------------ 4. en el retiro
    const e = crear();
    await p.goto(B + 'retroventa_compras', { waitUntil: 'networkidle' });
    await p.fill('#compra_compra', e.numero);
    await p.press('#compra_compra', 'Tab');
    await p.waitForTimeout(600);
    await quieto(p);
    await p.waitForTimeout(500);
    await p.click('#dtoPedir summary');
    await p.fill('#dtoValor', '20000');
    await p.check('#dtoGracia');
    ver('el retiro ofrece el motivo «días de gracia»', (await texto(p, '#dtoGraciaTexto')).includes(`se pasó ${LLEVA} días del corte`) && /opcional/.test(await texto(p, 'label[for=dtoMotivo]')), await texto(p, '#descuentoRetiro'));
    await foto(p, '9-retiro', '#descuentoRetiro');
    await p.click('#dtoEnviar');
    await p.waitForFunction(() => /en revisión/.test(document.getElementById('dtoTexto').textContent), null, { timeout: 10000 }).catch(() => 0);
    const deRetiro = sql(`select max(peticion_id) from dipei.peticion where peticion_tipo='descuento_retiro'`);
    await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
    await aprobar(deRetiro, DIAS);
    await confirmarAprobar();
    ver('y el administrador también da los días', await llega(`select dias_gracia||'|'||to_char(vence,'DD/MM/YYYY') from dipei.retiro_descuento where fk_compra=${e.id}`, `${DIAS}|${HASTA}`), await aviso(q));

    const errores = [...caja.err, ...jefe.err].filter((x) => !/Failed to load resource|favicon/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    const ancho = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    ver('sin desplazamiento horizontal', ancho <= 1, ancho);
    await caja.b.close();
    await jefe.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})();
