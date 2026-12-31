/**
 * WCD-UX-016: avisos y ventanas de confirmación de Contratos y Renovaciones en pantallas chicas, con letra extragrande y
 * con zoom de 200 %, y manejo de los artículos solo con el teclado. No guarda nada.
 *
 *   node tests/Interfaz/avisos_y_teclado.cjs      FOTOS=/carpeta
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 400)));
};
/** Cada botón de la ventana se puede llevar a la vista, no queda tapado y la ventana no se sale. */
const medir = () => {
    const v = document.querySelector('dialog[open]') || document.querySelector('.swal-overlay--show-modal .swal-modal');
    if (!v) return 'no se abrió';
    const W = document.documentElement.clientWidth,
        H = innerHeight,
        q = v.getBoundingClientRect(),
        f = [];
    if (q.left < 0 || q.right > W + 0.5) f.push(`se sale a lo ancho ${Math.round(q.left)} a ${Math.round(q.right)} de ${W}`);
    if (v.scrollWidth > v.clientWidth + 1) f.push(`se desplaza de lado ${v.scrollWidth - v.clientWidth}px`);
    for (const b of [...v.querySelectorAll('button')].filter((e) => e.offsetWidth)) {
        b.scrollIntoView({ block: 'nearest' });
        const z = b.getBoundingClientRect(),
            t = document.elementFromPoint((z.left + z.right) / 2, (z.top + z.bottom) / 2);
        if (z.top < -0.5 || z.bottom > H + 0.5 || z.left < 0 || z.right > W + 0.5) f.push(`«${b.innerText}» queda fuera`);
        else if (!t || !(b === t || b.contains(t))) f.push(`«${b.innerText}» tapado`);
        if (z.height < 44) f.push(`«${b.innerText}» bajo ${Math.round(z.height)}`);
        if (b.scrollWidth > b.clientWidth + 1) f.push(`«${b.innerText}» cortado`);
    }
    for (const e of v.querySelectorAll('dt,dd,h2,.swal-text,.swal-title')) {
        const r = document.createRange();
        r.selectNodeContents(e);
        const z = r.getBoundingClientRect();
        if (z.right > q.right - 4 || e.scrollWidth > e.clientWidth + 1) f.push(`«${e.innerText.slice(0, 20)}» se sale`);
    }
    return f.join('; ');
};
(async () => {
    const dir = process.env.FOTOS;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const s = await abrir({ escala: dir ? 2 : 1 });
    const p = s.p;
    const quieto = () => p.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(350);
    };
    // Uno que deba meses: si está al día, la pantalla pregunta por el pago adelantado y no es lo que se mide aquí
    const contrato = sql(
        `select compra_compra from dipei.compra join dipei.usuario on usuario_usuario='prueba.admin' and usuario.fk_negocio_id=compra.fk_negocio where fk_estado_compra=1 and fk_tipo_compra=1 and compra_fechaco between current_date - 400 and current_date - 60 and (select pendientes from dipei.fn_contrato_meses(compra_id, current_date)) between 2 and 6 order by (compra_compra between 10000001 and 10099999) desc, compra_id desc limit 1`,
    );
    if (!contrato) throw new Error('la copia no tiene un contrato con dos a seis meses pendientes en la sede de prueba.admin');
    for (const [w, h, letra] of [
        [320, 568, 'normal'],
        [320, 568, 'extragrande'],
        [390, 844, 'extragrande'],
        [683, 384, 'extragrande'],
        [1366, 768, 'normal'],
    ]) {
        const t = `${w}x${h} ${letra}`;
        await p.setViewportSize({ width: w, height: h });
        await p.goto(B + 'compras', { waitUntil: 'networkidle' });
        await p.evaluate((l) => localStorage.setItem('wc-pref', JSON.stringify({ letra: l })), letra);
        await p.goto(B + 'compras', { waitUntil: 'networkidle' });
        const foto = async (n) => dir && (await p.screenshot({ path: `${dir}/${n}-${w}-${letra}.png` }));
        // Aviso: contrato sin artículos completos
        await p.evaluate(() => void swal('Revise los artículos', 'Al artículo 2 (CADENA ORO 18K NACIONAL TEJIDO CARTIER 60 CM CON DIJE) le falta el valor. No se guardó nada.', 'warning'));
        await p.waitForTimeout(400);
        let r = await p.evaluate(medir);
        ver(`aviso ${t}`, r === '', r);
        await foto('aviso');
        await cerrar();
        // Confirmar contrato
        await p.fill('#cedula', '99031' + String(Date.now()).slice(-6));
        await p.press('#cedula', 'Tab');
        await p.waitForTimeout(700);
        await cerrar();
        for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: 'MARÍA DE LOS ÁNGELES', apellidos: 'FICTICIO', direccion: 'CALLE 1', email: 'cliente@prueba.local' })) await p.fill('#' + k, v);
        await p.evaluate(() => {
            $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
            if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
        });
        await quieto();
        await p.evaluate(() => {
            const q = (n) => document.querySelector(`#tablaArticulos [name^="${n}"]`);
            q('Detalle_Articulo').value = 'CADENA ORO 18K NACIONAL';
            q('Peso_Articulo').value = '9.8';
            q('Precioso_Oro').value = '9';
            q('Valor_Articulo').value = '12,345,678';
            q('Valor_Articulo').dispatchEvent(new Event('change', { bubbles: true }));
        });
        await p.click('#guardarContrato');
        await p.waitForTimeout(500);
        r = await p.evaluate(medir);
        ver(`confirmar contrato ${t}`, r === '', r);
        await foto('confirmar-contrato');
        await p.keyboard.press('Escape');
        // Confirmar renovación
        await p.evaluate(() => sessionStorage.clear());
        await p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
        await p.fill('#rnTexto', contrato);
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${contrato}")`);
        await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        await p.waitForTimeout(400);
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        await p.waitForTimeout(500);
        r = await p.evaluate(medir);
        ver(`confirmar renovación ${t}`, r === '', r);
        await foto('confirmar-renovacion');
        await p.keyboard.press('Escape');
        await p.evaluate(() => sessionStorage.clear());
    }
    // Solo con el teclado: agregar, quitar y deshacer
    await p.evaluate(() => localStorage.removeItem('wc-pref'));
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    const enfocado = () => p.evaluate(() => (document.activeElement.innerText || document.activeElement.name || document.activeElement.getAttribute('aria-label') || '').trim());
    const filas = () => p.locator('#tablaArticulos > tbody > tr').count();
    await p.focus('.dl-agregar-articulo button');
    await p.keyboard.press('Enter');
    await quieto();
    await p.waitForTimeout(300);
    ver('teclado: Agregar crea el artículo 2 y lleva el cursor a él', (await filas()) === 2 && (await p.evaluate(() => !!document.activeElement.closest('#tablaArticulos tbody tr:nth-child(2)'))), await enfocado());
    await p.locator('#tablaArticulos > tbody > tr').nth(1).locator('[name^=Detalle]').fill('RELOJ');
    await p.locator('#tablaArticulos > tbody > tr').nth(1).locator('[id=EliminarFila]').focus();
    const aro = await p.evaluate(() => getComputedStyle(document.activeElement).outlineStyle + parseFloat(getComputedStyle(document.activeElement).outlineWidth));
    ver('teclado: el foco en Quitar se ve', /^solid[2-9]/.test(aro), aro);
    await p.keyboard.press('Space');
    await p.waitForTimeout(400);
    ver('teclado: Quitar deja un artículo', (await filas()) === 1);
    ver('teclado: el cursor no se pierde', (await p.evaluate(() => document.activeElement !== document.body)), await enfocado());
    await p.focus('#avisoQuitado button');
    await p.keyboard.press('Enter');
    await p.waitForTimeout(400);
    ver('teclado: Deshacer lo devuelve', (await filas()) === 2 && (await p.locator('#tablaArticulos > tbody > tr').nth(1).locator('[name^=Detalle]').inputValue()) === 'RELOJ');
    console.log(malas ? `${malas} fallas` : 'TODO OK', [...new Set(s.err)].slice(0, 3));
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 600));
    process.exit(1);
});
