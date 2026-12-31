/**
 * WCD-UX-038: burbuja de Diamantes AI, con el comportamiento del asistente de WolfCore Dev.
 *
 *  Comprueba que no está en la barra superior, que se pone traslúcida según lo que haya debajo, que el clic sobre un botón o un campo
 *  pasa a lo de abajo, que despierta si el puntero se detiene, que se arrastra sin abrirse, que recuerda su lugar y que el panel cabe.
 *
 *   node tests/Interfaz/burbuja_ai.cjs                          entra al laboratorio y prueba en el tablero; solo lee
 *   WC_PAGINA=http://… node tests/Interfaz/burbuja_ai.cjs       prueba una página ya generada, sin iniciar sesión
 */
const { chromium } = require('playwright');
const PAGINA = process.env.WC_PAGINA;
let malas = 0;
const ver = (bien, que, dato = '') => {
    console.log((bien ? 'bien  ' : 'MAL   ') + que + (bien || dato === '' ? '' : ' · ' + JSON.stringify(dato)));
    if (!bien) malas++;
};
async function preparar(movil) {
    if (!PAGINA) {
        const s = await require('./laboratorio.cjs').abrir({ movil });
        // Con dinero pendiente entre sucursales el Panel abre una ventana encima de todo, también de la burbuja
        const luego = s.p.locator('#wc-sedes[open] .wc-sedes-pie button');
        if (await luego.count()) await luego.click();
        return s;
    }
    const b = await chromium.launch();
    const p = await (await b.newContext(movil ? { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } : { viewport: { width: 1366, height: 900 } })).newPage();
    await p.goto(PAGINA);
    return { b, p };
}
/** Pone un elemento de prueba justo debajo de la burbuja y espera la revisión. */
const debajo = (p, html) =>
    p.evaluate((h) => {
        document.getElementById('prueba-debajo')?.remove();
        window.pulsado = 0;
        const c = document.getElementById('wc-ai-flota').getBoundingClientRect();
        const d = document.createElement('div');
        d.style.cssText = `position:fixed;z-index:1034;left:${c.left - 40}px;top:${c.top - 40}px;width:140px;height:140px;background:#fff`;
        d.innerHTML = h;
        const marco = document.createElement('div');
        marco.className = 'content-wrapper';
        marco.id = 'prueba-debajo';
        marco.appendChild(d);
        document.body.appendChild(marco); // en el cuerpo: dentro de la página quedaría detrás del pie
        const b = d.querySelector('button');
        if (b) b.onclick = () => window.pulsado++;
    }, html);
const opacidad = async (p) => {
    await p.waitForTimeout(450);
    // En un equipo cargado el cambio de color puede ir a medias: se espera a que se quede quieto
    await p.evaluate(async () => {
        const e = document.getElementById('wc-ai-flota');
        for (let antes = -1, iguales = 0, i = 0; iguales < 5 && i < 60; i++) {
            const ahora = getComputedStyle(e).opacity;
            iguales = ahora === antes ? iguales + 1 : 0;
            antes = ahora;
            await new Promise((r) => setTimeout(r, 60));
        }
    });
    return p.$eval('#wc-ai-flota', (e) => +getComputedStyle(e).opacity);
};
const centro = (p) => p.$eval('#wc-ai-flota', (e) => ((c) => [c.left + 30, c.top + 30])(e.getBoundingClientRect()));
const BOTON = '<button style="position:absolute;left:0;top:40px;width:100%;height:45px">Confirmar</button>';

async function probar(movil) {
    console.log(movil ? '— Celular' : '— Computador');
    const { b, p } = await preparar(movil);
    ver(!(await p.$('.topnavbar .wc-ai-boton')), 'no está en la barra de arriba');
    await debajo(p, '');
    ver((await opacidad(p)) === 0.4, 'sobre un cuadro sin letras queda traslúcida', await opacidad(p));
    await debajo(p, '<p style="font-size:30px">$ 1.250.000 $ 1.250.000 $ 1.250.000</p>');
    ver((await opacidad(p)) === (movil ? 0.35 : 0.15), 'sobre texto queda casi transparente', await opacidad(p));
    await debajo(p, BOTON);
    ver((await opacidad(p)) === (movil ? 0.35 : 0.25), 'sobre un botón queda traslúcida', await opacidad(p));
    let [x, y] = await centro(p);
    await (movil ? p.touchscreen.tap(x, y) : p.mouse.click(x, y));
    ver((await p.evaluate(() => window.pulsado)) === 1 && (await p.isHidden('#wc-ai-panel')), 'el clic pasa al botón de abajo');
    await (movil ? p.touchscreen.tap(x, y + 22) : p.mouse.click(x, y + 22));
    ver(await p.isVisible('#wc-ai-panel'), 'fuera del botón, la misma burbuja abre el panel');
    const cabe = await p.$eval('#wc-ai-panel', (e) => ((c) => c.left >= 0 && c.top >= 0 && c.right <= innerWidth && c.bottom <= innerHeight)(e.getBoundingClientRect()));
    ver(cabe, 'el panel cabe en la pantalla');
    await p.keyboard.press('Escape');
    ver(await p.isHidden('#wc-ai-panel'), 'Escape cierra el panel');
    if (!movil) {
        await p.mouse.move(10, 400);
        await p.mouse.move(x, y);
        await p.waitForTimeout(1100);
        ver((await opacidad(p)) === 1, 'si el puntero se detiene encima recupera el color');
        await p.mouse.click(x, y);
        ver(await p.isVisible('#wc-ai-panel'), 'despierta, se puede abrir aunque esté sobre un botón');
        await p.click('#wc-ai-cerrar');
        await p.evaluate(() => document.getElementById('prueba-debajo').remove());
        await p.mouse.move(10, 400);
        await p.waitForTimeout(200);
        await p.mouse.move(x, y + 5);
        await p.waitForTimeout(1100);
        await p.mouse.down();
        await p.mouse.move(500, 300, { steps: 8 });
        await p.mouse.up();
        const [nx, ny] = await centro(p);
        ver(Math.abs(nx - 500) < 9 && Math.abs(ny - 300) < 9 && (await p.isHidden('#wc-ai-panel')), 'se arrastra sin abrirse', [nx, ny]);
        await p.reload();
        const [rx, ry] = await centro(p);
        ver(Math.abs(rx - nx) < 2 && Math.abs(ry - ny) < 2, 'recuerda dónde la dejaron', [rx, ry]);
        for (const [d, a] of [[8, 8], [1290, 8], [8, 780], [1290, 780], [600, 400]]) {
            await p.evaluate((l) => localStorage.setItem('wc-ai-lugar', JSON.stringify(l)), { d, a });
            await p.reload();
            await p.focus('#wc-ai-abrir');
            await p.keyboard.press('Enter');
            const c = await p.$eval('#wc-ai-panel', (e) => ((r, f) => ({ l: r.left, t: r.top, r: r.right, b: r.bottom, tapa: r.left < f.right && r.right > f.left && r.top < f.bottom && r.bottom > f.top }))(e.getBoundingClientRect(), document.getElementById('wc-ai-flota').getBoundingClientRect()));
            ver(c.l >= 0 && c.t >= 0 && c.r <= 1366 && c.b <= 900 && !c.tapa, `desde ${d},${a} el panel cabe y no tapa la burbuja`, c);
        }
        await p.evaluate(() => localStorage.removeItem('wc-ai-lugar'));
        await p.keyboard.press('Escape');
    }
    await b.close();
}
(async () => {
    await probar(false);
    await probar(true);
    console.log(malas ? malas + ' fallas' : 'Todo bien');
    process.exit(malas ? 1 : 0);
})();
