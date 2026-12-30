/**
 * WCD-UX-014: el botón Quitar se ve entero y se puede pulsar en Contratos, Renovaciones y Retroventa, de 320 a 1920 px,
 * con letra normal y extragrande y zoom de 200 %. También revisa importes cortados, desplazamiento de lado y acciones
 * tapadas. No guarda nada: los contratos de la lista son ficticios y viven en sessionStorage.
 *
 *   node tests/Interfaz/boton_quitar.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/boton_quitar.cjs   diseño de siempre
 *   SOLO=320,1366   FOTOS=/carpeta   ESC=2          anchos, capturas y su escala
 */
const { abrir, B } = require('./laboratorio.cjs');
const fs = require('fs');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS;
if (dir) fs.mkdirSync(dir, { recursive: true });
const medir = (sel) => {
    const bot = [...document.querySelectorAll(sel)],
        r = { n: bot.length, mal: [], importes: [] };
    bot.forEach((b, i) => {
        b.scrollIntoView({ block: 'center', inline: 'nearest' });
        const q = b.getBoundingClientRect();
        const f = [];
        if (q.width < 44 || q.height < 44) f.push(`chico ${Math.round(q.width)}x${Math.round(q.height)}`);
        const W = document.documentElement.clientWidth;
        if (q.left < 0 || q.right > W + 0.5) f.push(`fuera de pantalla ${Math.round(q.right)}/${W}`);
        for (let a = b.parentElement; a && a !== document.body; a = a.parentElement) {
            const c = getComputedStyle(a),
                z = a.getBoundingClientRect();
            if (c.overflowX !== 'visible' && (q.right > z.right + 0.5 || q.left < z.left - 0.5)) {
                f.push(`recortado a la derecha por ${a.className.toString().slice(0, 30) || a.tagName} ${Math.round(q.right - z.right)}px`);
                break;
            }
            if (c.overflowY !== 'visible' && q.bottom > z.bottom + 0.5) {
                f.push(`recortado abajo por ${a.className.toString().slice(0, 30) || a.tagName}`);
                break;
            }
        }
        const td = b.closest('td').getBoundingClientRect(),
            tr = b.closest('tr').getBoundingClientRect();
        if (q.right > tr.right + 0.5 || q.left < td.left - 0.5) f.push(`se sale de su fila ${Math.round(q.right - tr.right)}px`);
        if (b.scrollWidth > b.clientWidth + 1 || b.scrollHeight > b.clientHeight + 1) f.push('texto cortado dentro del botón');
        const m = 4;
        for (const [x, y] of [
            [q.left + m, q.top + m],
            [q.right - m, q.top + m],
            [q.left + m, q.bottom - m],
            [q.right - m, q.bottom - m],
            [(q.left + q.right) / 2, (q.top + q.bottom) / 2],
        ]) {
            const e = document.elementFromPoint(x, y);
            if (!e || !(e === b || b.contains(e))) {
                f.push('tapado por ' + (e ? (e.id || e.className || e.tagName).toString().slice(0, 30) : 'nada'));
                break;
            }
        }
        if (f.length) r.mal.push(`#${i + 1} ${f.join('; ')}`);
    });
    document.querySelectorAll('#tablaArticulos input,#Total,#datosRenovacion td,#datosRetroventa td').forEach((e) => {
        if (e.scrollWidth > e.clientWidth + 1 && !/Detalle/.test(e.name || ''))
            r.importes.push((e.name || e.id || e.textContent.trim()).slice(0, 24));
    });
    {
        const t = document.querySelector(sel);
        for (let a = t && t.closest('table').parentElement; a && !a.classList.contains('wrapper') && a !== document.body; a = a.parentElement)
            if (a.scrollWidth > a.clientWidth + 1 && getComputedStyle(a).overflowX !== 'visible') {
                r.mal.push('la lista se desplaza de lado ' + (a.scrollWidth - a.clientWidth) + 'px en ' + a.className.toString().slice(0, 30));
                break;
            }
    }
    window.scrollTo(0, document.documentElement.scrollHeight);
    document.querySelectorAll('.card-footer .dl-acciones > button').forEach((b) => {
        const q = b.getBoundingClientRect();
        if (!q.width || b.disabled) return;
        for (const [x, y] of [
            [q.left + 6, q.top + 6],
            [q.right - 6, q.top + 6],
            [q.right - 6, q.bottom - 6],
        ]) {
            if (y < 0 || y > innerHeight) continue;
            const e = document.elementFromPoint(x, y);
            if (!e || !b.contains(e)) {
                r.mal.push(
                    'acción «' +
                        b.textContent.trim().slice(0, 20) +
                        '» tapada por ' +
                        (e ? (e.id || e.className || e.tagName).toString().slice(0, 30) : 'nada'),
                );
                break;
            }
        }
    });
    r.ancho = document.documentElement.scrollWidth - document.documentElement.clientWidth;
    return r;
};
(async () => {
    const s = await abrir({ nueva, escala: +process.env.ESC || 1 });
    const p = s.p;
    let malos = 0,
        total = 0;
    const casos = [];
    const solo = process.env.SOLO;
    for (const w of [320, 390, 768, 1024, 1366, 1920]) for (const l of ['normal', 'extragrande']) casos.push([w, l, 1]);
    for (const w of [1366, 1920]) for (const l of ['normal', 'extragrande']) casos.push([w, l, 2]);
    for (const l of ['normal', 'extragrande']) casos.push([640, l, 2]);
    for (const [w, letra, zoom] of casos) {
        if (!nueva && letra !== 'normal') continue;
        if (solo && !solo.split(',').includes(String(w))) continue;
        await p.setViewportSize({ width: Math.round(w / zoom), height: 900 });
        await p.evaluate((l) => localStorage.setItem('wc-pref', JSON.stringify({ letra: l })), letra);
        for (const [mod, url, sel] of [
            ['contratos', 'compras', '#EliminarFila'],
            ['renovaciones', 'renovacion_compras', '#datosRenovacion .btnEliminarFila'],
            ['retroventa', 'retroventa_compras', '#datosRetroventa .btnEliminarFila'],
        ]) {
            if (mod !== 'contratos') {
                await p.goto(B + url, { waitUntil: 'networkidle' });
                await p.evaluate(() => {
                    const f = [];
                    for (let i = 1; i <= 4; i++)
                        f.push({
                            item: i,
                            cliente: '990',
                            idContrato: 900 + i,
                            contrato: 10000000 + i,
                            meses: i * 3,
                            vencimiento: new Date(2027, i, 28),
                            valor: 12345678 * i,
                            abono: i == 2 ? 1500000 : 0,
                            valorCompra: '12,345,678',
                            sobrecosto: '3,703,703',
                            descuento: 0,
                            retiro: 16049381,
                        });
                    for (const k of ['renovacionCompra', 'retroventaCompra']) sessionStorage.setItem(k, JSON.stringify(f));
                });
            }
            await p.goto(B + url, { waitUntil: 'networkidle' });
            if (mod === 'contratos') {
                for (let i = 0; i < 3; i++) {
                    await p.evaluate(() => agregarArticulo());
                    await p.waitForTimeout(250);
                }
                await p.waitForTimeout(500);
                await p.evaluate(() =>
                    document.querySelectorAll('#tablaArticulos tbody tr').forEach((t, i) => {
                        t.querySelector('[name^=Detalle]').value =
                            'CADENA ORO 18K NACIONAL TEJIDO CARTIER 60 CM CON DIJE GRABADO Y BROCHE DE SEGURIDAD';
                        t.querySelector('[name^=Valor]').value = '12,345,678';
                        t.querySelectorAll('[name^=Peso],[name^=Precioso]').forEach((e) => (e.value = '1234.56'));
                    }),
                );
            }
            await p.waitForTimeout(350);
            // Los contratos de la lista son ficticios: la pantalla avisa que no los encuentra
            for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
            await p.waitForTimeout(350);
            const r = await p.evaluate(medir, sel);
            total++;
            const mal = r.n === 0 || r.mal.length || r.importes.length || r.ancho > 1;
            if (mal) malos++;
            console.log(
                `${mal ? 'MAL' : 'ok '} ${mod} ${w}px ${letra} zoom ${zoom * 100}%  botones ${r.n} ${r.ancho > 1 ? 'desborde ' + r.ancho + 'px' : ''} ${r.mal.slice(0, 2).join(' | ')}${r.importes.length ? ' cortado: ' + [...new Set(r.importes)].slice(0, 4).join(',') : ''}`,
            );
            if (process.env.FOTOS) {
                await p
                    .addStyleTag({
                        content:
                            '.topnavbar-wrapper,header,.skip-link,a[href^="#contenido"],.wc-ai-boton,.wc-barra-movil{visibility:hidden!important}',
                    })
                    .catch(() => {});
                await p.evaluate(() => {
                    document.activeElement.blur();
                    [...document.querySelectorAll('a,button')]
                        .filter((e) => /Saltar al contenido/.test(e.textContent))
                        .forEach((e) => (e.style.display = 'none'));
                });
                const t = await p.$(
                    mod === 'contratos' ? '#tablaArticulos' : mod === 'renovaciones' ? 'table:has(#datosRenovacion)' : 'table:has(#datosRetroventa)',
                );
                if (t) {
                    await t.scrollIntoViewIfNeeded();
                    const q = await t.boundingBox();
                    const W = p.viewportSize().width;
                    await p
                        .screenshot({
                            path: `${dir}/${mod}-${w}-${letra}-${zoom}.png`,
                            fullPage: true,
                            clip: {
                                x: 0,
                                y: Math.max(0, q.y + (await p.evaluate(() => scrollY)) - 40),
                                width: W,
                                height: Math.min(900, q.height + 80),
                            },
                        })
                        .catch(() => {});
                }
            }
        }
    }
    console.log(`${malos} de ${total} con fallas`, s.err.slice(0, 3));
    await s.b.close();
    process.exit(malos ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 600));
    process.exit(1);
});
