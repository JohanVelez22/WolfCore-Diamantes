/**
 * WCD-UX-023: los tiquetes de contratos y renovaciones caben en el papel de 80 mm (72 mm de impresión), sin partir fechas.
 *
 *   node tests/Interfaz/tiquetes_80mm.cjs             (BASE=... para CodeIgniter)
 *   SALIDA=carpeta node tests/Interfaz/tiquetes_80mm.cjs   guarda además el PDF de cada uno
 *
 * Solo lee. Comprueba la hoja y el PDF del navegador, no una impresora de verdad.
 */
const fs = require('fs');
const path = require('path');
const { abrir, B, sql } = require('./laboratorio.cjs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + String(d).slice(0, 300)));
};
(async () => {
    const s = await abrir({ nueva: !process.env.ACTUAL });
    const [llave, factura, tipo, compra, sede] = sql(`select p.prorroga_key, p.fk_factura, p.fk_tipo_compra, p.fk_compra, p.fk_nego from dipei.prorroga p
        where p.prorroga_activa and p.fk_factura is not null order by p.prorroga_id desc limit 1`).split('|');
    const abono = sql('select max(abono_capital_id) from dipei.abono_capital');
    const tiquetes = {
        'comprobante de renovación': `comprobantePOS?idTipo=${llave}&tipo=PRORROGA&tico=${tipo}&n=${sede}`,
        'factura de renovación': `facturaPOS?idFactura=${factura}&tipo=PRORROGA`,
        'historial de renovaciones': `historialPOS?compraId=${compra}`,
        'abono a capital': `abono_capital_tiquete?id=${abono}`,
    };
    if (!abono) {
        console.log('AVISO esta base no tiene abonos a capital: ese tiquete no se comprueba');
        delete tiquetes['abono a capital'];
    }
    for (const [nombre, ruta] of Object.entries(tiquetes)) {
        const q = await s.c.newPage();
        await q.addInitScript(() => { window.print = () => {}; window.close = () => {}; });
        const r = await q.goto(B + ruta, { waitUntil: 'load' });
        if (nombre.startsWith('historial') && !(await r.text()).trim()) {
            console.log('AVISO la última renovación es de otra sede: el historial no se comprueba');
            await q.close();
            continue;
        }
        const m = await q.evaluate(() => {
            const e = document.querySelector('#imprimible');
            if (!e) return null;
            const caja = e.getBoundingClientRect();
            const afuera = [...e.querySelectorAll('*')].filter((x) => x.getBoundingClientRect().right > caja.right + 1).map((x) => x.textContent.trim()).slice(0, 3);
            // Una fecha partida ocupa más de una línea
            const partidas = [...e.querySelectorAll('td')].filter((x) => /^(\d{2}\/\d{2}\/\d{4}|\d{4}-\d{2}-\d{2})$/.test(x.textContent.trim())).filter((x) => { const l = document.createRange(); l.selectNodeContents(x); return new Set([...l.getClientRects()].map((c) => Math.round(c.top))).size > 1; });
            return { ancho: (caja.width * 25.4) / 96, afuera, partidas: partidas.map((x) => x.textContent) };
        });
        ver(`${nombre}: abre`, r.status() === 200 && m, r.status() + ' ' + ruta);
        if (m) {
            ver('  72 mm, sin nada por fuera', m.ancho <= 72.1 && !m.afuera.length, JSON.stringify(m));
            ver('  fechas completas en una línea', !m.partidas.length, m.partidas);
        }
        if (process.env.SALIDA && m) {
            fs.mkdirSync(process.env.SALIDA, { recursive: true });
            await q.pdf({ path: path.join(process.env.SALIDA, nombre.replace(/\W+/g, '-') + '.pdf'), width: '80mm', height: '297mm', margin: { left: '4mm', right: '4mm', top: '2mm', bottom: '2mm' }, printBackground: true });
        }
        await q.close();
    }
    console.log(malas ? malas + ' FALLAS' : 'TODO OK');
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 600));
    process.exit(1);
});
