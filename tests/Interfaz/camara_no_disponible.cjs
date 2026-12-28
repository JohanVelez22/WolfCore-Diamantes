/**
 * WCD-UX-028 · Si la cámara no abre (sin permiso, no hay, ocupada o el navegador no la ofrece) la pantalla lo dice y se puede seguir.
 * Antes solo quedaba en la consola y el botón parecía no hacer nada.
 *
 *   node tests/Interfaz/camara_no_disponible.cjs   (ACTUAL=1 en el diseño de siempre)
 *
 * No guarda nada: abre los formularios de contrato, vehículos y compra directa y simula cada respuesta de la cámara.
 */
const { abrir, B } = require('./laboratorio.cjs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 400)));
};
const CASOS = [
    ['sin permiso', 'NotAllowedError', /no tiene permiso para usar la cámara/],
    ['sin cámara', 'NotFoundError', /No se encontró una cámara/],
    ['ocupada', 'NotReadableError', /Otro programa está usando la cámara/],
    ['otra falla', 'AbortError', /Revise que esté conectada/],
    ['no la ofrece', null, /no permite abrir la cámara/],
];
(async () => {
    const nueva = !process.env.ACTUAL;
    const { b, c, p, err } = await abrir({ nueva });
    await c.addInitScript(() => {
        const caso = new URLSearchParams(location.search).get('camara');
        if (caso === null) return;
        const media = caso === '' ? undefined : { getUserMedia: () => Promise.reject(new DOMException('prueba', caso)), enumerateDevices: () => Promise.resolve([]) };
        Object.defineProperty(navigator, 'mediaDevices', { value: media, configurable: true });
    });
    for (const ruta of ['compras', 'compras_vehiculos', 'compras_almacen']) {
        for (const [nombre, error, espera] of CASOS) {
            await p.goto(`${B}${ruta}?camara=${error || ''}`, { waitUntil: 'networkidle' });
            const recuadros = await p.locator('.wc-cupo').count();
            if (recuadros) {
                const tomar = p.locator('.wc-cupo button:has-text("Tomar foto")');
                if (await tomar.count()) await tomar.first().click();
                await p.waitForTimeout(300);
                const aviso = await p.locator('.wc-cupos ~ .wc-resumen-nota').innerText();
                ver(`${ruta}, ${nombre}: lo dice y deja adjuntar`, espera.test(aviso) && (await p.locator('.wc-cupo button:has-text("Adjuntar")').count()) === 3 && (await p.isHidden('.wc-cupo-rotulo')), aviso);
            } else {
                await p.locator('#btnAbrirCamara').click();
                await p.waitForSelector('.swal-overlay--show-modal', { timeout: 4000 }).catch(() => 0);
                const aviso = await p.innerText('.swal-overlay--show-modal').catch(() => 'sin aviso');
                ver(`${ruta}, ${nombre}: lo dice y se puede reintentar`, espera.test(aviso) && (await p.isHidden('#video')) && (await p.locator('#btnAbrirCamara').count()) === 1, aviso);
            }
        }
    }
    const errores = err.filter((x) => /^JS|^5/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    await b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA se detuvo: ' + String(e).slice(0, 700));
    process.exit(1);
});
