/**
 * WCD-FIN-018 en la pantalla: por el valor sugerido o por menos el cajero pide la aprobación de un administrador; por encima solo
 * se avisa y se guarda; sin valor sugerido no cambia nada.
 *
 *   node tests/Interfaz/valor_sugerido.cjs            diseño nuevo (MOVIL=1 en celular)
 *   ACTUAL=1 node tests/Interfaz/valor_sugerido.cjs   diseño de siempre (BASE=http://127.0.0.1:8204/ para CodeIgniter)
 *   FOTOS=/carpeta
 *
 * Crea clientes y contratos ficticios: usar solo en una copia _prueba con las migraciones de 2026-12 y los usuarios
 * prueba.admin y prueba.cajero en la misma sede.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
(async () => {
    const nueva = !process.env.ACTUAL,
        dir = process.env.FOTOS;
    const opciones = { alto: 1000, nueva, movil: !!process.env.MOVIL, escala: dir ? 2 : 1 };
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const caja = await abrir({ ...opciones, usuario: 'prueba.cajero' });
    const jefe = await abrir({ ...opciones, usuario: 'prueba.admin' });
    const p = caja.p,
        q = jefe.p;
    const foto = async (pag, n, sel) => {
        if (!dir) return;
        if (sel) await pag.evaluate((s) => document.querySelector(s).scrollIntoView({ block: 'center' }), sel);
        await pag.waitForTimeout(400);
        await pag.screenshot({ path: `${dir}/${n}.png` });
    };
    const [admin, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const gramo = +sql(`select op.valor_contrato from dipei.oro_precio op join dipei.oro_pureza_subgrupo x on x.fk_pureza=op.fk_pureza where op.fk_negocio=${negocio} and x.fk_subgrupo=47`);
    const SUGERIDO = Math.round(gramo * 5);
    const plata = (v) => '$ ' + v.toLocaleString('es-CO');
    const marca = String(Date.now()).slice(-6);
    let n = 0;
    const cliente = () => {
        n++;
        const cedula = `9902${n}${marca}`;
        const id = sql(
            `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('${cedula}','CLIENTE','SUGERIDO ${n}',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
        ).split('\n')[0];
        return { cedula, id };
    };
    const contratos = (k) => +sql(`select count(*) from dipei.compra where fk_persona=${k.id}`);
    const quieto = (pag) => pag.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const aviso = async (pag = p) => (await pag.innerText('.swal-overlay--show-modal').catch(() => '')).replace(/\s+/g, ' ');
    const cerrar = async (pag = p) => {
        for (const b of await pag.$$('.swal-overlay--show-modal .swal-button')) await b.click().catch(() => {});
        await pag.waitForTimeout(400);
    };
    /** Un contrato con un artículo de 5 g por cada [subgrupo, valor]. */
    const escribir = async (pag, k, articulos) => {
        await pag.goto(B + 'compras', { waitUntil: 'networkidle' });
        await pag.fill('#cedula', k.cedula);
        await pag.press('#cedula', 'Tab');
        await pag.waitForTimeout(700);
        await quieto(pag);
        await cerrar(pag);
        await pag.evaluate((a) => $('#avaluador').val(a).trigger('change'), avaluador);
        for (let i = 1; i <= articulos.length; i++) {
            if (i > 1) {
                await pag.click('#Agregar');
                await pag.waitForTimeout(500);
                await quieto(pag);
            }
            await pag.evaluate(
                ([j, s]) => {
                    const e = document.getElementById('subgrupo' + j);
                    e.value = s;
                    for (const t of ['change', 'focusout']) e.dispatchEvent(new Event(t, { bubbles: true }));
                },
                [i, String(articulos[i - 1][0])],
            );
            await pag.waitForTimeout(200);
            await pag.fill(`#detalle${i}`, `CADENA ${i}`);
            for (const c of ['precioso', 'peso']) if (await pag.isEnabled(`#${c}${i}`)) await pag.fill(`#${c}${i}`, '5');
            await valor(pag, i, articulos[i - 1][1]);
        }
        await pag.waitForTimeout(900);
    };
    const valor = async (pag, i, v) => {
        await pag.fill(`#valor${i}`, '');
        await pag.locator(`#valor${i}`).pressSequentially(String(v));
        await pag.press(`#valor${i}`, 'Tab');
        await pag.waitForTimeout(900);
    };
    const aceptar = async (pag = p) => {
        const nav = pag.waitForNavigation({ waitUntil: 'load', timeout: 45000 }).catch(() => 0);
        await pag.click('#guardarContrato');
        await pag.waitForTimeout(500);
        for (const boton of ['dialog[open] [data-wc-confirmar]', 'button:has-text("sin foto")']) {
            await pag.locator(boton).first().waitFor({ timeout: 12000 }).catch(() => {});
            if (await pag.locator(boton).count()) await pag.locator(boton).first().click({ timeout: 15000 }).catch(() => {});
            await pag.waitForTimeout(400);
        }
        await nav;
        await pag.waitForTimeout(600);
    };
    const texto = async (pag = p) => (await pag.innerText('#aprobacionContrato')).replace(/\s+/g, ' ');
    const errores = () => [...caja.err, ...jefe.err].filter((x) => !/Failed to load resource|favicon|409/.test(x));
    ver('la sede de prueba tiene precio del oro', SUGERIDO > 0, SUGERIDO);

    // ------------------------------------------------------------ por encima del sugerido
    const a = cliente();
    await escribir(p, a, [[47, SUGERIDO + 1]]);
    if (nueva) {
        ver('por encima: avisa, dice los dos valores y no pide nada', /por encima del sugerido/.test(await texto()) && (await texto()).includes(plata(SUGERIDO + 1)) && (await texto()).includes(plata(SUGERIDO)) && (await p.locator('#aprPedir').isHidden()), await texto());
        await foto(p, '1-por-encima', '#aprobacionContrato');
    }
    await aceptar();
    ver('por encima: el cajero lo guarda', contratos(a) === 1, await aviso());
    await cerrar();

    // ------------------------------------------------------------ WCD-FIX-050: se sale del subgrupo antes de que llegue su lista
    const lento = cliente();
    await escribir(p, lento, [[47, SUGERIDO + 5000]]);
    const demora = async (ruta) => {
        await new Promise((r) => setTimeout(r, 2500));
        await ruta.continue();
    };
    await p.route('**/consultar_subgrupo', demora);
    await p.click('#Agregar');
    await p.waitForSelector('#subgrupo2', { state: 'attached' });
    await p.evaluate(() => document.getElementById('subgrupo2').dispatchEvent(new Event('focusout', { bubbles: true })));
    await p.waitForFunction(() => document.getElementById('subgrupo2').value === '47', null, { timeout: 20000 });
    await quieto(p);
    await p.unroute('**/consultar_subgrupo', demora);
    ver('lista de subgrupos lenta: el oro sigue pidiendo sus pesos', (await p.isEnabled('#precioso2')) && (await p.isEnabled('#peso2')));
    await p.fill('#detalle2', 'CADENA 2');
    await valor(p, 2, SUGERIDO);
    await aceptar();
    ver('lista de subgrupos lenta: sin peso no se guarda', contratos(lento) === 0, await aviso());
    await cerrar();
    // Al revés: si deja de ser joyería, el peso no se vuelve a pedir mientras llega la lista del otro grupo
    await p.route('**/consultar_subgrupo', demora);
    await p.evaluate(() => {
        const grupo = document.getElementById('grupo2');
        grupo.value = [...grupo.options].find((o) => +o.value > 0 && o.value !== '3').value;
        for (const evento of ['change', 'focusout']) grupo.dispatchEvent(new Event(evento, { bubbles: true }));
    });
    await p.waitForTimeout(1500);
    ver('otro grupo: no pide pesos mientras llega su lista', (await p.isDisabled('#precioso2')) && (await p.isDisabled('#peso2')));
    await quieto(p);
    await p.unroute('**/consultar_subgrupo', demora);
    await p.waitForTimeout(1500);
    ver('otro grupo: tampoco los pide después', (await p.isDisabled('#precioso2')) && (await p.isDisabled('#peso2')));

    // ------------------------------------------------------------ igual o por debajo
    const c = cliente();
    await escribir(p, c, [[47, SUGERIDO + 5000], [47, SUGERIDO]]);
    if (!nueva) {
        await aceptar();
        ver('igual al sugerido: no se guarda, dice por qué y conserva lo escrito', contratos(c) === 0 && /valor sugerido es/.test(await aviso()) && /lo debe aprobar un administrador/.test(await aviso()) && (await p.inputValue('#cedula')) === c.cedula, await aviso());
        await foto(p, '1-rechazo');
        await cerrar();
        await escribir(q, c, [[47, SUGERIDO]]);
        await aceptar(q);
        ver('un administrador lo guarda y queda a su nombre', sql(`select contratado::integer||'|'||fk_usuario_aprueba from dipei.contrato_alto where fk_persona=${c.id}`) === `${SUGERIDO}|${admin}`, await aviso(q));
        ver('sin errores del servidor', errores().length === 0, errores().join(' | '));
        await caja.b.close();
        await jefe.b.close();
        console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
        process.exit(malas ? 1 : 0);
    }
    ver('igual al sugerido: pide aprobación y señala solo ese artículo', /necesita aprobación/.test(await texto()) && /CADENA 2: vale/.test(await texto()) && !/CADENA 1/.test(await texto()), await texto());
    await foto(p, '2-necesita', '#aprobacionContrato');
    await aceptar();
    ver('Revisar y crear no lo guarda: lleva al motivo', contratos(c) === 0 && (await p.evaluate(() => document.activeElement.id)) === 'aprMotivo');
    await valor(p, 2, SUGERIDO + 1000);
    ver('al subir ese valor ya no la pide', (await p.locator('#aprPedir').isHidden()) && /por encima del sugerido/.test(await texto()), await texto());
    await valor(p, 2, SUGERIDO - 100000);
    ver('por debajo también la pide', /necesita aprobación/.test(await texto()), await texto());
    await p.fill('#aprMotivo', 'La cadena tiene un eslabón partido');
    const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
    await p.click('#aprEnviar');
    await nav;
    await p.waitForTimeout(600);
    ver('enviada', /Petición N\.º \d+ enviada/.test(await aviso()), await aviso());
    await cerrar();

    const id = sql(`select max(peticion_id) from dipei.peticion where peticion_datos like '{"persona_id":${c.id},%'`);
    await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
    const tarjeta = q.locator(`article[aria-labelledby="pet-${id}"]`);
    const dice = (await tarjeta.innerText()).replace(/\s+/g, ' ');
    ver('el administrador ve el valor y el sugerido del artículo', dice.includes(`CADENA 2 por ${plata(SUGERIDO - 100000)} (sugerido ${plata(SUGERIDO)})`) && /eslabón partido/.test(dice), dice);
    await foto(q, '3-administrador', `#pet-${id}`);
    const ida = q.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
    await tarjeta.locator('button:has-text("Aprobar")').click();
    await q.waitForTimeout(500);
    await q.locator('.swal-overlay--show-modal .swal-button--confirm').click();
    await ida;
    await cerrar(q);

    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    await p.click('#preAbrir');
    await p.waitForTimeout(700);
    const fila = p.locator(`#preTabla tbody tr:has-text("${c.cedula}")`);
    ver('en Precontratos dice que está aprobado', /aprobado/i.test(await fila.innerText()), await fila.innerText());
    await fila.locator('button:has-text("Abrir")').click();
    await p.waitForTimeout(1500);
    await quieto(p);
    await p.waitForTimeout(900);
    ver('al abrirlo dice contrato aprobado', /Contrato aprobado/.test(await texto()), await texto());
    await foto(p, '4-aprobado', '#aprobacionContrato');
    await valor(p, 2, SUGERIDO - 200000);
    ver('si baja más el valor, hay que pedirla de nuevo', /Pida la aprobación de nuevo/.test(await texto()), await texto());
    await valor(p, 2, SUGERIDO - 100000);
    await aceptar();
    ver('el cajero lo guarda y la aprobación queda gastada', sql(`select contratado::integer||'|'||fk_usuario_aprueba||'|'||(fk_compra is not null) from dipei.contrato_alto where fk_persona=${c.id}`) === `${2 * SUGERIDO - 95000}|${admin}|true`, await aviso());
    await cerrar();

    // ------------------------------------------------------------ sin valor sugerido y administrador
    const sinPrecio = sql(`select min(s.subgrupo_id) from dipei.subgrupo s join dipei.subgrupo o on o.subgrupo_id=47 and o.fk_grupo=s.fk_grupo join dipei.oro_pureza_subgrupo x on x.fk_subgrupo=s.subgrupo_id join dipei.oro_precio op on op.fk_pureza=x.fk_pureza and op.fk_negocio=${negocio} where s.subgrupo_estado and op.valor_contrato=0`);
    if (sinPrecio) {
        const s = cliente();
        await escribir(p, s, [[sinPrecio, 10000]]);
        ver('una pureza sin precio no pide ni avisa', await p.locator('#aprobacionContrato').isHidden(), await texto());
        await aceptar();
        ver('y se guarda', contratos(s) === 1, await aviso());
        await cerrar();
    }
    const j = cliente();
    await escribir(q, j, [[47, SUGERIDO]]);
    ver('al administrador le dice que queda aprobado por él', /Queda aprobado por usted/.test(await texto(q)), await texto(q));
    await foto(q, '5-lo-hace-el-administrador', '#aprobacionContrato');
    await aceptar(q);
    ver('y lo guarda directamente, a su nombre', sql(`select contratado::integer||'|'||fk_usuario_aprueba from dipei.contrato_alto where fk_persona=${j.id}`) === `${SUGERIDO}|${admin}`, await aviso(q));

    ver('sin errores de JavaScript ni del servidor', errores().length === 0, errores().join(' | '));
    const ancho = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    ver('sin desplazamiento horizontal', ancho <= 1, ancho);
    await caja.b.close();
    await jefe.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA se detuvo: ' + e.message.slice(0, 600));
    process.exit(1);
});
