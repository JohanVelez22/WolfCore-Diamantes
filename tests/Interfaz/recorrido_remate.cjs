// WCD-QA-012 · Segunda parte del recorrido completo: el contrato que renovó, abonó y pagó en otra sucursal (tests/Interfaz/recorrido_cliente.cjs)
// deja de pagar, se aplaza, se remata y se compra por artículos. Hechas en el navegador por la cajera y la gerencia.
//
//   CONTRATO_ID=<id que imprime recorrido_cliente.cjs> node tests/Interfaz/recorrido_remate.cjs            diseño nuevo
//   ACTUAL=1 node tests/Interfaz/recorrido_remate.cjs                                                      diseño de siempre
//
// Sin CONTRATO_ID usa un contrato propio de cinco artículos, con una renovación y un abono. Solo contra una copia _prueba: para que «pasen» los
// meses, corre hacia atrás las fechas de ese contrato. Necesita prueba.admin, prueba.jefe (ADMINISTRADOR) y prueba.cajero (CAJERO).
const L = require('./laboratorio.cjs');
const nueva = !process.env.ACTUAL;
let fallas = 0,
    hechas = 0;
const ver = (nombre, obtenido, esperado = true) => {
    const cumple = JSON.stringify(obtenido) === JSON.stringify(esperado);
    hechas++;
    fallas += cumple ? 0 : 1;
    console.log((cumple ? 'OK     ' : 'FALLA  ') + nombre + (cumple ? '' : `  esperado ${JSON.stringify(esperado)}, obtenido ${JSON.stringify(obtenido)}`));
};
const uno = (q) => L.sql(q).split('\n')[0];

const propio = () => {
    const sede = uno("SELECT fk_negocio_id FROM dipei.usuario WHERE usuario_usuario = 'prueba.admin'");
    const id = uno(`INSERT INTO dipei.compra (fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_compra, compra_sobre, compra_fechaco, compra_plazo, compra_fecvenci, compra_feculpago, compra_valorico, compra_valactual,
            compra_valpro, compra_valabon, compra_valsal, compra_obser, compra_fechaorig, compra_tipo, fk_tipo_compra, fk_estado_compra)
        SELECT ${sede}, 101, max(fk_avaluador), (SELECT max(persona_id) FROM dipei.persona), COALESCE(max(compra_compra) FILTER (WHERE fk_negocio = ${sede} AND fk_tipo_compra IN (1, 3)), 10005000) + 1, 0.05, current_date - 70, 4, dipei.fn_vencimiento(current_date - 70, 4),
            current_date - 70, 1000000, 1000000, 0, 0, 0, 'RECORRIDO REMATE', current_date - 70, 'C', 1, 1 FROM dipei.compra RETURNING compra_id`);
    L.sql(`INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_valsal, deco_valor_min_admin)
        SELECT n, ${id}, (SELECT min(subgrupo_id) FROM dipei.subgrupo WHERE fk_grupo IS NOT NULL), (ARRAY['ANILLO','CADENA','TELEVISOR','CELULAR','RELOJ'])[n], 2, 200000, 200000, 200000, 200000 FROM generate_series(1, 5) n`);
    L.sql(`SELECT dipei.fn_prorroga_nueva(${id}, ${sede}, 101, current_date, 50000, 1)`);
    return id;
};

(async () => {
    const id = Number(process.env.CONTRATO_ID || propio());
    const [numero, sede] = uno(`SELECT compra_compra, fk_negocio FROM dipei.compra WHERE compra_id = ${id}`).split('|');
    const antes = L.sql("SELECT usuario_id, fk_negocio_id FROM dipei.usuario WHERE usuario_usuario IN ('prueba.admin', 'prueba.jefe', 'prueba.cajero')").split('\n').map((x) => x.split('|'));
    L.sql(`UPDATE dipei.usuario SET fk_negocio_id = ${sede} WHERE usuario_usuario IN ('prueba.admin', 'prueba.jefe', 'prueba.cajero')`);
    const evaluar = () => uno(`SELECT codigo, meses_sin_pagar, dias_sueltos FROM dipei.fn_remate_evaluar(${sede}, current_date) WHERE compra_id = ${id}`);
    const dinero = () => uno(`SELECT compra_valorico, compra_valactual, compra_sobre, compra_valpro, compra_fecvenci, fk_estado_compra, (SELECT count(*) FROM dipei.caja WHERE fk_negocio = ${sede}) FROM dipei.compra WHERE compra_id = ${id}`);
    const caja = () => uno(`SELECT count(*), COALESCE(sum(caja_ingreso), 0)::bigint, COALESCE(sum(caja_egreso), 0)::bigint FROM dipei.caja WHERE fk_negocio = ${sede}`).split('|').map(Number);
    const estados = () => L.sql(`SELECT estado, count(*) FROM dipei.fn_remate_articulos(${sede}) WHERE compra = ${id} GROUP BY 1 ORDER BY 1`).replace(/\n/g, ' ');
    const abiertos = [];
    const entrar = async (usuario) => {
        const s = await L.abrir({ usuario, alto: 768, nueva });
        abiertos.push(s);
        s.p.setDefaultTimeout(Number(process.env.ESPERA_MS) || 60000);
        return s.p;
    };
    const buscar = async (p) => {
        await p.goto(L.B + 'centro_remates');
        await p.selectOption('#rmVer', 'TODOS');
        await p.fill('#rmBuscar', numero);
        const fila = p.locator('#rmFilas tr').filter({ has: p.locator('.rm-numero', { hasText: new RegExp(`^\\D*${numero}$`) }) });
        await fila.first().waitFor();
        await p.waitForTimeout(250); // la búsqueda vuelve a pintar la lista
        return fila;
    };
    const aviso = async (p) => {
        await p.locator('.swal-overlay--show-modal .swal-button').first().click();
        await p.waitForSelector('.swal-overlay--show-modal', { state: 'hidden' });
    };
    /** Lleva el contrato a tener 4 meses y 10 días sin pagar, conservando todo lo demás. */
    const envejecer = () => {
        const [, meses, dias] = evaluar().split('|').map(Number);
        const f = `- interval '${4 - meses} months' - interval '${10 - dias} days'`;
        L.sql(`SET dipei.abono_capital = 'on'; UPDATE dipei.compra SET compra_fechaco = (compra_fechaco ${f})::date, compra_fechaorig = (compra_fechaorig ${f})::date, compra_fecvenci = (compra_fecvenci ${f})::date, compra_feculpago = (compra_feculpago ${f})::date WHERE compra_id = ${id}`);
        L.sql(`UPDATE dipei.prorroga SET prorroga_fecha = (prorroga_fecha ${f})::date, prorroga_fecha_vence = (prorroga_fecha_vence ${f})::date WHERE fk_compra = ${id}`);
    };

    try {
        ver('recién renovado: no entra a remate', ['RENOVADO', 'VIGENTE', 'PAGO_OTRA_SEDE'].includes(evaluar().split('|')[0]));
        envejecer();
        // ---- La cajera prepara y registra; la gerencia autoriza
        let p = await entrar('prueba.cajero');
        await p.goto(L.B + 'centro_remates');
        // Con un remate ya abierto, «Actualizar lista» trae los que se volvieron candidatos después
        await p.click((await p.isVisible('#rmPreparar')) ? '#rmPreparar' : '#rmActualizar');
        await aviso(p);
        ver('a los cuatro meses sin pagar: es candidato', evaluar().split('|').slice(0, 2), ['EN_CONSIDERACION', '4']);
        let fila = await buscar(p);
        ver('sale en el Centro de Remates', await fila.count(), 1);

        // ---- Paga un mes en la pantalla de Renovaciones: sale solo del remate (WCD-REQ-012)
        const estado = () => uno(`SELECT fk_estado_compra, (SELECT pendientes || '/' || COALESCE(habiles::text, 'no') || '/' || estado_antes FROM dipei.fn_contrato_meses(${id}, current_date)) FROM dipei.compra WHERE compra_id = ${id}`);
        ver('entró a remate debiendo cinco meses, contando el empezado', estado(), '8|5/no/REMATE');
        const capital = () => uno(`SELECT compra_valorico, compra_valactual, compra_sobre, (SELECT count(*) FROM dipei.deco WHERE fk_compra = compra_id AND deco_estado) FROM dipei.compra WHERE compra_id = ${id}`);
        const capitalAntes = capital();
        const renovaciones = L.sql(`SELECT prorroga_id FROM dipei.prorroga WHERE fk_compra = ${id} AND prorroga_activa`).split('\n');
        await p.goto(L.B + 'renovacion_compras');
        if (nueva) {
            await p.fill('#rnTexto', numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${numero}")`);
            await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        } else {
            await p.waitForLoadState('networkidle');
            await p.fill('#compra_compra', numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
            await p.waitForFunction(() => !window.jQuery.active);
            await p.fill('#mesesRenovar', '1');
            await p.click('#btnAgregar');
        }
        await p.waitForSelector(`#resultadoRenovacion .rr-contrato:has-text("${numero}")`);
        const pagado = p.waitForNavigation({ waitUntil: 'load' }).catch(() => {});
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        if (nueva) await p.locator('dialog[open] [data-wc-confirmar]').click();
        await pagado;
        ver('paga un mes: sale de remate en esa misma operación, debe cuatro y tiene cuatro hábiles', estado(), '1|4/4/DESBLOQUEADO');
        ver('el capital, la tasa y los cinco artículos no cambian', capital(), capitalAntes);
        await p.goto(L.B + 'centro_remates');
        await p.click('#rmActualizar');
        await aviso(p);
        ver('se actualiza la lista y no vuelve a entrar', [estado().split('|')[0], ['RENOVADO', 'PAGO_OTRA_SEDE'].includes(evaluar().split('|')[0])], ['1', true]);

        // ---- Pasan cuatro meses: el mismo pago y otro de tres meses, hechos cuatro meses antes con las funciones del programa
        const nuevas = L.sql(`SELECT fk_factura FROM dipei.prorroga WHERE fk_compra = ${id} AND prorroga_activa AND prorroga_id NOT IN (${renovaciones.join(',')})`).split('\n');
        nuevas.forEach((f) => L.sql(`SELECT dipei.fn_prorroga_factura_inactivar(${f}, 101, ${sede}, 'RECORRIDO')`));
        ver('si ese pago se anula, vuelve al remate abierto con sus cinco meses', estado(), '8|5/no/REMATE');
        const atras = "- interval '4 months'";
        L.sql(`SET dipei.abono_capital = 'on'; UPDATE dipei.compra SET compra_fechaco = (compra_fechaco ${atras})::date, compra_fechaorig = (compra_fechaorig ${atras})::date, compra_fecvenci = (compra_fecvenci ${atras})::date, compra_feculpago = (compra_feculpago ${atras})::date WHERE compra_id = ${id}`);
        [1, 3].forEach((m) => L.sql(`SET diamond.usuario_id = '101'; SELECT dipei.fn_prorroga_nueva(${id}, ${sede}, 101, (current_date ${atras})::date, (SELECT compra_valactual * compra_sobre * ${m} FROM dipei.compra WHERE compra_id = ${id}), ${m})`));
        ver('cuatro meses después se acabaron los hábiles y vuelve a consideración', [estado(), evaluar().split('|').slice(0, 2)], ['1|5/0/CANDIDATO', ['FUERA_DEL_LOTE', '4']]);
        await p.goto(L.B + 'centro_remates');
        await p.click('#rmActualizar');
        await aviso(p);
        ver('la cajera actualiza la lista y vuelve a entrar', [estado().split('|')[0], evaluar().split('|')[0]], ['8', 'EN_CONSIDERACION']);
        fila = await buscar(p);

        const dineroAntes = dinero();
        await fila.locator('button', { hasText: 'Comparar' }).click();
        await p.waitForSelector('#rmVComparar .rm-linea');
        const historia = await p.innerText('#rmVComparar');
        ver('el comparador muestra original, renovación, hoy y los cinco artículos', ['Contrato original', 'Última renovación', 'Hoy', 'Renovación N.º'].every((t) => historia.includes(t)) && (await p.locator('#rmVComparar table tbody tr').count()) === 5);
        await p.keyboard.press('Escape');
        await fila.locator('button', { hasText: 'Aplazar' }).click();
        await p.click('input[value=AP06]');
        await p.click('[data-plazo=MANANA]');
        await p.click('#rmAGuardar');
        await p.waitForSelector('#rmVAplazar', { state: 'hidden' });
        ver('la cajera lo aplaza por compromiso de pago: falta la gerencia', evaluar().split('|')[0], 'POR_AUTORIZAR');
        ver('la cajera no puede confirmar el remate', await p.isDisabled('#rmConfirmar'));

        p = await entrar('prueba.jefe');
        fila = await buscar(p);
        await fila.locator('button', { hasText: 'Autorizar' }).first().click();
        await p.waitForFunction(() => !/Falta autorizar/.test(document.getElementById('rmFilas').textContent));
        ver('la gerencia autoriza: queda aplazado', evaluar().split('|')[0], 'APLAZADO');
        ver('aplazar y autorizar no cambian capital, tasa, vencimiento ni caja', dinero(), dineroAntes);
        ver('quedan las dos personas en la historia', uno(`SELECT fk_usuario <> fk_usuario_autoriza FROM dipei.remate_aplazamiento WHERE fk_compra = ${id} AND estado = 'VIGENTE'`), 't');

        // ---- Pasa la fecha y no pagó
        // La misma promesa, puesta hace dos días para ayer: con la función del programa, porque su usuario no escribe directo en esa tabla
        L.sql(`SELECT dipei.fn_remate_aplazar(ARRAY[${id}], ${sede}, (SELECT usuario_id FROM dipei.usuario WHERE usuario_usuario = 'prueba.jefe'), current_date - 2, 'AP06', current_date - 1, '', NULL)`);
        ver('pasó el día y no pagó: vuelve a decidirse', evaluar().split('|')[0], 'PROMESA_VENCIDA');
        fila = await buscar(p);
        await fila.locator('button', { hasText: 'Incluir' }).click();
        await p.fill('#rmINota', 'No cumplió el compromiso');
        await p.click('#rmIGuardar');
        await p.waitForSelector('#rmVIncluir', { state: 'hidden' });
        ver('la gerencia lo incluye otra vez', evaluar().split('|')[0], 'EN_CONSIDERACION');

        // ---- Remate del contrato completo
        const cajaAntes = caja();
        fila = await buscar(p);
        if ((await p.innerText('#rmElegibles')).startsWith('Quitar')) await p.click('#rmElegibles'); // un borrador anterior puede traer otros marcados
        await fila.locator('input[type=checkbox]').check();
        ver('solo ese contrato está marcado, con sus cinco artículos', /: 1 contrato, 5 artículos/.test(await p.innerText('#rmMarcados')));
        await p.click('#rmConfirmar');
        await p.waitForSelector('#rmVResumen[open]');
        await p.check('#rmRSeguro');
        await p.click('#rmRConfirmar');
        await p.waitForURL(/remates_acta/);
        const [ingreso, retiros] = uno(`SELECT r.retiro_valor_total::bigint, (SELECT count(*) FROM dipei.retiro x WHERE x.fk_compra = ${id} AND x.retiro_estado) FROM dipei.retiro r WHERE r.fk_compra = ${id} AND r.retiro_estado`).split('|').map(Number);
        const cajaRemate = caja();
        ver('un solo retiro y un solo movimiento de caja', [retiros, cajaRemate[0] - cajaAntes[0]], [1, 1]);
        ver('entra a la caja el valor del retiro', cajaRemate[1] - cajaAntes[1], ingreso);
        ver('los cinco artículos quedan en remate', estados(), 'EN_REMATE|5');
        ver('el contrato queda retirado', uno(`SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ${id}`), '2');

        // ---- Compras posteriores: uno, uno y tres juntos
        // WCD-REQ-015: la cajera solo consulta; compra el perfil ADMINISTRADOR, que no entra a «Compras Vencidas Almacén»
        p = await entrar('prueba.cajero');
        await p.goto(L.B + 'remates_articulos');
        ver('la cajera ve los artículos pero no los puede comprar', [await p.locator('#rmComprar').count(), /hace falta el permiso «Comprar Rematados»/.test(await p.innerText('.rm'))], [0, true]);
        const enviarCompra = (deco) => p.evaluate(async (deco) => {
            const d = new URLSearchParams({ 'articulo[]': deco, ['precio[' + deco + ']']: '350000' });
            d.append(document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content);
            return (await fetch(base_url('remates_comprar'), { method: 'POST', body: d })).status;
        }, deco);
        const unDeco = uno(`SELECT min(deco) FROM dipei.fn_remate_articulos(${sede}) WHERE compra = ${id}`);
        await enviarCompra(unDeco);
        ver('ni enviando la compra por fuera de la pantalla', [caja(), estados()], [cajaRemate, 'EN_REMATE|5']);
        p = await entrar('prueba.jefe');
        await p.goto(L.B + 'vencidas_compras_almacen');
        await p.waitForURL(/dashboard/);
        ver('el administrador no entra a Compras Vencidas Almacén: lo devuelve al inicio', /dashboard/.test(p.url()));
        const comprar = async (cuantos, juntos) => {
            await p.goto(L.B + 'remates_articulos');
            const filas = p.locator('tr[data-grupo=EN_REMATE]').filter({ has: p.locator(`input[data-contrato="${numero}"]`) });
            const ids = [];
            for (let i = 0; i < cuantos; i++) {
                await filas.nth(i).locator('input[type=checkbox]').check();
                await filas.nth(i).locator('.rm-precio').fill('350000');
                ids.push(await filas.nth(i).locator('input[type=checkbox]').inputValue());
            }
            if (juntos) await p.check('[name=juntos]');
            await Promise.all([p.waitForNavigation(), p.click('#rmComprar')]);
            return ids;
        };
        const [primero] = await comprar(2);
        ver('compra de dos artículos: quedan tres en remate y dos comprados', estados(), 'COMPRADO|2 EN_REMATE|3');
        await comprar(1);
        ver('compra de uno más: quedan dos y tres comprados', estados(), 'COMPRADO|3 EN_REMATE|2');
        await comprar(2, true);
        ver('compra conjunta de los dos últimos: no queda ninguno y cinco comprados', estados(), 'COMPRADO|5');
        const cajaFinal = caja();
        const costo = Number(uno(`SELECT sum(valor)::bigint FROM dipei.fn_remate_articulos(${sede}) WHERE compra = ${id}`));
        ver('tres artículos sueltos y uno conjunto: cuatro salidas de caja por el costo de los cinco', [cajaFinal[0] - cajaRemate[0], cajaFinal[2] - cajaRemate[2]], [4, costo]);
        ver('el inventario tiene los mismos cinco artículos, con su descripción, peso y categoría', uno(`SELECT count(*) FROM dipei.remate_articulo q JOIN dipei.deco v ON v.deco_id = q.fk_deco JOIN dipei.deco n ON n.fk_compra = q.fk_compra_nueva
            AND n.deco_descrip = v.deco_descrip AND n.deco_peso IS NOT DISTINCT FROM v.deco_peso AND n.fk_subgrupo = v.fk_subgrupo AND n.deco_valor = v.deco_valor AND n.deco_estado WHERE q.fk_compra = ${id}`), '5');
        const repetida = await enviarCompra(primero);
        ver('comprar otra vez el mismo artículo no hace nada', [caja(), estados()], [cajaFinal, 'COMPRADO|5'], repetida);
        ver('queda quién compró, cuándo y a qué precio, en el remate, en la compra y en la caja', uno(`SELECT count(DISTINCT q.fk_deco) FILTER (WHERE q.comprado::date = now()::date AND q.precio = 350000 AND q.fk_usuario = u.usuario_id AND n.fk_usuario = u.usuario_id AND k.fk_usuario = u.usuario_id)
            FROM dipei.remate_articulo q JOIN dipei.compra n ON n.compra_id = q.fk_compra_nueva JOIN dipei.caja k ON k.caja_id = n.fk_caja JOIN dipei.usuario u ON u.usuario_usuario = 'prueba.jefe' WHERE q.fk_compra = ${id}`), '5');
        await p.goto(L.B + 'remates_historial');
        ver('el remate queda en el historial de la sucursal', (await p.innerText('.rm')).length > 100);
        const errores = abiertos.flatMap((s) => s.err);
        ver('sin errores en el navegador ni en el servidor', errores, []);
    } finally {
        antes.forEach(([u, n]) => L.sql(`UPDATE dipei.usuario SET fk_negocio_id = ${n} WHERE usuario_id = ${u}`));
        for (const s of abiertos) await s.b.close();
    }
    console.log(`\n${fallas ? 'HAY FALLAS' : 'TODO CUADRA'}: contrato ${numero}, ${hechas} comprobaciones, ${fallas} fallas`);
    process.exit(fallas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA  ' + e.message.slice(0, 900));
    process.exit(1);
});
