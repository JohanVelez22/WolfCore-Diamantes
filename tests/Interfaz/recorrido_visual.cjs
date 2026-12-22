/**
 * E7 · Recorrido visual en navegador real (Chromium de Playwright): abre cada pantalla del menú en CodeIgniter y en
 * Laravel, en escritorio (1366 px) y celular (390 px), y compara lo que se ve: medidas de títulos, botones, tablas y
 * cabeceras (las mismas de tests/e2e/apartados/27_uniformidad.mjs de Proyectodiamantes), errores de JavaScript,
 * desbordamiento horizontal en celular y, si hay axe-core, fallas de accesibilidad. Solo lee: no envía formularios.
 *
 *   node tests/Interfaz/recorrido_visual.cjs http://127.0.0.1:8204/ http://127.0.0.1:8200/ [salida] [axe.min.js]
 *
 * Cada aplicación se recorre por su propia URL base y con la CSP activa, como la vería una cajera: Laravel por el
 * proxy del laboratorio (8200, que manda a Laravel las rutas migradas) y CodeIgniter puro en otra instancia cuya URL
 * base es ella misma (APP_BASE_URL=http://127.0.0.1:8204/ php -S 127.0.0.1:8204 -t . tests/dev_router.php).
 *
 * Usuario y clave: PARIDAD_DIAMANTES_ADMIN y PARIDAD_CLAVE de .env.paridad (nunca en el código).
 * Salida: <salida>/recorrido.json, resumen.md y capturas de Laravel (solo laboratorio con datos anonimizados).
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const [ci, lv] = [process.argv[2] || 'http://127.0.0.1:8204/', process.argv[3] || 'http://127.0.0.1:8200/'];
const salida = process.argv[4] || '/tmp/wc_recorrido';
const axe = process.argv[5] && fs.existsSync(process.argv[5]) ? fs.readFileSync(process.argv[5], 'utf8') : null;
const env = Object.fromEntries(fs.readFileSync(path.join(__dirname, '..', '..', '.env.paridad'), 'utf8').split('\n')
    .map(l => l.match(/^([A-Z_]+)=(.*)$/)).filter(Boolean).map(m => [m[1], m[2]]));
fs.mkdirSync(path.join(salida, 'capturas'), { recursive: true });

const MEDIR = () => {
    const cw = document.querySelector('.content-wrapper') || document.body;
    const vis = e => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return r.width > 1 && r.height > 1 && s.visibility !== 'hidden' && s.display !== 'none' && !e.closest('.modal:not(.show), [hidden], .d-none'); };
    const txt = e => (e.innerText || e.value || e.getAttribute('aria-label') || e.title || '').replace(/\s+/g, ' ').trim().slice(0, 40);
    const cs = (e, k) => getComputedStyle(e)[k];
    return {
        titulo: document.title,
        encabezado: [...cw.querySelectorAll('.content-heading')].filter(vis).map(h => txt(h.firstElementChild || h) + '|' + cs(h.firstElementChild || h, 'fontSize')),
        titulos: [...cw.querySelectorAll('h1,h2,h3,h4,h5,h6,legend,.card-header')].filter(vis).map(e => e.tagName.toLowerCase() + '|' + cs(e, 'fontSize') + '|' + txt(e)),
        botones: [...cw.querySelectorAll('.btn')].filter(vis).filter(b => !b.closest('.dt-buttons, .dataTables_paginate, .select2-container, .datepicker, .dl-cal'))
            .map(b => txt(b) + '|' + cs(b, 'backgroundColor') + '|' + Math.round(b.getBoundingClientRect().height)),
        tablas: [...cw.querySelectorAll('table')].filter(vis).map(t => { const th = t.querySelector('thead th'); return th ? cs(th, 'backgroundColor') + '|' + cs(th, 'fontSize') : 'sin thead'; }),
        campos: [...cw.querySelectorAll('input:not([type=hidden]),select,textarea')].filter(vis).length,
        desborde: Math.max(0, document.documentElement.scrollWidth - window.innerWidth),
        hojas: [...document.styleSheets].filter(s => { try { return s.cssRules.length === 0; } catch (e) { return false; } }).map(s => s.href).filter(Boolean),
    };
};

async function sesion(browser, vista, base) {
    const ctx = await browser.newContext(vista === 'movil' ? { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true,  } : { viewport: { width: 1366, height: 900 } });
    const p = await ctx.newPage();
    await p.goto(base);
    await p.fill('#usuario', env.PARIDAD_DIAMANTES_ADMIN); await p.fill('#password', env.PARIDAD_CLAVE);
    await Promise.all([p.waitForURL(u => !/\/$|iniciar_sesion/.test(u.pathname) || u.pathname.length > 1, { timeout: 60000 }), p.click('#dl-login-boton')]);
    await p.waitForTimeout(1500);
    const errores = []; p.on('pageerror', e => errores.push(String(e.message).slice(0, 160)));
    p.on('console', m => { if (m.type() === 'error') { errores.push('consola: ' + m.text().slice(0, 160)); } });
    p.on('response', r => { if (r.status() >= 400) { errores.push(r.status() + ' ' + new URL(r.url()).pathname.slice(0, 100)); } });
    return { p, errores };
}

(async () => {
    const browser = await chromium.launch();
    const lvEsc = await sesion(browser, 'escritorio', lv);
    await lvEsc.p.goto(lv + 'dashboard', { waitUntil: 'load' });
    await lvEsc.p.waitForTimeout(1000);
    // Los enlaces apuntan a la URL base configurada (en el laboratorio, el proxy): se toma solo la ruta
    const rutas = [...new Set(await lvEsc.p.$$eval('.sidebar a[href], nav a[href], a.dl-acceso, a.dl-hoja-item', as => as.map(a => a.getAttribute('href'))
        .filter(h => h && !/^#|javascript:|cerrar|logout|salir|\.pdf|exportar|descargar|imprimir/i.test(h)).map(h => new URL(h, location.href).pathname.replace(/^\//, ''))))]
        .filter(r => r && r !== 'dashboard').sort();
    rutas.unshift('dashboard');
    const resultado = [];
    for (const vista of ['escritorio', 'movil']) {
        const s = { ci: await sesion(browser, vista, ci), lv: vista === 'escritorio' ? lvEsc : await sesion(browser, vista, lv) };
        for (const r of rutas) {
            const fila = { ruta: r, vista };
            for (const [app, base] of [['ci', ci], ['lv', lv]]) {
                const { p, errores } = s[app]; errores.length = 0;
                try {
                    const resp = await p.goto(base + r, { waitUntil: 'load', timeout: 60000 });
                    await p.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
                    await p.waitForTimeout(400);
                    fila[app] = Object.assign({ codigo: resp ? resp.status() : 0 }, await p.evaluate(MEDIR));
                    if (axe) {
                        await p.evaluate(axe);
                        fila[app].axe = await p.evaluate(async () => (await window.axe.run(document, { resultTypes: ['violations'] })).violations.map(v => v.id + 'x' + v.nodes.length).sort());
                    }
                    if (app === 'lv') { await p.screenshot({ path: path.join(salida, 'capturas', vista + '_' + r.replace(/[^\w]+/g, '_') + '.png') }); }
                } catch (e) { fila[app] = { codigo: -1, falla: String(e.message).slice(0, 160) }; }
                fila[app].errores = [...errores];
            }
            const claves = ['codigo', 'titulo', 'encabezado', 'titulos', 'botones', 'tablas', 'campos', 'desborde', 'axe'];
            fila.diferencias = claves.filter(k => JSON.stringify(fila.ci[k]) !== JSON.stringify(fila.lv[k]));
            if (JSON.stringify(fila.ci.errores) !== JSON.stringify(fila.lv.errores)) { fila.diferencias.push('errores'); }
            resultado.push(fila);
            process.stdout.write(`${vista} ${r}: ${fila.diferencias.length ? 'DIFERENTE ' + fila.diferencias.join(',') : 'igual'}${fila.lv.desborde ? ' desborde ' + fila.lv.desborde + 'px' : ''}${fila.lv.errores.length ? ' errores ' + fila.lv.errores.length : ''}\n`);
        }
    }
    await browser.close();
    fs.writeFileSync(path.join(salida, 'recorrido.json'), JSON.stringify(resultado, null, 1));
    const dif = resultado.filter(f => f.diferencias.length);
    const desb = resultado.filter(f => f.vista === 'movil' && f.lv.desborde > 0);
    const err = resultado.filter(f => (f.lv.errores || []).length);
    const md = [`# Recorrido visual ${new Date().toISOString().slice(0, 16)}`, '',
        `Pantallas: ${rutas.length} × 2 vistas = ${resultado.length}. Iguales a CodeIgniter: ${resultado.length - dif.length}. Diferentes: ${dif.length}.`,
        `Con desbordamiento horizontal en celular (Laravel): ${desb.length}. Con errores de JavaScript o recursos (Laravel): ${err.length}.`, '',
        ...dif.map(f => `* ${f.vista} \`${f.ruta}\`: ${f.diferencias.join(', ')}`),
        ...desb.map(f => `* desborde ${f.lv.desborde}px \`${f.ruta}\` (CI ${f.ci.desborde}px)`),
        ...err.map(f => `* errores \`${f.ruta}\` (${f.vista}): ${f.lv.errores.slice(0, 3).join(' · ')}`)];
    fs.writeFileSync(path.join(salida, 'resumen.md'), md.join('\n') + '\n');
    console.log(md.slice(0, 4).join('\n'));
})();
