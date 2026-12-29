// WCD-QA-014 · Un cliente paga mientras la gerencia prepara el remate: el contrato sale solo de la lista, se quita de la selección, no vuelve
// a entrar al actualizar, y la ficha dice cuánto debe, hasta cuándo tiene plazo y cuándo entró y salió. Al anular el pago, vuelve.
//
//   node tests/Interfaz/pago_durante_remate.cjs      (CAPTURAS=/carpeta guarda las imágenes)
//
// Solo contra una copia _prueba. Crea un contrato sintético que debe cinco meses. El pago entra por la función de siempre; las pantallas de
// Renovaciones tienen su propia prueba.
const L = require('./laboratorio.cjs');
let fallas = 0,
    hechas = 0;
const ver = (nombre, obtenido, esperado = true) => {
    const cumple = JSON.stringify(obtenido) === JSON.stringify(esperado);
    hechas++;
    fallas += cumple ? 0 : 1;
    console.log((cumple ? 'OK     ' : 'FALLA  ') + nombre + (cumple ? '' : `  esperado ${JSON.stringify(esperado)}, obtenido ${JSON.stringify(obtenido)}`));
};
const uno = (q) => L.sql(q).split('\n')[0];

(async () => {
    const sede = process.env.SEDE || '13'; // necesita resolución de facturación en la copia
    const antes = uno("SELECT fk_negocio_id FROM dipei.usuario WHERE usuario_usuario = 'prueba.admin'");
    L.sql(`UPDATE dipei.usuario SET fk_negocio_id = ${sede} WHERE usuario_usuario = 'prueba.admin'`);
    const id = uno(`INSERT INTO dipei.compra (fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_compra, compra_sobre, compra_fechaco, compra_plazo, compra_fecvenci, compra_feculpago, compra_valorico, compra_valactual,
            compra_valpro, compra_valabon, compra_valsal, compra_obser, compra_fechaorig, compra_tipo, fk_tipo_compra, fk_estado_compra)
        SELECT ${sede}, 101, max(fk_avaluador), (SELECT max(persona_id) FROM dipei.persona), max(compra_compra) FILTER (WHERE fk_negocio = ${sede} AND fk_tipo_compra = 1) + 1, 0.05, f, 4, dipei.fn_vencimiento(f, 4),
            f, 1000000, 1000000, 0, 0, 0, 'SALIDA DE REMATE', f, 'C', 1, 1 FROM dipei.compra, (SELECT (current_date - interval '5 months')::date AS f) x GROUP BY f RETURNING compra_id`);
    L.sql(`INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_valsal, deco_valor_min_admin)
        SELECT n, ${id}, (SELECT min(subgrupo_id) FROM dipei.subgrupo WHERE fk_grupo IS NOT NULL), (ARRAY['ANILLO','CADENA'])[n], 2, 500000, 500000, 500000, 500000 FROM generate_series(1, 2) n`);
    const numero = uno(`SELECT compra_compra FROM dipei.compra WHERE compra_id = ${id}`);
    const estado = () => uno(`SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ${id}`);
    const cancelar = () => L.sql(`SELECT dipei.fn_remate_cancelar(lote_id, fk_negocio, fk_usuario) FROM dipei.remate_lote WHERE lote_estado = 'A' AND fk_negocio = ${sede}`);
    cancelar();
    const s = await L.abrir({ usuario: 'prueba.admin', alto: 900, nueva: !process.env.ACTUAL });
    const p = s.p;
    const foto = (n) => (process.env.CAPTURAS ? p.screenshot({ path: `${process.env.CAPTURAS}/${n}.png` }) : null);
    const aviso = async () => {
        await p.locator('.swal-overlay--show-modal .swal-button').first().click();
        await p.waitForSelector('.swal-overlay--show-modal', { state: 'hidden' });
    };
    const fila = () => p.locator('#rmFilas tr').filter({ has: p.locator('.rm-numero', { hasText: new RegExp(`^\\D*${numero}$`) }) }).first();
    const buscar = async () => {
        await p.selectOption('#rmVer', 'TODOS');
        await p.fill('#rmBuscar', numero);
        await fila().waitFor();
        await p.waitForTimeout(300);
    };
    try {
        await p.clock.install();
        await p.goto(L.B + 'centro_remates');
        await p.click('#rmPreparar');
        await aviso();
        await buscar();
        await fila().locator('input[type=checkbox]').check();
        ver('debe cinco meses: está en remate y se puede marcar', [estado(), await fila().locator('.rm-estado').innerText()], ['8', 'Atención prioritaria']);
        await foto('1-en-remate-antes-de-pagar');

        L.sql(`SET diamond.usuario_id = '101'; SELECT dipei.fn_prorroga_nueva(${id}, ${sede}, 101, current_date, 50000, 1)`);
        ver('paga un mes: sale de remate en la misma operación', estado(), '1');
        await p.clock.runFor(31000);
        await p.waitForSelector('#rmPagaron:not([hidden])');
        ver('la pantalla abierta se entera sola y lo quita de la selección', [(await p.locator('#rmPagaron').innerText()).trim(), (await fila().locator('.rm-estado').innerText()).trim()], [`El contrato ${numero} renovó y salió de remate. Se quitó de la selección.`, 'Renovado']);
        await foto('2-aviso-en-la-pantalla-abierta');
        await p.click('#rmActualizar');
        await aviso();
        await buscar();
        ver('al actualizar la lista no vuelve a entrar', [estado(), (await fila().locator('.rm-estado').innerText()).trim()], ['1', 'Renovado']);
        const ficha = await p.evaluate((n) => fetch(base_url('centro_remates_contrato?id=' + n), { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then((r) => r.json()), id);
        ver('la ficha trae cuánto debe, los hábiles y el estado', [Number(ficha.meses.pendientes), Number(ficha.meses.habiles), ficha.meses.estado_antes], [4, 4, 'DESBLOQUEADO']);
        ver('y la historia, en orden: entró y con el pago salió', [ficha.linea.slice(-2)[0].que, ficha.linea.slice(-1).some((l) => /Debía 5 y quedó debiendo 4, con plazo hasta el .* salió de remate/.test(l.detalle))], ['Entró a remate', true]);
        await fila().getByRole('button', { name: 'Comparar' }).click();
        await p.waitForSelector('#rmVComparar .rm-linea');
        ver('en pantalla se lee igual', /Meses hábiles\s*4, estimado hasta el/.test(await p.locator('#rmVComparar').innerText()));
        await foto('3-ficha-despues-de-pagar');
        await p.locator('#rmVComparar .rm-linea').scrollIntoViewIfNeeded();
        await p.locator('#rmVComparar .rm-linea li').last().scrollIntoViewIfNeeded();
        await foto('4-historia-de-entrada-y-salida');
        L.sql(`SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE fk_compra = ${id} AND prorroga_activa), 101, ${sede}, 'PRUEBA')`);
        ver('si se anula ese pago con el remate abierto, vuelve a remate', [estado(), uno(`SELECT grupo FROM dipei.fn_remate_evaluar(${sede}, current_date) WHERE compra_id = ${id}`)], ['8', 'CANDIDATO']);
        ver('sin errores en el navegador ni en el servidor', s.err, []);
    } finally {
        cancelar();
        L.sql(`UPDATE dipei.compra SET compra_estado = false WHERE compra_id = ${id}`);
        L.sql(`UPDATE dipei.usuario SET fk_negocio_id = ${antes} WHERE usuario_usuario = 'prueba.admin'`);
        await s.b.close();
    }
    console.log(`\n${fallas ? 'HAY FALLAS' : 'TODO CUADRA'}: ${hechas} comprobaciones, ${fallas} fallas`);
    process.exit(fallas ? 1 : 0);
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
