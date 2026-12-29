/**
 * WCD-UX-032: los avisos de la esquina dan tiempo de leerse. Un error se queda hasta cerrarlo; los demás duran 8 segundos o más, según lo
 * que hay que leer, y esperan con el mouse encima o el teclado dentro. «Sin conexión» se quita solo cuando vuelve la conexión. Ninguno
 * tapa los botones de guardar.
 *
 *   node tests/Interfaz/avisos_duran.cjs   (ACTUAL=1 diseño de siempre; FOTOS=/carpeta)
 */
const { abrir, B } = require('./laboratorio.cjs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + d));
};
(async () => {
    const s = await abrir({ nueva: !process.env.ACTUAL });
    const p = s.p;
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await p.clock.install();
    const avisa = (o) => p.evaluate((x) => void dlAviso(x), o);
    const hay = (t) => p.locator(`.dl-aviso:has-text("${t}")`).count();
    const pasan = async (ms) => {
        await p.clock.runFor(ms);
    };
    await avisa({ tipo: 'exito', titulo: 'Guardado', texto: 'Listo' });
    await avisa({ tipo: 'error', titulo: 'No se guardó', texto: 'Revise el valor' });
    await avisa({ tipo: 'aviso', titulo: 'Atención', texto: 'Este aviso es más largo y se necesita más tiempo para leerlo completo sin afán, palabra por palabra, hasta el final.' });
    await p.waitForTimeout(700); // que termine de entrar
    if (process.env.FOTOS) await p.screenshot({ path: process.env.FOTOS + '/avisos.png' });
    const estorba = await p.evaluate(() => {
        const g = document.querySelector('#guardarContrato').getBoundingClientRect();
        return [...document.querySelectorAll('.dl-aviso')].some((a) => {
            const q = a.getBoundingClientRect();
            return q.bottom > g.top && q.top < g.bottom && q.right > g.left && q.left < g.right;
        });
    });
    ver('no tapan el botón de guardar', !estorba);
    const cerrar = await p.locator('.dl-aviso-cerrar').first().boundingBox();
    ver('el botón de cerrar mide al menos 44 px', Math.round(cerrar.width) >= 44 && Math.round(cerrar.height) >= 44, JSON.stringify(cerrar));
    await pasan(6500);
    ver('a los 7 segundos y medio siguen los tres', (await p.locator('.dl-aviso').count()) === 3);
    await pasan(1500);
    ver('el corto se va después de 8 segundos y el largo sigue', !(await hay('Guardado')) && (await hay('Atención')) === 1);
    await p.locator('.dl-aviso:has-text("Atención") .dl-aviso-cerrar').focus();
    await pasan(60000);
    ver('con el teclado dentro no se va', (await hay('Atención')) === 1);
    await p.locator('.dl-aviso:has-text("Atención") .dl-aviso-cerrar').blur();
    await pasan(5000);
    ver('al salir sí', !(await hay('Atención')));
    ver('el error se queda más de un minuto', (await hay('No se guardó')) === 1);
    await p.locator('.dl-aviso:has-text("No se guardó") .dl-aviso-cerrar').click();
    await pasan(1000);
    ver('  hasta que se cierra', !(await hay('No se guardó')));
    await p.evaluate(() => {
        window.dispatchEvent(new Event('offline'));
        window.dispatchEvent(new Event('offline'));
    });
    await pasan(60000);
    ver('sin conexión: un solo aviso, y se queda', (await hay('Sin conexión')) === 1);
    await p.evaluate(() => window.dispatchEvent(new Event('online')));
    ver('al volver la conexión se cambia por «Conexión recuperada»', !(await hay('Sin conexión')) && (await hay('Conexión recuperada')) === 1);
    console.log(malas ? malas + ' fallas' : 'TODO CUMPLE');
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 500));
    process.exit(1);
});
