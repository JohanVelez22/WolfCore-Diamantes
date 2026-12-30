/**
 * WCD-QA-022: ventanas de Contratos y Renovaciones con nombres largos e importes de varios millones.
 *
 *  Abre la confirmación del contrato, la de la renovación, la de anular y un aviso de error, y en cada tamaño y aumento comprueba que la ventana
 *  queda dentro de la pantalla, que nada se corta de lado, que los importes no se parten y que sus botones se ven o se alcanzan bajando.
 *
 *   node tests/Interfaz/ventanas.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/ventanas.cjs   diseño de siempre (no tiene las dos confirmaciones)
 *   FOTOS=/carpeta
 *
 * No confirma nada. Crea un cliente y un contrato ficticios: solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS;
let malas = 0,
    vistas = 0;
if (dir) fs.mkdirSync(dir, { recursive: true });
const TAMANOS = [
    [360, 800],
    [390, 844],
    [768, 1024],
    [1366, 768],
    [1440, 900],
    [1536, 864],
    [1920, 1080],
];
const VISTAS = TAMANOS.flatMap(([w, h]) => (w < 1000 ? [1] : [1, 1.25, 1.5, 2]).map((z) => [w, h, z]));
const VENTANA = 'dialog[open], .swal-overlay--show-modal .swal-modal, .modal.show .modal-content';
const medir = (sel) => {
    const v = [...document.querySelectorAll(sel)].pop(),
        f = [];
    if (!v) return ['no hay ventana'];
    const W = document.documentElement.clientWidth,
        H = innerHeight,
        m = v.getBoundingClientRect();
    const nombre = (e) => (e.innerText || e.value || e.className).toString().trim().replace(/\s+/g, ' ').slice(0, 40);
    if (m.left < -0.5 || m.right > W + 0.5) f.push(`la ventana se sale de lado (${Math.round(m.left)} a ${Math.round(m.right)} de ${W})`);
    const baja = [v, ...v.querySelectorAll('*')].some((e) => /auto|scroll/.test(getComputedStyle(e).overflowY) && e.scrollHeight > e.clientHeight + 1);
    const fondo = v.closest('.modal, .swal-overlay');
    if ((m.top < -0.5 || m.bottom > H + 0.5) && !baja && !(fondo && /auto|scroll/.test(getComputedStyle(fondo).overflowY))) f.push(`no cabe de alto y no se puede bajar (${Math.round(m.top)} a ${Math.round(m.bottom)} de ${H})`);
    for (const e of v.querySelectorAll('button, a.btn, input:not([type=hidden]), select, textarea, h2, h3, h4, dt, dd, th, td, strong, p, li, label, .swal-title, .swal-text')) {
        const c = getComputedStyle(e);
        if (!e.getClientRects().length || c.visibility === 'hidden') continue;
        if (/^(BUTTON|A)$/.test(e.tagName)) e.scrollIntoView({ block: 'nearest' });
        const q = e.getBoundingClientRect();
        if (q.width < 2) continue;
        if (q.left < m.left - 1 || q.right > m.right + 1) f.push(`«${nombre(e)}» se sale de la ventana ${Math.round(Math.max(m.left - q.left, q.right - m.right))}px`);
        if (e.scrollWidth > e.clientWidth + 1 && c.display !== 'inline' && c.overflowX !== 'visible') f.push(`«${nombre(e)}» cortado ${e.scrollWidth - e.clientWidth}px`);
        if (/^(BUTTON|A)$/.test(e.tagName)) {
            if (q.top < -0.5 || q.bottom > H + 0.5) f.push(`el botón «${nombre(e)}» no se alcanza`);
            const t = document.elementFromPoint((q.left + q.right) / 2, (q.top + q.bottom) / 2);
            if (t && !e.contains(t) && !t.contains(e)) f.push(`el botón «${nombre(e)}» está tapado`);
        }
        // Un importe partido en dos renglones se lee mal
        for (const n of e.childNodes) {
            if (n.nodeType !== 3) continue;
            for (const x of n.data.matchAll(/\$ ?[\d.]+/g)) {
                const r = document.createRange();
                r.setStart(n, x.index);
                r.setEnd(n, x.index + x[0].length);
                if (new Set([...r.getClientRects()].map((k) => Math.round(k.top))).size > 1) f.push(`el importe ${x[0]} se parte en dos renglones`);
            }
        }
        if (parseFloat(c.fontSize) < 13 && nombre(e)) f.push(`«${nombre(e)}» con letra de ${c.fontSize}`);
    }
    return [...new Set(f)];
};
(async () => {
    const s = await abrir({ nueva });
    const p = s.p;
    const revisar = async (que) => {
        const peor = [];
        for (const [w, h, z] of VISTAS) {
            await p.setViewportSize({ width: Math.round(w / z), height: Math.round(h / z) });
            await p.waitForTimeout(250);
            const f = await p.evaluate(medir, VENTANA);
            vistas++;
            if (f.length) {
                malas++;
                peor.push(`${w}x${h} al ${z * 100} %: ${f.slice(0, 4).join('; ')}`);
            }
            if (dir && (f.length || [360, 1366].includes(w))) await p.screenshot({ path: `${dir}/${que.replace(/[^\wáéíóú]+/g, '-')}-${w}x${h}-${z * 100}.png` });
        }
        await p.setViewportSize({ width: 1366, height: 768 });
        console.log((peor.length ? 'FALLA ' : 'OK    ') + `${que}: ${VISTAS.length} vistas` + peor.map((x) => '\n        ' + x).join(''));
    };
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click({ timeout: 800 }).catch(() => {});
        await p.waitForTimeout(400);
    };
    const [usuario, sede] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const ced = '99018' + String(Date.now()).slice(-6),
        NOMBRES = 'MARIA DE LOS ANGELES FERNANDA',
        APELLIDOS = 'VILLAVICENCIO ECHEVERRY DE CASTAÑEDA';
    // 1. Confirmar un contrato de diez artículos por $48.888.880
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await p.fill('#cedula', ced);
    await p.press('#cedula', 'Tab');
    await p.waitForTimeout(900);
    await cerrar();
    for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: NOMBRES, apellidos: APELLIDOS, direccion: 'CALLE 1', email: 'cliente@prueba.local' })) await p.fill('#' + k, v);
    // Sin artículos: el aviso
    await p.locator('#tablaArticulos [id=EliminarFila]').first().click();
    await p.waitForTimeout(400);
    await p.click('#guardarContrato');
    await p.waitForSelector('.swal-overlay--show-modal', { timeout: 5000 });
    await revisar('aviso de contrato sin artículos');
    await cerrar();
    if (nueva) {
        await p.evaluate(() => {
            $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
            if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
        });
        const filas = p.locator('#tablaArticulos > tbody > tr');
        for (let i = 0; i < 10; i++) {
            const c = (n) => filas.nth(i).locator(`[name^="${n}"]`);
            await p.click('#Agregar');
            await p.waitForTimeout(400);
            await c('Grupo_Articulo').selectOption(i % 2 ? '1' : '3');
            await p.waitForFunction(() => !window.jQuery.active);
            await c('Subgrupo_Articulo').evaluate((e) => {
                e.value = e.options[1].value;
                for (const t of ['change', 'focusout']) e.dispatchEvent(new Event(t, { bubbles: true }));
            });
            await c('Detalle_Articulo').fill('CADENA ORO 18K NACIONAL TEJIDO CARTIER 60 CM CON DIJE GRABADO Y BROCHE DE SEGURIDAD');
            for (const n of ['Precioso_Oro', 'Peso_Articulo']) if (await c(n).isEnabled()) await c(n).fill('5.5');
            await c('Valor_Articulo').fill('4888888');
        }
        await p.click('#guardarContrato');
        await p.waitForSelector('dialog[open]', { timeout: 8000 });
        await revisar('confirmar contrato');
        await p.locator('dialog[open] button').first().click();
        await p.waitForTimeout(300);
    }
    // 2. Un contrato de $48.888.880 que debe tres meses
    const persona = sql(`insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('1${ced}','${NOMBRES}','${APELLIDOS}',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`).split('\n')[0];
    const numero = sql(`select greatest(max(compra_compra), 10000600)+1 from dipei.compra where fk_negocio=${sede} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || '10000601';
    const id = sql(`select dipei.fn_compra_nueva(${persona},${sede},${usuario},(select min(avaluador_id) from dipei.avaluador where fk_negocio=${sede} and avaluador_estado),${numero},1,(current_date - interval '85 days')::date,4,48888880,10,'PRUEBA VENTANAS','47',1,null,false,0)`);
    sql(`insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,48888880,48888880,true,48888880)`);
    if (nueva) {
        await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
        await p.fill('#rnTexto', numero);
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`, { timeout: 12000 });
        await p.locator('.rn-mes:has-text("Pagar 3 meses")').first().click();
        await p.waitForTimeout(600);
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        await p.waitForSelector('dialog[open]', { timeout: 8000 });
        await revisar('confirmar renovación');
        await p.locator('dialog[open] button').first().click();
    }
    // 3. Anular una renovación de $14.666.664 y un número que no existe
    sql(`select dipei.fn_prorroga_nueva(${id},${sede},${usuario},current_date,14666664,3,0,0,null,null)`);
    const [factura, resolucion] = sql(`select f.factura_factura||'|'||f.fk_resolucion from dipei.prorroga p join dipei.factura f on f.factura_id=p.fk_factura where p.fk_compra=${id}`).split('|');
    const consultar = async (n) => {
        await p.goto(B + 'anular', { waitUntil: 'networkidle' });
        await p.locator('label:has(#renovacion)').click();
        await p.selectOption('#tipoOperacion', '1');
        await p.selectOption('#resolucion', resolucion);
        await p.fill('#numeroAnulado', n);
        await p.click('button:has-text("Información")');
        await p.waitForSelector('.swal-overlay--show-modal .swal-modal, #modalAnular.show', { timeout: 10000 });
        await p.waitForTimeout(600);
    };
    await consultar(factura);
    await revisar('anular renovación');
    await consultar('999999999');
    await revisar('aviso de número que no existe');
    const errores = s.err.filter((x) => !/Failed to load resource|favicon/.test(x));
    if (errores.length) malas++;
    console.log((errores.length ? 'FALLA ' : 'OK    ') + 'sin errores de JavaScript ni del servidor ' + errores.join(' | ').slice(0, 400));
    console.log(malas ? `${malas} fallas` : `TODO CUMPLE, ${vistas} vistas`);
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 700));
    process.exit(1);
});
