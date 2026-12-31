/**
 * WCD-QA-018: la parte de Remates de la orden del 28-dic-2026, en el navegador y en los dos diseños.
 *
 *  Candidatos desde los cuatro meses de calendario y evaluación con cualquier fecha, sin corte fijo. Aplazar con plantilla y autorización de
 *  gerencia. Con el remate abierto pagan 1 de 5, 2 de 4 y 5 de 5 meses: salen solos y no vuelven a entrar. Remate de un contrato con cinco
 *  artículos y su compra en una sola operación (las compras 2, 1 y 2 están en recorrido_remate.cjs). Anulaciones en orden, doble clic, caja,
 *  permisos de la cajera, acta y Excel.
 *
 *   node tests/Interfaz/cierre_remates.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/cierre_remates.cjs   diseño de siempre
 *   FOTOS=/carpeta
 *
 * Crea clientes y contratos ficticios: solo en una copia _prueba, sin remate abierto en la sede de prueba.admin. Necesita prueba.admin,
 * prueba.jefe (ADMINISTRADOR) y prueba.cajero (CAJERO) en la misma sede, y pdftotext.
 */
const L = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS;
let fallas = 0,
    hechas = 0;
const ver = (nombre, obtenido, esperado = true) => {
    const cumple = JSON.stringify(obtenido) === JSON.stringify(esperado);
    hechas++;
    fallas += cumple ? 0 : 1;
    console.log((cumple ? 'OK     ' : 'FALLA  ') + nombre + (cumple ? '' : `  esperado ${JSON.stringify(esperado)}, obtenido ${JSON.stringify(obtenido)}`.slice(0, 700)));
};
const uno = (q) => L.sql(q).split('\n')[0];
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();

(async () => {
    const [usuario, sede] = uno("SELECT usuario_id, fk_negocio_id FROM dipei.usuario WHERE usuario_usuario = 'prueba.admin'").split('|');
    if (uno(`SELECT count(*) FROM dipei.remate_lote WHERE fk_negocio = ${sede} AND lote_estado = 'A'`) !== '0') throw new Error('La sede ya tiene un remate abierto');
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const persona = uno(`INSERT INTO dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email)
        VALUES ('99040${String(Date.now()).slice(-6)}', 'CLIENTE', 'FICTICIO', 66001, 'CALLE 1', '3001234567', 'cliente@prueba.local') RETURNING persona_id`);
    const avaluador = uno(`SELECT min(avaluador_id) FROM dipei.avaluador WHERE fk_negocio = ${sede} AND avaluador_estado`);
    let numero = Number(uno(`SELECT GREATEST(COALESCE(max(compra_compra), 0), 10004000) FROM dipei.compra WHERE fk_negocio = ${sede} AND compra_compra BETWEEN 10000001 AND 10099999`));
    /** Contrato de $1.000.000 al 7 % firmado en la fecha SQL dada. */
    const crear = (fecha, articulos = ['CADENA', 'ANILLO']) => {
        numero++;
        const id = uno(`SELECT dipei.fn_compra_nueva(${persona}, ${sede}, ${usuario}, ${avaluador}, ${numero}, 1, (${fecha})::date, 4, 1000000, 7, 'PRUEBA REMATES', '47', 1, null, false, 0)`);
        articulos.forEach((a, i) => {
            const v = 1000000 / articulos.length;
            L.sql(`INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) VALUES (${i + 1}, ${id}, 47, '${a}', 5, 5, ${v}, ${v}, true, ${v})`);
        });
        return { id, numero: String(numero) };
    };
    const evaluar = (c, fecha = 'current_date') => uno(`SELECT codigo FROM dipei.fn_remate_evaluar(${sede}, (${fecha})::date) WHERE compra_id = ${c.id}`);
    const meses = (c) => uno(`SELECT c.fk_estado_compra, m.pendientes, COALESCE(m.habiles::text, 'no'), m.estado_antes, round(c.compra_valactual) FROM dipei.compra c, dipei.fn_contrato_meses(c.compra_id, current_date) m WHERE c.compra_id = ${c.id}`);
    const caja = () => uno(`SELECT count(*) FILTER (WHERE caja_activa), COALESCE(sum(caja_ingreso) FILTER (WHERE caja_activa), 0)::bigint, COALESCE(sum(caja_egreso) FILTER (WHERE caja_activa), 0)::bigint FROM dipei.caja WHERE fk_negocio = ${sede}`).split('|').map(Number);
    const resta = (a, b) => a.map((v, i) => v - b[i]);
    const articulos = (c) => L.sql(`SELECT estado, count(*) FROM dipei.fn_remate_articulos(${sede}) WHERE compra = ${c.id} GROUP BY 1 ORDER BY 1`).replace(/\n/g, ' ');
    const cuantos = (t) => Number(uno(`SELECT count(*) FROM dipei.${t}`));

    const sesiones = [];
    const entrar = async (quien) => {
        const s = await L.abrir({ usuario: quien, alto: 768, nueva, escala: dir ? 2 : 1 });
        s.p.setDefaultTimeout(60000);
        sesiones.push(s);
        return s;
    };
    const foto = async (p, n) => {
        if (!dir) return;
        await p.setViewportSize({ width: 1366, height: 1000 });
        await p.waitForTimeout(500);
        await p.screenshot({ path: `${dir}/${nueva ? 'nuevo' : 'siempre'}-${n}.png` });
        await p.setViewportSize({ width: 1366, height: 768 });
    };
    const aviso = async (p) => {
        const t = limpio(await p.innerText('.swal-overlay--show-modal'));
        await p.locator('.swal-overlay--show-modal .swal-button').first().click();
        await p.waitForSelector('.swal-overlay--show-modal', { state: 'hidden' });
        return t;
    };
    const centro = async (p) => {
        await p.goto(L.B + 'centro_remates');
        await p.waitForLoadState('networkidle');
        await p.selectOption('#rmVer', 'TODOS');
    };
    const filaDe = async (p, c) => {
        await p.fill('#rmBuscar', c.numero);
        await p.waitForTimeout(300);
        const f = p.locator(`#rmFilas tr[data-id="${c.id}"]`);
        await f.waitFor();
        return f;
    };

    // ---------- 1. Desde los cuatro meses, con cualquier fecha ----------
    const casi = crear("current_date - interval '4 months' + interval '1 day'"),
        justo = crear("current_date - interval '4 months'"),
        impago = crear("current_date - interval '5 months'");
    const cajera = await entrar('prueba.cajero');
    let p = cajera.p;
    await centro(p);
    ver('le falta un día para los cuatro meses: no es candidato', evaluar(casi) === 'VIGENTE');
    ver('cumple hoy los cuatro meses: es candidato y sale en la lista', [(await (await filaDe(p, justo)).count()) === 1, evaluar(justo) !== 'VIGENTE'], [true, true]);
    const ponerFecha = async (dias) => {
        await p.fill('#rmFecha', uno(`SELECT current_date - ${dias}`));
        // La lista llega por AJAX: se espera esa respuesta, no solo que la página esté quieta
        await Promise.all([p.waitForResponse((r) => r.url().includes('centro_remates_datos?fecha=')), p.locator('#rmFecha').dispatchEvent('change')]);
        await p.waitForLoadState('networkidle');
        await p.waitForTimeout(300);
    };
    await ponerFecha(1);
    ver('evaluado con la fecha de ayer, todavía no estaba', [/Vigente/.test(await (await filaDe(p, justo)).innerText()), evaluar(justo, 'current_date - 1')], [true, 'VIGENTE']);
    ver('las fechas no están atadas a un día del mes: se evalúa cualquier día', [1, 9, 15, 17, 22].map((d) => (d ? L.sql(`SELECT count(*) > 0 FROM dipei.fn_remate_evaluar(${sede}, current_date - ${d})`) : '')), ['t', 't', 't', 't', 't']);
    await ponerFecha(0);
    ver('consultar no prepara ni cambia nada', [uno(`SELECT count(*) FROM dipei.remate_lote WHERE fk_negocio = ${sede} AND lote_estado = 'A'`), meses(impago).split('|')[0]], ['0', '1']);

    // ---------- 2. Preparar hoy y pagar con el remate abierto ----------
    const cinco = crear("current_date - interval '4 months' - interval '5 days'", ['ANILLO', 'CADENA', 'PULSERA', 'ARETES', 'DIJE']);
    const pagos = [
        { c: crear("current_date - interval '5 months'"), debe: 5, paga: 1, queda: '1|4|4|DESBLOQUEADO|1000000' },
        { c: crear("current_date - interval '4 months'"), debe: 4, paga: 2, queda: '1|2|2|DESBLOQUEADO|1000000' },
        { c: crear("current_date - interval '5 months'"), debe: 5, paga: 5, queda: '1|0|no|AL_DIA|1000000' },
    ];
    await p.goto(L.B + 'centro_remates');
    await p.click('#rmPreparar');
    await aviso(p);
    const lote = uno(`SELECT lote_id FROM dipei.remate_lote WHERE fk_negocio = ${sede} AND lote_estado = 'A'`);
    ver('la cajera prepara cuando se lo piden y entran los candidatos', [lote !== '', [justo, impago, cinco, ...pagos.map((x) => x.c)].every((c) => meses(c).startsWith('8|')), meses(casi).split('|')[0]], [true, true, '1']);
    await foto(p, '1-remate-preparado');
    const buscarRenovacion = async (c) => {
        await p.goto(L.B + 'renovacion_compras', { waitUntil: 'networkidle' });
        if (nueva) {
            await p.fill('#rnTexto', c.numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
        } else {
            await p.fill('#compra_compra', c.numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
            await p.waitForFunction(() => !window.jQuery.active);
        }
    };
    for (const { c, debe, paga, queda } of pagos) {
        const antes = caja();
        await buscarRenovacion(c);
        if (nueva) await p.locator(`.rn-mes:has-text("Pagar ${paga} mes")`).first().click();
        else {
            await p.fill('#mesesRenovar', String(paga));
            await p.click('#btnAgregar');
        }
        await p.waitForSelector(`#resultadoRenovacion .rr-contrato:has-text("${c.numero}")`);
        const nav = p.waitForNavigation({ waitUntil: 'load' }).catch(() => 0);
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        if (nueva) await p.locator('dialog[open] [data-wc-confirmar]').click();
        await nav;
        const dice = await aviso(p);
        ver(`debía ${debe} y paga ${paga}: sale de remate con ${debe - paga} pendientes`, [meses(c), /salió de remate/.test(dice)], [queda, true]);
        ver('  entra a la caja una sola vez lo que pagó', resta(caja(), antes), [1, 70000 * paga, 0]);
    }
    await centro(p);
    ver('el remate sigue abierto para los demás', [uno(`SELECT lote_estado FROM dipei.remate_lote WHERE lote_id = ${lote}`), meses(impago).split('|')[0]], ['A', '8']);
    await p.click('#rmActualizar');
    await aviso(p);
    ver('«Actualizar lista» no vuelve a incluir a los que pagaron', pagos.map(({ c }) => meses(c)), pagos.map((x) => x.queda));
    await p.selectOption('#rmVer', 'TODOS');
    const filaPago = await filaDe(p, pagos[0].c);
    ver('en la lista aparece como renovado y no se puede marcar', [/Renovado/.test(await filaPago.innerText()), await filaPago.locator('input[type=checkbox]:enabled').count()], [true, 0]);
    await foto(p, '2-pago-un-mes-sale');

    // ---------- 3. Aplazar con plantilla; la cajera no pasa de ahí ----------
    const deuda = () => uno(`SELECT fk_estado_compra, compra_valorico, compra_valactual, compra_sobre, compra_valpro, compra_fecvenci FROM dipei.compra WHERE compra_id = ${impago.id}`);
    const antesAplazar = [caja(), deuda()];
    let fila = await filaDe(p, impago);
    await fila.locator('button', { hasText: 'Aplazar' }).click();
    await p.click('input[value=AP06]');
    await p.click('[data-plazo=MANANA]');
    await foto(p, '3-aplazar-con-plantilla');
    await p.click('#rmAGuardar');
    await p.waitForSelector('#rmVAplazar', { state: 'hidden' });
    ver('la cajera aplaza con una plantilla: queda por autorizar', evaluar(impago), 'POR_AUTORIZAR');
    const [retiros, actas, compras] = ['retiro', 'remate_acta', 'compra'].map(cuantos);
    const negado = await p.evaluate(
        async ([l, ids]) => {
            const r = {};
            for (const ruta of ['centro_remates_confirmar', 'centro_remates_autorizar', 'centro_remates_cancelar', 'remates_comprar', 'remates_motivo', 'remates_regla']) {
                const d = new URLSearchParams({ lote: l, 'compras[]': ids, 'articulo[]': '1', 'precio[1]': '1000', codigo: 'AP01', nombre: 'X', meses: '1' });
                d.append(document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content);
                const x = await fetch(base_url(ruta), { method: 'POST', body: d, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                r[ruta] = x.status + (x.redirected ? ' ' + new URL(x.url).pathname : '');
            }
            return r;
        },
        [lote, cinco.id],
    );
    ver('la cajera no confirma, autoriza, cancela, compra ni configura, aunque envíe la petición a mano', [evaluar(impago), ...['retiro', 'remate_acta', 'compra'].map(cuantos), uno(`SELECT lote_estado FROM dipei.remate_lote WHERE lote_id = ${lote}`), Object.values(negado).every((x) => x.startsWith('403') || x.includes(' '))], ['POR_AUTORIZAR', retiros, actas, compras, 'A', true]);
    const jefe = await entrar('prueba.jefe');
    p = jefe.p;
    await centro(p);
    fila = await filaDe(p, impago);
    await foto(p, '4-gerencia-autoriza');
    await fila.locator('button', { hasText: 'Autorizar' }).first().click();
    await p.waitForFunction(() => !/Falta autorizar/.test(document.getElementById('rmFilas').textContent));
    ver('la gerencia autoriza: aplazado, sin tocar deuda ni caja', [evaluar(impago), caja(), deuda()], ['APLAZADO', ...antesAplazar]);

    // ---------- 4. Remate conjunto de cinco artículos ----------
    fila = await filaDe(p, cinco);
    if ((await p.innerText('#rmElegibles')).startsWith('Quitar')) await p.click('#rmElegibles');
    await fila.locator('input[type=checkbox]').check();
    ver('se marca el contrato completo, con sus cinco artículos', /: 1 contrato, 5 artículos/.test(await p.innerText('#rmMarcados')));
    await p.click('#rmConfirmar');
    await p.waitForSelector('#rmVResumen[open]');
    await foto(p, '5-resumen-cinco-articulos');
    await p.check('#rmRSeguro');
    let antes = caja();
    await p.locator('#rmRConfirmar').dblclick({ noWaitAfter: true }).catch(() => 0);
    await p.waitForURL(/remates_acta/);
    const [retiro, total] = uno(`SELECT retiro_retiro, retiro_valor_total::bigint FROM dipei.retiro WHERE fk_compra = ${cinco.id} AND retiro_estado`).split('|');
    ver('doble clic en Confirmar: un retiro, un ingreso y los cinco en remate', [resta(caja(), antes), articulos(cinco), cuantos('remate_acta')], [[1, Number(total), 0], 'EN_REMATE|5', actas + 1]);
    ver('los que no se marcaron no se remataron', [justo, impago, ...pagos.map((x) => x.c)].map((c) => meses(c).split('|')[0]), ['1', '1', '1', '1', '1']);
    await foto(p, '6-acta');
    const acta = new URL(p.url()).searchParams.get('id');
    const bajar = async (formato) => (await jefe.c.request.get(`${L.B}remates_acta?id=${acta}&formato=${formato}`)).body();
    const carpeta = fs.mkdtempSync(require('os').tmpdir() + '/remates-');
    fs.writeFileSync(carpeta + '/a.pdf', await bajar('pdf'));
    fs.writeFileSync(carpeta + '/a.xlsx', await bajar('excel'));
    const papel = limpio(execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', carpeta + '/a.pdf', '-']).toString());
    const libro = L.xlsx(carpeta + '/a.xlsx');
    ver('el acta en PDF y en Excel traen el contrato y el capital', [papel.includes(cinco.numero), papel.includes('1.000.000'), libro.includes(cinco.numero), libro.includes('1000000')], [true, true, true, true]);
    fs.rmSync(carpeta, { recursive: true });

    // ---------- 5. Los cinco en una sola compra, y anulaciones en orden ----------
    const admin = await entrar('prueba.admin');
    p = admin.p;
    const comprar = async () => {
        await p.goto(L.B + 'remates_articulos');
        const filas = p.locator('tr[data-grupo=EN_REMATE]').filter({ has: p.locator(`input[data-contrato="${cinco.numero}"]`) });
        const n = await filas.count();
        for (let i = 0; i < n; i++) {
            await filas.nth(i).locator('input[type=checkbox]').check();
            await filas.nth(i).locator('.rm-precio').fill('350000');
        }
        await p.check('[name=juntos]');
        await foto(p, '7-compra-de-los-cinco');
        const nav = p.waitForNavigation({ waitUntil: 'load' });
        await p.locator('#rmComprar').dblclick({ noWaitAfter: true }).catch(() => 0);
        await nav;
        await p.waitForLoadState('load');
        return n;
    };
    antes = caja();
    ver('están los cinco por comprar', await comprar(), 5);
    ver('doble clic en Comprar: una sola compra, una salida de caja por el costo y los cinco comprados', [resta(caja(), antes), articulos(cinco), cuantos('compra')], [[1, 0, 1000000], 'COMPRADO|5', compras + 1]);
    const [ingreso, codigo] = uno(`SELECT DISTINCT n.compra_id, n.compra_compra FROM dipei.remate_articulo q JOIN dipei.compra n ON n.compra_id = q.fk_compra_nueva WHERE q.fk_compra = ${cinco.id}`).split('|');
    ver('entran al almacén con sus cinco artículos', uno(`SELECT fk_tipo_compra, fk_estado_compra, (SELECT count(*) FROM dipei.deco WHERE fk_compra = compra_id AND deco_estado) FROM dipei.compra WHERE compra_id = ${ingreso}`), '2|3|5');
    await foto(p, '8-comprados');

    const anular = async (operacion, tipo, cual) => {
        await p.goto(L.B + 'anular', { waitUntil: 'networkidle' });
        await p.locator(`label:has(#${operacion})`).click();
        await p.selectOption('#tipoOperacion', String(tipo));
        await p.fill('#numeroAnulado', String(cual));
        await p.click('button:has-text("Información")');
        await p.waitForSelector('.swal-overlay--show-modal .swal-modal, #modalAnular.show');
        await p.waitForTimeout(400);
        if (await p.isVisible('#modalAnular.show')) {
            await p.fill('#modalAnular textarea[name=observacion]', 'PRUEBA DE LABORATORIO');
            await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#btnConfirmarAnular')]);
        }
        return aviso(p).catch(() => '');
    };
    const conCompra = [caja(), articulos(cinco), meses(cinco).split('|')[0]];
    const freno = await anular('retroventa', -1, retiro);
    ver('anular el remate con los artículos ya comprados: no deja y dice qué hacer', [/Anule primero esa compra/.test(freno) || freno, caja(), articulos(cinco), meses(cinco).split('|')[0]], [true, ...conCompra]);
    await anular('compra', 2, codigo);
    ver('se anula la compra: vuelve el dinero y los cinco quedan por comprar', [resta(caja(), antes), articulos(cinco)], [[0, 0, 0], 'EN_REMATE|5']);
    await anular('retroventa', -1, retiro);
    ver('se anula el remate: sale el ingreso y el contrato vuelve a tener su capital y sus cinco artículos', [resta(caja(), antes), articulos(cinco), uno(`SELECT compra_estado, round(compra_valactual), (SELECT count(*) FROM dipei.deco WHERE fk_compra = compra_id AND deco_estado) FROM dipei.compra WHERE compra_id = ${cinco.id}`)], [[-1, -Number(total), 0], 'ANULADO|5', 't|1000000|5']);
    // La pantalla anterior «Proceso de Remate» cierra la preparación abierta y hace la suya: por eso va al final. No toca a los que pagaron
    const anterior = await p.evaluate((hoy) => $.post(base_url('rematar'), { tiposVencidos: 1, fechaVencidos: hoy }).then(() => 'respondió').catch((e) => e.status), uno('SELECT current_date'));
    ver('la pantalla anterior «Proceso de Remate» tampoco vuelve a incluir a los que pagaron', [anterior, ...pagos.map(({ c }) => meses(c))], ['respondió', ...pagos.map((x) => x.queda)]);
    ver('sin errores en el navegador ni en el servidor', sesiones.flatMap((s) => s.err).filter((e) => !/status of (403|422)/.test(e)), []);
    for (const s of sesiones) await s.b.close();
    console.log(`\n${fallas ? 'HAY FALLAS' : 'TODO CUADRA'} (${nueva ? 'diseño nuevo' : 'diseño de siempre'}): ${hechas} comprobaciones, ${fallas} fallas`);
    process.exit(fallas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA  ' + e.message.slice(0, 900));
    process.exit(1);
});
