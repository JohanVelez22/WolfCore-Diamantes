/**
 * WCD-FIN-015 y WCD-CON-002 en la pantalla: un cajero escribe un contrato de valor alto, pide la aprobación, un administrador lo
 * aprueba o lo rechaza y el cajero lo guarda desde Precontratos; y la lista de precontratos oculta los viejos, los vuelve a
 * mostrar y los elimina sin mover el consecutivo.
 *
 *   node tests/Interfaz/contrato_alto_y_precontratos.cjs            diseño nuevo (MOVIL=1 en celular)
 *   ACTUAL=1 node tests/Interfaz/contrato_alto_y_precontratos.cjs   diseño de siempre (BASE=http://127.0.0.1:8204/ para CodeIgniter)
 *   FOTOS=/carpeta
 *
 * Crea clientes, contratos y precontratos ficticios: usar solo en una copia _prueba con las migraciones de 2026-12 y los usuarios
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
        movil = !!process.env.MOVIL,
        dir = process.env.FOTOS;
    const opciones = { alto: 1000, nueva, movil, escala: dir ? 2 : 1 };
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
    const cajero = sql("select usuario_id from dipei.usuario where usuario_usuario='prueba.cajero'");
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const marca = String(Date.now()).slice(-6);
    let n = 0;
    const cliente = () => {
        n++;
        const cedula = `9901${n}${marca}`;
        const id = sql(
            `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('${cedula}','CLIENTE','ALTO ${n}',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
        ).split('\n')[0];
        return { cedula, id };
    };
    const contratos = (k) => +sql(`select count(*) from dipei.compra where fk_persona=${k.id}`);
    const ultimoNumero = () => sql(`select coalesce(max(compra_compra),0) from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1`);
    const quieto = (pag) => pag.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const aviso = async (pag = p) => (await pag.innerText('.swal-overlay--show-modal').catch(() => '')).replace(/\s+/g, ' ');
    const cerrar = async (pag = p) => {
        for (const b of await pag.$$('.swal-overlay--show-modal .swal-button')) await b.click().catch(() => {});
        await pag.waitForTimeout(400);
    };
    const escribir = async (pag, k, valores) => {
        await pag.goto(B + 'compras', { waitUntil: 'networkidle' });
        await pag.fill('#cedula', k.cedula);
        await pag.press('#cedula', 'Tab');
        await pag.waitForTimeout(700);
        await quieto(pag);
        await cerrar(pag);
        await pag.evaluate((a) => $('#avaluador').val(a).trigger('change'), avaluador);
        for (let i = 1; i <= valores.length; i++) {
            if (i > 1) {
                await pag.click('#Agregar');
                await pag.waitForTimeout(500);
                await quieto(pag);
            }
            await pag.evaluate((j) => {
                const e = document.getElementById('subgrupo' + j);
                e.value = '47';
                for (const t of ['change', 'focusout']) e.dispatchEvent(new Event(t, { bubbles: true }));
            }, i);
            await pag.waitForTimeout(200);
            await pag.fill(`#detalle${i}`, `ARTICULO ${i}`);
            for (const c of ['precioso', 'peso']) if (await pag.isEnabled(`#${c}${i}`)) await pag.fill(`#${c}${i}`, '5');
            await pag.fill(`#valor${i}`, '');
            await pag.locator(`#valor${i}`).pressSequentially(String(valores[i - 1]));
        }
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
    const errores = () => [...caja.err, ...jefe.err].filter((x) => !/Failed to load resource|favicon|409/.test(x));

    // ------------------------------------------------------------ 1. un contrato por debajo del valor no cambia
    const a = cliente();
    await escribir(p, a, [4999999]);
    if (nueva) ver('$4.999.999: no pide aprobación', await p.locator('#aprobacionContrato').isHidden());
    await aceptar();
    ver('$4.999.999: el cajero lo guarda como siempre', contratos(a) === 1, await aviso());
    await cerrar();

    // ------------------------------------------------------------ 2. contrato de valor alto
    const c = cliente();
    await escribir(p, c, [3000000, 2000000]);
    if (!nueva) {
        const antes = ultimoNumero();
        await aceptar();
        ver('$5.000.000 de un cajero: no se guarda, dice por qué y conserva lo escrito', contratos(c) === 0 && /lo debe aprobar un administrador/.test(await aviso()) && (await p.inputValue('#cedula')) === c.cedula, await aviso());
        ver('y no se gastó ningún número de contrato', ultimoNumero() === antes, ultimoNumero());
        await foto(p, '1-rechazo');
        await cerrar();
        await escribir(q, c, [3000000, 2000000]);
        await aceptar(q);
        ver('un administrador lo guarda y queda a su nombre', sql(`select contratado::integer||'|'||fk_usuario_aprueba from dipei.contrato_alto where fk_persona=${c.id}`) === `5000000|${admin}`, await aviso(q));
        ver('sin errores del servidor', errores().length === 0, errores().join(' | '));
        await caja.b.close();
        await jefe.b.close();
        console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
        process.exit(malas ? 1 : 0);
    }
    const texto = (pag = p) => pag.innerText('#aprobacionContrato');
    // El recuadro se vuelve a pintar solo un momento después de escribir: se espera su texto; si no llega, falla la comprobación
    const espera = (patron) => p.waitForFunction((x) => new RegExp(x).test(document.getElementById('aprobacionContrato').innerText), patron, { timeout: 20000 }).catch(() => 0);
    await espera('necesita aprobación');
    ver('dos artículos que suman $5.000.000: la pantalla pide la aprobación', /necesita aprobación/.test(await texto()) && /\$ 5\.000\.000/.test(await texto()), await texto());
    await foto(p, '1-necesita', '#aprobacionContrato');
    const numeroAntes = ultimoNumero();
    await p.click('#guardarContrato');
    await p.waitForTimeout(700);
    ver('Aceptar no lo guarda: lleva al motivo', contratos(c) === 0 && (await p.evaluate(() => document.activeElement.id)) === 'aprMotivo', await p.evaluate(() => document.activeElement.id));
    await p.fill('#aprMotivo', 'corto');
    await p.click('#aprEnviar');
    ver('pide un motivo que se entienda', /mínimo 10/.test(await p.innerText('#aprFalla')));
    await p.fill('#aprMotivo', 'Cliente conocido, trae cadena pesada');
    const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
    await p.click('#aprEnviar');
    await nav;
    await p.waitForTimeout(700);
    ver('enviada: dice el número y dónde quedó el contrato', /Petición N\.º \d+ enviada/.test(await aviso()) && /Precontratos/.test(await aviso()), await aviso());
    await foto(p, '2-enviada');
    await cerrar();
    const pre = sql(`select compra_tmp_id||'|'||compra_valactual::int||'|'||jsonb_array_length(deco_tmp->'Articulos') from dipei.compra_tmp where fk_persona=${c.id}`);
    ver('quedó un precontrato con los dos artículos', /^\d+\|5000000\|2$/.test(pre), pre);
    ver('sin contrato y sin gastar número', contratos(c) === 0 && ultimoNumero() === numeroAntes);

    const abrirLista = async (pag = p) => {
        await pag.goto(B + 'compras', { waitUntil: 'networkidle' });
        await pag.click('#preAbrir');
        await pag.waitForTimeout(700);
    };
    const fila = (k, pag = p) => pag.locator(`#preTabla tbody tr:has-text("${k.cedula}")`);
    await abrirLista();
    ver('en la lista dice En revisión', /En revisión/.test(await fila(c).innerText()), await p.innerText('#preLista'));
    await foto(p, '3-lista');
    const retomar = async (k) => {
        await abrirLista();
        await fila(k).locator('button:has-text("Abrir")').click();
        await p.waitForTimeout(1200);
        await quieto(p);
        await p.waitForTimeout(900);
    };
    await retomar(c);
    ver('al abrirlo vuelven los artículos y el total, y sigue en revisión', (await p.innerText('#conteoArticulos')).includes('5.000.000') && /En revisión/.test(await texto()), await texto());
    await p.click('#guardarContrato');
    await p.waitForTimeout(500);
    ver('en revisión, Aceptar no lo guarda', contratos(c) === 0);

    const resolver = async (k, motivoRechazo) => {
        const id = sql(`select max(peticion_id) from dipei.peticion where peticion_tipo='contrato_alto' and peticion_datos like '{"persona_id":${k.id},%'`);
        await q.goto(B + 'peticiones', { waitUntil: 'networkidle' });
        const tarjeta = q.locator(`article[aria-labelledby="pet-${id}"]`);
        const dice = (await tarjeta.innerText()).replace(/\s+/g, ' ');
        await foto(q, motivoRechazo ? '7-rechazar' : '4-aprobar', `#pet-${id}`);
        if (motivoRechazo) await tarjeta.locator('[placeholder="Motivo del rechazo"]').fill(motivoRechazo);
        const ida = q.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        await tarjeta.locator(`button:has-text("${motivoRechazo ? 'Rechazar' : 'Aprobar'}")`).click();
        await q.waitForTimeout(500);
        const si = q.locator('.swal-overlay--show-modal .swal-button--confirm, dialog[open] .btn-success');
        if (await si.count()) await si.first().click();
        await ida;
        await cerrar(q);
        return { id, dice };
    };
    const { id, dice } = await resolver(c);
    ver('el administrador ve valor, porcentaje, artículos, motivo y quién pide', /\$ 5\.000\.000 al 10 %/.test(dice) && /2 artículos: ARTICULO 1, ARTICULO 2/.test(dice) && /cadena pesada/.test(dice) && /prueba\.cajero/.test(dice) && !dice.includes(c.cedula), dice);
    ver('aprobada', sql(`select peticion_estado from dipei.peticion where peticion_id=${id}`) === 'aprobada', await aviso(q));
    await p.waitForFunction(() => /Contrato aprobado/.test(document.getElementById('aprobacionContrato').textContent), null, { timeout: 30000 }).catch(() => 0);
    ver('al cajero le aparece aprobado sin recargar', /Contrato aprobado/.test(await texto()), await texto());
    await foto(p, '5-aprobado', '#aprobacionContrato');
    await p.fill('#valor2', '');
    await p.locator('#valor2').pressSequentially('2500000');
    await p.waitForTimeout(900);
    await espera('ahora vale');
    ver('si sube el valor, hay que pedirla de nuevo', /aprobó hasta \$ 5\.000\.000 y ahora vale \$ 5\.500\.000/.test(await texto()), await texto());
    await p.fill('#valor2', '');
    await p.locator('#valor2').pressSequentially('2000000');
    await p.waitForTimeout(900);
    await aceptar();
    ver('aprobado, el cajero lo guarda con sus dos artículos', sql(`select string_agg(compra_valorico::int||'|'||(select count(*) from dipei.deco where fk_compra=compra_id), ',') from dipei.compra where fk_persona=${c.id}`) === '5000000|2', await aviso());
    ver('la aprobación queda gastada, con quién aprobó y el contrato', sql(`select contratado::integer||'|'||fk_usuario_aprueba||'|'||(fk_compra is not null) from dipei.contrato_alto where fk_persona=${c.id}`) === `5000000|${admin}|true`);
    ver('el precontrato usado ya no está', sql(`select count(*) from dipei.compra_tmp where fk_persona=${c.id}`) === '0');
    await cerrar();

    const r = cliente();
    await escribir(p, r, [6000000]);
    await p.fill('#aprMotivo', 'Necesita el dinero hoy mismo');
    const nav2 = p.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
    await p.click('#aprEnviar');
    await nav2;
    await cerrar();
    await resolver(r, 'El avalúo está muy alto');
    await retomar(r);
    ver('rechazada: el cajero ve el motivo y puede corregir', /fue rechazada: El avalúo está muy alto/.test(await texto()) && !(await p.locator('#aprPedir').isHidden()), await texto());
    await foto(p, '6-rechazada', '#aprobacionContrato');

    const j = cliente();
    await escribir(q, j, [7000000]);
    ver('al administrador le dice que queda aprobado por él', /queda aprobado por usted/i.test(await texto(q)), await texto(q));
    await aceptar(q);
    ver('y lo guarda directamente, a su nombre', sql(`select contratado::integer||'|'||fk_usuario_aprueba from dipei.contrato_alto where fk_persona=${j.id}`) === `7000000|${admin}`, await aviso(q));
    await cerrar(q);

    // ------------------------------------------------------------ 3. precontratos viejos
    const viejo = cliente(),
        justo = cliente(),
        nuevo = cliente();
    const guardar = (k, dias) =>
        sql(
            `insert into dipei.compra_tmp (fk_negocio,fk_usuario,fk_avaluador,fk_persona,compra_fechaco,compra_plazo,compra_valactual,fecha_creacion_compra,fk_tipo_compra,deco_tmp,compra_sobre_tmp) values (${negocio},${cajero},${avaluador},${k.id},current_date,4,1000000,now() - interval '${dias} days',1,'{"Articulos":[{"item":1,"grupo":"3","subgrupo":"47","detalle":"ANILLO VIEJO","precioso":"5","peso":"5","valor":"1,000,000"}]}',10) returning compra_tmp_id`,
        ).split('\n')[0];
    const idViejo = guardar(viejo, 30);
    guardar(justo, 8);
    guardar(nuevo, 7);
    await abrirLista();
    ver('de 7 días se ve; de 8 y de 30 no', (await fila(nuevo).count()) === 1 && (await fila(justo).count()) === 0 && (await fila(viejo).count()) === 0);
    ver('dice cuántos hay ocultos', /Ver los de 8 días o más \(\d+\)/.test(await p.innerText('#preAnteriores')), await p.innerText('#preAnteriores'));
    await foto(p, '8-recientes');
    await p.click('#preAnteriores');
    ver('al pedirlos se vuelven a ver', (await fila(justo).count()) === 1 && /hace 30 días/.test(await fila(viejo).innerText()));
    await foto(p, '9-anteriores');
    const numero = ultimoNumero(),
        proximo = await p.inputValue('#numero');
    await fila(viejo).locator('button:has-text("Eliminar")').click();
    ver('antes de eliminar pregunta', /¿Eliminar este precontrato\?/.test(await fila(viejo).innerText()));
    await foto(p, '10-eliminar');
    await fila(viejo).locator('button:has-text("No, conservar")').click();
    ver('si dice que no, se conserva', sql(`select count(*) from dipei.compra_tmp where compra_tmp_id=${idViejo}`) === '1');
    await fila(viejo).locator('button:has-text("Eliminar")').click();
    await fila(viejo).locator('button:has-text("Sí, eliminar")').click();
    await p.waitForTimeout(900);
    ver('si dice que sí, se elimina y lo confirma', sql(`select count(*) from dipei.compra_tmp where compra_tmp_id=${idViejo}`) === '0' && /Se eliminó el precontrato/.test(await p.innerText('#preAyuda')), await p.innerText('#preAyuda'));
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    ver('el consecutivo sigue igual', ultimoNumero() === numero && (await p.inputValue('#numero')) === proximo, numero + ' ' + proximo);
    await retomar(nuevo);
    await aceptar();
    ver('un precontrato se abre y se guarda como contrato con el número siguiente', sql(`select compra_compra||'|'||compra_valorico::int from dipei.compra where fk_persona=${nuevo.id}`) === `${proximo}|1000000`, proximo + ' ' + (await aviso()));
    await cerrar();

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
