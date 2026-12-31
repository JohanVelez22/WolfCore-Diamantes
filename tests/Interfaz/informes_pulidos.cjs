/**
 * WCD-QA-026: aspecto de los informes con el diseño nuevo.
 *
 *  Genera los informes de caja, inventario y usuarios del último semestre y comprueba en cada uno: encabezado centrado, título sin repetir,
 *  número de registros sin contar los totales, aviso cuando no hay datos y que «Acumulado por Fechas» sume lo mismo que «Acumulado».
 *
 *   node tests/Interfaz/informes_pulidos.cjs      solo lee
 */
const { abrir, B } = require('./laboratorio.cjs');
const dia = (n) => new Date(Date.now() - 5 * 36e5 - n * 864e5).toISOString().slice(0, 10);
const rango = { fechaDesde: dia(183), fechaHasta: dia(0) };
const caja = (cajaDiaria, mas = {}) => ['operaciones_diarias', 'informe_caja', { tipoInforme: '1', cajaDiaria, ...rango, ...mas }];
const inventario = (ruta, mas = {}) => [ruta, 'inventario_detallado', { opcionInventario: 'todo', ...mas }];
const INFORMES = {
    'Caja detallada de hoy': caja('detallada', { fechaDesde: dia(0) }),
    'Caja detallada sin datos': caja('detallada', { fechaDesde: dia(3650) }),
    'Caja acumulada': caja('acumulado'),
    'Caja por fechas': caja('acumuladoFechas'),
    'Caja por gramo': caja('detalladoGramo'),
    ...Object.fromEntries(['Renovaciones', 'Retroventas', 'Ventas', 'Recibidos', 'Ingresos', 'Egresos'].map((n, i) => [n, caja('cajaOperaciones', { operacionTipo: String(i + 1) })])),
    'Inventario con restricción': inventario('inventario_con_restriccion'),
    'Inventario global': inventario('inventario_con_restriccion', { informeGlobal: '3' }),
    'Inventario de almacén': inventario('inventario_directa', { estadoArticulos: '3' }),
    'Acumulado por usuario': ['acumulado_usuario', 'informe_usuarios', { propio: '0', ...rango }],
};
(async () => {
    const s = await abrir({ nueva: true, alto: 860 });
    const p = s.p;
    let malas = 0;
    const totales = {};
    for (const [nombre, [ruta, accion, datos]] of Object.entries(INFORMES)) {
        await p.goto(B + ruta, { waitUntil: 'load' });
        await Promise.all([
            p.waitForNavigation({ waitUntil: 'load', timeout: Number(process.env.ESPERA_MS) || 40000 }),
            p.evaluate(
                ([a, d]) => {
                    const f = [...document.querySelectorAll('.content-wrapper form')].find((x) => x.action.endsWith('/' + a));
                    for (const e of f.elements) {
                        if (!(e.name in d)) continue;
                        e.disabled = false;
                        if (/radio|checkbox/.test(e.type)) e.checked = e.value === d[e.name];
                        else e.value = d[e.name];
                    }
                    HTMLFormElement.prototype.submit.call(f);
                },
                [accion, datos],
            ),
        ]);
        await p.waitForSelector('.wc-informe', { timeout: Number(process.env.ESPERA_MS) || 8000 }).catch(() => {});
        await p.waitForTimeout(300);
        const r = await p.evaluate(() => {
            const f = [],
                m = document.querySelector('.wc-membrete'),
                w = document.querySelector('.wc-informe'),
                ve = (e) => e && e.getClientRects().length > 0;
            if (!m) f.push('sin encabezado');
            if (!w) return { f: [...f, 'tabla sin ordenar'], total: '' };
            const c = m.getBoundingClientRect(),
                n = document.querySelector('.wc-m-nombre').getBoundingClientRect();
            if (Math.abs((c.left + c.right) / 2 - (n.left + n.right) / 2) > 2) f.push('nombre descentrado');
            if ([...document.querySelectorAll('caption')].some(ve)) f.push('título repetido bajo la tabla');
            const filas = [...w.querySelectorAll('tbody tr')].filter(ve),
                datos = filas.filter((t) => !/wc-(resumen|grupo)/.test(t.className)),
                info = w.querySelector('.dataTables_info').textContent.trim();
            if (datos.length ? parseInt(info.replace(/^.* de /, ''), 10) < datos.length || !/registro/.test(info) : !ve(w.querySelector('.wc-vacio'))) f.push(`conteo: ${datos.length} filas y dice «${info}»`);
            if (!w.classList.contains('wc-una-pagina') ? 0 : datos.length && parseInt(info, 10) !== datos.length) f.push(`conteo: ${datos.length} filas y dice «${info}»`);
            const suelta = datos.find((t) => /^\s*[^\d\s][^:]*:\s*\d*\s*$/.test([...t.cells].map((x) => x.innerText.trim()).find(Boolean) || ''));
            if (suelta) f.push('total contado como registro: ' + suelta.innerText.replace(/\s+/g, ' '));
            if (filas.some((t) => ![...t.cells].some((x) => x.innerText.trim()))) f.push('fila vacía');
            if (/\d{4}-\d\d-\d\d/.test(w.innerText)) f.push('fecha con otro formato');
            if (document.documentElement.scrollWidth > innerWidth + 1) f.push('la página se desborda');
            // El total general está en la última página de la tabla, que con mucho movimiento no es la que se ve
            const todas = jQuery(w.querySelector('table.dataTable[id]')).DataTable().rows().nodes().toArray();
            return { f, total: (todas.filter((t) => /wc-resumen/.test(t.className)).pop()?.textContent.match(/\$ [\d.]+/g) || []).join(' ') };
        });
        totales[nombre] = r.total;
        if (r.f.length) malas++;
        console.log((r.f.length ? 'FALLA ' : 'OK    ') + nombre + (r.f.length ? ': ' + r.f.join('; ') : ''));
    }
    const igual = totales['Caja acumulada'] === totales['Caja por fechas'];
    if (!igual) malas++;
    console.log(`${igual ? 'OK   ' : 'FALLA'} «Acumulado» y «Acumulado por Fechas» suman igual: ${totales['Caja acumulada']} | ${totales['Caja por fechas']}`);
    const e = s.err.filter((x) => !/Failed to load|favicon|TUNNEL|facebook/.test(x));
    if (e.length) malas++;
    console.log((e.length ? 'FALLA ' : 'OK    ') + 'sin errores de la página ' + e.join(' | ').slice(0, 300));
    console.log(malas ? malas + ' FALLAS' : 'TODO OK');
    await s.b.close();
    process.exit(malas ? 1 : 0);
})();
