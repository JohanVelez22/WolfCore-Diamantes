/**
 * WCD-QA-017: casos de la orden del 2026-12-29 para Contratos y Renovaciones, en el navegador y contra la base.
 *
 *  Contratos: cinco artículos por $3.000.000 con tres fotos (la primera, con cámara simulada), quitar el celular del medio, agregar
 *  otro y emitir con cinco: pantalla, inventario, caja, fotos guardadas y comprobante.
 *  Renovaciones: contrato del día 31 que paga lo que debe y abona a capital; después se renueva mes a mes y conserva el día 31 al
 *  pasar por febrero y marzo, con el interés del capital nuevo.
 *
 *   node tests/Interfaz/cinco_articulos_y_dia31.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/cinco_articulos_y_dia31.cjs   diseño de siempre
 *   MOVIL=1   FOTOS=/carpeta
 *
 * Crea un cliente y contratos ficticios. Solo en una copia _prueba. Necesita pdftotext. No usa la cámara del equipo.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const crypto = require('crypto'),
    fs = require('fs'),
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
    const s = await abrir({ args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'], nueva, movil: !!process.env.MOVIL, alto: 1000, escala: dir ? 2 : 1 });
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
    const valores = { ANILLO: 500000, TELEVISOR: 800000, CELULAR: 400000, CADENA: 600000, LAVADORA: 700000 };
    const grupos = { ANILLO: '3', TELEVISOR: '1', CELULAR: '6', CADENA: '3', LAVADORA: '1' };
    const nombres = Object.keys(valores);
    for (const [i, n] of nombres.entries()) await poner(i, n, valores[n], grupos[n]);
    ver('contrato: cinco artículos por $3.000.000', /registrados 5 Valor total \$ 3\.000\.000/.test(await pie()), await pie());
    // Una foto con la cámara simulada, antes de quitar el artículo
    if (nueva) await p.locator('.wc-cupo').first().locator('button:has-text("Tomar foto")').click();
    else await p.click('#btnAbrirCamara');
    await p.waitForFunction(() => document.getElementById('video').videoWidth > 0);
    await p.waitForTimeout(400);
    await p.click('#btnCapturar');
    await p.waitForTimeout(500);
    const fotosListas = () => p.evaluate(() => [1, 2, 3].filter((n) => document.getElementById('foto_' + n).files.length).join());
    ver('  la foto queda lista y la cámara se cierra', (await fotosListas()) === '1' && (await p.isHidden('#video')) && (await p.evaluate(() => !document.getElementById('video').srcObject)), await fotosListas());
    await foto('c1-cinco-articulos', '#conteoArticulos');
    await filas.nth(2).locator('[id=EliminarFila]').click();
    ver('  quitar el tercero: cuatro por $2.600.000 y la foto sigue', /registrados 4 Valor total \$ 2\.600\.000/.test(await pie()) && (await fotosListas()) === '1', await pie());
    const quedan = () => filas.evaluateAll((f) => f.map((t) => t.querySelector('[name^="Detalle_Articulo"]').value + '=' + t.querySelector('[name^="Valor_Articulo"]').value.replace(/\D/g, '')).join());
    ver('  los otros cuatro conservan nombre y valor', (await quedan()) === 'ANILLO=500000,TELEVISOR=800000,CADENA=600000,LAVADORA=700000', await quedan());
    await foto('c2-sin-el-tercero', '#conteoArticulos');
    await poner(4, 'PULSERA', 350000, '3');
    ver('  agregar otro: cinco por $2.950.000', /registrados 5 Valor total \$ 2\.950\.000/.test(await pie()), await pie());
    await foto('c3-cinco-otra-vez', '#conteoArticulos');
    // Otras dos fotos, distintas entre sí: cada una debe guardarse en su lugar y sin cambiar
    for (const [n, color] of [[2, 'red'], [3, 'blue']]) {
        const datos = await p.evaluate((c) => {
            const l = Object.assign(document.createElement('canvas'), { width: 800, height: 600 }), t = l.getContext('2d');
            t.fillStyle = c;
            t.fillRect(0, 0, 800, 600);
            return l.toDataURL('image/jpeg').split(',')[1];
        }, color);
        await p.setInputFiles('#foto_' + n, { name: color + '.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(datos, 'base64') });
        await p.waitForTimeout(500);
    }
    const huella = (b) => crypto.createHash('sha256').update(b).digest('hex');
    const elegidas = await p.evaluate(async () => {
        const r = [];
        for (const n of [1, 2, 3]) r.push(btoa(String.fromCharCode(...new Uint8Array(await crypto.subtle.digest('SHA-256', await document.getElementById('foto_' + n).files[0].arrayBuffer())))));
        return r.map((x) => [...atob(x)].map((c) => c.charCodeAt(0).toString(16).padStart(2, '0')).join(''));
    });
    await envia(async () => {
        await p.click('#guardarContrato');
        await p.waitForTimeout(700);
        const b = p.locator('dialog[open] [data-wc-confirmar]');
        if (await b.count()) {
            await foto('c4-confirmar');
            await b.dblclick({ timeout: 3000 }).catch(() => {});
        }
    });
    await cerrar();
    const compras = sql(`select compra_id||'|'||compra_compra||'|'||compra_valorico::int||'|'||compra_valactual::int from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`).split('\n');
    const [id] = compras[0].split('|');
    ver('  emitido una sola vez por $2.950.000', compras.length === 1 && compras[0].endsWith('|2950000|2950000'), compras.join());
    const inventario = sql(`select string_agg(trim(deco_descrip)||'='||deco_valor::int||'/'||deco_estado, ',' order by deco_conse) from dipei.deco where fk_compra=${id}`);
    ver('  inventario: los cinco, sin el que se quitó', inventario === 'ANILLO=500000/true,TELEVISOR=800000/true,CADENA=600000/true,LAVADORA=700000/true,PULSERA=350000/true', inventario);
    const caja = sql(`select count(*)||'|'||coalesce(sum(caja_egreso),0)::int from dipei.caja where fk_compra=${id} and caja_activa`);
    ver('  una sola salida de caja por $2.950.000', caja === '1|2950000', caja);
    const guardadas = limpio(await (await s.c.request.get(B + 'imagenes/C_Imagenes/contar?idCompra=' + id)).text());
    const enServidor = [];
    for (const n of ['', 1, 2]) enServidor.push(huella(await (await s.c.request.get(`${B}foto_compra?idCompra=${id}&n=${n}`)).body()));
    ver('  el servidor guardó las tres fotos, cada una en su lugar y sin cambios', guardadas === '3' && new Set(elegidas).size === 3 && enServidor.join() === elegidas.join(), guardadas + ' ' + enServidor.join() + ' / ' + elegidas.join());
    const impreso = await papel('contrato?idCompra=' + id);
    ver('  comprobante: los cinco artículos y el total', ['ANILLO', 'TELEVISOR', 'CADENA', 'LAVADORA', 'PULSERA'].every((x) => impreso.includes(x)) && !impreso.includes('CELULAR') && /2[.,]950[.,]000/.test(impreso), impreso);

    // ---------- Día 31 con abono ----------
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
    const estado = (c) => sql(`select to_char(compra_fecvenci,'DD/MM/YYYY')||'|'||compra_valactual::int||'|'||extract(day from compra_fechaco) from dipei.compra where compra_id=${c.id}`);
    // Contrato del 31 de diciembre de 2025 a un mes. El 10 de enero paga ese mes y abona $400.000 a capital (con fecha de enero y el
    // procedimiento de la base: la pantalla de abono, con la fecha de hoy, la recorre abono_conjunto.cjs)
    const c = crear("'2025-12-31'", 1, 1000000, 10);
    ver('día 31: el contrato vence el 31 de enero', estado(c) === '31/01/2026|1000000|31', estado(c));
    sql(`select dipei.fn_abono_capital_nuevo(${c.id}, ${propia}, ${usuario}, '2026-01-10', 400000)`);
    ver('  abono de $400.000 con el mes pagado: capital $600.000 y vence el 28 de febrero', estado(c) === '28/02/2026|600000|31', estado(c));
    for (const [mes, vence] of [
        ['marzo', '31/03/2026'],
        ['abril', '30/04/2026'],
        ['mayo', '01/06/2026'], // el 31 de mayo de 2026 es domingo: pasa al lunes y el día de corte sigue siendo 31
        ['junio', '30/06/2026'],
        ['julio', '31/07/2026'],
    ]) {
        const v = await renovar(c);
        ver(`  renovar hasta ${mes}: $60.000 y vence el ${vence}`, v.valor === 60000 && v.vence === vence && estado(c) === `${vence}|600000|31`, `${JSON.stringify(v)} ${estado(c)}`);
    }
    const errores = s.err.filter((x) => !/Failed to load resource|favicon/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    await s.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})();
