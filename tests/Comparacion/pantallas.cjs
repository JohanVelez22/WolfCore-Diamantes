/**
 * WCD-QA-007: las operaciones, hechas como las hace la persona en la pantalla. Los dos programas conservan los nombres de los campos, así que
 * la misma función sirve para el original y para el nuevo, y el dinero lo calcula el JavaScript propio de cada uno.
 * Cada función devuelve lo que mostró la pantalla antes de guardar y a dónde llegó después.
 */
const { chromium } = require('playwright');
const fs = require('fs');
const limpio = (t) => String(t || '').replace(/\s+/g, ' ').trim();

async function abrir(l, env, usuario = env.USUARIO) {
    const b = await chromium.launch(env.NAVEGADOR ? { executablePath: env.NAVEGADOR } : {});
    const c = await b.newContext({ viewport: { width: 1366, height: 1000 } });
    // El original pide SweetAlert2 a internet; en un equipo sin salida se le entrega la copia local
    if (env.SWEETALERT2) await c.route(/jsdelivr.*sweetalert2/, (r) => r.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(env.SWEETALERT2, 'utf8') }));
    // Los comprobantes se abren en otra ventana: no hacen falta para comparar la base
    await c.addInitScript(() => {
        window.open = () => ({ focus() {}, close() {}, print() {}, document: { write() {}, close() {} } });
        window.print = () => {};
    });
    const p = await c.newPage();
    p.errores = [];
    p.on('pageerror', (e) => p.errores.push(e.message));
    p.on('dialog', (d) => d.accept());
    p.on('response', (r) => r.status() >= 500 && p.errores.push(`${r.status()} ${r.url()}`));
    await p.goto(l.url);
    await p.fill('#usuario', usuario);
    await p.fill('#password', env.CLAVE);
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('button[type=submit]')]);
    if (await p.$('#loginForm')) throw new Error(`No se pudo ingresar al programa ${l.nombre} con ${usuario}`);
    return { b, c, p, url: l.url };
}
const quieto = async (p) => {
    await p.waitForTimeout(60);
    await p.waitForFunction(() => !window.jQuery || !window.jQuery.active, null, { timeout: 15000 }).catch(() => {});
    await p.waitForTimeout(60);
};
const ir = async (s, ruta) => {
    await s.p.goto(s.url + ruta, { waitUntil: 'load' });
    await quieto(s.p);
};
const aviso = async (p) => limpio(await p.evaluate(() => [...document.querySelectorAll('.swal-overlay--show-modal .swal-modal, .swal2-popup')].map((e) => [...e.querySelectorAll('.swal-title,.swal-text,.swal2-title,.swal2-html-container')].map((x) => x.textContent).join(': ')).join(' | ')).catch(() => ''));
const cerrar = async (p) => {
    for (let i = 0; i < 3 && (await p.$('.swal-overlay--show-modal .swal-button, .swal2-confirm')); i++) {
        // Con varias respuestas se acepta; un aviso de una sola también usa este botón
        const si = p.locator('.swal-overlay--show-modal .swal-button--confirm, .swal2-confirm');
        await ((await si.count()) ? si : p.locator('.swal-overlay--show-modal .swal-button')).first().click({ timeout: 800 }).catch(() => {});
        await p.waitForTimeout(350);
    }
};
/** Escribe en los campos y avisa el cambio, como al salir de cada uno. */
const poner = async (p, datos) => {
    for (const [k, v] of Object.entries(datos)) {
        if (v === undefined || v === null) continue;
        await p.evaluate(
            ([k, v]) => {
                const e = document.querySelector(/^[#.[]/.test(k) ? k : '#' + k);
                if (!e) throw new Error('No existe el campo ' + k);
                e.disabled = false;
                e.value = v;
                for (const t of ['input', 'keyup', 'change', 'blur', 'focusout']) e.dispatchEvent(new Event(t, { bubbles: true }));
            },
            [k, String(v)],
        );
        await quieto(p);
    }
    // El contrato se vuelve a consultar al salir del campo: hay que salir de él antes de seguir, como hace la persona con el tabulador
    await p.evaluate(() => document.activeElement?.blur?.());
    await quieto(p);
};
/** Guarda: pulsa el botón, acepta las confirmaciones que ponga cada programa y espera la página siguiente. */
const guardar = async (s, boton) => {
    const p = s.p;
    let llego = false;
    const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 12000 }).then(() => (llego = true)).catch(() => 0);
    await p.locator(boton).last().click();
    for (let i = 0; i < 40 && !llego; i++) {
        await p.waitForTimeout(120);
        if (llego) break;
        const paso = p.locator('dialog[open] [data-wc-confirmar], button:has-text("sin foto"):visible').first();
        if (await paso.count().catch(() => 0)) await paso.click({ timeout: 800 }).catch(() => {});
        else if (i > 10 && (await aviso(p))) break;
    }
    if (!llego && !(await aviso(p))) await nav;
    await quieto(p);
    const r = { url: p.url().replace(s.url, ''), aviso: await aviso(p) };
    if (!llego) r.rechazo = r.aviso || limpio(await p.evaluate(() => [...document.querySelectorAll('.parsley-errors-list.filled,.is-invalid,:invalid')].map((e) => e.textContent || e.name || e.id).join(' ')).catch(() => 'sin respuesta'));
    else if (/Whoops|Fatal error|Database Error|A PHP Error|Error\.\.\./.test(await p.content())) r.falla = limpio(await p.innerText('body')).slice(0, 400);
    await cerrar(p);
    return r;
};
const leer = (p, ids) => p.evaluate((ids) => Object.fromEntries(ids.map((i) => [i, (document.getElementById(i)?.value ?? '').trim()])), ids);
const CLIENTE = { telefono: '3001234567', nombres: 'CLIENTE', apellidos: 'COMPARACION', direccion: 'CALLE 1 2-3', email: 'cliente@prueba.local' };
const cliente = async (p, cedula) => {
    await poner(p, { cedula });
    await cerrar(p);
    const hay = await leer(p, Object.keys(CLIENTE));
    for (const [k, v] of Object.entries(CLIENTE)) if (!hay[k] || hay[k] === '0' || (k === 'email' && !/@/.test(hay[k]))) await poner(p, { [k]: v });
    await p.evaluate(() => {
        const c = document.querySelector('#idCiudad');
        if (c && !+c.value) {
            if (![...c.options].some((o) => o.value === '66001')) c.add(new Option('PEREIRA', '66001'));
            c.value = '66001';
        }
    });
};
const avaluador = (p) =>
    p.evaluate(() => {
        const a = document.querySelector('#avaluador');
        a.value = [...a.options].map((o) => o.value).filter((v) => +v > 0).sort((x, y) => x - y)[0];
        a.dispatchEvent(new Event('change', { bubbles: true }));
    });
const articulos = async (p, lista, agregar) => {
    for (let i = 1; i <= lista.length; i++) {
        const a = lista[i - 1];
        if (i > 1) {
            await p.click(agregar);
            await quieto(p);
        }
        await poner(p, { ['grupo' + i]: a.grupo ?? 3 });
        await p.waitForFunction(([i, s]) => [...document.querySelector('#subgrupo' + i).options].some((o) => o.value === s), [i, String(a.subgrupo ?? 47)], { timeout: 6000 });
        await poner(p, { ['subgrupo' + i]: a.subgrupo ?? 47, ['detalle' + i]: a.detalle });
        for (const [k, v] of [['peso', a.peso], ['precioso', a.oro]]) if (v !== undefined && (await p.$(`#${k}${i}`))) await poner(p, { [k + i]: v });
        await poner(p, { ['valor' + i]: a.valor, ...(a.minimo ? { ['valorMinimo' + i]: a.minimo } : {}) });
    }
};
const TIPO = { menor: '', mayor: '_mayores', vehiculo: '_vehiculos' };

const pantallas = {
    async contrato(s, o) {
        const p = s.p;
        await ir(s, 'compras' + TIPO[o.tipo || 'menor']);
        const visto = { numero: (await leer(p, ['numero'])).numero };
        await cliente(p, o.cedula);
        if (o.fecha) await poner(p, { fecha: o.fecha });
        await avaluador(p);
        if (o.tipo === 'vehiculo') {
            await poner(p, { placa: 'ABC123', clase: 'MOTO', marca: 'HONDA', servicio: 'PARTICULAR', modelo: '2020', valor: 'ROJO', linea: 'CB', ciudad: 'PEREIRA', cilindraje: '125', motor: 'MOT1', chasis: 'CHA1', kilometraje: '1000', valor1: o.valor });
        } else await articulos(p, o.articulos, '#Agregar');
        await poner(p, { plazo: o.plazo, porcentaje: o.porcentaje, Observacion_Compra: o.obs || 'COMPARACION' });
        return { visto, ...(await guardar(s, '#guardarContrato')) };
    },
    async consultaContrato(s, o) {
        await poner(s.p, { compra_compra: o.numero });
        await quieto(s.p);
        const v = await leer(s.p, ['cedula', 'fecha', 'vencimiento', 'porcentaje', 'valor', 'original', 'meses', 'renova_paga', 'renova_debe', 'prorrogas', 'sobrecosto', 'retroventa', 'mesesVencidos', 'estado_compra']);
        const a = await aviso(s.p);
        await cerrar(s.p);
        return a ? { ...v, aviso: a } : v;
    },
    async renovacion(s, o) {
        const p = s.p,
            visto = {};
        await ir(s, 'renovacion_compras' + TIPO[o.tipo || 'menor']);
        await p.evaluate(() => document.querySelector('#btnLimpiar')?.click());
        for (const c of o.contratos) {
            if (c.negocio) await poner(p, { negocio_id: c.negocio });
            visto[c.numero] = await pantallas.consultaContrato(s, c);
            await p.fill('#mesesRenovar', String(c.meses));
            await p.click('#btnAgregar');
            await quieto(p);
            const a = await aviso(p);
            if (a) visto[c.numero].agregar = a;
            await cerrar(p);
        }
        if (o.fecha) await poner(p, { fechaProrroga: o.fecha });
        visto.total = (await leer(p, ['Total'])).Total;
        visto.filas = await p.$$eval('#datosRenovacion input[type=hidden]', (e) => e.map((x) => `${x.name}=${x.name.startsWith('valor_') ? Math.round(x.value) : x.value}`).join('&'));
        if (!/numContrato_1/.test(visto.filas)) return { visto, rechazo: 'no se pudo agregar' };
        return { visto, ...(await guardar(s, '.card-footer button[type=submit]:visible')) };
    },
    async retroventa(s, o) {
        const p = s.p,
            visto = {};
        await ir(s, (o.vencida ? 'vencidos_compras' : 'retroventa_compras') + TIPO[o.tipo || 'menor']);
        await p.evaluate(() => document.querySelector('#btnLimpiar')?.click());
        for (const c of o.contratos) {
            visto[c.numero] = await pantallas.consultaContrato(s, c);
            await poner(p, { descuento: c.descuento || 0 });
            if (c.abono) {
                await p.evaluate(() => {
                    const t = document.querySelector('#toggleAbono');
                    if (!t.checked) t.click();
                });
                const a = await aviso(p);
                if (a) visto[c.numero].alternar = a;
                await cerrar(p);
                if (!a) await poner(p, { abono: c.abono });
            }
            await p.click('#btnAgregar');
            await quieto(p);
            const a = await aviso(p);
            if (a) visto[c.numero].agregar = a;
            await cerrar(p);
        }
        if (o.fecha) await poner(p, { fechaRetiro: o.fecha });
        visto.totales = await leer(p, ['sobrecosto_total', 'descuento_total', 'Total']);
        visto.filas = await p.$$eval('#datosRetroventa input[type=hidden]', (e) => e.map((x) => `${x.name}=${x.value}`).join('&'));
        if (!/numContrato_1/.test(visto.filas)) return { visto, rechazo: 'no se pudo agregar' };
        return { visto, ...(await guardar(s, '.card-footer button[type=submit]:visible')) };
    },
    async almacen(s, o) {
        const p = s.p;
        await ir(s, 'compras_almacen' + TIPO[o.tipo || 'menor']);
        const visto = await leer(p, ['numero']);
        if (o.fecha) await poner(p, { fecha: o.fecha });
        await avaluador(p);
        await articulos(p, o.articulos, '#AgregarArticuloAlmacen');
        Object.assign(visto, await leer(p, ['valor', 'venta']));
        return { visto, ...(await guardar(s, 'form button[type=submit]:visible')) };
    },
    async venta(s, o) {
        const p = s.p,
            visto = {};
        await ir(s, 'venta_compras_almacen' + TIPO[o.tipo || 'menor']);
        await p.evaluate(() => document.querySelector('#btnLimpiar')?.click());
        await cliente(p, o.cedula);
        for (const c of o.compras) {
            await poner(p, { compra_compra: c.numero });
            await cerrar(p);
            visto[c.numero] = await leer(p, ['valor', 'venta', 'estado_compra', 'iva_compra', 'valorMinVentaAdmin', 'valorOcultoMinimo']);
            await poner(p, { valor_venta: c.valor });
            await p.locator('#btnAgregar, #btnAgregarMayor').first().click();
            await quieto(p);
            const a = await aviso(p);
            if (a) visto[c.numero].agregar = a;
            await cerrar(p);
        }
        if (o.fecha) await poner(p, { fechaVenta: o.fecha });
        visto.totales = await leer(p, ['total_utilidad', 'total_iva', 'Total']);
        return { visto, ...(await guardar(s, '.card-footer button[type=submit]:visible')) };
    },
    async separado(s, o) {
        const p = s.p;
        await ir(s, 'separar_compras_almacen' + TIPO[o.tipo || 'menor']);
        await poner(p, { compra_compra: o.numero });
        await cerrar(p);
        const visto = await leer(p, ['valor', 'venta', 'estado_compra', 'numeroSeparado']);
        await cliente(p, o.cedula);
        await poner(p, { valorSeparado: o.valor });
        await cerrar(p);
        await poner(p, { Total: o.abono, ...(o.limite ? { fechaLimite: o.limite } : {}), '[name=observacionSeparado]': 'COMPARACION' });
        visto.saldo = (await leer(p, ['totalSaldo'])).totalSaldo;
        return { visto, ...(await guardar(s, '.card-footer button[type=submit]:visible')) };
    },
    async abono(s, o) {
        const p = s.p;
        await ir(s, 'abonar_compras_almacen' + TIPO[o.tipo || 'menor']);
        await poner(p, { compra_compra: o.numero });
        await cerrar(p);
        await poner(p, { Total: o.valor });
        const visto = await leer(p, ['valor', 'venta', 'estado_compra', 'numeroAbono', 'totalPagado', 'totalSaldo']);
        await cerrar(p);
        return { visto, ...(await guardar(s, '.card-footer button[type=submit]:visible')) };
    },
    /** Cancelar un separado: quien = 1 lo pide el cliente, 2 lo hace el negocio. */
    async cancelarSeparado(s, o) {
        const p = s.p;
        await ir(s, 'consulta_compras_almacen' + TIPO[o.tipo || 'menor']);
        await poner(p, { compra_compra: o.numero });
        await cerrar(p);
        await p.locator('#btnCancelar').click({ timeout: 4000 });
        await p.waitForSelector('.swal-overlay--show-modal .swal-button', { timeout: 4000 });
        await p.locator(`.swal-button--${o.quien === 2 ? 'denegar' : 'confirmar'}`).click();
        await p.waitForTimeout(500);
        await quieto(p);
        const r = { visto: {}, aviso: await aviso(p) };
        await cerrar(p);
        return r;
    },
    /** clase: ingresos, egresos o movimientos_m (con tipo 1 entrada, -1 salida). */
    async movimiento(s, o) {
        const p = s.p;
        await ir(s, o.clase);
        if (o.clase === 'movimientos_m') {
            await poner(p, { idMovimiento: o.tipo });
            await p.waitForTimeout(200);
        }
        const campo = o.clase === 'movimientos_m' ? 'conceptosMovimientos' : 'concepto_movimiento';
        const visto = { ...(await leer(p, ['numero'])), conceptos: await p.$$eval(`#${campo} option`, (e) => e.map((x) => x.value).filter(Boolean).sort((a, b) => a - b).join()) };
        await cliente(p, o.cedula);
        await poner(p, { [campo]: o.concepto, '[name=obs]': o.obs || 'COMPARACION', valor: o.valor, ...(o.fecha ? { fechaMovimiento: o.fecha } : {}) });
        return { visto, ...(await guardar(s, '.card-footer button[type=submit]:visible')) };
    },
    async anular(s, o) {
        const p = s.p;
        await ir(s, 'anular');
        await p.evaluate((c) => document.querySelector('input#' + c).click(), o.clase);
        await quieto(p);
        await p.evaluate((t) => {
            const e = document.querySelector('#tipoOperacion');
            e.value = t;
            e.dispatchEvent(new Event('change', { bubbles: true }));
        }, String(o.tipo));
        if (o.resolucion) await poner(p, { resolucion: o.resolucion });
        await p.fill('#numeroAnulado', String(o.numero));
        await p.evaluate(() => mostrarDatosOperacion());
        await quieto(p);
        await p.waitForTimeout(500);
        const a = await aviso(p);
        if (a) {
            await cerrar(p);
            return { visto: {}, rechazo: a };
        }
        const visto = await leer(p, ['operacionFecha', 'operacionValor', 'operacionClase', 'operacionID']);
        await p.fill('#modalAnular textarea[name=observacion]', 'PRUEBA DE COMPARACION');
        return { visto, ...(await guardar(s, '#modalAnular button[type=submit]')) };
    },
    async sede(s, n) {
        await ir(s, 'compras');
        await s.p.evaluate((n) => $.post(base_url('cambiar_negocio'), { negocio: n }).then(() => 1, () => 1), String(n));
        await ir(s, 'compras');
    },
};
module.exports = { abrir, ir, quieto, limpio, ...pantallas };
