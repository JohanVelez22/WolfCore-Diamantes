/**
 * WCD-QA-034: calendarios centrados bajo su campo y dentro de la pantalla, y una sola escritura de fechas, dinero y botones.
 *
 *   node tests/Interfaz/calendarios.cjs      Solo lee: no envía formularios.
 */
const { abrir, B } = require('./laboratorio.cjs');
let malas = 0;
const ver = (que, bien, dato = '') => {
    if (!bien) malas++;
    console.log(`${bien ? 'bien ' : 'FALLA'} ${que}${bien ? '' : ' → ' + dato}`);
};
/** Panel abierto y recuadro de su campo; en el celular .dl-cal es una hoja de lado a lado. */
const medir = (campo) => {
    const panel = [...document.querySelectorAll('.datepicker-dropdown, .dl-cal, .daterangepicker')].find((e) => e.offsetWidth);
    if (!panel) return null;
    const e = document.querySelector(campo),
        g = e.closest('.input-group'),
        c = (g && g.querySelectorAll('input:not([type=hidden])').length === 1 ? g : e).getBoundingClientRect(),
        p = panel.getBoundingClientRect(),
        W = document.documentElement.clientWidth,
        ideal = Math.max(8, Math.min(c.left + (c.width - p.width) / 2, W - p.width - 8)),
        semana = [...panel.querySelectorAll('tbody tr:first-child td')].slice(0, 7).map((d) => d.offsetWidth);
    return { corrido: Math.round(Math.abs(p.left - ideal)), dentro: p.left >= 0 && p.right <= W, parejas: Math.max(0, ...semana) - Math.min(...semana, 999) <= 1 || !semana.length, izquierda: p.left, derecha: p.right };
};
(async () => {
    const i = await abrir({}),
        sesion = await i.c.storageState();
    for (const [ancho, alto] of [[1366, 768], [768, 1024], [390, 844]]) {
        const c = await i.b.newContext({ storageState: sesion, viewport: { width: ancho, height: alto } });
        const p = await c.newPage();
        for (const [ruta, campo] of [['dashboard', '#datetimepicker'], ['ingresos', 'input.dl-fecha'], ['flujo_caja', 'input.dl-fecha'], ['negocio', '#fecha_sobrecostos']]) {
            await p.goto(B + ruta);
            await p.waitForTimeout(700);
            await p.locator(campo).first().click();
            await p.waitForTimeout(400);
            const m = await p.evaluate(medir, campo);
            ver(`${ancho} ${ruta}: centrado y dentro`, m && m.corrido <= 2 && m.dentro && m.parejas, JSON.stringify(m));
        }
        await c.close();
    }
    const p = i.p;
    const crudos = () => p.evaluate(() => (document.querySelector('.content-wrapper').innerText.match(/\b\d{4}-\d\d-\d\d\b|\$\d|\$\s*-\d/g) || []).slice(0, 3).join(' '));
    for (const ruta of ['dashboard', 'flujo_caja', 'prevencimientos', 'eventos', 'centro_remates', 'remates_informes']) {
        await p.goto(B + ruta);
        await p.waitForTimeout(1200);
        const c = await crudos();
        ver(`${ruta}: fechas día/mes/año y dinero con el mismo formato`, !c, c);
    }
    await p.goto(B + 'avaluadores');
    await p.waitForTimeout(900);
    const fecha = await p.locator('.dataTables_wrapper tbody tr:first-child td').filter({ hasText: /^\d\d\/\d\d\/\d{4}$/ }).first().innerText();
    await p.fill('.dataTables_filter input', fecha);
    await p.waitForTimeout(500);
    ver('la tabla se puede buscar con la fecha como se ve', (await p.locator('.dataTables_wrapper tbody td.dataTables_empty').count()) === 0, fecha);
    for (const [ruta, clase] of [['operaciones_diarias', 'btn-primary'], ['abonar_compras_almacen', 'btn-success']]) {
        await p.goto(B + ruta);
        await p.waitForTimeout(700);
        const b = await p.$$eval('.card-footer[class*="bg-"] .btn', (l) => l.filter((e) => e.offsetWidth).map((e) => ({ x: e.getBoundingClientRect().left, t: e.innerText.trim(), c: e.className })).sort((x, y) => x.x - y.x));
        ver(`${ruta}: salir a la izquierda y la acción al final, con su color`, /^(Cancelar|Limpiar)$/.test(b[0].t) && b[b.length - 1].c.includes(clase), JSON.stringify(b));
    }
    ver('sin errores de JavaScript', !i.err.filter((e) => e.startsWith('JS')).length, i.err.join(' | '));
    await i.b.close();
    console.log(malas ? `${malas} fallas` : 'Todo bien');
    process.exit(malas ? 1 : 0);
})();
