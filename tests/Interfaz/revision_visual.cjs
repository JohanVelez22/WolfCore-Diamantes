/**
 * WCD-UX-016: revisión de todos los componentes de Contratos, Renovaciones y Remates (también Retroventa, consulta y modificación).
 * En cada tamaño, zoom, tamaño de letra y estado del menú comprueba, componente por componente, que esté dentro de la
 * pantalla, sin recortes, con su texto completo, sin nada encima y con un alto cómodo para pulsar. No guarda nada.
 *
 *   node tests/Interfaz/revision_visual.cjs
 *   ACTUAL=1   diseño de siempre      PANTALLA=compras,renovacion_compras   SOLO=320x568   FOTOS=/carpeta   DETALLE=1   ESTADO=contrato
 *   TEMA=oscuro   CONTRASTE=alto   AXE=/ruta/axe.min.js (reglas WCAG 2.2 A y AA, en 390 y 1366 px)
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS;
if (dir) fs.mkdirSync(dir, { recursive: true });
const axe = process.env.AXE ? fs.readFileSync(process.env.AXE, 'utf8') : null;
const accesible = async () =>
    (
        await window.axe.run(document, { resultTypes: ['violations'], runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] })
    ).violations.map(
        (v) =>
            `axe ${v.id} x${v.nodes.length}: ` +
            v.nodes
                .slice(0, 3)
                .map((n) => `${n.target.join(' ')} ${((n.any[0] || {}).message || '').slice(0, 120)}`)
                .join(' | '),
    );
const PANTALLAS = [
    'compras',
    'compras_mayores',
    'compras_vehiculos',
    'compras_almacen',
    'modificar_compras',
    'consulta_compras',
    'renovacion_compras',
    'renovacion_compras_mayores',
    'renovacion_compras_vehiculos',
    'retroventa_compras',
    'retroventa_compras_mayores',
    'retroventa_compras_vehiculos',
    'cuentas_sedes',
    'cuentas_sedes?ver=recibir',
    'cuentas_sedes?ver=historial',
    'cuentas_sedes?ver=reporte',
    'abonos_capital',
    'centro_remates',
    'remates_aplazamientos',
    'remates_promesas',
    'remates_articulos',
    'remates_informes',
    'remates_configuracion',
].filter((p) => !process.env.PANTALLA || process.env.PANTALLA.split(',').includes(p));
const CONTRATO = ['modificar_compras', 'consulta_compras', 'renovacion_compras', 'retroventa_compras']; // También con un contrato a la vista
// [ancho, alto, zoom, letra, menú cerrado]
const VISTAS = [];
const TAMANOS = [
    [320, 568],
    [360, 640],
    [360, 800],
    [390, 844],
    [430, 932],
    [768, 1024],
    [1024, 768],
    [1280, 720],
    [1366, 768],
    [1440, 900],
    [1536, 864],
    [1600, 900],
    [1920, 1080],
    [2560, 1440],
];
for (const [w, h] of TAMANOS) VISTAS.push([w, h, 1, 'normal', false]);
for (const [w, h] of [
    [1366, 768],
    [1920, 1080],
])
    for (const z of [1.25, 1.5, 1.75, 2]) VISTAS.push([w, h, z, 'normal', false]);
for (const [w, h] of [
    [1024, 768],
    [1366, 768],
    [1920, 1080],
])
    VISTAS.push([w, h, 1, 'normal', true]);
if (nueva)
    for (const l of ['grande', 'extragrande'])
        for (const [w, h, z] of [
            [320, 568, 1],
            [390, 844, 1],
            [1366, 768, 1],
            [1920, 1080, 1],
            [1366, 768, 2],
        ])
            VISTAS.push([w, h, z, l, false]);

const medir = ({ alto }) => {
    const W = document.documentElement.clientWidth,
        fallas = [],
        raiz = document.querySelector('.section-container') || document.body;
    const nombre = (e) =>
        (e.innerText || e.getAttribute('aria-label') || e.name || e.id || e.className || e.tagName).toString().trim().replace(/\s+/g, ' ').slice(0, 36);
    const visible = (e) => {
        const q = e.getBoundingClientRect(),
            c = getComputedStyle(e);
        return (
            q.width > 2 &&
            q.height > 2 &&
            c.visibility !== 'hidden' &&
            !(e.closest('details:not([open])') && !e.closest('summary')) &&
            !(e.closest('thead') && getComputedStyle(e.closest('thead')).position === 'absolute') &&
            +c.opacity > 0.05 &&
            !e.closest('[hidden],.sr-only,.select2-hidden-accessible,.visually-hidden')
        );
    };
    // Contraste entre el texto del campo y el fondo que de verdad se ve (axe no lo decide cuando hay degradados)
    // Un fondo mezclado (color-mix) llega como «color(srgb 0.9 …)», de 0 a 1: se pasa a 0-255 (WCD-QA-024)
    const rgb = (c) => {
        const n = (c.match(/[\d.]+/g) || []).map(Number);
        return c.startsWith('color(srgb') ? n.map((v, i) => (i < 3 ? v * 255 : v)) : n;
    };
    const luz = (c) =>
        [0.2126, 0.7152, 0.0722].reduce((a, k, i) => a + k * (c[i] / 255 <= 0.03928 ? c[i] / 255 / 12.92 : ((c[i] / 255 + 0.055) / 1.055) ** 2.4), 0);
    const contraste = (e) => {
        for (let a = e; a; a = a.parentElement) {
            const c = getComputedStyle(a),
                f = rgb(c.backgroundColor);
            if (c.backgroundImage !== 'none' && c.backgroundImage.includes('gradient')) return 21;
            if (f.length === 3 || f[3] > 0.95) {
                const [x, y] = [luz(rgb(getComputedStyle(e).color)), luz(f)].sort((m, n) => n - m);
                return (x + 0.05) / (y + 0.05);
            }
        }
        return 21;
    };
    const lista = [
        ...raiz.querySelectorAll(
            'button,a.btn,input:not([type=hidden]),select,textarea,.select2-selection,label,th,td,h1,h2,h3,h4,legend,.dl-texto-completo,.dl-conteo strong,.dl-conteo span,.wc-pasos li,dt,dd',
        ),
    ].filter(visible);
    for (const e of lista) {
        const campo = /^(INPUT|SELECT|TEXTAREA|BUTTON)$/.test(e.tagName) || e.matches('a.btn,.select2-selection');
        if (campo) e.scrollIntoView({ block: 'center', inline: 'nearest' });
        const q = e.getBoundingClientRect(),
            f = [];
        if (q.left < -0.5 || q.right > W + 0.5) f.push(`fuera de la pantalla (${Math.round(q.left)} a ${Math.round(q.right)} de ${W})`);
        for (let a = e.parentElement; a && a !== document.body; a = a.parentElement) {
            const c = getComputedStyle(a),
                z = a.getBoundingClientRect();
            if (c.overflowX !== 'visible' && c.display !== 'inline' && (q.right > z.right + 1.5 || q.left < z.left - 1.5)) {
                f.push(
                    `${/auto|scroll/.test(c.overflowX) ? 'hay que desplazar de lado' : 'recortado'} ${Math.round(Math.max(q.right - z.right, z.left - q.left))}px`,
                );
                break;
            }
        }
        const texto = e.tagName === 'INPUT' ? e.value : e.innerText;
        const escrito = e.tagName === 'INPUT' && !/checkbox|radio|file|date/.test(e.type) && !/Detalle|Email|Direccion/.test(e.name);
        if (
            texto &&
            (escrito || /^(BUTTON|LABEL|TH|TD|A|STRONG|LEGEND|H1|H2|H3|H4)$/.test(e.tagName)) &&
            e.scrollWidth > e.clientWidth + 1 &&
            // Un nombre que se escribe y no cabe se lee completo debajo (WCD-UX-029)
            e.closest('.input-group')?.nextElementSibling?.matches('.dl-nombre-completo') !== true &&
            getComputedStyle(e).display !== 'inline'
        )
            f.push(`texto cortado ${e.scrollWidth - e.clientWidth}px`);
        // Lista desplegable: la opción elegida se lee completa en pantallas de escritorio
        if ((e.tagName === 'SELECT' || e.matches('.select2-selection')) && innerWidth >= 1280) {
            const c = getComputedStyle(e.tagName === 'SELECT' ? e : e.querySelector('.select2-selection__rendered') || e),
                x = document.createElement('canvas').getContext('2d'),
                elegida = e.tagName === 'SELECT' ? (e.selectedOptions[0] || {}).text || '' : e.innerText.trim(),
                caja = e.tagName === 'SELECT' ? e : e.querySelector('.select2-selection__rendered') || e;
            x.font = `${c.fontWeight} ${c.fontSize} ${c.fontFamily}`;
            const falta = x.measureText(elegida).width - (caja.clientWidth - parseFloat(c.paddingLeft) - parseFloat(c.paddingRight));
            if (c.whiteSpace === 'normal' ? caja.scrollHeight > caja.clientHeight + 2 : falta > 1) f.push(`opción cortada ${Math.round(falta)}px (${elegida})`);
        }
        if (campo && !/checkbox|radio|file/.test(e.type)) {
            const marco = e.closest('.input-group'),
                grande = Math.max(q.height, marco ? marco.getBoundingClientRect().height : 0);
            if (alto && grande < alto - 0.5) f.push(`bajo: ${Math.round(grande)}px`);
            const x = (Math.max(0, q.left) + Math.min(W, q.right)) / 2,
                y = (q.top + q.bottom) / 2,
                t = document.elementFromPoint(x, y);
            if (y > 0 && y < innerHeight && t && !(e.contains(t) || t.contains(e) || (marco && marco.contains(t)))) f.push('tapado por ' + nombre(t));
        }
        if ((texto || '').trim() && !e.disabled && !/^(TR|TD)$/.test(e.tagName) && contraste(e) < 4.5) f.push(`contraste ${contraste(e).toFixed(1)}`);
        const letra = parseFloat(getComputedStyle(e).fontSize);
        if (letra > 0 && letra < 12.8 && texto) f.push(`letra de ${letra.toFixed(1)}px`);
        if (f.length) fallas.push(`${e.tagName.toLowerCase()} «${nombre(e)}» ${f.join('; ')}`);
    }
    window.scrollTo(0, 0);
    // Barra superior: cada botón entero, sin encimarse con el siguiente y con ancho para pulsarlo
    const barra = document.querySelector('.topnavbar'),
        botones = [...document.querySelectorAll('.dl-barra .nav-item')].filter((e) => (visible(e) || (e.matches('.dl-buscar-item') && getComputedStyle(e).display !== 'none')) && !e.closest('.dropdown-menu'));
    botones.forEach((e, i) => {
        const q = e.getBoundingClientRect(),
            z = barra.getBoundingClientRect(),
            s = botones[i + 1] && botones[i + 1].getBoundingClientRect(),
            f = [];
        if (q.width < 30) f.push(`angosto: ${Math.round(q.width)}px`);
        if (q.right > z.right + 1 || q.left < z.left - 1) f.push('se sale de la barra');
        if (s && Math.abs(s.top - q.top) < 20 && s.left < q.right - 2) f.push('encimado con ' + nombre(botones[i + 1]));
        if (f.length) fallas.push(`barra «${nombre(e)}» ${f.join('; ')}`);
    });
    const d = document.documentElement;
    if (d.scrollWidth > d.clientWidth + 1) fallas.unshift(`la página se desplaza de lado ${d.scrollWidth - d.clientWidth}px`);
    return { n: lista.length + botones.length, fallas };
};
const contratos = () => {
    const f = [];
    for (let i = 1; i <= 5; i++)
        f.push({
            item: i,
            cliente: '990',
            idContrato: 900 + i,
            contrato: 10000000 + i,
            meses: i * 3,
            vencimiento: new Date(2027, i, 28),
            valor: 12345678 * i,
            abono: 0,
            valorCompra: '12,345,678',
            sobrecosto: '3,703,703',
            descuento: 0,
            retiro: 16049381,
        });
    for (const k of ['renovacionCompra', 'retroventaCompra']) sessionStorage.setItem(k, JSON.stringify(f));
};
const articulos = () => {
    document.querySelectorAll('#tablaArticulos tbody tr').forEach((t) => {
        const poner = (n, v) => t.querySelectorAll(`[name^=${n}]`).forEach((e) => (e.value = v));
        poner('Detalle', 'CADENA ORO 18K NACIONAL TEJIDO CARTIER 60 CM CON DIJE GRABADO Y BROCHE DE SEGURIDAD');
        poner('Valor', '12,345,678');
        poner('Peso', '1234.56');
    });
};
(async () => {
    const s = await abrir({ nueva, oscuro: process.env.TEMA === 'oscuro' });
    const p = s.p;
    let malas = 0,
        total = 0,
        piezas = 0;
    // El contrato vigente con más artículos de la sucursal del usuario, para las pantallas que muestran un contrato
    const numero = sql(
        `select compra_compra from dipei.compra join dipei.deco on deco.fk_compra=compra_id join dipei.usuario on usuario_usuario='prueba.admin' and usuario.fk_negocio_id=compra.fk_negocio where fk_estado_compra=1 and fk_tipo_compra=1 and not exists (select from dipei.prorroga where prorroga.fk_compra=compra_id) group by 1 order by count(*) desc limit 1`,
    );
    const mostrar = async (url) => {
        if (nueva && url === 'renovacion_compras') {
            await p.fill('#rnTexto', numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`);
            await p.locator('button:has-text("Ver la ficha completa")').first().click();
        } else if (nueva && url === 'consulta_compras') {
            await p.fill('#cfTexto', numero);
            await p.press('#cfTexto', 'Enter');
            await p.waitForSelector('#cfContrato:not([hidden]) h2');
        } else {
            await p.locator('#compra_compra').first().fill(numero);
            await p.locator('#compra_compra').first().press('Tab');
        }
        await p.waitForFunction(() => document.querySelector('#bodyDetallesCompra td, #cfContrato:not([hidden]) h2'), null, { timeout: 15000 });
        await p.waitForTimeout(700);
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        // Los avisos vacíos se llenan para revisar también su letra
        await p.evaluate(() => {
            const o = document.querySelector('#observaciones');
            if (o && !o.value) o.value = 'CLIENTE PIDE LLAMAR ANTES DEL VENCIMIENTO';
            window.dispatchEvent(new Event('resize'));
        });
    };
    const llenar = async (url) => {
        if (/^(renov|retro)/.test(url)) {
            await p.evaluate(contratos);
            await p.reload({ waitUntil: 'networkidle' });
            await p.waitForTimeout(500);
            for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        } else {
            for (let i = 0; i < (url === 'compras_vehiculos' ? 0 : 9); i++) {
                await p.evaluate(() => window.agregarArticulo && agregarArticulo());
                await p.waitForTimeout(150);
            }
            await p.evaluate(articulos);
        }
        await p.waitForTimeout(400);
    };
    for (const url of PANTALLAS) {
        const estados = ['vacío'];
        if (/^(compras|renov|retro)/.test(url)) estados.push('lleno');
        if (CONTRATO.includes(url)) estados.push('contrato');
        for (const estado of process.env.ESTADO ? estados.filter((e) => e === process.env.ESTADO) : estados) {
            let anterior = '';
            for (const [w, h, z, letra, cerrado] of VISTAS) {
                if (process.env.SOLO && process.env.SOLO !== `${w}x${h}`) continue;
                await p.setViewportSize({ width: Math.round(w / z), height: Math.round(h / z) });
                if (anterior !== letra) {
                    await p.evaluate(
                        ([l, c]) => {
                            localStorage.setItem('wc-pref', JSON.stringify({ letra: l, contraste: c }));
                            sessionStorage.clear();
                        },
                        [letra, process.env.CONTRASTE || 'normal'],
                    );
                    await p.goto(B + url, { waitUntil: 'networkidle' });
                    if (estado === 'lleno') await llenar(url);
                    if (estado === 'contrato') await mostrar(url);
                    anterior = letra;
                }
                // Con el menú cerrado, el cursor encima de un ícono abre su submenú con un fondo: se deja en el borde derecho
                await p.mouse.move(Math.round(w / z) - 3, 3);
                await p.evaluate((c) => document.body.classList.toggle('aside-collapsed', c), cerrado);
                await p.waitForTimeout(220);
                // El programa cambia un dato de solo lectura que no cabe por su texto completo 150 ms después: en un equipo cargado se le espera.
                // Si no lo cambia, la medida de abajo lo da por cortado.
                await p
                    .waitForFunction(() => ![...document.querySelectorAll('.input-group > input.form-control[readonly]')].some((e) => e.value && e.offsetWidth && e.scrollWidth > e.clientWidth + 1), null, { timeout: 2500 })
                    .catch(() => {});
                const r = await p.evaluate(medir, { alto: nueva ? 44 : 0 });
                if (axe && z === 1 && !cerrado && letra === 'normal' && (w === 390 || w === 1366)) {
                    if (!(await p.evaluate(() => !!window.axe))) await p.evaluate(axe);
                    r.fallas.push(...(await p.evaluate(accesible)));
                }
                total++;
                piezas += r.n;
                if (r.fallas.length) malas++;
                const t = `${url} ${estado} ${w}x${h} zoom ${z * 100}% letra ${letra}${cerrado ? ' menú cerrado' : ''}`;
                if (r.fallas.length || process.env.DETALLE)
                    console.log(
                        `${r.fallas.length ? 'MAL' : 'ok '} ${t} (${r.fallas.length} de ${r.n})\n      ` + [...new Set(r.fallas)].slice(0, 6).join('\n      '),
                    );
                if (dir) await p.screenshot({ path: `${dir}/${t.replace(/[^\wáéíóú]+/g, '-')}.png` });
            }
        }
    }
    console.log(`${total - malas} de ${total} vistas sin fallas, ${piezas} componentes revisados`, [...new Set(s.err)].slice(0, 4));
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 600));
    process.exit(1);
});
