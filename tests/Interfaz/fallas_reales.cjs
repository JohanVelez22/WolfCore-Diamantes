/**
 * WCD-UX-017: lo que pasa en un mostrador. Clientes (nuevo, existente, datos obligatorios), sin internet al guardar,
 * sesión vencida, la misma renovación en dos pestañas, otra sucursal en otra pestaña y volver atrás.
 *
 *   node tests/Interfaz/fallas_reales.cjs     FOTOS=/carpeta
 *
 * Necesita contratos recién creados con `php artisan wolfcore:demostracion`. Solo en una copia _prueba.
 */
const { abrir, B, sql, CLAVE } = require('./laboratorio.cjs');
const fs = require('fs');
const dir = process.env.FOTOS;
if (dir) fs.mkdirSync(dir, { recursive: true });
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 600)));
};
(async () => {
    const s = await abrir({ alto: 1000, escala: dir ? 2 : 1 });
    const p = s.p;
    const foto = async (n) => dir && (await p.waitForTimeout(400), await p.screenshot({ path: `${dir}/${n}.png` }));
    const ir = (r, q = p) => q.goto(B + r, { waitUntil: 'networkidle' });
    const aviso = async (q = p) => limpio(await q.locator('.swal-overlay--show-modal').innerText({ timeout: 4000 }).catch(() => ''));
    const cerrar = async (q = p) => {
        for (const b of await q.$$('.swal-overlay--show-modal .swal-button')) await b.click({ timeout: 2000 }).catch(() => {});
        await q.waitForTimeout(400);
    };
    const ced = '99017' + String(Date.now()).slice(-6);
    const contratos = () => +sql(`select count(*) from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`);
    const datos = { telefono: '3001234567', nombres: 'MARIA', apellidos: 'FALLAS REALES', direccion: 'CALLE 1', email: 'cliente@prueba.local' };
    const cedula = async (n) => {
        await p.fill('#cedula', n);
        await p.press('#cedula', 'Tab');
        await p.waitForTimeout(1000);
        const a = await aviso();
        await cerrar();
        return a;
    };
    const articulo = async (detalle = 'ANILLO DE PRUEBA', valor = '250000') => {
        await p.locator('[name^=Grupo_Articulo]').first().selectOption('3');
        await p.waitForFunction(() => !window.jQuery.active);
        await p.locator('[name^=Subgrupo_Articulo]').first().evaluate((e) => {
            e.value = e.options[1].value;
            for (const n of ['change', 'focusout']) e.dispatchEvent(new Event(n, { bubbles: true }));
        });
        await p.locator('[name^=Detalle_Articulo]').first().fill(detalle);
        for (const c of ['Precioso_Oro', 'Peso_Articulo']) {
            const e = p.locator(`[name^=${c}]`).first();
            if (await e.isEnabled()) await e.fill('5.5');
        }
        await p.locator('[name^=Valor_Articulo]').first().fill(valor);
        await p.evaluate(() => {
            $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
            if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
        });
    };
    const escrito = () =>
        p.evaluate(() => ['#cedula', '#nombres', '#apellidos', '#telefono', '#direccion'].map((c) => document.querySelector(c).value).concat([...document.querySelectorAll('[name^=Detalle_Articulo],[name^=Valor_Articulo]')].map((e) => e.value)).join('|'));
    const guardar = async () => {
        await p.click('#guardarContrato');
        await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 20000 });
        await p.locator('.swal-button:has-text("Guardar sin foto")').click({ timeout: 12000 }).catch(() => {});
        await p.waitForTimeout(2500);
    };

    // Clientes: cada dato obligatorio detiene el guardado y no borra lo demás
    await ir('compras');
    await cedula(ced);
    ver('cliente nuevo: los campos quedan vacíos y se pueden escribir', (await p.inputValue('#nombres')) === '' && (await p.isEditable('#nombres')));
    for (const [k, v] of Object.entries(datos)) await p.fill('#' + k, v);
    await articulo();
    for (const c of ['nombres', 'apellidos', 'telefono', 'direccion']) {
        await p.fill('#' + c, '');
        const url = p.url();
        await p.click('#guardarContrato');
        await p.waitForTimeout(500);
        const abierto = await p.locator('dialog[open]').count(),
            marcado = await p.evaluate((x) => !document.querySelector('#' + x).checkValidity(), c),
            a = await aviso();
        ver(`sin ${c}: no se envía y señala lo que falta`, !abierto && (marcado || a) && p.url() === url && contratos() === 0, `${abierto} ${marcado} ${a}`);
        await cerrar();
        if (abierto) await p.keyboard.press('Escape');
        await p.fill('#' + c, datos[c]);
    }

    // Sin internet al guardar
    let antes = await escrito();
    await s.c.setOffline(true);
    await guardar();
    await foto('sin-internet');
    let a = limpio(await p.evaluate(() => document.body.innerText).catch(() => ''));
    ver('sin internet: avisa en la misma pantalla y no guarda', /conexi[oó]n|internet/i.test(a) && p.url().endsWith('compras') && contratos() === 0, p.url() + a.slice(0, 300));
    await cerrar();
    await p.keyboard.press('Escape');
    ver('sin internet: conserva cliente y artículo', (await escrito()) === antes, await escrito());
    await s.c.setOffline(false);

    // Volver mientras se comprueba la conexión cancela de verdad
    await p.keyboard.press('Escape');
    await p.route('**/operacion_lista', async (r) => (await new Promise((x) => setTimeout(x, 2500)), r.continue().catch(() => {})));
    await p.click('#guardarContrato');
    await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 20000 });
    await p.waitForTimeout(400);
    const comprobando = await p.innerText('dialog[open]');
    await p.locator('dialog[open] [data-wc-volver]').click();
    await p.waitForTimeout(3500);
    ver('volver mientras comprueba: dice que está comprobando y no envía nada', /Comprobando/.test(comprobando) && !(await aviso()) && contratos() === 0 && (await escrito()) === antes, comprobando);
    await p.unroute('**/operacion_lista');

    // Sesión vencida
    await p.keyboard.press('Escape');
    if (process.env.DEPURAR) console.log(await p.evaluate(() => [...document.querySelectorAll('dialog.wc-confirmar')].map((d) => d.open + ' ' + d.innerText.replace(/\s+/g,' ').slice(-400) + [...d.querySelectorAll('button')].map((b) => b.disabled)).join('//')));
    const sinSesion = await s.c.cookies();
    await s.c.clearCookies();
    await s.c.addCookies(sinSesion.filter((x) => /wc_interfaz|csrf/.test(x.name))); // vence la sesión, no el resto
    await guardar();
    await foto('sesion-vencida');
    a = limpio(await p.evaluate(() => document.body.innerText).catch(() => ''));
    ver('sesión vencida: lo dice o pide entrar, y no guarda', (/sesi[oó]n/i.test(a) || (await p.locator('#password').count())) && contratos() === 0, p.url() + a.slice(0, 400));
    ver('sesión vencida: conserva cliente y artículo', (await escrito().catch(() => '')) === antes);

    // Entra de nuevo en otra pestaña, como dice el aviso, y confirma en la primera
    const [entrar] = await Promise.all([s.c.waitForEvent('page'), p.click('dialog[open] .wc-falla a')]);
    await entrar.fill('#usuario', 'prueba.admin');
    await entrar.fill('#password', CLAVE);
    await Promise.all([entrar.waitForNavigation({ waitUntil: 'load' }), entrar.click('button[type=submit]')]);
    await p.locator('dialog[open] [data-wc-confirmar]').click();
    await p.locator('.swal-button:has-text("Guardar sin foto")').click({ timeout: 12000 }).catch(() => {});
    await p.waitForTimeout(3000);
    ver('después de entrar en la otra pestaña, confirma y se guarda lo que ya estaba escrito', contratos() === 1, contratos() + p.url());
    const inicial = contratos();
    // La sucursal cambia en la otra pestaña: no se guarda en la que no es
    await cerrar();
    await ir('compras');
    await cedula(ced);
    await articulo('CADENA', '300000');
    await entrar.evaluate(() => $.post(base_url('cambiar_negocio'), { negocio: 22 }).then(() => 1));
    await guardar();
    await foto('otra-sucursal');
    ver('la sucursal cambió en otra pestaña: avisa y no guarda', /otra sucursal/.test(await p.innerText('dialog[open]').catch(() => '')) && contratos() === inicial, contratos());
    await entrar.evaluate((n) => $.post(base_url('cambiar_negocio'), { negocio: n }).then(() => 1), 13);
    await p.route('**/operacion_lista', (r) => r.fulfill({ json: { ok: true, negocio: 13, usuario: 1 } }));
    await p.locator('dialog[open] [data-wc-confirmar]').click();
    await p.waitForTimeout(800);
    ver('entró otro usuario en otra pestaña: avisa y no guarda a su nombre', /otro usuario/.test(await p.innerText('dialog[open]').catch(() => '')) && contratos() === inicial, contratos());
    await s.b.close();

    // Entra otra vez y guarda; luego Atrás y volver a enviar
    const t = await abrir({ alto: 1000, escala: dir ? 2 : 1 });
    Object.assign(s, t);
    const q = t.p;
    await segunda(q, t);
    const errores = t.err.concat(s.err).filter((e) => !/Failed to load|cámara|ERR_INTERNET/.test(e));
    console.log(malas ? malas + ' fallas' : 'TODO OK', errores.slice(0, 5));
    await t.b.close();
    process.exit(malas ? 1 : 0);

    async function segunda(p2, t2) {
        await ir('compras', p2);
        const llenar = async (n, borrar) => {
            await p2.fill('#cedula', n);
            await p2.press('#cedula', 'Tab');
            await p2.waitForTimeout(1000);
            await cerrar(p2);
            if (borrar) for (const [k, v] of Object.entries(datos)) await p2.fill('#' + k, v);
        };
        const art = async () => {
            await p2.locator('[name^=Grupo_Articulo]').first().selectOption('1');
            await p2.waitForFunction(() => !window.jQuery.active);
            await p2.evaluate(() => {
                const e = document.querySelector('[name^=Subgrupo_Articulo]');
                e.value = e.options[1].value;
                for (const n of ['change', 'focusout']) e.dispatchEvent(new Event(n, { bubbles: true }));
                $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
                if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
            });
            await p2.locator('[name^=Detalle_Articulo]').first().fill('TELEVISOR');
            await p2.locator('[name^=Valor_Articulo]').first().fill('250000');
        };
        const envia = async () => {
            await p2.click('#guardarContrato');
            const n = p2.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
            await p2.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 20000 });
            await p2.locator('.swal-button:has-text("Guardar sin foto")').click({ timeout: 12000 }).catch(() => {});
            await n;
            await p2.waitForTimeout(800);
        };
        await llenar(ced, false);
        await art();
        await envia();
        ver('al entrar de nuevo, otro contrato se guarda una vez', contratos() === 2, contratos());
        await cerrar(p2);
        await p2.goBack({ waitUntil: 'load' }).catch(() => {});
        await p2.waitForTimeout(1200);
        ver('botón Atrás: no repite el contrato', contratos() === 2, contratos());
        await cerrar(p2);

        // El mismo cliente: trae sus datos, no se duplica y se puede actualizar
        await ir('compras', p2);
        await llenar(ced, false);
        ver('cliente existente: trae sus datos', (await p2.inputValue('#nombres')) === 'MARIA' && (await p2.inputValue('#telefono')) === '3001234567', await p2.inputValue('#nombres'));
        await p2.fill('#telefono', '3109876543');
        await art();
        await envia();
        const persona = sql(`select count(*)||'|'||min(persona_telefono) from dipei.persona where persona_cedula='${ced}'`);
        ver('tercer contrato: el mismo cliente, con el teléfono nuevo', contratos() === 3 && persona === '1|3109876543', contratos() + ' ' + persona);
        await cerrar(p2);

        // La misma renovación en dos pestañas
        const [id, numero] = sql(
            "select compra_id||'|'||compra_compra from dipei.compra join dipei.persona on persona_id=fk_persona where persona_apellido='DEMOSTRACION' and fk_tipo_compra=1 and fk_estado_compra=1 and fk_negocio=13 and (dipei.fn_compra_liquidacion(compra_id, current_date)).debe>=2*compra_valactual*compra_sobre order by compra_id desc limit 1",
        ).split('|');
        const otra = await t2.c.newPage();
        for (const x of [p2, otra]) {
            await ir('renovacion_compras', x);
            await x.fill('#rnTexto', numero);
            await x.press('#rnTexto', 'Enter');
            await x.waitForSelector(`#rnContrato h2:has-text("${numero}")`, { timeout: 12000 });
            await x.waitForTimeout(800);
            await x.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
            await x.waitForTimeout(500);
            await x.locator('.card-footer button[type=submit]:has-text("Revisar y renovar")').click();
            await x.waitForSelector('dialog[open]');
        }
        const desde = sql('select now()'); // Lo que se cuenta es de este recorrido, tarde lo que tarde
        const cuantas = () => +sql(`select count(*) from dipei.prorroga where fk_compra=${id} and prorroga_activa and prorroga_fecha_creacion > '${desde}'`);
        const inicio = cuantas();
        for (const x of [p2, otra]) {
            const n = x.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
            await x.locator('dialog[open] [data-wc-confirmar]').click();
            await n;
            await x.waitForTimeout(1200);
        }
        const dice = limpio(await otra.evaluate(() => document.body.innerText));
        if (dir) await otra.screenshot({ path: `${dir}/dos-pestanas.png` });
        ver('dos pestañas con la misma renovación: se cobra una sola vez y la segunda avisa', cuantas() - inicio === 1, `${cuantas() - inicio} ${otra.url()} ${dice.slice(-300)}`);
        console.log('      la segunda pestaña dice: ' + ((await aviso(otra)) || otra.url()).slice(0, 300));
        await otra.close();
    }
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
