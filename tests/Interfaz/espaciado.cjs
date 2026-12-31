/**
 * WCD-QA-032: nada pegado, encimado ni cortado en ninguna pantalla del menú, incluida la barra superior.
 *
 *  Abre cada pantalla del menú y mide lo que de verdad se ve: la distancia entre cada recuadro con borde o fondo propio y el texto o
 *  los campos que lleva dentro, la separación entre controles vecinos, los textos encimados, los cortados y si la página se
 *  desplaza de lado. Solo lee: no envía formularios.
 *
 *   node tests/Interfaz/espaciado.cjs
 *   PANTALLA=compras,dashboard   VISTAS=1366x768,768x1024,390x844   TEMA=oscuro   LETRA=extragrande   USUARIO=prueba.cajero
 *   FOTOS=/carpeta (página completa)   JSON=/ruta.json   VENTANAS=1 (también cada ventana emergente de la pantalla)   A_LA_VEZ=4
 */
const { abrir, B } = require('./laboratorio.cjs');
const fs = require('fs');
const dir = process.env.FOTOS;
if (dir) fs.mkdirSync(dir, { recursive: true });

const medir = (raizSel) => {
    const raiz = document.querySelector(raizSel) || document.body,
        W = document.documentElement.clientWidth,
        fallas = [];
    const cs = (e) => getComputedStyle(e);
    const nombre = (e) => {
        const t = (e.innerText || e.getAttribute?.('aria-label') || e.placeholder || e.name || '').toString().trim().replace(/\s+/g, ' ').slice(0, 34);
        return `${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}${typeof e.className === 'string' && e.className ? '.' + e.className.trim().split(/\s+/).slice(0, 2).join('.') : ''}«${t}»`;
    };
    const visible = (e) => {
        const q = e.getBoundingClientRect();
        return q.width > 2 && q.height > 2 && !(e.closest('details:not([open])') && !e.closest('summary')) && e.checkVisibility({ opacityProperty: true, visibilityProperty: true }) && !e.closest('.sr-only,.visually-hidden,.select2-hidden-accessible,.dl-oculto-visual') && !(cs(e).clip === 'rect(0px, 0px, 0px, 0px)');
    };
    const pinta = (c) => c && c !== 'transparent' && !/, 0\)$|\/ 0\)$/.test(c);
    // Hojas: lo que la persona ve (texto, campos, botones, imágenes), ya recortado por las zonas que se desplazan
    const recorte = (e, q, propio) => {
        let r = { left: q.left, right: q.right, top: q.top, bottom: q.bottom };
        for (let a = propio ? e : e.parentElement; a && a !== document.body; a = a.parentElement) {
            const c = cs(a);
            if (c.overflowX !== 'visible' || c.overflowY !== 'visible') {
                const z = a.getBoundingClientRect();
                // Lo que sigue al deslizar llega a la orilla a propósito
                const sigue = r.sigue || (/auto|scroll/.test(c.overflowX) && r.right > z.right + 1);
                r = { sigue, left: Math.max(r.left, z.left), right: Math.min(r.right, z.right), top: Math.max(r.top, z.top), bottom: Math.min(r.bottom, z.bottom) };
            }
            if (c.position === 'fixed') break;
        }
        return r.right - r.left > 1 && r.bottom - r.top > 1 ? r : null;
    };
    const CONTROL = 'input:not([type=hidden]),select,textarea,button,.btn,.select2-selection,img,canvas';
    const hojas = [];
    for (const e of raiz.querySelectorAll('*')) {
        if (/^(SCRIPT|STYLE|OPTION|OPTGROUP|NOSCRIPT|TEMPLATE)$/.test(e.tagName) || e.closest('svg,canvas,.select2-dropdown') || !visible(e)) continue;
        if (e.matches(CONTROL)) {
            if (/checkbox|radio/.test(e.type) && +cs(e).opacity < 0.1) continue;
            const q = recorte(e, e.getBoundingClientRect());
            if (q) hojas.push({ e, q, control: true });
        }
        if (e.matches('input,select,textarea')) continue;
        for (const n of e.childNodes) {
            if (n.nodeType !== 3 || !n.data.trim()) continue;
            const g = document.createRange();
            g.selectNodeContents(n);
            for (const z of g.getClientRects()) {
                if (z.width < 2) continue;
                // El renglón mide más que la letra: se descuenta el aire propio de la letra
                const alto = parseFloat(cs(e).fontSize),
                    aire = Math.max(0, (z.height - alto) / 2);
                const q = recorte(e, { left: z.left, right: z.right, top: z.top + aire, bottom: z.bottom - aire }, cs(e).display !== 'inline');
                if (q) hojas.push({ e, q, texto: n.data.trim().slice(0, 30), entero: { l: z.left, r: z.right } });
            }
        }
    }
    // 1. Recuadros con borde o fondo propio: lo de adentro no va pegado a la orilla
    for (const e of raiz.querySelectorAll('div,section,article,aside,header,footer,nav,form,fieldset,ul,ol,li,p,a,label,details,summary,button,span,strong,td,th,dl')) {
        if (!visible(e) || e.closest('svg,.dl-calendario,.datepicker') || e.matches('.dl-cinta *,#dl-cinta-valores,td:has(> [id=EliminarFila]),.input-group,.btn-group,.select2-selection,.select2-container *,.input-group *:not(.form-control)')) continue;
        const c = cs(e),
            q = e.getBoundingClientRect();
        if (c.display === 'inline' && !pinta(c.backgroundColor)) continue;
        const padre = e.parentElement ? cs(e.parentElement).backgroundColor : '';
        const fondo = (pinta(c.backgroundColor) && c.backgroundColor !== padre) || c.backgroundImage.includes('gradient') || c.boxShadow !== 'none';
        const borde = (l) => parseFloat(c[`border${l}Width`]) >= 1 && c[`border${l}Style`] !== 'none' && pinta(c[`border${l}Color`]);
        const lados = { Top: fondo || borde('Top'), Right: fondo || borde('Right'), Bottom: fondo || borde('Bottom'), Left: fondo || borde('Left') };
        if (!Object.values(lados).some(Boolean)) continue;
        // Una zona que se desplaza corta a propósito por donde sigue
        const rueda = /auto|scroll/.test(c.overflowX) || e.matches('.table-responsive,.dataTables_wrapper');
        const dentro = hojas.filter((h) => h.e !== e || !h.control).filter((h) => e.contains(h.e) && !(h.control && h.e === e));
        if (!dentro.length) continue;
        const chico = q.height < 40 || e.matches('.nav-tabs,td,th,button,.btn,label,summary,.badge');
        const min = { Top: chico ? 2 : 6, Bottom: chico ? 2 : 6, Left: chico ? 4 : 8, Right: chico ? 4 : 8 };
        const peor = {};
        for (const h of dentro) {
            const icono = h.texto && h.texto.length === 1;
            const d = { Top: h.q.top - q.top, Right: q.right - h.q.right, Bottom: q.bottom - h.q.bottom, Left: h.q.left - q.left };
            // Una tabla o imagen a todo el ancho del recuadro va a ras a propósito; la celda ya trae su aire
            if (h.control && h.e.matches('img,canvas')) continue;
            for (const l in d) if (lados[l] && !((rueda || h.q.sigue) && /Left|Right/.test(l)) && !icono && d[l] < min[l] - 0.5 && (peor[l] === undefined || d[l] < peor[l].d)) peor[l] = { d: d[l], h };
        }
        for (const l in peor) fallas.push({ t: 'pegado', n: `${nombre(e)} → ${peor[l].h.texto ? '«' + peor[l].h.texto + '»' : nombre(peor[l].h.e)}`, d: `${{ Top: 'arriba', Bottom: 'abajo', Left: 'izquierda', Right: 'derecha' }[l]} ${peor[l].d.toFixed(1)}px`, y: Math.round(q.top + scrollY) });
    }
    // 2. Controles vecinos: separados al menos 4 px y nunca encimados
    const controles = hojas.filter((h) => h.control && !h.e.matches('img,canvas') && !h.e.closest('table.dataTable thead,.pagination'));
    for (let i = 0; i < controles.length; i++)
        for (let j = i + 1; j < controles.length; j++) {
            const a = controles[i], b = controles[j];
            if (a.e.contains(b.e) || b.e.contains(a.e)) continue;
            const g = a.e.closest('.input-group,.btn-group,.select2-container,.wc-pegado');
            if (g && g.contains(b.e)) continue;
            const x = Math.max(a.q.left, b.q.left) - Math.min(a.q.right, b.q.right), y = Math.max(a.q.top, b.q.top) - Math.min(a.q.bottom, b.q.bottom);
            const fijo = (e) => { for (let p = e; p; p = p.parentElement) if (/fixed|sticky/.test(cs(p).position)) return p; return null; };
            if (fijo(a.e) !== fijo(b.e)) continue;
            if (x < -1 && y < -1) fallas.push({ t: 'encimado', n: `${nombre(a.e)} y ${nombre(b.e)}`, d: `${(-Math.max(x, y)).toFixed(0)}px`, y: Math.round(a.q.top + scrollY) });
            else if ((x < -1 && y < 3.5) || (y < -1 && x < 3.5)) fallas.push({ t: 'juntos', n: `${nombre(a.e)} y ${nombre(b.e)}`, d: `${Math.max(x, y).toFixed(1)}px`, y: Math.round(a.q.top + scrollY) });
        }
    // 3. Textos encimados con otro texto o con un campo
    const textos = hojas.filter((h) => h.texto);
    for (let i = 0; i < hojas.length; i++) {
        const a = hojas[i];
        for (const b of textos) {
            if (a === b || a.e === b.e || a.e.contains(b.e) || (a.texto && hojas.indexOf(b) < i) || (a.control && b.e.contains(a.e)) || b.e.closest('.input-group')?.contains(a.e)) continue;
            const x = Math.min(a.q.right, b.q.right) - Math.max(a.q.left, b.q.left), y = Math.min(a.q.bottom, b.q.bottom) - Math.max(a.q.top, b.q.top);
            if (x > 3 && y > 3) {
                const p = document.elementFromPoint(Math.max(a.q.left, b.q.left) + x / 2, Math.max(a.q.top, b.q.top) + y / 2);
                const capa = (e) => { for (let z = e; z; z = z.parentElement) if (/fixed|sticky/.test(cs(z).position)) return z; return null; };
                if (capa(a.e) !== capa(b.e)) continue;
                fallas.push({ t: 'encimado', n: `«${b.texto}» con ${a.texto ? '«' + a.texto + '»' : nombre(a.e)}`, d: `${x.toFixed(0)}x${y.toFixed(0)}px ${p ? '' : '(fuera de vista)'}`, y: Math.round(a.q.top + scrollY) });
            }
        }
    }
    // 4. Texto cortado por su propia caja o fuera de la pantalla
    for (const e of raiz.querySelectorAll('.btn,button,label,th,td,h1,h2,h3,h4,h5,a,strong,span,dt,dd,p,legend,small')) {
        if (!visible(e) || !e.innerText?.trim() || e.closest('.dl-cinta,.select2-container')) continue;
        const c = cs(e);
        if (c.textOverflow === 'ellipsis' && e.closest('.dl-menu-pie,.dl-buscar')) continue; // la sede y la ayuda del buscador terminan en puntos a propósito
        if (c.display !== 'inline' && c.overflowX !== 'visible' && e.scrollWidth > e.clientWidth + 1) fallas.push({ t: 'cortado', n: nombre(e), d: `${e.scrollWidth - e.clientWidth}px`, y: Math.round(e.getBoundingClientRect().top + scrollY) });
        else if (c.display !== 'inline' && c.overflowY === 'hidden' && e.scrollHeight > e.clientHeight + 3) fallas.push({ t: 'cortado', n: nombre(e), d: `alto ${e.scrollHeight - e.clientHeight}px`, y: Math.round(e.getBoundingClientRect().top + scrollY) });
    }
    for (const h of hojas) if ((h.q.right > W + 1 || h.q.left < -1) && !h.e.closest('.dl-cinta')) fallas.push({ t: 'fuera', n: h.texto ? `«${h.texto}»` : nombre(h.e), d: `${Math.round(h.q.left)} a ${Math.round(h.q.right)} de ${W}`, y: Math.round(h.q.top + scrollY) });
    if (document.documentElement.scrollWidth > W + 1) fallas.unshift({ t: 'desborde', n: 'página', d: `${document.documentElement.scrollWidth - W}px`, y: 0 });
    // 5. Recuadros uno debajo de otro sin separación
    const fichas = [...raiz.querySelectorAll('.card,.rn-caja,.cf-caja,.ds-tarjeta,.rm-bloque,.wc-resumen')].filter(visible);
    for (const a of fichas) for (const b of fichas) {
        if (a === b || a.contains(b) || b.contains(a)) continue;
        const p = a.getBoundingClientRect(), q = b.getBoundingClientRect();
        const y = q.top - p.bottom, x = Math.min(p.right, q.right) - Math.max(p.left, q.left);
        if (x > 20 && y > -30 && y < 7) fallas.push({ t: 'fichas', n: `${nombre(a)} y ${nombre(b)}`, d: `${y.toFixed(1)}px`, y: Math.round(q.top + scrollY) });
    }
    return fallas;
};

const VISTAS = (process.env.VISTAS || '1366x768,390x844').split(',').map((v) => v.split('x').map(Number));
(async () => {
    const usuario = process.env.USUARIO || 'prueba.admin';
    const inicio = await abrir({ usuario });
    let rutas = await inicio.p.$$eval('.sidebar a[href]', (as) => [...new Set(as.map((a) => a.href.replace(/^https?:\/\/[^/]+\//, '')))].filter((r) => r && !/#|cerrar_sesion|interfaz_/.test(r)));
    rutas = [...new Set(['dashboard', ...rutas])];
    if (process.env.PANTALLA) rutas = process.env.PANTALLA.split(',');
    const estado = await inicio.c.storageState();
    const trabajos = VISTAS.flatMap((v) => rutas.map((r) => [v, r])),
        salida = [];
    const obrero = async () => {
        let c = null, p = null, tam = '';
        const errores = [];
        while (trabajos.length) {
            const [[w, h], ruta] = trabajos.shift();
            if (tam !== `${w}x${h}`) {
                if (c) await c.close();
                c = await inicio.b.newContext({ storageState: estado, viewport: { width: w, height: h }, ...(w < 768 ? { isMobile: true, hasTouch: true } : {}) });
                await c.addInitScript(([t, l]) => { if (t) localStorage.setItem('dl-tema', t); if (l) localStorage.setItem('wc-pref', JSON.stringify({ letra: l })); }, [process.env.TEMA, process.env.LETRA]);
                p = await c.newPage();
                p.on('pageerror', (e) => errores.push('JS ' + e.message.slice(0, 140)));
                p.on('response', (r) => { if (r.status() >= 400) errores.push(r.status() + ' ' + r.url().slice(0, 120)); });
                tam = `${w}x${h}`;
            }
            errores.length = 0;
            const mirar = async (sufijo, raiz) => {
                const f = await p.evaluate(medir, raiz);
                if (dir) await p.screenshot({ path: `${dir}/${tam}_${(ruta + sufijo).replace(/[^\w]+/g, '_')}.png`, fullPage: !sufijo });
                salida.push({ vista: tam, ruta: ruta + sufijo, fallas: f, errores: [...new Set(errores)] });
            };
            try {
                await p.goto(B + ruta, { waitUntil: 'load', timeout: 45000 });
                await p.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
                await p.waitForTimeout(350);
                await p.addStyleTag({ content: '*{transition:none!important}' }).catch(() => {});
                for (const b of await p.$$('.swal-overlay--show-modal .swal-button')) await b.click().catch(() => {});
                await mirar('', 'body');
                if (process.env.VENTANAS)
                    for (const id of await p.$$eval('.content-wrapper .modal[id], .wrapper > .modal[id]', (m) => m.map((x) => x.id))) {
                        await p.evaluate((i) => jQuery('#' + i).modal('show'), id);
                        await p.waitForTimeout(450);
                        await mirar(' ventana ' + id, '#' + id + ' .modal-content');
                        await p.evaluate((i) => jQuery('#' + i).modal('hide'), id);
                        await p.waitForTimeout(450);
                    }
            } catch (e) {
                salida.push({ vista: tam, ruta, fallas: [{ t: 'no abre', n: e.message.slice(0, 160), d: '', y: 0 }], errores: [...new Set(errores)] });
            }
        }
        if (c) await c.close();
    };
    await Promise.all(Array.from({ length: +(process.env.A_LA_VEZ || 4) }, obrero));
    await inicio.b.close();
    // La misma falla en varias pantallas (barra, menú, pie) se cuenta una vez
    const grupos = new Map();
    for (const s of salida) for (const f of s.fallas) {
        const k = `${s.vista} ${f.t} ${f.n.replace(/\d+/g, '#')}`;
        if (!grupos.has(k)) grupos.set(k, { ...f, vista: s.vista, donde: [] });
        grupos.get(k).donde.push(s.ruta);
    }
    if (process.env.JSON) fs.writeFileSync(process.env.JSON, JSON.stringify(salida, null, 1));
    for (const g of [...grupos.values()].sort((a, b) => b.donde.length - a.donde.length)) console.log(`${g.vista} ${g.t} ${g.d} · ${g.n} · ${[...new Set(g.donde)].slice(0, 4).join(', ')}${g.donde.length > 4 ? ` y ${g.donde.length - 4} más` : ''}`);
    for (const s of salida) if (s.errores.length) console.log(`ERROR ${s.vista} ${s.ruta}: ${s.errores.slice(0, 3).join(' · ')}`);
    const malas = salida.filter((s) => s.fallas.length || s.errores.length).length;
    console.log(`${salida.length - malas} de ${salida.length} vistas sin fallas; ${grupos.size} fallas distintas`);
    process.exit(malas ? 1 : 0);
})().catch((e) => { console.log('ERROR', e.message.slice(0, 600)); process.exit(2); });
