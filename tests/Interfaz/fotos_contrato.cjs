/**
 * WCD-UX-021 · Fotos del contrato con un recuadro por foto (R-016): todos los artículos, en la gramera y otra opcional. Con una basta.
 *
 *   node tests/Interfaz/fotos_contrato.cjs   (MOVIL=1 en celular; FOTOS=/carpeta)
 *
 * Usa la cámara simulada de Chromium. Crea un cliente y un contrato ficticios: solo en una copia _prueba con el usuario prueba.cajero.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs'),
    path = require('path'),
    os = require('os');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
(async () => {
    const dir = process.env.FOTOS;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const caja = await abrir({ alto: 1000, movil: !!process.env.MOVIL, escala: dir ? 2 : 1, usuario: 'prueba.cajero', args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] });
    const p = caja.p;
    const foto = async (n, sel) => {
        if (!dir) return;
        await p.evaluate((q) => document.querySelector(q).scrollIntoView({ block: 'center' }), sel);
        await p.waitForTimeout(400);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const negocio = sql("select fk_negocio_id from dipei.usuario where usuario_usuario='prueba.cajero'");
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const cedula = '99019' + String(Date.now()).slice(-6);
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('${cedula}','CLIENTE','FOTOS',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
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
    const cupo = (n) => p.locator('.wc-cupo').nth(n - 1);
    const enviadas = () => p.evaluate(() => [1, 2, 3].filter((n) => document.getElementById('foto_' + n).files.length).join());
    // Una imagen de prueba hecha en el navegador
    const archivo = path.join(os.tmpdir(), 'wc_foto_prueba.png');
    fs.writeFileSync(archivo, Buffer.from(await p.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 2400;
        c.height = 1800;
        c.getContext('2d').fillRect(300, 300, 900, 900);
        return c.toDataURL('image/png').split(',')[1];
    }), 'base64'));
    const adjuntar = async (n, archivos) => {
        const [elegir] = await Promise.all([p.waitForEvent('filechooser'), cupo(n).locator('button:has-text("Adjuntar")').click()]);
        await elegir.setFiles(archivos);
        await p.waitForTimeout(900);
    };

    await escribir(p, { cedula }, [4500000]);
    const titulos = (await p.locator('.wc-cupo strong').allInnerTexts()).join(' | ');
    ver('tres recuadros con lo que va en cada uno', titulos === '1. Todos los artículos | 2. En la gramera | 3. Otra foto', titulos);
    await foto('1-recuadros', '.wc-cupos');
    await cupo(2).locator('button:has-text("Tomar foto")').click();
    await p.waitForSelector('#video:visible');
    ver('la cámara dice qué foto se está tomando', /Foto 2: En la gramera/.test(await p.innerText('.wc-cupo-rotulo')));
    await p.waitForFunction(() => document.getElementById('video').videoWidth > 0);
    await foto('2-camara', '.wc-cupo-rotulo');
    await p.click('#btnCapturar');
    await p.waitForTimeout(500);
    ver('la foto queda en su recuadro y la cámara se cierra', (await cupo(2).locator('img').count()) === 1 && (await cupo(1).locator('img').count()) === 0 && (await p.isHidden('#video')) && (await p.isHidden('.wc-cupo-rotulo')));
    await adjuntar(1, archivo);
    ver('la adjunta queda en el suyo', (await cupo(1).locator('img').count()) === 1 && (await enviadas()) === '1,2', await enviadas());
    await cupo(2).locator('button:has-text("Quitar")').click();
    ver('quitar la 2 no mueve la 1', (await cupo(1).locator('img').count()) === 1 && (await cupo(2).locator('img').count()) === 0 && (await enviadas()) === '1', await enviadas());
    await adjuntar(2, [archivo, archivo, archivo]);
    ver('si elige más de las que caben, entran 3 y lo dice', (await p.locator('.wc-cupo img').count()) === 3 && /Solo caben 3 fotos/.test(await p.locator('.wc-cupos ~ .wc-resumen-nota').innerText()), await p.locator('.wc-cupos ~ .wc-resumen-nota').innerText());
    await cupo(3).locator('button:has-text("Quitar")').click();
    await foto('3-listas', '.wc-cupos');
    await aceptar();
    const id = sql(`select max(compra_id) from dipei.compra where fk_persona=${persona}`);
    ver('el contrato se guarda', id !== '', await aviso());
    const guardadas = await p.evaluate(async (ruta) => (await (await fetch(ruta)).text()).trim(), B + 'imagenes/C_Imagenes/contar?idCompra=' + id);
    ver('el servidor guarda las 2 fotos', guardadas === '2', guardadas);
    const errores = caja.err.filter((x) => !/Failed to load resource|favicon/.test(x));
    ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
    await caja.b.close();
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA se detuvo: ' + String(e).slice(0, 700));
    process.exit(1);
});
