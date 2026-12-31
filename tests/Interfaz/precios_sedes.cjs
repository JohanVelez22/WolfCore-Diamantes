/**
 * WCD-QA-009: recorrido de Precios Almacén en varias sedes (WCD-REQ-010) en el navegador y contra la base.
 * Ficha: docs/modulos/3-precios-almacen.md.
 *
 *  Vienen marcadas todas las sedes; el rango de peso y el subgrupo filtran; la compra con artículos de otra categoría sale sin
 *  marcar; se quita un artículo suelto; se aplica en dos sedes y se deshace en las dos.
 *
 *   node tests/Interfaz/precios_sedes.cjs     ACTUAL=1 (diseño de siempre)   MOVIL=1   FOTOS=/carpeta
 *
 * Solo en una copia _prueba, con el usuario prueba.admin (sede 13, permiso 91). Crea compras ficticias en las sedes 13 y 22 y
 * al final las borra con sus ajustes.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
const dir = process.env.FOTOS;
if (dir) fs.mkdirSync(dir, { recursive: true });
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 500)));
};
const creadas = [];
/** Compra directa ficticia para venta; articulos = [[descripción, subgrupo, peso]...]. Devuelve su id. */
const compra = (sede, venta, articulos) => {
    const id = sql(`insert into dipei.compra (fk_negocio,fk_usuario,fk_avaluador,fk_persona,compra_compra,compra_sobre,compra_fechaco,compra_plazo,compra_fecvenci,
        compra_feculpago,compra_valorico,compra_valactual,compra_valpro,compra_valabon,compra_valsal,compra_fechaorig,compra_tipo,fk_tipo_compra,fk_estado_compra)
        select ${sede}, u.usuario_id, a.avaluador_id, p.persona_id, 1 + (select coalesce(max(compra_compra), 70000) from dipei.compra where fk_tipo_compra=2), 0, '2001-05-05', 0,
        '2001-05-05', '2001-05-05', 100000, 100000, 0, 0, ${venta}, '2001-05-05', 'C', 2, 3
        from (select usuario_id from dipei.usuario where usuario_usuario='prueba.admin') u, (select min(avaluador_id) avaluador_id from dipei.avaluador) a, (select min(persona_id) persona_id from dipei.persona where persona_id >= 900000 or persona_cedula::text = '99000001') p
        returning compra_id`).split('\n')[0];
    creadas.push(id);
    articulos.forEach(([d, sub, peso], i) => sql(`insert into dipei.deco (deco_conse,fk_compra,deco_descrip,deco_valor,deco_peso,deco_peso_oro,fk_subgrupo) values (${i + 1},${id},'${d}',100000,${peso},0,${sub})`));
    return id;
};
const venta = (id) => +sql(`select compra_valsal from dipei.compra where compra_id=${id}`);
const borrar = () => {
    if (!creadas.length) return;
    const ids = creadas.join(',');
    // El historial de estados no se puede borrar con el usuario del programa (a propósito): entonces los artículos de prueba quedan inactivos en la copia
    const limpiar = `begin; create temp table aj as select distinct fk_ajuste id from dipei.ajuste_precio_detalle where fk_compra in (${ids});
        delete from dipei.ajuste_precio_detalle where fk_ajuste in (select id from aj); delete from dipei.ajuste_precio where ajuste_id in (select id from aj);
        delete from dipei.historial_estado_compra where compra_id in (${ids}); delete from dipei.deco where fk_compra in (${ids}); delete from dipei.compra where compra_id in (${ids}); commit`;
    try {
        sql(limpiar);
    } catch (e) {
        if (!/permission denied for table historial_estado_compra/.test(e.message)) throw e;
        sql(`update dipei.compra set compra_estado=false where compra_id in (${ids})`);
        console.log('NOTA  los artículos de prueba se quedan inactivos en la copia: ' + ids);
    }
};

(async () => {
    const otroSubgrupo = sql('select min(subgrupo_id) from dipei.subgrupo where fk_grupo <> 3');
    const a = compra(13, 500000, [['CADENA DE PRUEBA', 68, 3]]),
        suelta = compra(13, 600000, [['ANILLO DE PRUEBA', 68, 4]]),
        pesada = compra(13, 900000, [['PULSERA DE PRUEBA', 68, 30]]),
        mixta = compra(13, 700000, [['DIJE DE PRUEBA', 68, 2], ['TALADRO DE PRUEBA', otroSubgrupo, 1]]),
        b = compra(22, 800000, [['ARETES DE PRUEBA', 68, 5]]);
    const s = await abrir({ nueva: !process.env.ACTUAL, movil: !!process.env.MOVIL, alto: 1000, escala: dir ? 2 : 1 });
    const { p } = s;
    p.setDefaultTimeout(60000);
    const ir = () => p.goto(B + 'precios_almacen', { waitUntil: 'networkidle' });
    const aviso = () => p.innerText('.swal-overlay--show-modal', { timeout: 6000 }).then(limpio, () => '');
    const foto = async (n, sel) => {
        if (!dir) return;
        await p.locator(sel).first().evaluate((e) => e.scrollIntoView({ block: 'start' }));
        await p.evaluate(() => window.scrollBy(0, -170));
        await p.waitForTimeout(400);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const vista = async () => {
        await p.click('#btnVista');
        await p.waitForSelector('#cardVista:not(.d-none)');
        await p.waitForTimeout(400);
    };
    const marcada = (id) => p.locator(`.pre-marca[value="${id}"]`).isChecked();
    await ir();
    const total = await p.locator('.pre-sede').count();
    ver('Vienen marcadas todas las sedes', total > 1 && (await p.locator('.pre-sede:checked').count()) === total);
    ver('D14, en solo consulta, no se ofrece', !(await p.locator('#preSede18').count()));
    await p.click('[data-sedes=propia]');
    ver('«Solo donde estoy» deja una', (await p.locator('.pre-sede:checked').count()) === 1 && /^1 de/.test(await p.innerText('#preSedesTexto')));
    await p.click('[data-sedes=todas]');
    await foto('1-sedes', '#preSedes');

    await p.selectOption('#preSubgrupo', '68');
    await p.fill('#preDesde', '2001-05-05');
    await p.fill('#preHasta', '2001-05-05');
    await p.fill('#prePesoMin', '2,5');
    await p.fill('#prePesoMax', '1');
    await p.fill('#preValor', '10');
    await p.click('#btnVista');
    ver('Un rango de peso al revés avisa', /no puede ser menor/.test(await aviso()));
    await p.locator('.swal-overlay--show-modal .swal-button').last().click();
    await p.waitForTimeout(500);
    await p.fill('#prePesoMax', '10');
    await foto('2-filtros', '#formPrecios .row');
    await vista();
    ver('El peso deja fuera la pulsera de 30 gramos', (await p.locator(`tr[data-compra="${a}"]`).count()) === 1 && !(await p.locator(`tr[data-compra="${pesada}"]`).count()));
    ver('La compra con otra categoría sale sin marcar y se avisa', !(await marcada(mixta)) && /sin marcar/i.test(await p.innerText(`tr[data-compra="${mixta}"]`)) && /1 compra tiene también/.test(await p.innerText('#avisoMixtas')), await p.innerText('#avisoMixtas'));
    ver('Cuenta lo marcado por sede', (await p.innerText('#resAplica')) === '3' && /2 sedes: .*\(\d\), .*\(\d\)/.test(await p.innerText('#vistaSedes')), await p.innerText('#cardVista'));
    await p.locator(`.pre-marca[value="${suelta}"]`).click();
    ver('Al quitar un artículo bajan los totales', (await p.innerText('#resAplica')) === '2' && /1\.430\.000/.test(await p.innerText('#resDespues')) && /2 sin marcar/.test(await p.innerText('#resFuera')), await p.innerText('#vistaResumen'));
    await p.click('#btnDesmarcar');
    ver('Sin nada marcado no deja aplicar', await p.locator('#btnAplicar').isDisabled());
    await p.click('#btnMarcar');
    await p.locator(`.pre-marca[value="${suelta}"]`).click();
    await p.locator(`.pre-marca[value="${mixta}"]`).click();
    await foto('3-vista-previa', '#cardVista');
    ver('La página no se sale de ancho', await p.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1));
    await p.click('#btnAplicar');
    let t = await aviso();
    ver('La confirmación dice cuántos y en qué sedes', /a 2 artículo\(s\)/.test(t) && /Cambian en 2 sedes/.test(t), t);
    await p.waitForTimeout(400);
    if (dir) await p.screenshot({ path: `${dir}/4-confirmar.png` });
    await p.locator('.swal-overlay--show-modal .swal-button--confirm').click();
    await p.waitForFunction(() => /Listo/.test(document.querySelector('.swal-overlay--show-modal')?.innerText || ''));
    t = await aviso();
    ver('Avisa que quedó en 2 sedes', /2 artículo\(s\) en 2 sedes/.test(t), t);
    ver('Cambió solo lo marcado, en las dos sedes', [a, b, suelta, mixta, pesada].map(venta).join() === '550000,880000,600000,700000,900000', [a, b, suelta, mixta, pesada].map(venta).join());
    ver('Eventos anota cada cambio en su sede', sql(`select string_agg(distinct fk_negocio::text, ',' order by fk_negocio::text) from dipei.evento where evento_tabla='compra' and evento_operacion='MODIFICACION' and evento_key in (${a},${b})`) === '13,22');
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('.swal-overlay--show-modal .swal-button').last().click()]);
    const fila = p.locator('#tblHistorial tbody tr').first();
    ver('El historial lo muestra como un solo ajuste de 2 sedes', /2 sedes/.test(await fila.innerText()), await fila.innerText());
    await foto('5-historial', '#tblHistorial');
    await fila.locator('.btn-reversar').click();
    t = await aviso();
    ver('Deshacer pregunta por las 2 sedes', /en 2 sedes/.test(t), t);
    await p.locator('.swal-overlay--show-modal .swal-button--confirm').click();
    await p.waitForFunction(() => /Listo/.test(document.querySelector('.swal-overlay--show-modal')?.innerText || ''));
    ver('Vuelve el precio de antes en las dos', [a, b].map(venta).join() === '500000,800000', [a, b].map(venta).join());
    const e = s.err.filter((m) => !/favicon|ERR_|manifest/.test(m));
    ver('Sin errores del navegador', !e.length, [...new Set(e)].join(' | '));
    await s.b.close();
    borrar();
    console.log(malas ? `\n${malas} falla(s)` : '\nTodo bien');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.error(e);
    try {
        borrar();
    } catch (x) {
        console.error(String(x.stderr || x));
    }
    process.exit(2);
});
