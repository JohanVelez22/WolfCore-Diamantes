// WCD-QA-012 · Centro de Remates en el navegador. El número entre corchetes es el caso de la lista de 65 de la orden (28-dic-2026); los demás
// están en tests/Financiero/remates.php. Uso: node tests/Interfaz/centro_remates.cjs, solo contra una copia _prueba: deja un remate hecho
// en la sede de prueba.admin. ACTUAL=1 lo corre en el diseño de siempre. Necesita prueba.admin y prueba.jefe (perfil ADMINISTRADOR) en la misma sede.
const L = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs');
let fallas = 0,
    hechas = 0;
const ver = (nombre, cumple, extra = '') => {
    hechas++;
    fallas += cumple ? 0 : 1;
    console.log((cumple ? 'OK     ' : 'FALLA  ') + nombre + (cumple ? '' : '  ' + JSON.stringify(extra)));
};
const uno = (q) => Number(L.sql(q));
const aviso = async (p) => {
    await p.waitForSelector('.swal-button', { timeout: 15000 });
    await p.click('.swal-button');
    await p.waitForSelector('.swal-overlay--show-modal', { state: 'hidden' });
};
const PANTALLAS = [
    ['1280 × 720', 1280, 720],
    ['1366 × 768', 1366, 768],
    ['1536 × 864', 1536, 864],
    ['1920 × 1080', 1920, 1080],
    ['768 × 1024', 768, 1024],
    ['390 × 844', 390, 844],
    ['360 × 800', 360, 800],
    ['1366 × 768 al 125 %', 1093, 614],
    ['1366 × 768 al 150 %', 911, 512],
    ['1366 × 768 al 175 %', 781, 439],
    ['1366 × 768 al 200 %', 683, 384],
    ['1440 × 900', 1440, 900],
    ['1024 × 768', 1024, 768],
    ['1440 × 900 al 125 %', 1152, 720],
    ['1536 × 864 al 125 %', 1229, 691],
    ['1920 × 1080 al 200 %', 960, 540],
];
/** Lo que se sale de la pantalla, botones cortados, números o palabras partidos en dos renglones y letra menor de 16 px. */
const medir = (p, raiz) =>
    p.evaluate((r) => {
        const ancho = document.documentElement.clientWidth,
            malos = [];
        if (document.documentElement.scrollWidth > ancho) malos.push('la página se corre de lado');
        document.querySelectorAll(r + ' *').forEach((e) => {
            const c = e.getBoundingClientRect();
            if (!c.width || !c.height || e.closest('.sr-only, thead')) return;
            const s = getComputedStyle(e);
            if (s.clipPath !== 'none') return;
            const nombre = (e.innerText || e.id || e.className).toString().slice(0, 30);
            if (c.right > ancho + 1 || c.left < -1) malos.push('se sale: ' + nombre);
            if (/^(BUTTON|A|SELECT|INPUT)$/.test(e.tagName) && e.tagName !== 'SELECT' && e.tagName !== 'INPUT' && e.scrollWidth > e.clientWidth + 1 && s.display !== 'inline') malos.push('cortado: ' + nombre);
            if ([...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim()) && parseFloat(s.fontSize) < 15.99) malos.push('letra de ' + s.fontSize + ': ' + nombre);
            for (const n of e.childNodes)
                if (n.nodeType === 3)
                    for (const x of n.textContent.matchAll(/[\p{L}\p{N}.$]{2,16}/gu)) {
                        const g = document.createRange();
                        g.setStart(n, x.index);
                        g.setEnd(n, x.index + x[0].length);
                        const altos = [...g.getClientRects()].filter((q) => q.width > 0).map((q) => Math.round(q.top));
                        if (new Set(altos).size > 1) malos.push('partido: ' + x[0]);
                    }
        });
        return [...new Set(malos)].slice(0, 6);
    }, raiz);

(async () => {
    const { b, c, p, err, B } = await L.abrir({ ancho: 1366, alto: 768, nueva: !process.env.ACTUAL });
    const sede = uno("SELECT fk_negocio_id FROM dipei.usuario WHERE usuario_usuario = 'prueba.admin'");
    // Un lote que dejó abierto una corrida interrumpida no deja entrar candidatos nuevos: se cancela como lo haría la persona
    L.sql(`SELECT dipei.fn_remate_cancelar(l.lote_id, ${sede}, u.usuario_id) FROM dipei.remate_lote l, dipei.usuario u WHERE l.fk_negocio = ${sede} AND l.lote_estado = 'A' AND l.fk_tipo_compra = 1 AND u.usuario_usuario = 'prueba.admin'`);
    // Cada corrida deja un remate hecho y gasta candidatos: si quedan menos de 8 corrientes, se atrasan contratos al día de la copia
    const faltan = 8 - uno(`SELECT count(*) FROM dipei.fn_remate_evaluar(${sede}, current_date) WHERE grupo = 'CANDIDATO' AND codigo <> 'ESPECIAL'`);
    if (faltan > 0) {
        L.sql(`SET dipei.abono_capital = 'on'; UPDATE dipei.compra c SET compra_fechaco = c.compra_fechaco - d.dias, compra_fechaorig = c.compra_fechaorig - d.dias, compra_fecvenci = c.compra_fecvenci - d.dias, compra_feculpago = c.compra_feculpago - d.dias
            FROM (SELECT v.compra_id, v.compra_fechaco - (current_date - interval '5 months 5 days')::date AS dias FROM dipei.fn_remate_evaluar(${sede}, current_date) e JOIN dipei.compra v ON v.compra_id = e.compra_id
                WHERE e.grupo = 'VIGENTE' AND v.compra_valpro = 0 AND v.compra_valorico = v.compra_valactual AND v.compra_fechaco > current_date - 60 ORDER BY v.compra_id DESC LIMIT ${faltan}) d WHERE d.compra_id = c.compra_id`);
    }
    await p.goto(B + 'centro_remates');
    if (await p.isVisible('#rmPreparar')) {
        ver('sin preparar solo se consulta: no se puede confirmar', await p.isDisabled('#rmConfirmar'));
        await p.click('#rmPreparar');
        await aviso(p);
    }
    if ((await p.innerText('#rmElegibles')).startsWith('Quitar')) await p.click('#rmElegibles');
    const filtrar = (v) => p.selectOption('#rmVer', v);
    await filtrar('CANDIDATO');
    await p.waitForTimeout(100);

    // ---- [39] tamaños y aumento
    for (const [nombre, width, height] of PANTALLAS) {
        await p.setViewportSize({ width, height });
        await p.evaluate(() => scrollTo(0, 0));
        await p.waitForTimeout(150);
        await p.evaluate(() => document.getElementById('rmOtros')?.setAttribute('open', ''));
        const malos = await medir(p, '#rm');
        const barra = await p.evaluate(() => {
            const r = document.getElementById('rmConfirmar').getBoundingClientRect();
            return r.top >= 0 && r.bottom <= innerHeight;
        });
        ver('[39] ' + nombre + ': nada cortado y letra desde 16 px', !malos.length, malos);
        if (height > 520) ver('[39] ' + nombre + ': Confirmar siempre a la vista', barra);
        await p.click('#rmFilas .btn-warning >> nth=0');
        const v = await medir(p, '#rmVAplazar');
        const guardar = await p.evaluate(() => {
            const r = document.getElementById('rmAGuardar').getBoundingClientRect();
            return r.top >= 0 && r.bottom <= innerHeight + 1;
        });
        ver('[39] ' + nombre + ': ventana de aplazar completa', !v.length && guardar, v);
        await p.keyboard.press('Escape');
    }
    await p.setViewportSize({ width: 1366, height: 768 });

    // ---- teclado
    await p.locator('#rmFilas .btn-warning').first().focus();
    await p.keyboard.press('Enter');
    ver('con el teclado se abre la ventana', await p.isVisible('#rmVAplazar[open]'));
    await p.keyboard.press('Escape');
    ver('al cerrar, el foco vuelve al botón', (await p.evaluate(() => document.activeElement.textContent)) === 'Aplazar');
    const numero = (await p.locator('#rmFilas .rm-numero').first().innerText()).replace(/\D/g, '');
    await p.fill('#rmBuscar', numero);
    await p.press('#rmBuscar', 'Enter');
    ver('escribir el número y Enter marca el contrato', /: 1 contrato,/.test(await p.innerText('#rmMarcados')) && /marcado/.test(await p.innerText('#rmBuscarNota')), await p.innerText('#rmBuscarNota'));
    await p.press('#rmBuscar', 'Enter');
    await p.fill('#rmBuscar', '');
    await p.press('#rmBuscar', 'Enter');

    // ---- [27] borrador
    await p.locator('#rmFilas .btn-warning').last().click();
    await p.click('input[value=AP06]');
    await p.click('[data-plazo=HOY]');
    const deHoy = await p.inputValue('#rmAFechaI');
    const quinto = await p.isVisible('#rmAQuinto');
    if (quinto) await p.click('#rmAQuinto');
    ver('fechas rápidas: hoy y hasta los cinco meses', deHoy === L.sql('SELECT current_date') && (!quinto || /cumple 5 meses/.test(await p.innerText('#rmAFechaN'))), [deHoy, quinto]);
    await p.keyboard.press('Escape');
    const cajas = p.locator('#rmFilas input[type=checkbox]');
    const contratos = [];
    for (let i = 0; i < 3; i++) {
        await cajas.nth(i).check();
        contratos.push(await p.locator('#rmFilas tr').nth(i).getAttribute('data-id'));
    }
    await p.click('#rmBorrador');
    await p.waitForFunction(() => /^Guardado/.test(document.getElementById('rmGuardado').textContent));
    await p.reload();
    ver('[27] al volver, el borrador conserva la selección y el filtro', /3 contratos/.test(await p.innerText('#rmMarcados')) && (await p.inputValue('#rmVer')) === 'CANDIDATO', await p.innerText('#rmMarcados'));

    // ---- [20] sin conexión al aplazar, y reintento
    const fila = p.locator('#rmFilas tr', { has: p.locator('.btn-warning') }).last();
    const aplazado = await fila.getAttribute('data-id');
    await fila.locator('.btn-warning').click();
    await p.click('input[value=AP02]');
    await p.click('[data-plazo=UNMES]');
    await c.setOffline(true);
    await p.click('#rmAGuardar');
    await p.waitForSelector('#rmARevision .rm-error');
    ver('[20] sin conexión lo dice y no pierde lo escrito', /No hay conexión/.test(await p.innerText('#rmARevision')) && (await p.isChecked('input[value=AP02]')));
    await c.setOffline(false);
    await p.click('#rmAGuardar');
    await p.waitForSelector('#rmVAplazar', { state: 'hidden' });
    ver('[20] al reintentar queda un solo aplazamiento', uno(`SELECT count(*) FROM dipei.remate_aplazamiento WHERE fk_compra = ${aplazado} AND estado = 'VIGENTE'`) === 1);

    // ---- [38] pantalla, PDF y Excel con los mismos totales
    await filtrar('CANDIDATO');
    await p.waitForTimeout(100);
    if ((await p.innerText('#rmElegibles')).startsWith('Quitar')) await p.click('#rmElegibles');
    await p.click('#rmElegibles');
    const [, n, capital] = (await p.innerText('#rmMarcados')).match(/([\d.]+) contratos?, .*\$([\d.]+)/);
    await p.click('#rmConfirmar');
    await p.waitForSelector('#rmVResumen[open]');
    const bajar = (formato) =>
        p.evaluate(async (f) => {
            const d = new URLSearchParams();
            d.append(document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content);
            d.append('formato', f);
            JSON.parse(document.getElementById('rmVResumen').dataset.elegidos).forEach((i) => d.append('compras[]', i));
            const r = await fetch(base_url('centro_remates_resumen'), { method: 'POST', body: d });
            return [...new Uint8Array(await r.arrayBuffer())];
        }, formato);
    const carpeta = fs.mkdtempSync(require('os').tmpdir() + '/remates-');
    fs.writeFileSync(carpeta + '/r.pdf', Buffer.from(await bajar('pdf')));
    fs.writeFileSync(carpeta + '/r.xlsx', Buffer.from(await bajar('excel')));
    const pdf = execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', carpeta + '/r.pdf', '-']).toString();
    const xlsx = L.xlsx(carpeta + '/r.xlsx', 'xl/worksheets/');
    // El pdftotext de Windows (xpdf) saca los números en la línea anterior a su rótulo: vale la primera fila de la tabla, que es «Se rematan»
    const [cuantos, plata] = [n, capital].map((x) => x.replace(/\./g, '\\.'));
    const enPdf = new RegExp(`Se rematan\\s+${cuantos}\\s.*${plata}|Capital\\s*\\n\\s*${cuantos}\\s+[\\d.]+\\s+[\\d.]+\\s+\\$${plata}\\s[\\s\\S]*Se rematan`).test(pdf);
    const enExcel = xlsx.includes('>' + capital.replace(/\./g, ''));
    ver('[38] el resumen, el PDF y el Excel dan el mismo total', enPdf && enExcel && (await p.innerText('#rmRCuerpo')).includes('$' + capital), n + ' ' + capital + (enPdf ? '' : pdf.slice(0, 600)) + (enExcel ? '' : xlsx.slice(0, 900)));
    fs.rmSync(carpeta, { recursive: true });

    // ---- [18] [19] doble clic y dos personas a la vez
    const elegidos = JSON.parse(await p.getAttribute('#rmVResumen', 'data-elegidos'));
    const otra = await L.abrir({ usuario: 'prueba.jefe', nueva: !process.env.ACTUAL });
    await otra.p.goto(B + 'centro_remates');
    const cuentas = () => L.sql(`SELECT (SELECT count(*) FROM dipei.retiro WHERE fk_negocio = ${sede}), (SELECT count(*) FROM dipei.caja WHERE fk_negocio = ${sede}), (SELECT count(*) FROM dipei.remate_acta)`).split('|').map(Number);
    const antes = cuentas();
    const lote = uno(`SELECT lote_id FROM dipei.remate_lote WHERE fk_negocio = ${sede} AND lote_estado = 'A'`);
    const enviar = (q) =>
        q.evaluate(
            async ([lote, ids]) => {
                const cuerpo = async (extra) => {
                    const d = new URLSearchParams();
                    d.append(document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content);
                    ids.forEach((i) => d.append('compras[]', i));
                    Object.entries(extra).forEach(([k, v]) => d.append(k, v));
                    return d;
                };
                const pedir = async (ruta, extra) => (await fetch(base_url(ruta), { method: 'POST', body: await cuerpo(extra), headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
                const { huella } = await pedir('centro_remates_resumen', {});
                const datos = { lote, huella, observacion: 'Prueba de laboratorio' };
                return (await Promise.all([pedir('centro_remates_confirmar', datos), pedir('centro_remates_confirmar', datos)])).map((r) => r.acta || r.error);
            },
            [lote, elegidos],
        );
    const actas = (await Promise.all([enviar(p), enviar(otra.p)])).flat();
    const despues = cuentas();
    ver('[18] [19] doble clic y dos personas a la vez: una sola acta', typeof actas[0] === 'number' && new Set(actas).size === 1, actas);
    ver('[18] [19] un retiro y un ingreso de caja por contrato, ni uno más', despues[0] - antes[0] === elegidos.length && despues[1] - antes[1] === elegidos.length && despues[2] - antes[2] === 1, [antes, despues, elegidos.length]);

    // ---- [26] reimpresión
    for (const f of ['pdf', 'pdf', 'excel']) await p.evaluate((u) => fetch(u), B + 'remates_acta?id=' + actas[0] + '&formato=' + f);
    ver('[26] imprimir el acta otra vez no repite movimientos', JSON.stringify(cuentas()) === JSON.stringify(despues));

    // ---- las demás pantallas del menú
    for (const ruta of ['remates_acta?id=' + actas[0], 'remates_articulos?acta=' + actas[0], 'remates_aplazamientos', 'remates_promesas', 'remates_historial', 'remates_informes', 'remates_configuracion', 'remates_pendientes']) {
        await p.goto(B + ruta);
        const malos = [];
        for (const [nombre, width, height] of [1, 4, 6, 9, 11, 12].map((n) => PANTALLAS[n])) {
            await p.setViewportSize({ width, height });
            await p.waitForTimeout(100);
            for (const m of await medir(p, '.rm')) malos.push(nombre + ' ' + m);
        }
        ver('[39] ' + ruta.replace(/\?.*/, '') + ': nada cortado', !malos.length, malos);
    }
    // El 422 es el borrador que una pestaña intenta guardar cuando la otra persona ya confirmó: la base lo rechaza y está bien
    const errores = err.concat(otra.err).filter((e) => !/ERR_INTERNET_DISCONNECTED|status of 422/.test(e));
    ver('sin errores en el navegador ni en el servidor', !errores.length, errores);
    await otra.b.close();
    await b.close();
    console.log(`\n${fallas ? 'HAY FALLAS' : 'TODO CUADRA'}: ${hechas} comprobaciones, ${fallas} fallas`);
    process.exit(fallas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA  ' + e.message.slice(0, 900));
    process.exit(1);
});
