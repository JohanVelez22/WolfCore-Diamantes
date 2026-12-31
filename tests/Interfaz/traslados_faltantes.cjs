/**
 * WCD-QA-008: recorrido de las reglas del dueño R-018 (traslado de artículos) y R-017 (artículos que faltan) en el navegador y
 * contra la base. Ficha: docs/modulos/8-traslados-y-faltantes.md.
 *
 *  Traslado: la sede 13 entrega tres artículos; en camino nadie los vende; la otra sede recibe dos y anota el que falta; la 13 anula
 *  ese; la otra sede vende uno, separa el otro y le abona. Faltantes: nota, explicación de un administrador, reabrir.
 *
 *   node tests/Interfaz/traslados_faltantes.cjs     ACTUAL=1 (diseño de siempre)   MOVIL=1   FOTOS=/carpeta
 *   CI_URL=http://127.0.0.1:8201/   además, comprueba que CodeIgniter no vende ni da de baja un artículo que está en otra sede
 *
 * Solo en una copia _prueba con database/sql/2026-12_inventario_traslados_faltantes.sql y los usuarios prueba.admin (sede 13,
 * administrador), prueba.jefe (sede 13, no administrador) y prueba.oficina (otra sede). Crea compras y un conteo ficticios.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS,
    CI = process.env.CI_URL;
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 500)));
};
if (dir) fs.mkdirSync(dir, { recursive: true });

const entrar = async (usuario) => {
    const s = await abrir({ nueva, movil: !!process.env.MOVIL, alto: 1000, escala: dir ? 2 : 1, usuario });
    const { p } = s;
    p.setDefaultTimeout(60000);
    const aviso = async () => limpio(await p.innerText('.swal-overlay--show-modal', { timeout: 2500 }).catch(() => ''));
    const ok = async () => {
        await p.locator('.swal-overlay--show-modal .swal-button').last().click({ timeout: 2000 }).catch(() => {});
        await p.waitForTimeout(400);
    };
    return Object.assign(s, {
        aviso,
        ok,
        /** Hace algo que cambia de página y devuelve el aviso que sale, ya cerrado. */
        envia: async (accion) => {
            const n = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
            await accion();
            await n;
            await p.waitForTimeout(600);
            const t = await aviso();
            await ok();
            return t;
        },
        ir: async (r, base = B) => {
            await p.goto(base + r, { waitUntil: 'networkidle' });
            if (await p.locator('.swal-overlay--show-modal').count()) await ok();
        },
        texto: async () => limpio(await p.innerText('#dl-contenido').catch(() => p.innerText('body'))),
        /** Sin desplazamiento horizontal de la página: en celular todo cabe. */
        cabe: () => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
        foto: async (n, sel) => {
            if (!dir) return;
            if (sel) await p.locator(sel).first().evaluate((e) => e.scrollIntoView({ block: 'center' })).catch(() => {});
            else await p.evaluate(() => window.scrollTo(0, 0));
            await p.waitForTimeout(400);
            await p.screenshot({ path: `${dir}/${n}.png` });
        },
    });
};
const estado = (id) => sql(`select c.fk_negocio||'|'||c.fk_estado_compra||'|'||coalesce(f.sede::text, case when f.fk_compra is null then 'casa' else 'camino' end) from dipei.compra c left join dipei.articulo_fuera f on f.fk_compra=c.compra_id where c.compra_id=${id}`);
const compra = (descripcion, sede = 13, numero = null) => {
    const [id, n] = sql(`insert into dipei.compra (fk_negocio,fk_usuario,fk_avaluador,fk_persona,compra_compra,compra_sobre,compra_fechaco,compra_plazo,compra_fecvenci,
        compra_feculpago,compra_valorico,compra_valactual,compra_valpro,compra_valabon,compra_valsal,compra_fechaorig,compra_tipo,fk_tipo_compra,fk_estado_compra)
        select ${sede}, u.usuario_id, a.avaluador_id, p.persona_id, ${numero ?? '1 + (select coalesce(max(compra_compra), 70000) from dipei.compra where fk_tipo_compra=2)'}, 0, current_date - 30, 0,
        current_date - 30, current_date - 30, 350000, 350000, 0, 0, 520000, current_date - 30, 'C', 2, 3
        from (select usuario_id from dipei.usuario where usuario_usuario='prueba.jefe') u, (select min(avaluador_id) avaluador_id from dipei.avaluador) a, (select min(persona_id) persona_id from dipei.persona where persona_id >= 900000) p
        returning compra_id||'|'||compra_compra`)
        .split('\n')[0]
        .split('|');
    sql(`insert into dipei.deco (deco_conse,fk_compra,fk_subgrupo,deco_descrip,deco_valor,deco_peso) select 1,${id},min(subgrupo_id),'${descripcion}',350000,4.6 from dipei.subgrupo`);
    // Los ids se repiten cuando se limpia la base: una solicitud de otra prueba no debe detener esta
    sql(`update dipei.peticion set peticion_estado='rechazada', fk_usuario_resuelve=(select usuario_id from dipei.usuario where usuario_usuario='prueba.oficina') where peticion_tipo='baja_articulo' and peticion_estado='pendiente' and peticion_datos::json->>'compra_id'='${id}'`);
    return { id, numero: n };
};

(async () => {
    // Clientes ficticios propios: en una copia limpia no hay ninguno de prueba. El segundo es el que compra y separa
    sql(`insert into dipei.persona (persona_id, persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email)
        select 900000, '99019900000', 'CLIENTE', 'TRASLADOS', 66001, 'CALLE 1', '3001234567', 'cliente@prueba.local' where not exists (select 1 from dipei.persona where persona_id >= 900000)`);
    sql(`insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email)
        select '990000123', 'CLIENTE', 'COMPRADOR', 66001, 'CALLE 1', '3000000000', 'cliente@ejemplo.test' where not exists (select 1 from dipei.persona where persona_cedula = '990000123')`);
    // WCD-REQ-018: el traslado nace apagado; la prueba lo enciende y al terminar lo deja como estaba
    const encendido = sql('select menu_estado from dipei.menu where menu_id=157') === 't';
    process.on('exit', () => encendido || sql('update dipei.menu set menu_estado=false where menu_id=157'));
    sql('update dipei.menu set menu_estado=true where menu_id=157');
    const jefe = await entrar('prueba.jefe'),
        admin = await entrar('prueba.admin'),
        otra = await entrar('prueba.oficina');
    const SEDE = sql(`select fk_negocio_id from dipei.usuario where usuario_usuario='prueba.oficina'`);
    const anillo = compra('ANILLO DE ORO 18K CON CIRCÓN'),
        cadena = compra('CADENA DE ORO 18K, 45 CM'),
        pulsera = compra('PULSERA DE ORO CON DIJE'),
        gemelo = compra('RELOJ DE ACERO', SEDE, anillo.numero); // Mismo número que el anillo, en la otra sede
    const abre = (p, id) => p.waitForFunction((v) => document.getElementById('compra_id').value === v, id, { timeout: 8000 }).then(() => p.waitForTimeout(400)).then(() => true, () => false);
    const cliente = async (p) => {
        await p.fill('#cedula', '990000123');
        await p.press('#cedula', 'Tab');
        await p.waitForTimeout(1200);
        for (const [campo, valor] of [['#telefono', '3000000000'], ['#direccion', 'CALLE 1'], ['#email', 'cliente@ejemplo.test']]) if (!(await p.inputValue(campo))) await p.fill(campo, valor);
    };

    const menu = await admin.p.evaluate(() => [...document.querySelectorAll('nav a, aside a')].map((a) => a.getAttribute('href') || ''));
    ver('Las dos pantallas están en el menú', ['traslado_articulos', 'faltantes_inventario'].every((r) => menu.some((h) => h.endsWith(r))));

    // Entregar
    await jefe.ir('traslado_articulos?ver=entregar');
    ver('Sin marcar nada no se puede registrar', await jefe.p.isDisabled('#taRegistrar'));
    await jefe.p.fill('#taBuscar', 'circon');
    ver('El buscador encuentra sin tilde y oculta los demás', (await jefe.p.isVisible(`input[value="${anillo.id}"]`)) && !(await jefe.p.isVisible(`input[value="${cadena.id}"]`)));
    await jefe.p.fill('#taBuscar', '');
    for (const a of [anillo, cadena, pulsera]) await jefe.p.check(`input[value="${a.id}"]`);
    await jefe.p.selectOption('#taSede', SEDE);
    await jefe.p.fill('#taMensajero', 'Luis Mora');
    ver('El resumen dice cuántos y a dónde', /Va a mandar 3 artículos a D\d+.*CIRCÓN/.test(limpio(await jefe.p.innerText('#taResumen'))), await jefe.p.innerText('#taResumen'));
    ver('La pantalla cabe a lo ancho', await jefe.cabe());
    await jefe.foto('1-entregar-artículos');
    await jefe.foto('2-entregar-revisar', '#taResumen');
    let t = await jefe.envia(() => jefe.p.click('#taRegistrar'));
    const traslado = (t.match(/N\.º (\d+)/) || [])[1];
    ver('La entrega queda registrada', !!traslado && /3 artículos/.test(t), t);
    ver('Los tres quedan en camino, con la compra en su sede', [anillo, cadena, pulsera].every((a) => estado(a.id) === '13|3|camino'));

    // En camino no se vende
    await admin.ir('consulta_compras_almacen');
    const consultar = async (s, numero) => {
        await s.p.fill('#compra_compra', numero);
        await s.p.press('#compra_compra', 'Tab');
        await s.p.waitForTimeout(1500);
    };
    await consultar(admin, cadena.numero);
    t = limpio(await admin.p.innerText('#avisoTraslado').catch(() => ''));
    ver('La consulta dice que va en camino', /en camino/.test(t), t);
    ver('En camino no deja vender ni separar', (await admin.p.isDisabled('#btnVender')) && (await admin.p.isDisabled('#btnSeparar')));
    await admin.foto('3-consulta-en-camino', '#avisoTraslado');

    // Recibir dos de tres
    await otra.ir('dashboard');
    ver('El tablero de la otra sede avisa que vienen artículos', /\d+ artículos en camino a esta sede/.test(await otra.texto()));
    await otra.ir('traslado_articulos');
    const caja = otra.p.locator(`article[aria-label="Traslado ${traslado}"]`);
    await caja.locator(`input[value="${pulsera.id}"]`).uncheck();
    ver('El botón dice cuántos llegaron y cuántos faltan', /llegaron 2 artículos y falta 1/.test(await caja.locator('[data-boton]').innerText()));
    await caja.locator('[name=nota]').fill('El mensajero no traía la pulsera');
    ver('La pantalla de recibir cabe a lo ancho', await otra.cabe());
    await otra.foto('4-recibir-artículos', `article[aria-label="Traslado ${traslado}"]`);
    t = await otra.envia(() => caja.locator('.ta-recibir button[type=submit]').click());
    ver('Queda recibido lo que llegó y lo demás sigue en camino', /2 artículos.*1 artículo sigue en camino/.test(t) && estado(anillo.id) === `13|3|${SEDE}` && estado(pulsera.id) === '13|3|camino', t);
    await otra.foto('5-de-otras-sedes');

    // La sede que entregó anula lo que no salió
    await jefe.ir('traslado_articulos?ver=camino');
    const mia = jefe.p.locator(`article[aria-label="Traslado ${traslado}"]`);
    ver('La sede que entregó ve la novedad', /No había llegado.*no traía la pulsera/.test(limpio(await mia.innerText())));
    await mia.locator('summary').click();
    await mia.locator('[name=motivo]').fill('La pulsera se quedó en la vitrina');
    await jefe.foto('6-anular-lo-que-no-salió', `article[aria-label="Traslado ${traslado}"]`);
    t = await jefe.envia(() => mia.locator('button.btn-danger').click());
    ver('Lo que no salió vuelve a su sede', /1 artículo vuelve/.test(t) && estado(pulsera.id) === '13|3|casa', t);

    // Vender en la sede que lo tiene, aunque allá haya otro con el mismo número
    const fila = (a) => otra.p.locator('tr', { has: otra.p.locator(`input[name=recibido][value="${a.id}"]`) });
    await otra.ir('traslado_articulos?ver=aqui');
    await otra.envia(() => fila(anillo).locator('button.btn-success').click());
    ver('La venta abre con el artículo recibido, no con el del mismo número', await abre(otra.p, anillo.id));
    await otra.p.click('#avisoTraslado button');
    ver('El botón del aviso cambia al artículo de la sede', await abre(otra.p, gemelo.id));
    await otra.p.click('#avisoTraslado button');
    ver('Y vuelve al recibido', await abre(otra.p, anillo.id));
    await otra.foto('7-vender-artículo-recibido');
    await cliente(otra.p);
    await otra.p.fill('#valor_venta', '520000');
    await otra.p.click('#btnAgregar');
    await otra.p.waitForTimeout(500);
    t = await otra.envia(() => otra.p.locator('button[type=submit].btn-success').click());
    ver('La venta queda en la sede que lo tenía', estado(anillo.id).startsWith('13|4|') && sql(`select r.fk_negocio from dipei.retiro r join dipei.retiro_detalle d on d.fk_retiro=r.retiro_id where d.fk_compra=${anillo.id} and r.retiro_tipo='V'`) === SEDE, `${t} ${estado(anillo.id)}`);
    ver('El del mismo número sigue para la venta', estado(gemelo.id) === `${SEDE}|3|casa`);

    // Separar y abonar
    await otra.ir('traslado_articulos?ver=aqui');
    await otra.envia(() => fila(cadena).locator('button.btn-secondary').click());
    await otra.p.waitForTimeout(1500);
    await cliente(otra.p);
    await otra.p.fill('#valorSeparado', '520000');
    await otra.p.press('#valorSeparado', 'Tab');
    await otra.p.fill('#informacionSeparado #Total', '100000');
    await otra.p.press('#informacionSeparado #Total', 'Tab');
    t = await otra.envia(() => otra.p.locator('button[type=submit].btn-success').click());
    ver('El separado queda en la sede que lo tiene', estado(cadena.id) === `13|5|${SEDE}` && sql(`select fk_negocio from dipei.separado where fk_compra=${cadena.id}`) === SEDE, `${t} ${estado(cadena.id)}`);
    await otra.ir('traslado_articulos?ver=aqui');
    await otra.envia(() => fila(cadena).locator('button.btn-warning').click());
    ver('Abonar abre el mismo separado', await abre(otra.p, cadena.id));

    // CodeIgniter comparte la base: tampoco vende ni da de baja lo que está en otra sede
    if (CI) {
        const lejos = compra('DIJE DE ORO');
        await jefe.ir('traslado_articulos?ver=entregar');
        await jefe.p.check(`input[value="${lejos.id}"]`);
        await jefe.p.selectOption('#taSede', SEDE);
        await jefe.p.fill('#taMensajero', 'Luis Mora');
        await jefe.envia(() => jefe.p.click('#taRegistrar'));
        await jefe.ir('venta_compras_almacen', CI);
        await consultar(jefe, lejos.numero);
        await cliente(jefe.p);
        await jefe.p.fill('#valor_venta', '520000');
        await jefe.p.click('#btnAgregar');
        t = await jefe.envia(() => jefe.p.locator('button[type=submit].btn-success').click());
        ver('CodeIgniter no vende lo que va en camino', estado(lejos.id) === '13|3|camino' && /camino/.test(t), `${t} ${estado(lejos.id)}`);
    }

    // Faltantes del conteo
    const conteo = sql(`select dipei.fn_nuevo_inventario((select usuario_id from dipei.usuario where usuario_usuario='prueba.jefe'), 13)`);
    sql(`update dipei.inventario_detalle set invdetalle_estado = fk_compra <> ${pulsera.id} where fk_inventario=${conteo}`);
    sql(`update dipei.inventario set inv_estado=true, inv_fecha_cierre=now() where inventario_id=${conteo}`);
    ver('El conteo no pide lo que está en otra sede', sql(`select count(*) from dipei.inventario_detalle where fk_inventario=${conteo} and fk_compra in (${anillo.id},${cadena.id})`) === '0');
    await admin.ir('faltantes_inventario');
    const falta = admin.p.locator(`article[aria-label="Compra ${pulsera.numero}"]`);
    ver('El que no apareció queda por explicar', await falta.isVisible(), await admin.texto());
    ver('La pantalla de faltantes cabe a lo ancho', await admin.cabe());
    await falta.locator('summary').first().click();
    await falta.locator('textarea').first().fill('Se llamó a la sede y están buscando');
    t = await admin.envia(() => falta.locator('button.btn-primary').click());
    ver('La nota queda guardada', /nota quedó guardada/.test(t), t);
    await falta.locator('summary').nth(1).click();
    await falta.getByLabel('Se sabe dónde está o qué pasó').check().catch(() => falta.locator('input[value=EXPLICADO]').check());
    await falta.locator('[name=explica]').fill('Ana, encargada de la sede');
    await falta.locator('textarea').nth(1).fill('Está en el taller, vuelve el lunes');
    await admin.foto('8-artículos-que-faltan', `article[aria-label="Compra ${pulsera.numero}"]`);
    t = await admin.envia(() => falta.locator('button.btn-success').click());
    ver('El faltante se cierra sin tocar el artículo', /se cerró/.test(t) && estado(pulsera.id) === '13|3|casa', t);
    await admin.ir('faltantes_inventario?ver=cerrados');
    ver('Queda la historia con quién lo explicó', /Lo explicó Ana, encargada de la sede/.test(limpio(await falta.innerText())));
    await admin.foto('9-faltante-explicado', `article[aria-label="Compra ${pulsera.numero}"]`);

    const errores = [...jefe.err, ...admin.err, ...otra.err];
    ver('Sin errores en el navegador', errores.length === 0, errores.join(' | '));
    for (const s of [jefe, admin, otra]) await s.b.close();
    console.log(malas ? `\n${malas} fallas` : '\nTodo bien');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA ' + e.stack);
    process.exit(1);
});
