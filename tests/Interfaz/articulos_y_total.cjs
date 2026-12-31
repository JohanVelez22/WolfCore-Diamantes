/**
 * WCD-FIX-015 y WCD-UX-015: reconteo de artículos y dinero, y su camino completo.
 * Anillo 100.000, televisor 200.000 y cadena 300.000; se quita el televisor (2 por 400.000) y se agrega un reloj de
 * 80.000 (3 por 480.000); la cadena pasa a 320.000 (500.000); se quitan y recuperan el primero, el último y el del medio. Revisa precontrato, rechazo sin guardar, contrato, consulta, caja, inventario e impresión.
 *
 *   node tests/Interfaz/articulos_y_total.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/articulos_y_total.cjs   diseño de siempre
 *   JS_ANTERIOR=/ruta/diamond.js ...                     con un diamond.js anterior
 *   BASE=http://127.0.0.1:8204/ ACTUAL=1 ...             programa actual (CodeIgniter)
 *   FOTOS=/carpeta ...                                   guarda capturas
 *
 * Crea un cliente y un contrato ficticios: usar solo en una copia _prueba. Necesita pdftotext.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs');
const PDF = require('path').join(require('os').tmpdir(), 'wc_contrato_regresion.pdf');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + ' ' + (ok && !process.env.V ? '' : d));
};
(async () => {
    const s = await abrir({ alto: 1000, nueva: !process.env.ACTUAL, escala: process.env.FOTOS ? 2 : 1 });
    const p = s.p;
    const dir = process.env.FOTOS;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const foto = async (n) => {
        if (!dir) return;
        await p.evaluate(() => document.querySelector('#conteoArticulos').scrollIntoView({ block: 'center' }));
        await p.waitForTimeout(250);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    if (process.env.JS_ANTERIOR)
        await p.route('**/assets/js/diamond.js*', (r) =>
            r.fulfill({ contentType: 'application/javascript', body: fs.readFileSync(process.env.JS_ANTERIOR, 'utf8') }),
        );
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(250);
    };
    const ced = '99013' + String(Date.now()).slice(-6);
    const cliente = async () => {
        await p.goto(B + 'compras', { waitUntil: 'networkidle' });
        await p.fill('#cedula', ced);
        await p.press('#cedula', 'Tab');
        await p.waitForTimeout(800);
        await cerrar();
        for (const [k, v] of Object.entries({
            telefono: '3001234567',
            nombres: 'CLIENTE',
            apellidos: 'FICTICIO',
            direccion: 'CALLE 1',
            email: 'cliente@prueba.local',
        }))
            await p.fill('#' + k, v);
        await p.evaluate(() => {
            const o = [...document.querySelector('#avaluador').options].find((o) => +o.value > 0);
            $('#avaluador').val(o.value).trigger('change');
            if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
        });
    };
    const fila = (i) => p.locator('#tablaArticulos tbody tr').nth(i);
    const agregar = async () => {
        await p.click('#Agregar');
        await p.waitForTimeout(700);
    };
    const llenar = async (i, n, v, peso) => {
        const f = fila(i);
        await f.locator('[name^=Detalle_Articulo]').fill(n);
        for (const c of ['Peso_Articulo', 'Precioso_Oro']) {
            const x = f.locator(`[name^=${c}]`);
            if (await x.isEnabled()) await x.fill(String(peso));
        }
        await f.locator('[name^=Valor_Articulo]').fill(v);
    };
    const grupo = async (i, g) => {
        const f = fila(i);
        await f.locator('[name^=Grupo_Articulo]').selectOption(g);
        await p.waitForTimeout(700);
        await f.locator('[name^=Grupo_Articulo]').dispatchEvent('focusout');
        await f.locator('[name^=Subgrupo_Articulo]').evaluate((e) => {
            e.value = e.options[Math.min(3, e.options.length - 1)].value;
        });
        await f.locator('[name^=Subgrupo_Articulo]').dispatchEvent('focusout');
    };
    const pie = async () => {
        await p.waitForTimeout(100);
        return (await p.innerText('#conteoArticulos')).replace(/\s+/g, ' ');
    };
    const tabla = () =>
        p.evaluate(() =>
            [...document.querySelectorAll('#tablaArticulos tbody tr')].map((t) =>
                ['Grupo', 'Subgrupo', 'Detalle', 'Peso', 'Valor']
                    .map((k) => t.querySelector(`[name^=${k}_Articulo]`).value)
                    .concat(t.querySelector('[name^=Precioso_Oro]').value, t.querySelector('[name^=Valor_Articulo]').name)
                    .join('|'),
            ),
        );
    await cliente();
    let t = await pie();
    ver('al abrir marca lo que falta', /Artículos registrados 1 Valor total \$ 0 Por completar: artículo 1/.test(t), t);
    await llenar(0, 'ANILLO', '100000', 5);
    t = await pie();
    ver('alta 1', /Artículos registrados 1 Valor total \$ 100\.000 Todos/.test(t), t);
    await agregar();
    t = await pie();
    ver('fila nueva incompleta', /Artículos registrados 2 Valor total \$ 100\.000 Por completar: artículo 2 \(/.test(t), t);
    await foto('1-articulo-incompleto');
    await grupo(1, '1');
    await llenar(1, 'TELEVISOR', '200000', 5);
    await agregar();
    await grupo(2, '3');
    await llenar(2, 'CADENA', '300000', 7);
    t = await pie();
    ver('tres artículos', /Artículos registrados 3 Valor total \$ 600\.000 Todos/.test(t), t);
    await foto('2-tres-articulos-600000');
    const antes = await tabla();
    await fila(1).locator('[id=EliminarFila]').click();
    t = await pie();
    ver('quitar el del medio: 2 por 400.000', /Artículos registrados 2 Valor total \$ 400\.000 Todos/.test(t), t);
    await foto('3-sin-televisor-400000');
    let d = await tabla();
    const sin = (x) => x.replace(/\|[^|]*$/, '');
    ver('conserva grupo, subgrupo, detalle, pesos y valor', sin(d[0]) === sin(antes[0]) && sin(d[1]) === sin(antes[2]), JSON.stringify([antes, d]));
    await agregar();
    await grupo(2, '3');
    await llenar(2, 'RELOJ', '80000', 3);
    t = await pie();
    ver('agregar reloj: 3 por 480.000', /Artículos registrados 3 Valor total \$ 480\.000 Todos/.test(t), t);
    await foto('4-con-reloj-480000');
    await fila(1).locator('[name^=Valor_Articulo]').fill('310000');
    t = await pie();
    ver('editar un valor', /\$ 490\.000/.test(t), t);
    await fila(1).locator('[name^=Valor_Articulo]').fill('320000');
    t = await pie();
    ver('cadena a 320.000: 3 por 500.000', /Artículos registrados 3 Valor total \$ 500\.000 Todos/.test(t), t);
    // Quitar el primero, el último y varios seguidos, y recuperar cada uno en su lugar
    const completos = await tabla();
    const deshacer = async () => {
        await p.click('#avisoQuitado button');
        await p.waitForTimeout(500);
    };
    for (const [cual, i, queda] of [
        ['el primero', 0, '400\\.000'],
        ['el último', 2, '420\\.000'],
        ['el del medio', 1, '180\\.000'],
    ]) {
        await fila(i).locator('[id=EliminarFila]').click();
        t = await pie();
        ver(`quitar ${cual}`, new RegExp(`Artículos registrados 2 Valor total \\$ ${queda}`).test(t), t);
        await deshacer();
        t = await pie();
        ver('  y recuperarlo en su lugar', /\$ 500\.000/.test(t) && JSON.stringify(await tabla()) === JSON.stringify(completos), t + JSON.stringify(await tabla()));
    }
    d = await tabla();
    ver('numeración seguida', d.map((x) => x.split('|').pop()).join() === 'Valor_Articulo1,Valor_Articulo2,Valor_Articulo3', d.join('  '));
    // precontrato
    const deco = () => sql("select count(*)||'|'||coalesce(max(deco_id),0)||'|'||coalesce(sum(deco_valor),0) from dipei.deco");
    const inv = deco();
    await p.click('#btnPrecontrato');
    await p.waitForTimeout(2000);
    await cerrar();
    let r = sql(
        `select compra_valactual::int||'|'||json_array_length(deco_tmp::json->'Articulos')||'|'||(select string_agg(a->>'detalle'||'='||(a->>'valor'),',') from json_array_elements(deco_tmp::json->'Articulos') a) from dipei.compra_tmp join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`,
    );
    ver(
        'precontrato 3 por 500.000',
        r.split('|').slice(0, 2).join() === '500000,3' &&
            r.split('|')[2].replace(/(\d),(\d{3})/g, '$1$2') === 'ANILLO=100000,CADENA=320000,RELOJ=80000',
        r,
    );
    ver('el precontrato no toca el inventario', inv === deco());
    const id = sql(`select compra_tmp_id from dipei.compra_tmp join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`);
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    // La lista llega por AJAX: se elige cuando ya está, como hace una persona
    await p.waitForSelector(`#listaPreContratos option[value="${id}"]`, { state: 'attached' });
    await p.evaluate((id) => {
        $('#listaPreContratos').val(id).trigger('change');
    }, id);
    await p.waitForTimeout(2500);
    // Cada artículo pide sus subgrupos: se comprueba cuando terminan de llegar
    await p.waitForFunction(() => /Todos/.test(document.getElementById('conteoArticulos')?.innerText || ''), null, { timeout: 20000 }).catch(() => {});
    t = await pie();
    ver('precontrato retomado', /Artículos registrados 3 Valor total \$ 500\.000 Todos/.test(t), t + JSON.stringify(await tabla()));
    // envío que no coincide: no guarda, conserva el formulario y el precontrato
    const compras = () => sql(`select count(*) from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`);
    const enviar = async () => {
        const nav = p
            .waitForNavigation({ waitUntil: 'load', timeout: 12000 })
            .then(() => 1)
            .catch(() => 0);
        await p.click('#guardarContrato');
        await p.waitForTimeout(600);
        if (await p.isVisible('[data-wc-confirmar]')) await p.click('[data-wc-confirmar]');
        await p.waitForTimeout(400);
        const b = p.locator('button:has-text("sin foto")').first();
        if (await b.waitFor({ timeout: 5000 }).then(() => 1, () => 0)) await b.click().catch(() => {});
        return nav;
    };
    for (const [caso, romper] of [
        [
            'número repetido (página vieja abierta)',
            () => {
                document
                    .querySelectorAll('#tablaArticulos tbody tr')[2]
                    .querySelectorAll('[name]')
                    .forEach((e) => (e.name = e.name.replace(/3$/, '2')));
            },
        ],
        [
            'un artículo sin valor',
            () => {
                const v = document.querySelector('[name=Valor_Articulo2]');
                v.disabled = true;
                document.querySelector('#guardarContrato').closest('form').noValidate = true;
            },
        ],
    ]) {
        // Se envía el formulario directo, como lo haría una página que no tiene el reconteo
        await p.evaluate((f) => {
            new Function('(' + f + ')()')();
            document.querySelectorAll('[name^=Conteo_]').forEach((e) => e.remove());
        }, romper.toString());
        const nav = p.waitForNavigation({ waitUntil: 'networkidle', timeout: 45000 });
        await p.evaluate(() => {
            HTMLFormElement.prototype.submit.call(document.querySelector('#guardarContrato').closest('form'));
        });
        await nav;
        await p.waitForTimeout(1500);
        const aviso = await p.innerText('.swal-overlay--show-modal .swal-modal').catch(() => '');
        await foto('5-rechazo-' + caso.slice(0, 6).trim());
        ver('rechaza ' + caso, compras() === '0' && /no se guard/i.test(aviso), aviso.replace(/\s+/g, ' '));
        await cerrar();
        ver(
            '  conserva cliente y precontrato',
            (await p.inputValue('#cedula')) === ced &&
                (await p.inputValue('#nombres')) === 'CLIENTE' &&
                (await p.inputValue('#idPreContrato')) === id &&
                sql(`select count(*) from dipei.compra_tmp where compra_tmp_id=${id}`) === '1',
            [await p.inputValue('#cedula'), await p.inputValue('#idPreContrato'), id].join(),
        );
        // Los subgrupos y los pesos vuelven en una segunda consulta
        await p.waitForFunction(() => !window.jQuery.active, null, { timeout: 30000 });
        t = await pie();
        ver('  y devuelve los pesos', !/peso/.test(t), t + JSON.stringify(await tabla()));
        console.log('        pie:', t);
        // corrige y deja otra vez los tres
        await p.evaluate(() => {});
        let n = await p.locator('#tablaArticulos tbody tr').count();
        if (n === 2) {
            const x = await tabla();
            if (!/CADENA/.test(x.join())) await llenar(1, 'CADENA', '320000', 7);
            await agregar();
            await grupo(2, '3');
            await llenar(2, 'RELOJ', '80000', 3);
        } else {
            await fila(1)
                .locator('[name^=Valor_Articulo]')
                .evaluate((e) => {
                    e.disabled = false;
                });
            await llenar(1, 'CADENA', '320000', 7);
        }
        t = await pie();
        ver('  corregido: 3 por 500.000', /Artículos registrados 3 Valor total \$ 500\.000 Todos/.test(t), t + JSON.stringify(await tabla()));
    }
    await enviar();
    await p.waitForTimeout(800);
    r = sql(
        `select compra_id||'|'||compra_compra||'|'||compra_valactual::int||'|'||compra_valorico::int from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`,
    );
    const [cid, num, va, vi] = r.split('|');
    ver('contrato guardado por 500.000', va === '500000' && vi === '500000', r);
    r = sql(
        `select string_agg(deco_conse||':'||trim(deco_descrip)||'='||deco_valor::int||'/'||coalesce(deco_peso::text,''),',' order by deco_conse) from dipei.deco where fk_compra=${cid} and deco_estado`,
    );
    ver('artículos en inventario', /^1:ANILLO=100000\/5[.0]*,2:CADENA=320000\/7[.0]*,3:RELOJ=80000\/3[.0]*$/.test(r), r);
    // Las consultas se piden desde una página ya quieta: tras guardar todavía puede estar navegando
    await p.waitForURL(/print=contrato/, { waitUntil: 'load' });
    await p.waitForLoadState('networkidle');
    const pide = (ruta, datos) =>
        p.evaluate(
            ({ u, d }) =>
                new Promise((r) =>
                    $.ajax({ url: u, type: 'post', data: d, dataType: 'text' }).always((a, e, x) =>
                        r(typeof a === 'string' ? a : a.responseText || ''),
                    ),
                ),
            { u: B + ruta, d: datos },
        );
    r = JSON.parse(await pide('compras/C_ConsultaCompras/consultarDetallesCompra', { compra: cid }));
    ver('consulta', r.length === 3 && r.reduce((a, x) => a + Number(x.valor), 0) === 500000, JSON.stringify(r));
    const hoy = sql(`select compra_fechaco from dipei.compra where compra_id=${cid}`);
    r = await pide('informe_caja', { cajaDiaria: 'detallada', tipoInforme: '1', fechaDesde: hoy });
    let i = r.indexOf(num);
    const trozo = r
        .slice(Math.max(0, i - 400), i + 900)
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ');
    ver('caja diaria', i > 0 && /500[.,]000/.test(trozo), i + ' ' + trozo);
    r = await pide('inventario_detallado', {
        tipoInventario: '1',
        tipoCompras: '1',
        opcionInventario: 'todo',
        opcionDescripcion: '1',
        opcionFechas: '1',
        fechaDesde: hoy,
        fechaHasta: hoy,
    });
    i = r.indexOf(num);
    ver('informe de inventario', i > 0 && /ANILLO/.test(r) && /CADENA/.test(r) && /RELOJ/.test(r), i + ' ' + r.length);
    const pdf = await (await s.c.request.get(B + 'contrato?idCompra=' + cid)).body();
    fs.writeFileSync(PDF, pdf);
    const txt = execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', PDF, '-']).toString();
    ver(
        'impresión',
        ['ANILLO', 'CADENA', 'RELOJ'].every((x) => txt.includes(x)) && /500[.,]000/.test(txt) && !/TELEVISOR/.test(txt),
        txt.slice(0, 900),
    );
    // Anular desde la pantalla: el contrato, sus artículos y su salida de caja
    await p.goto(B + 'anular', { waitUntil: 'networkidle' });
    await p.locator('label:has(#compra)').click();
    await p.selectOption('#tipoOperacion', '1');
    await p.fill('#numeroAnulado', num);
    await p.click('button:has-text("Información")');
    await p.waitForSelector('#modalAnular.show', { timeout: 10000 }).catch(() => 0);
    await p.waitForTimeout(400);
    await p.fill('#modalAnular textarea[name=observacion]', 'PRUEBA DE LABORATORIO');
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#btnConfirmarAnular')]);
    r = sql(`select c.compra_estado||'|'||(select count(*) from dipei.deco where fk_compra=c.compra_id and deco_estado)||'|'||(select coalesce(sum(caja_egreso),0)::int from dipei.caja where fk_compra=c.compra_id and caja_activa) from dipei.compra c where compra_id=${cid}`);
    ver('anulado: sin contrato activo ni salida de caja', /^(f|false)\|\d+\|0$/.test(r), r);
    console.log(
        malas ? malas + ' fallas' : 'TODO OK',
        s.err.filter((e) => !/Failed to load/.test(e)),
    );
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 700));
    process.exit(1);
});
