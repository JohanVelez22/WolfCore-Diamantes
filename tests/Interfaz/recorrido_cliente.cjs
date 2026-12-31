/**
 * WCD-QA-011: la vida completa de un contrato, como la hace una cajera, hasta que entra a evaluación de remate.
 *
 *  Precontrato de $1.200.000 escrito con puntos, abrirlo y agregar un artículo de $80.000: $1.280.000. Cinco artículos, quitar uno del
 *  medio, cambiar un valor, agregar otro y guardar: caja, inventario y comprobante. Después renueva un mes, abona a capital, paga una
 *  prórroga en otra sucursal y concilia el dinero. Cada pago corre un mes la fecha en que el contrato entraría a remate, y el abono no
 *  la adelanta. Al final entra a la lista de vencidos con sus cinco artículos.
 *
 *   node tests/Interfaz/recorrido_cliente.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/recorrido_cliente.cjs   diseño de siempre
 *   MOVIL=1   FOTOS=/carpeta   OTRA=22 (sucursal que cobra la prórroga)
 *
 * El paso del tiempo se simula corriendo hacia atrás las fechas del contrato ficticio. Solo en una copia _prueba. Necesita pdftotext.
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
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 1800)));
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

    const plata = (t) => String(t).replace(/\D/g, '');
    await sede(propia);
    const ced = '99016' + String(Date.now()).slice(-6);
    await p.fill('#cedula', ced);
    await p.press('#cedula', 'Tab');
    await p.waitForTimeout(900);
    await cerrar();
    for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: 'CLIENTE', apellidos: 'COMPLETO', direccion: 'CALLE 1', email: 'cliente@prueba.local' })) await p.fill('#' + k, v);
    const datosFijos = () =>
        p.evaluate(() => {
            $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
            if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
        });
    await datosFijos();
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
        await p.waitForTimeout(250);
        return limpio(await p.innerText('#conteoArticulos'));
    };
    const cuenta = (n, total) => new RegExp(`registrados ${n} Valor total \\$ ${total.replace(/\./g, '\\.')}`);

    // ---------- Precontrato ----------
    await poner(0, 'CADENA', '1.200.000', '3');
    ver('precontrato: 1.200.000 escrito con puntos', cuenta(1, '1.200.000').test(await pie()), await pie());
    await p.locator('#btnPrecontrato').click();
    await p.waitForTimeout(1500);
    await quieto();
    await cerrar();
    const tmp = sql(`select max(compra_tmp_id) from dipei.compra_tmp join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`);
    await ir('compras');
    // Se elige de la lista cuando ya llegó, como hace una persona
    await p.waitForSelector(`#listaPreContratos option[value="${tmp}"]`, { state: 'attached' });
    const abierto = p.waitForResponse((r) => r.url().endsWith('/listarPreContrato'));
    await p.evaluate((x) => $('#listaPreContratos').val(x).trigger('change'), tmp);
    await abierto;
    await p.waitForTimeout(1500);
    await quieto();
    ver('  al abrirlo sigue valiendo $1.200.000 y es de su cliente', cuenta(1, '1.200.000').test(await pie()) && (await p.inputValue('#cedula')).trim() === ced, await pie());
    await datosFijos();
    await poner(1, 'ANILLO', '80.000', '3');
    ver('  más un artículo de $80.000: $1.280.000', cuenta(2, '1.280.000').test(await pie()), await pie());
    await foto('r1-precontrato', '#conteoArticulos');

    // ---------- Contrato de cinco artículos ----------
    await poner(2, 'TELEVISOR', '100000', '1');
    await poner(3, 'PULSERA', '300000', '3');
    await poner(4, 'RELOJ', '50000', '3');
    ver('cinco artículos: $1.730.000', cuenta(5, '1.730.000').test(await pie()), await pie());
    await filas.nth(2).locator('[id=EliminarFila]').click();
    ver('  quitar el del medio: cuatro por $1.630.000', cuenta(4, '1.630.000').test(await pie()), await pie());
    await filas.nth(2).locator('[name^="Valor_Articulo"]').fill('320000');
    ver('  la pulsera pasa a $320.000: $1.650.000', cuenta(4, '1.650.000').test(await pie()), await pie());
    await poner(4, 'LICUADORA', '150000', '1');
    ver('  agregar otro: cinco por $1.800.000', cuenta(5, '1.800.000').test(await pie()), await pie());
    await foto('r2-cinco-articulos', '#conteoArticulos');
    await envia(async () => {
        await p.click('#guardarContrato');
        await p.waitForTimeout(700);
        const b = p.locator('dialog[open] [data-wc-confirmar]');
        if (await b.count()) await b.dblclick({ timeout: 3000 }).catch(() => {});
        await p.locator('button:has-text("sin foto")').first().click({ timeout: 12000 }).catch(() => {});
    });
    const dijo = await aviso();
    await cerrar();
    const compras = sql(`select compra_id||'|'||compra_compra||'|'||compra_valactual::int from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`).split('\n');
    const [id, numero] = compras[0].split('|');
    ver('  guardado: un solo contrato por $1.800.000', compras.length === 1 && compras[0].endsWith('|1800000'), compras.join() + dijo);
    ver('  el precontrato usado sale de la lista', sql(`select count(*) from dipei.compra_tmp where compra_tmp_id=${tmp}`) === '0');
    const articulos = () => sql(`select string_agg(trim(deco_descrip)||'='||deco_valor::int||'/'||deco_estado, ',' order by deco_conse) from dipei.deco where fk_compra=${id}`);
    const cinco = 'CADENA=1200000/true,ANILLO=80000/true,PULSERA=320000/true,RELOJ=50000/true,LICUADORA=150000/true';
    ver('  inventario: los cinco artículos, sin el televisor', articulos() === cinco, articulos());
    const caja = () => sql(`select coalesce(sum(caja_egreso) filter (where caja_activa),0)::int||'|'||coalesce(sum(caja_ingreso) filter (where caja_activa),0)::int from dipei.caja where fk_compra=${id}`);
    ver('  caja: una salida de $1.800.000', caja() === '1800000|0', caja());
    const impreso = await papel('contrato?idCompra=' + id);
    ver('  comprobante: los cinco y el total', ['CADENA', 'ANILLO', 'PULSERA', 'RELOJ', 'LICUADORA'].every((x) => impreso.includes(x)) && !/TELEVISOR\b/.test(impreso) && /1[.,]800[.,]000/.test(impreso), impreso.slice(impreso.indexOf('contrat')));

    // ---------- El tiempo, y desde cuándo entraría a remate (la regla activa de la base, sin cambiar nada) ----------
    const pasaUnMes = () =>
        // La base no deja cambiar la fecha de un contrato con abono: aquí se permite solo en esta orden, para simular el tiempo
        sql(`set dipei.abono_capital='on'; with n as (select compra_id, (compra_fechaco - interval '1 month')::date f, compra_fechaco f0, compra_fecvenci v from dipei.compra where compra_id=${id})
            update dipei.compra c set compra_fechaco=n.f, compra_fecvenci=dipei.fn_vencimiento_mover(n.f, (n.v - (n.f0 - n.f)), 0) from n where c.compra_id=n.compra_id`);
    const enLista = (dias) =>
        sql(`select count(distinct v.*) from dipei.parametros_vencidos r cross join lateral dipei.fn_compras_vencidas((current_date + ${dias}), ${propia}, 1, r.parametro_meses, r.parametro_desde, r.parametro_hasta, 3, (current_date + ${dias}), false) v
            where r.tipo_compra=1 and r.parametro_activo and v::text like '(${id},%'`) !== '0';
    const entra = () => {
        let a = 0,
            z = 500;
        if (enLista(0)) return 0;
        while (z - a > 1) {
            const m = (a + z) >> 1;
            if (enLista(m)) z = m;
            else a = m;
        }
        return z;
    };
    const cerca = (a, b) => Math.abs(a - b) <= 4; // un mes tiene de 28 a 31 días y el vencimiento se corre por domingo o festivo
    const alInicio = entra();
    ver('recién hecho: no es candidato a remate, lo sería más adelante', alInicio > 100 && alInicio < 200, alInicio);
    await pasaUnMes();
    await pasaUnMes();
    ver('  dos meses después sin pagar: se acerca dos meses', cerca(alInicio - entra(), 61), `${alInicio} ${entra()}`);

    // ---------- Renovación de un mes ----------
    const buscar = async (negocio) => {
        await ir('renovacion_compras');
        if (nueva) {
            if (negocio) await p.selectOption('#rnSede', negocio);
            await p.fill('#rnTexto', numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`, { timeout: 12000 });
        } else {
            if (negocio) await p.selectOption('#negocio_id', negocio);
            await p.fill('#compra_compra', numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
        }
        await quieto();
    };
    const renovar = async (negocio) => {
        await buscar(negocio);
        if (nueva) await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        else {
            await p.fill('#mesesRenovar', '1');
            await p.click('#btnAgregar');
        }
        await p.waitForTimeout(400);
        await envia(async () => {
            await p.locator('.card-footer button[type=submit]:visible').last().click();
            if (nueva) await p.locator('dialog[open] [data-wc-confirmar]').dblclick({ timeout: 4000 }).catch(() => {});
        });
        const dice = await aviso();
        await cerrar();
        return dice;
    };
    const mes = () => +sql(`select valor_mes::int from dipei.fn_compra_liquidacion(${id}, current_date)`);
    const tasa = +sql(`select round(compra_sobre*100) from dipei.compra where compra_id=${id}`);
    const prorrogas = () => sql(`select count(*)||'|'||coalesce(sum(prorroga_valor),0)::int from dipei.prorroga where fk_compra=${id} and prorroga_activa`);
    let previo = entra();
    const interes = mes();
    ver(`renovación: un mes al ${tasa} % son $${(18000 * tasa).toLocaleString('es-CO')}`, interes === 18000 * tasa, interes);
    let dice = await renovar();
    ver('  una sola renovación, con su ingreso en caja', prorrogas() === `1|${interes}` && caja() === `1800000|${interes}`, `${prorrogas()} ${caja()} ${dice}`);
    ver('  el pago aleja un mes la entrada a remate', cerca(entra() - previo, 30), `${previo} ${entra()}`);

    // ---------- Abono a capital, pagando el mes que debe ----------
    previo = entra();
    if (nueva) {
        await buscar();
        const nav = p.waitForNavigation({ waitUntil: 'load' });
        await p.click('button:has-text("Pagar los meses y abonar a capital")');
        await nav;
        await p.waitForSelector('#abonoGuia:visible');
        await quieto();
    } else {
        await ir('retroventa_compras');
        await p.fill('#compra_compra', numero);
        await p.press('#compra_compra', 'Tab');
        await p.waitForTimeout(700);
        await quieto();
        await p.check('#toggleAbono');
    }
    await p.fill('#abono', '300000');
    await p.click('#btnAgregar');
    await p.waitForSelector('#abonoDetalle:visible');
    await p.waitForFunction(() => document.getElementById('abTotal').textContent !== '');
    ver('abono de $300.000 más el mes: lo que paga y lo que queda', plata(await p.innerText('#abTotal')) === String(300000 + interes) && plata(await p.innerText('#abDespues')) === '1500000', await p.innerText('#abonoPanel'));
    await foto('r3-abono', '#abonoPanel');
    await envia(async () => {
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        if (nueva) await p.click('dialog[open] button.btn-success');
    });
    dice = await aviso();
    await cerrar();
    const capital = sql(`select compra_valactual::int||'|'||compra_compra||'|'||fk_estado_compra from dipei.compra where compra_id=${id}`);
    ver('  mismo contrato, vigente, con capital de $1.500.000', capital === `1500000|${numero}|1`, capital + dice);
    ver('  el interés del mes siguiente es sobre el capital nuevo', mes() === 15000 * tasa, mes());
    ver('  caja: el mes y el abono, una vez', caja() === `1800000|${300000 + interes * 2}`, caja());
    ver('  el abono no lo acerca a remate: solo cuenta el mes pagado', cerca(entra() - previo, 30), `${previo} ${entra()}`);

    // ---------- Prórroga en otra sucursal y conciliación ----------
    await pasaUnMes();
    previo = entra();
    const saldo = (n) => +sql(`select coalesce(sum(caja_ingreso-caja_egreso),0)::int from dipei.caja where fk_negocio=${n} and caja_activa`);
    const antes = [saldo(propia), saldo(otra)];
    const cambio = () => `${saldo(propia) - antes[0]}|${saldo(otra) - antes[1]}`;
    const nuevoMes = mes();
    await sede(otra);
    dice = await renovar(propia);
    ver('prórroga en la otra sucursal: el contrato queda pagado y el dinero en la caja que cobró', prorrogas().startsWith('3|') && cambio() === `0|${nuevoMes}`, `${prorrogas()} ${cambio()} ${dice}`);
    ver('  el pago aleja un mes la entrada a remate, aunque el dinero no se haya entregado', cerca(entra() - previo, 30), `${previo} ${entra()}`);
    await ir('cuentas_sedes?ver=entregar');
    await p.evaluate((n) => document.querySelectorAll('[name="prorrogas[]"]').forEach((x) => { if (x.checked !== x.getAttribute('aria-label').endsWith(' ' + n)) x.click(); }), numero);
    const f = p.locator('form.ds-entrega').filter({ hasText: numero }).first();
    await f.locator('[name=mensajero]').fill('MENSAJERO PRUEBA');
    await envia(() => f.locator('button[type=submit]').click());
    await cerrar();
    ver('  entregado al mensajero: sale de la caja que cobró', cambio() === '0|0', cambio());
    const t = sql('select max(traslado_sede_id) from dipei.traslado_sede');
    await sede(propia);
    await ir('cuentas_sedes?ver=recibir');
    await envia(() => p.locator('form[action*=traslado_recibir]').filter({ has: p.locator(`[name=traslado][value="${t}"]`) }).first().locator('button[type=submit]').click());
    await cerrar();
    ver('  recibido: entra a la caja de la sucursal del contrato', cambio() === `${nuevoMes}|0`, cambio());

    // ---------- Evaluación de remate ----------
    const dias = entra();
    ver('al día: todavía no es candidato', dias > 0 && !enLista(0), dias);
    const listado = async (cuantos) => {
        const fecha = sql(`select current_date + ${cuantos}`);
        const r = await p.evaluate(
            async (f1) => {
                const d = new FormData();
                for (const [k, v] of Object.entries({ fechaVencidos: f1, tiposVencidos: '1', gruposVencidos: 'todos' })) d.append(k, v);
                const m = document.querySelector('input[name^=csrf], input[name=_token], input[name^=token]');
                if (m) d.append(m.name, m.value);
                const x = new Uint8Array(await (await fetch(base_url('listar_vencidas'), { method: 'POST', body: d })).arrayBuffer());
                let t = '';
                for (let i = 0; i < x.length; i += 30000) t += String.fromCharCode(...x.subarray(i, i + 30000));
                return btoa(t);
            },
            fecha,
        );
        const a = path.join(os.tmpdir(), `wc_vencidos_${process.pid}.pdf`);
        fs.writeFileSync(a, Buffer.from(r, 'base64'));
        try {
            // En orden de impresión: con «-layout», el pdftotext de Windows pega el número del contrato a la fecha
            return limpio(execFileSync('pdftotext', ['-enc', 'UTF-8', '-raw', a, '-'], { maxBuffer: 1 << 28 }).toString());
        } catch {
            return Buffer.from(r, 'base64').toString().slice(0, 300);
        } finally {
            fs.unlinkSync(a);
        }
    };
    const hoy = await listado(1);
    ver('  la lista de vencidos de hoy no lo trae', !hoy.includes(numero), hoy.slice(0, 200));
    const luego = await listado(dias + 62);
    const suyo = luego.slice(Math.max(0, luego.indexOf(numero)), luego.indexOf(numero) + 900);
    ver('  la lista del día en que ya se cumple el plazo sí lo trae, con sus cinco artículos', luego.includes(numero) && ['CADENA', 'ANILLO', 'PULSERA', 'RELOJ', 'LICUADORA'].every((x) => suyo.includes(x)), `faltan ${dias} días; ${luego.includes(numero) ? 'sale' : 'no sale'} en ${luego.length} letras; la base ${enLista(dias + 62) ? 'sí' : 'no'} lo da por vencido · ` + suyo.slice(0, 300));
    ver('  consultar la lista no cambia el contrato ni sus artículos', sql(`select fk_estado_compra from dipei.compra where compra_id=${id}`) === '1' && articulos().split(',').length === 5, articulos());

    const errores = s.err.filter((e) => !/Failed to load|favicon|cámara/.test(e));
    ver('sin errores de la página ni del servidor', !errores.length, errores.join(' | '));
    // El contrato queda en la copia: la prueba del Centro de Remates lo toma desde aquí
    console.log(`CONTRATO=${numero} ID=${id} SEDE=${propia}`);
    console.log(malas ? malas + ' FALLAS' : 'TODO OK');
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA se detuvo: ' + String(e.stack || e).slice(0, 900));
    process.exit(1);
});
