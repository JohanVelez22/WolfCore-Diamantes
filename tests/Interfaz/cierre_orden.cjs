/**
 * WCD-QA-005: recorrido completo de la orden del 2026-12-26 para Contratos y Renovaciones, en el navegador y contra la base.
 *
 *  Contratos: tres artículos, quitar el del medio, agregar otro, guardar, reabrir (Modificar y Consulta), inventario, importes,
 *  una sola salida de caja, comprobante, anulación y segundo intento de anular.
 *  Vencimientos: del 31 de enero al 28 o 29 de febrero y vuelta al 31 de marzo, renovando mes a mes en la pantalla.
 *  Dos sucursales: prórroga de $100.000 de una cobrada en la otra, avisos en las dos, una entrega, una sola confirmación desde dos
 *  pestañas, saldos y el cierre de caja de cada sucursal, sin repetirse.
 *
 *   node tests/Interfaz/cierre_orden.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/cierre_orden.cjs   diseño de siempre
 *   MOVIL=1   FOTOS=/carpeta   OTRA=22 (sucursal que cobra)
 *
 * Crea un cliente y contratos ficticios, y reabre los cierres de caja que hace. Solo en una copia _prueba. Necesita pdftotext.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs'),
    os = require('os'),
    path = require('path');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS;
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 700)));
};
if (dir) fs.mkdirSync(dir, { recursive: true });
(async () => {
    const [usuario, propia] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const otra = process.env.OTRA || '22';
    const s = await abrir({ nueva, movil: !!process.env.MOVIL, alto: 1000, escala: dir ? 2 : 1 });
    const p = s.p;
    const foto = async (n, sel) => {
        if (!dir) return;
        if (sel) await p.locator(sel).first().evaluate((e) => e.scrollIntoView({ block: 'center' })).catch(() => {});
        await p.waitForTimeout(400);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const ir = (r, q = p) => q.goto(B + r, { waitUntil: 'networkidle' });
    const quieto = () => p.waitForFunction(() => !window.jQuery || !window.jQuery.active, null, { timeout: 15000 });
    const aviso = async (q = p) => limpio(await q.innerText('.swal-overlay--show-modal', { timeout: 1500 }).catch(() => ''));
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click({ timeout: 800 }).catch(() => {});
        await p.waitForTimeout(300);
    };
    const envia = async (accion, q = p) => {
        const n = q.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        await accion();
        await n;
        await q.waitForTimeout(800);
    };
    const sede = async (n) => {
        await ir('compras');
        await p.evaluate((x) => $.post(base_url('cambiar_negocio'), { negocio: x }).then(() => 1), n).catch(() => {});
        await p.waitForTimeout(1000);
        await ir('compras');
    };
    const papel = async (ruta) => {
        const r = await s.c.request.get(B + ruta);
        if (!/pdf/.test(r.headers()['content-type'])) return limpio((await r.text()).replace(/<style[\s\S]*?<\/style>|<[^>]+>/g, ' '));
        const a = path.join(os.tmpdir(), `wc_orden_${process.pid}.pdf`);
        fs.writeFileSync(a, await r.body());
        const t = limpio(execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', a, '-']).toString());
        fs.unlinkSync(a);
        return t;
    };

    // ---------- Contratos ----------
    await sede(propia);
    const ced = '99017' + String(Date.now()).slice(-6);
    await p.fill('#cedula', ced);
    await p.press('#cedula', 'Tab');
    await p.waitForTimeout(900);
    await cerrar();
    for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: 'CLIENTE', apellidos: 'CIERRE', direccion: 'CALLE 1', email: 'cliente@prueba.local' })) await p.fill('#' + k, v);
    await p.evaluate(() => {
        $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
        if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
    });
    const filas = p.locator('#tablaArticulos > tbody > tr');
    const poner = async (i, nombre, valor, grupo) => {
        const c = (n) => filas.nth(i).locator(`[name^="${n}"]`);
        if (i) await p.click('#Agregar');
        await p.waitForTimeout(500);
        await c('Grupo_Articulo').selectOption(grupo);
        await quieto();
        await c('Subgrupo_Articulo').evaluate((e) => {
            e.value = e.options[1].value;
            for (const t of ['change', 'focusout']) e.dispatchEvent(new Event(t, { bubbles: true }));
        });
        await c('Detalle_Articulo').fill(nombre);
        for (const n of ['Precioso_Oro', 'Peso_Articulo']) if (await c(n).isEnabled()) await c(n).fill('5.5');
        await c('Valor_Articulo').fill(String(valor));
    };
    const pie = async () => {
        await p.waitForTimeout(200);
        return limpio(await p.innerText('#conteoArticulos'));
    };
    await poner(0, 'CADENA', 300000, '3');
    await poner(1, 'TELEVISOR', 200000, '1');
    await poner(2, 'PULSERA', 500000, '3');
    ver('contrato: tres artículos por $1.000.000', /registrados 3 Valor total \$ 1\.000\.000/.test(await pie()), await pie());
    await foto('c1-tres-articulos', '#conteoArticulos');
    await filas.nth(1).locator('[id=EliminarFila]').click();
    ver('  quitar el del medio: dos por $800.000', /registrados 2 Valor total \$ 800\.000/.test(await pie()), await pie());
    await foto('c2-sin-el-del-medio', '#conteoArticulos');
    await poner(2, 'RELOJ', 400000, '3');
    ver('  agregar otro: tres por $1.200.000', /registrados 3 Valor total \$ 1\.200\.000/.test(await pie()), await pie());
    await foto('c3-con-el-nuevo', '#conteoArticulos');
    await envia(async () => {
        await p.click('#guardarContrato');
        await p.waitForTimeout(700);
        const b = p.locator('dialog[open] [data-wc-confirmar]');
        if (await b.count()) await b.dblclick({ timeout: 3000 }).catch(() => {});
        await p.locator('button:has-text("sin foto")').first().click({ timeout: 12000 }).catch(() => {});
    });
    await cerrar();
    const compras = sql(`select compra_id||'|'||compra_compra||'|'||compra_valorico::int||'|'||compra_valactual::int from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`).split('\n');
    const [id, numero] = compras[0].split('|');
    ver('  guardado con doble clic: un contrato por $1.200.000', compras.length === 1 && compras[0].endsWith('|1200000|1200000'), compras.join());
    const inventario = () => sql(`select string_agg(trim(deco_descrip)||'='||deco_valor::int||'/'||deco_estado, ',' order by deco_conse) from dipei.deco where fk_compra=${id}`);
    ver('  inventario: los tres que quedaron, sin el que se quitó', inventario() === 'CADENA=300000/true,PULSERA=500000/true,RELOJ=400000/true', inventario());
    const caja = () => sql(`select count(*)||'|'||coalesce(sum(caja_egreso),0)::int||'|'||coalesce(sum(caja_ingreso),0)::int||'|'||count(*) filter (where caja_activa) from dipei.caja where fk_compra=${id}`);
    ver('  una sola salida de caja por $1.200.000', caja() === '1|1200000|0|1', caja());
    const dia = sql(`select compra_fechaco from dipei.compra where compra_id=${id}`);
    const informe = () =>
        p.evaluate((d) => $.ajax({ url: base_url('inventario_detallado'), type: 'post', dataType: 'text', data: { tipoInventario: '1', tipoCompras: '1', opcionInventario: 'todo', opcionDescripcion: '1', opcionFechas: '1', fechaDesde: d, fechaHasta: d } }).then((x) => x), dia);
    const enInforme = await informe();
    ver('  aparece en el informe de inventario del día', enInforme.includes(numero) && enInforme.includes('PULSERA'), enInforme.length);
    const impreso = await papel('contrato?idCompra=' + id);
    ver('  comprobante: los tres artículos y el total', ['CADENA', 'PULSERA', 'RELOJ'].every((x) => impreso.includes(x)) && !impreso.includes('TELEVISOR') && /1[.,]200[.,]000/.test(impreso), impreso);
    await ir('modificar_compras');
    await p.fill('#compra_compra', numero);
    await p.press('#compra_compra', 'Tab');
    await p.waitForSelector('#detalle3', { state: 'attached', timeout: 12000 }).catch(() => {});
    await quieto();
    const reabierto = await p.evaluate(() => [1, 2, 3, 4].map((n) => [document.querySelector('#detalle' + n), document.querySelector('#valor' + n)]).filter((x) => x[0]).map(([d, v]) => d.value.trim() + '=' + v.value.replace(/\D/g, '')).join());
    ver('  reabierto en Modificar: los mismos tres con su valor', reabierto === 'CADENA=300000,PULSERA=500000,RELOJ=400000', reabierto);
    await foto('c4-reabierto', '#detalle1');
    if (nueva) {
        await ir('consulta_compras');
        await p.fill('#cfTexto', numero);
        await p.press('#cfTexto', 'Enter');
        await p.waitForSelector(`#cfContrato:not([hidden]) h2:has-text("${numero}")`, { timeout: 12000 }).catch(() => {});
        const ficha = limpio(await p.locator('#cfContrato').innerText());
        ver('  reabierto en Consulta: artículos y total', ['CADENA', 'PULSERA', 'RELOJ', '$300.000', '$500.000', '$400.000', '$1.200.000'].every((x) => ficha.includes(x)) && !ficha.includes('TELEVISOR'), ficha);
        await foto('c5-consulta', '#cfContrato');
    }
    const consultarAnular = async (q = p) => {
        await ir('anular', q);
        await q.locator('label:has(#compra)').click();
        await q.selectOption('#tipoOperacion', '1');
        await q.fill('#numeroAnulado', numero);
        await q.click('button:has-text("Información")');
        await q.waitForSelector('.swal-overlay--show-modal .swal-modal, #modalAnular.show', { timeout: 10000 });
        await q.waitForTimeout(400);
    };
    // Dos pestañas con la misma anulación lista: la segunda no puede repetirla
    const p2 = await s.c.newPage();
    await consultarAnular();
    await consultarAnular(p2);
    await foto('c6-anular');
    for (const q of [p, p2]) {
        await q.fill('#modalAnular textarea[name=observacion]', 'PRUEBA DE LABORATORIO');
        await envia(() => q.click('#btnConfirmarAnular'), q);
    }
    const segunda = (await aviso(p2)) || limpio(await p2.innerText('body'));
    ver('  anulado: la salida de caja queda sin efecto y no se crea otra', caja() === '1|1200000|0|0', caja());
    // En la base los artículos de una compra anulada conservan su marca: lo que manda es el estado de la compra
    const anulado = sql(`select compra_estado||'|'||fk_estado_compra from dipei.compra where compra_id=${id}`);
    ver('  anulado: el contrato queda sin efecto y sale del informe de inventario', anulado === 'false|7' && !(await informe()).includes(numero), anulado);
    ver('  segundo intento desde otra pestaña: dice que ya estaba anulada', /ya estaba anulada/i.test(segunda), segunda.slice(0, 400));
    await consultarAnular();
    ver('  volver a buscarlo: dice que ya fue anulado', !(await p.isVisible('#modalAnular.show')) && /ya fue anulada/.test(await aviso()), await aviso());
    await foto('c7-ya-anulado');
    await cerrar();

    // ---------- Vencimientos ----------
    const persona = sql(`select persona_id from dipei.persona where persona_cedula='${ced}'`);
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${propia} and avaluador_estado`);
    const crear = (fecha, plazo, valor, tasa) => {
        const n = +sql(`select max(compra_compra)+1 from dipei.compra where fk_negocio=${propia} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10000601;
        const c = sql(`select dipei.fn_compra_nueva(${persona},${propia},${usuario},${avaluador},${n},1,${fecha},${plazo},${valor},${tasa},'PRUEBA CIERRE','47',1,null,false,0)`);
        sql(`insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${c},47,'CADENA',5,5,${valor},${valor},true,${valor})`);
        return { id: c, numero: String(n) };
    };
    const buscar = async (c, negocio) => {
        await ir('renovacion_compras');
        if (nueva) {
            if (negocio) await p.selectOption('#rnSede', negocio);
            await p.fill('#rnTexto', c.numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`, { timeout: 12000 });
        } else {
            if (negocio) await p.selectOption('#negocio_id', negocio);
            await p.fill('#compra_compra', c.numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
        }
        await quieto();
    };
    const renovar = async (c, negocio) => {
        await buscar(c, negocio);
        if (nueva) await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        else {
            await p.fill('#mesesRenovar', '1');
            await p.click('#btnAgregar');
        }
        await p.waitForTimeout(400);
        const v = await p.evaluate(() => ({
            vence: document.querySelector('#datosRenovacion [data-titulo=Vencimiento]')?.textContent.trim(),
            valor: Math.round(+document.querySelector('#datosRenovacion [name^=valor_]')?.value),
        }));
        await foto(`v-${c.numero}-${(v.vence || '').replace(/\//g, '-')}`, '#datosRenovacion');
        await envia(async () => {
            await p.locator('.card-footer button[type=submit]:visible').last().click();
            if (nueva) await p.locator('dialog[open] [data-wc-confirmar]').dblclick({ timeout: 4000 }).catch(() => {});
        });
        const dice = await aviso();
        await cerrar();
        return { ...v, dice };
    };
    const vence = (c) => sql(`select to_char(compra_fecvenci,'DD/MM/YYYY') from dipei.compra where compra_id=${c.id}`);
    for (const [t, fecha, camino] of [
        ['del 31 de octubre de 2025', "'2025-10-31'", ['31/01/2026', '28/02/2026', '31/03/2026']],
        // El 31 de marzo de 2024 fue domingo: con la regla vigente el pago pasa al lunes, y el día de corte sigue siendo 31
        ['del 31 de octubre de 2023, año bisiesto', "'2023-10-31'", ['31/01/2024', '29/02/2024', '01/04/2024', '30/04/2024', '31/05/2024']],
    ]) {
        const c = crear(fecha, 3, 1000000, 10);
        const visto = [vence(c)],
            pantalla = [visto[0]];
        for (let i = 1; i < camino.length; i++) {
            pantalla.push((await renovar(c)).vence);
            visto.push(vence(c));
        }
        ver(`vencimientos ${t}: ${camino.join(', ')}`, visto.join() === camino.join() && pantalla.join() === camino.join(), visto.join() + ' / ' + pantalla.join());
    }

    // ---------- Dos sucursales ----------
    const hoy = sql('select current_date');
    const saldo = (n) => +sql(`select coalesce(sum(caja_ingreso-caja_egreso),0)::int from dipei.caja where fk_negocio=${n} and caja_activa`);
    const c = crear("(current_date - interval '3 months')::date", 4, 1000000, 10);
    const antes = { propia: saldo(propia), otra: saldo(otra) };
    const cambio = () => `${saldo(propia) - antes.propia}|${saldo(otra) - antes.otra}`;
    // El aviso de cada pantalla, y cuánto dice por la otra sucursal
    const avisos = async (rutas) => {
        const r = [];
        for (const x of rutas) {
            await ir(x);
            r.push(limpio(await p.innerText('body')));
        }
        return r;
    };
    const donde = ['dashboard', 'renovacion_compras', 'cierre_caja'];
    const pesos = (t, re) => +((t.match(re) || [])[1] || '0').replace(/\D/g, '');
    await sede(otra);
    const reBase = [/Tiene \$([\d.]+) que NO son/, /le tiene \$([\d.]+) de/, /Vienen en camino \$([\d.]+)/];
    const base = { otra: (await avisos(donde)).map((t) => pesos(t, reBase[0])) };
    await sede(propia);
    let a = await avisos(donde);
    base.propia = a.map((t) => pesos(t, reBase[1]));
    base.camino = a.map((t) => pesos(t, reBase[2]));
    await sede(otra);
    const pago = await renovar(c, propia);
    const prorrogas = () => sql(`select count(*)||'|'||coalesce(sum(prorroga_valor),0)::int from dipei.prorroga where fk_compra=${c.id} and prorroga_activa`);
    ver('prórroga de $100.000 cobrada en la otra sucursal, con doble clic: una sola', pago.valor === 100000 && prorrogas() === '1|100000' && cambio() === '0|100000', `${JSON.stringify(pago)} ${prorrogas()} ${cambio()}`);
    a = await avisos(donde);
    ver('  la que cobró ve en Panel, Renovaciones y Cierre que $100.000 no son suyos', a.every((t, i) => pesos(t, reBase[0]) - base.otra[i] === 100000), a.join(' // '));
    await ir('cierre_caja');
    await foto('s1-aviso-en-la-que-cobro', '.alert:has-text("NO son de esta sucursal")');
    await sede(propia);
    a = await avisos(donde);
    ver('  la del contrato ve en las tres que la otra le tiene $100.000', a.every((t, i) => pesos(t, reBase[1]) - base.propia[i] === 100000), a.join(' // '));
    await foto('s2-aviso-en-la-del-contrato', '.alert:has-text("le tiene")');
    await sede(otra);
    await ir('cuentas_sedes?ver=entregar');
    await p.evaluate((n) => document.querySelectorAll('[name="prorrogas[]"]').forEach((x) => { if (x.checked !== x.getAttribute('aria-label').endsWith(' ' + n)) x.click(); }), c.numero);
    const f = p.locator('form.ds-entrega').filter({ hasText: c.numero }).first();
    await f.locator('[name=mensajero]').fill('MENSAJERO PRUEBA');
    await foto('s3-entrega', 'form.ds-entrega [name=mensajero]');
    const traslados = () => sql(`select count(*)||'|'||coalesce(sum(valor),0)::int||'|'||coalesce(string_agg(estado,','),'') from dipei.traslado_sede where traslado_sede_id > ${ultimo}`);
    const ultimo = sql('select coalesce(max(traslado_sede_id),0) from dipei.traslado_sede');
    await envia(() => f.locator('button[type=submit]').dblclick({ timeout: 3000 }).catch(() => {}));
    await cerrar();
    ver('  entrega con doble clic: un solo traslado de $100.000', traslados().startsWith('1|100000|') && cambio() === '0|0', `${traslados()} ${cambio()}`);
    const t = sql('select max(traslado_sede_id) from dipei.traslado_sede');
    await sede(propia);
    a = await avisos(donde);
    ver('  la del contrato ve en las tres que vienen en camino $100.000', a.every((x, i) => pesos(x, reBase[2]) - base.camino[i] === 100000), a.join(' // '));
    // Dos pestañas abiertas con la misma recepción por confirmar
    const form = (q) => q.locator('form[action*=traslado_recibir]').filter({ has: q.locator(`[name=traslado][value="${t}"]`) }).first();
    await ir('cuentas_sedes?ver=recibir');
    await ir('cuentas_sedes?ver=recibir', p2);
    await foto('s4-confirmar-recepcion', 'form[action*=traslado_recibir]');
    await envia(() => form(p).locator('button[type=submit]').dblclick({ timeout: 3000 }).catch(() => {}));
    const bien = await aviso();
    await cerrar();
    const recibido = [traslados(), cambio()].join(' ');
    ver('  confirmar con doble clic: entra una vez a la caja de la sucursal del contrato', recibido.startsWith('1|100000|') && !/TRANSITO/.test(recibido) && cambio() === '100000|0', recibido + bien);
    await envia(() => form(p2).locator('button[type=submit]').click(), p2);
    const repetido = (await aviso(p2)) || limpio(await p2.innerText('body')).slice(0, 500);
    ver('  la segunda pestaña no la confirma otra vez y lo avisa', [traslados(), cambio()].join(' ') === recibido && /ya/i.test(repetido), traslados() + cambio() + repetido);
    if (dir) await p2.screenshot({ path: `${dir}/s5-segunda-pestana.png` });
    a = await avisos(donde);
    ver('  los avisos vuelven a como estaban en la del contrato', a.every((x, i) => pesos(x, reBase[1]) === base.propia[i] && pesos(x, reBase[2]) === base.camino[i]), a.join(' // '));

    // Cierre de caja de las dos: el efectivo esperado es el de la base, se guarda una vez y se reabre al terminar
    const cierres = [];
    for (const n of [otra, propia]) {
        await sede(n);
        a = n === otra ? await avisos(donde) : a;
        if (n === otra) ver('  y en la que cobró', a.every((x, i) => pesos(x, reBase[0]) === base.otra[i]), a.join(' // '));
        await ir('cierre_caja?fecha=' + hoy);
        const esperado = +(await p.getAttribute('#ccEsperado', 'data-esperado'));
        const nombre = n === otra ? 'la que cobró' : 'la del contrato';
        await p.fill('#ccOtros', String(Math.max(0, esperado)));
        await p.fill('#ccObservacion', 'PRUEBA DE LABORATORIO DEL CIERRE');
        const datos = await p.evaluate(() => $('#formArqueo').serializeArray().map((d) => (d.name === 'otros' ? { ...d, value: d.value.replace(/\D/g, '') } : d)));
        await foto(`s6-cierre-${n === otra ? 'cobro' : 'contrato'}`, '#ccEsperado');
        await p.click('#btnCerrarCaja');
        await p.locator('.swal-button:has-text("Cerrar caja")').click();
        await p.waitForTimeout(900);
        await quieto();
        if (await p.locator('#ccMotivoFotos').count()) {
            await p.fill('#ccMotivoFotos', 'PRUEBA DE LABORATORIO SIN FOTOS');
            await p.locator('.swal-button:has-text("Autorizar y cerrar")').click();
            await p.waitForTimeout(900);
            await quieto();
        }
        const dice = await aviso();
        const otraVez = await p.evaluate((d) => $.ajax({ type: 'post', url: base_url('cierre_caja_guardar'), dataType: 'json', data: $.param(d.concat([{ name: 'autorizar_fotos', value: '1' }, { name: 'motivo_fotos', value: 'PRUEBA DE LABORATORIO SIN FOTOS' }])) }).then((r) => r), datos);
        const activos = sql(`select count(*)||'|'||max(cierre_id)||'|'||round(max(cierre_efectivo_esperado))||'|'||round(max(cierre_saldo_sistema)) from dipei.caja_cierre where fk_negocio=${n} and cierre_fecha='${hoy}' and cierre_activo`).split('|');
        ver(`cierre de ${nombre}: uno solo, y repetirlo avisa que ya está cerrada`, activos[0] === '1' && +activos[2] === esperado && /cerrada|pendiente de aprobación/i.test(dice) && otraVez.ok === false && /ya está cerrada/.test(otraVez.mensaje), activos.join() + dice + JSON.stringify(otraVez));
        const comprobante = await papel('cierre_caja_imprimir?id=' + activos[1]);
        ver('  comprobante del cierre', comprobante.length > 200, comprobante);
        cierres.push(activos[1]);
        const abierto = await p.evaluate((i) => $.ajax({ type: 'post', url: base_url('cierre_caja_reabrir'), dataType: 'json', data: { id: i, motivo: 'FIN DE LA PRUEBA DE LABORATORIO' } }).then((r) => r), activos[1]);
        ver('  reabierto al terminar la prueba', abierto.ok === true, JSON.stringify(abierto));
    }
    const recorrido = sql(`select string_agg(fk_negocio||':'||(caja_ingreso-caja_egreso)::int, ',' order by caja_id) from dipei.caja where fk_compra=${c.id} and caja_activa and caja_ingreso+caja_egreso=100000`);
    const esperadoCaja = [`${propia}:100000`, `${propia}:-100000`, `${otra}:100000`, `${otra}:-100000`, `${propia}:100000`];
    ver('caja: un movimiento por cobro, entrega y recepción, ninguno repetido', recorrido === esperadoCaja.join(), recorrido);

    // ---------- Permisos ----------
    const cajero = await abrir({ nueva, usuario: 'prueba.cajero' });
    const r = await cajero.c.request.post(B + 'cierre_caja_reabrir', { headers: { 'X-Requested-With': 'XMLHttpRequest' }, form: { id: cierres[0], motivo: 'INTENTO SIN PERMISO' }, maxRedirects: 0 });
    ver('un cajero no puede reabrir un cierre', r.status() !== 200 || !/"ok":true/.test(await r.text()), r.status());
    await cajero.b.close();

    const errores = s.err.filter((e) => !/Failed to load|cámara/.test(e));
    console.log(malas ? malas + ' FALLAS' : 'TODO OK', errores.slice(0, 5));
    await s.b.close();
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
