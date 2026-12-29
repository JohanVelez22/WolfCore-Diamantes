/**
 * WCD-REQ-017: etiquetas con QR y conteo del inventario en el navegador y contra la base. Ficha: docs/modulos/9-conteo-qr.md.
 *
 *  Imprime las etiquetas en Vitrina y lee el PDF impreso de verdad: como foto y como cámara en vivo. Abre un conteo, cuenta por foto,
 *  por cámara, como lector de mano y digitando; quita una lectura, cierra y revisa los faltantes. Lee la etiqueta en Venta y en Separar,
 *  y con el celular sin haber entrado.
 *
 *   node tests/Interfaz/conteo_qr.cjs     ACTUAL=1 (diseño de siempre)   MOVIL=1   FOTOS=/carpeta
 *
 * Solo en una copia _prueba con database/sql/2026-12_conteo_qr.sql y prueba.admin en la sede 13. Necesita pdftoppm. Crea compras ficticias
 * y deja un conteo cerrado; si la sede ya tenía uno abierto, lo descarta.
 */
const { abrir, B, sql, CLAVE } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs'),
    os = require('os'),
    path = require('path');
const nueva = !process.env.ACTUAL,
    movil = !!process.env.MOVIL,
    dir = process.env.FOTOS;
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 500)));
};
if (dir) fs.mkdirSync(dir, { recursive: true });
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'conteo_qr_'));

const usuario = "(select usuario_id from dipei.usuario where usuario_usuario='prueba.admin')";
const compra = (descripcion, tipo = 2, sede = 13) => {
    const [id, numero] = sql(`insert into dipei.compra (fk_negocio,fk_usuario,fk_avaluador,fk_persona,compra_compra,compra_sobre,compra_fechaco,compra_plazo,compra_fecvenci,
        compra_feculpago,compra_valorico,compra_valactual,compra_valpro,compra_valabon,compra_valsal,compra_fechaorig,compra_tipo,fk_tipo_compra,fk_estado_compra)
        select ${sede}, ${usuario}, (select min(avaluador_id) from dipei.avaluador), (select min(persona_id) from dipei.persona), 1 + (select coalesce(max(compra_compra), 70000) from dipei.compra where fk_tipo_compra in (2, 5)), 0,
        current_date - 30, 0, current_date - 30, current_date - 30, 350000, 350000, 0, 0, 520000, current_date - 30, 'C', ${tipo}, 3 returning compra_id||'|'||compra_compra`)
        .split('\n')[0]
        .split('|');
    sql(`insert into dipei.deco (deco_conse,fk_compra,fk_subgrupo,deco_descrip,deco_valor,deco_peso) select 1,${id},min(subgrupo_id),'${descripcion}',350000,4.6 from dipei.subgrupo`);
    return { id, numero };
};

(async () => {
    sql(`select dipei.fn_conteo_terminar(fk_inventario, 13, ${usuario}, 'Prueba automática del conteo') from dipei.inventario_conteo where fk_negocio=13 and estado='ABIERTO'`);
    const anillo = compra('ANILLO DE PRUEBA'),
        cadena = compra('CADENA DE PRUEBA'),
        reloj = compra('RELOJ DE PRUEBA'),
        mayor = compra('LOTE DE PRUEBA', 5),
        ajeno = compra('DIJE DE OTRA SEDE', 2, 22);

    // Etiquetas: se imprimen en Vitrina y se vuelve imagen el PDF que sale
    let s = await abrir({ nueva, movil, alto: 1000 });
    const etiqueta = async (articulo, plantilla, nombre) => {
        await s.p.goto(B + 'vitrina', { waitUntil: 'load' });
        const csrf = await s.p.evaluate(() => [document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content]);
        const r = await s.c.request.post(B + 'vitrina_etiquetas', { form: { [csrf[0]]: csrf[1], 'ids[]': articulo.id, formato: 'qr', plantilla } });
        const base = path.join(tmp, nombre);
        fs.writeFileSync(base + '.pdf', await r.body());
        execFileSync('pdftoppm', ['-r', '200', '-x', '0', '-y', '0', '-W', '640', '-H', '480', '-jpeg', '-singlefile', base + '.pdf', base]);
        return base + '.jpg';
    };
    const fotoAnillo = await etiqueta(anillo, 'carta_3x10', 'anillo'),
        fotoCadena = await etiqueta(cadena, 'carta_4x13', 'cadena');
    await s.b.close();
    fs.copyFileSync(fotoCadena, path.join(tmp, 'camara.mjpeg'));

    s = await abrir({ nueva, movil, alto: 1000, escala: dir ? 2 : 1, args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', `--use-file-for-fake-video-capture=${path.join(tmp, 'camara.mjpeg')}`] });
    const { p, err } = s;
    p.setDefaultTimeout(8000);
    await s.c.grantPermissions(['camera'], { origin: B.replace(/\/$/, '') });
    const foto = async (n, sel) => {
        if (!dir) return;
        if (sel) await p.locator(sel).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
        else await p.evaluate(() => window.scrollTo(0, 0));
        await p.waitForTimeout(400);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const cerrarAviso = () => p.locator('.swal-overlay--show-modal .swal-button').last().click({ timeout: 2500 }).catch(() => {});
    const aviso = () => p.innerText('.swal-overlay--show-modal', { timeout: 4000 }).then(limpio).catch(() => '');
    const cabe = () => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
    const leido = (a) => sql(`select invdetalle_estado from dipei.inventario_detalle where fk_compra=${a.id} and fk_inventario=(select max(fk_inventario) from dipei.inventario_conteo)`);
    const resultado = async (texto) => {
        await p.waitForFunction((t) => document.getElementById('cqAviso').innerText.includes(t), texto).catch(() => {});
        return limpio(await p.innerText('#cqAviso'));
    };
    const digitar = async (t) => {
        await p.fill('#cqCodigo', t);
        await p.press('#cqCodigo', 'Enter');
    };

    await p.goto(B + 'conteo_qr', { waitUntil: 'networkidle' });
    ver('Sin conteo abierto se ofrece empezar uno, con el almacén marcado', await p.isChecked('input[value=ALMACEN]'));
    await foto('01_empezar');
    await Promise.all([p.waitForNavigation(), p.click('text=Empezar el conteo')]);
    await cerrarAviso();
    ver('El conteo queda abierto y trae los artículos', leido(anillo) === 'f' && leido(mayor) === 'f' && leido(ajeno) === '');
    ver('La pantalla cabe a lo ancho', await cabe());

    await p.setInputFiles('#lqFoto', fotoAnillo);
    let t = await resultado('ANILLO DE PRUEBA');
    ver('Foto de la etiqueta impresa (66 × 25 mm)', /^Contado/.test(t) && leido(anillo) === 't', t);
    await foto('02_contado');
    await p.click('#lqCamara');
    t = await resultado('CADENA DE PRUEBA');
    ver('Cámara en vivo con la etiqueta de joyería (48 × 20 mm)', /^Contado/.test(t) && leido(cadena) === 't', t);
    await foto('03_camara', '#lqVideo');
    await p.waitForTimeout(3500);
    ver('La etiqueta quieta frente a la cámara no se repite', /^Contado/.test(limpio(await p.innerText('#cqAviso'))));
    await p.click('#lqCamara');
    ver('La cámara se apaga', await p.isHidden('#lqVideo'));

    await digitar(`httpÑ--127.0.0.1Ñ8200-i_c¿${reloj.id}`);
    t = await resultado('RELOJ DE PRUEBA');
    ver('Lector de mano con el teclado en español', /^Contado/.test(t) && leido(reloj) === 't', t);
    await digitar(String(anillo.numero));
    t = await resultado('Ya estaba contado');
    ver('Digitar el número de uno ya leído lo dice', /Ya estaba contado/.test(t), t);
    await digitar(`${B}i?c=${ajeno.id}`);
    t = await resultado('DIJE DE OTRA SEDE');
    ver('Un artículo de otra sede no se cuenta y se avisa', /No se contó/.test(t) && leido(ajeno) === '', t);
    await foto('04_otra_sede');
    await digitar('https://otra-pagina.com');
    t = await resultado('no es de una etiqueta');
    ver('Un código ajeno al programa se avisa', /no es de una etiqueta/.test(t), t);

    await p.click('[data-ver=leidos]');
    await p.waitForSelector('#cqLista button');
    await p.click(`button[aria-label="Quitar la lectura del N.º ${reloj.numero}"]`);
    await resultado('Se quitó la lectura');
    ver('Se puede quitar una lectura', leido(reloj) === 'f');
    await p.click('[data-ver=faltan]');
    await p.fill('#cqBuscar', 'reloj de prueba');
    await p.waitForFunction(() => document.querySelectorAll('#cqLista li').length > 0 && document.getElementById('cqLista').innerText.includes('RELOJ DE PRUEBA')).catch(() => {});
    ver('Vuelve a la lista de sin leer y se encuentra buscando', (await p.innerText('#cqLista')).includes(String(reloj.numero)));
    await foto('05_sin_leer', '#cqLista');

    // Venta y Separar
    const escanear = async (ruta, codigo) => {
        await p.goto(B + ruta, { waitUntil: 'networkidle' });
        await p.click('#compra_compra');
        await p.keyboard.type(codigo);
        await p.keyboard.press('Enter');
        await p.waitForTimeout(1500);
        return p.inputValue('#compra_compra');
    };
    for (const ruta of ['venta_compras_almacen', 'separar_compras_almacen']) {
        const n = await escanear(ruta, `${B}i?c=${anillo.id}`);
        ver(`${ruta}: el lector de mano trae el artículo`, n === anillo.numero && (await p.inputValue('#compra_id').catch(() => '')) === anillo.id, `${n} ${await p.inputValue('#compra_id').catch(() => '')}`);
        ver(`${ruta}: cabe a lo ancho`, await cabe());
    }
    await p.goto(B + 'venta_compras_almacen', { waitUntil: 'networkidle' });
    await p.click('#qrAbrir');
    await foto('06_venta_leer');
    await p.click('#qrVentana #lqCamara');
    await p.waitForFunction((n) => document.getElementById('compra_compra').value === n, cadena.numero).catch(() => {});
    await p.waitForTimeout(1200);
    ver('Venta: la cámara trae el artículo y cierra la ventana', (await p.inputValue('#compra_id')) === cadena.id && (await p.isHidden('#qrVentana')), await p.inputValue('#compra_compra'));
    await foto('07_venta_llena');
    await escanear('venta_compras_almacen', `${B}i?c=${mayor.id}`);
    t = await aviso();
    ver('Venta: un artículo de otro tipo dice en qué pantalla va', /Ábrala en la pantalla/.test(t), t);
    await cerrarAviso();

    // Cerrar
    await p.goto(B + 'conteo_qr', { waitUntil: 'networkidle' });
    await p.click('summary:has-text("Cerrar el conteo")');
    await foto('08_cerrar', '#cqCierre');
    await Promise.all([p.waitForNavigation(), p.click('button:has-text("Cerrar el conteo")')]);
    t = await aviso();
    ver('Al cerrar dice cuántos quedaron sin leer', /sin leer: vea Artículos que Faltan/.test(t), t);
    await cerrarAviso();
    ver('El que no se leyó queda en Artículos que Faltan y el leído no', sql(`select string_agg(fk_compra::text, ',') from dipei.inventario_faltante where fk_compra in (${anillo.id},${cadena.id},${reloj.id})`) === reloj.id);
    ver('Contar no cambió ningún artículo', sql(`select count(*) from dipei.compra where compra_id in (${anillo.id},${cadena.id},${reloj.id},${mayor.id}) and fk_estado_compra=3`) === '4');

    // Etiqueta leída con el celular sin haber entrado
    const c2 = await s.b.newContext(),
        q = await c2.newPage();
    await q.goto(`${B}i?c=${anillo.id}`);
    await q.fill('#usuario', 'prueba.admin');
    await q.fill('#password', CLAVE);
    await Promise.all([q.waitForNavigation({ waitUntil: 'load' }), q.click('button[type=submit]')]);
    ver('Etiqueta leída sin sesión: al entrar abre ese artículo', q.url().includes(`consulta_compras_almacen?numero=${anillo.numero}`), q.url());

    ver('Sin errores del navegador', err.length === 0, err.join(' | '));
    await s.b.close();
    fs.rmSync(tmp, { recursive: true, force: true });
    console.log(malas ? `${malas} FALLAS` : 'Todo bien');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
