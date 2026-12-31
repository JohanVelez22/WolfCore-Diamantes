/**
 * WCD-QA-015: regla de Alejandra del 28-dic-2026 vista desde la pantalla. Un contrato en remate que paga al menos un mes sale solo, y
 * conserva los meses que debe.
 *
 *  Los once casos de la tabla (debe 4 o 5, paga de 0 a todos), con lo que se ve antes de cobrar, el aviso, la base, el comprobante y la
 *  ficha del contrato. Después: por banco, mixto, mixto mal escrito (no guarda ni saca del remate), doble clic, dos contratos en la misma
 *  operación, pago desde otra sucursal, renovaciones seguidas, corte de conexión, pago que no alcanza un mes, anulación de la renovación
 *  y el resultado en ocho tamaños de pantalla.
 *
 *   node tests/Interfaz/renovar_en_remate.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/renovar_en_remate.cjs   diseño de siempre
 *   FOTOS=/carpeta   OTRA=22 (sucursal que cobra)   SOLO=otros (sin los once casos)
 *
 * Crea un cliente y contratos ficticios: usar solo en una copia _prueba. Necesita pdftotext.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs'),
    PDF = require('path').join(require('os').tmpdir(), `wc_salida_${process.pid}.pdf`);
let malas = 0,
    buenas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    ok ? buenas++ : malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 900)));
};
const meses = (n) => n + (n === 1 ? ' mes' : ' meses');
(async () => {
    const nueva = !process.env.ACTUAL,
        dir = process.env.FOTOS,
        otra = process.env.OTRA || '22';
    const s = await abrir({ alto: 1000, nueva, escala: dir ? 2 : 1 });
    const p = s.p;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const foto = async (n, sel) => {
        if (!dir) return;
        if (sel) await p.locator(sel).first().evaluate((e) => e.scrollIntoView({ block: 'center' })).catch(() => {});
        await p.waitForTimeout(400);
        await p.screenshot({ path: `${dir}/${nueva ? 'nuevo' : 'siempre'}-${n}.png` });
    };
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99031${String(Date.now()).slice(-6)}','CLIENTE','REMATE',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    let numero = +sql(`select greatest(max(compra_compra), 10001500) from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=1 and compra_compra between 10000001 and 10099999`) || 10001500;
    // $1.000.000 al 7 %: $70.000 cada mes. Queda en proceso de remate, como lo deja «Preparar remate»
    const crear = (debe) => {
        numero++;
        const id = sql(
            `select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},1,(current_date - interval '${debe} months')::date,4,1000000,7,'PRUEBA SALIDA','47',1,null,false,0)`,
        );
        sql(
            `insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,600000,600000,true,600000),(2,${id},47,'ANILLO',3,3,400000,400000,true,400000)`,
        );
        sql(`update dipei.compra set fk_estado_compra=8 where compra_id=${id}`);
        return { id, numero: String(numero), debe };
    };
    const base = (c) =>
        sql(
            `select c.fk_estado_compra||'|'||round(c.compra_valactual)||'|'||(select count(*) from dipei.prorroga where fk_compra=c.compra_id and prorroga_activa)||'|'||coalesce((select sum(caja_ingreso)::bigint from dipei.caja where fk_compra=c.compra_id and caja_activa and fk_caja_tipo=15),0)||'|'||coalesce((select sum(caja_valor_banco)::bigint from dipei.caja where fk_compra=c.compra_id and caja_activa),0)||'|'||m.debidos from dipei.compra c, lateral dipei.fn_contrato_meses(c.compra_id, current_date, 0) m where c.compra_id=${c.id}`,
        );
    const quieto = () => p.waitForFunction(() => !window.jQuery || !window.jQuery.active, null, { timeout: 15000 });
    const aviso = async () => limpio(await p.innerText('.swal-overlay--show-modal', { timeout: 2500 }).catch(() => ''));
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click({ timeout: 800 }).catch(() => {});
        await p.waitForTimeout(300);
    };
    const abrirPantalla = () => p.goto(B + 'renovacion_compras', { waitUntil: 'networkidle' });
    const buscar = async (c) => {
        if (nueva) {
            await p.fill('#rnTexto', c.numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
        } else {
            await p.fill('#compra_compra', c.numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
            await quieto();
        }
    };
    const pagar = async (c, n) => {
        await buscar(c);
        if (nueva) await p.locator(`.rn-mes:has-text("Pagar ${n} mes")`).first().click();
        else {
            await p.fill('#mesesRenovar', String(n));
            await p.click('#btnAgregar');
        }
        await p.waitForSelector(`#resultadoRenovacion .rr-contrato:has-text("${c.numero}")`, { timeout: 8000 }).catch(() => {});
    };
    const resultado = async () => limpio(await p.innerText('#resultadoRenovacion', { timeout: 1500 }).catch(() => ''));
    const terminar = async (doble) => {
        const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        const boton = p.locator('.card-footer button[type=submit]:visible').last();
        const pulsar = (l) => (doble ? l.dblclick({ noWaitAfter: true }).catch(() => {}) : l.click());
        if (nueva) {
            await boton.click();
            await pulsar(p.locator('dialog[open] [data-wc-confirmar]'));
        } else await pulsar(boton);
        await nav;
        await p.waitForTimeout(900);
    };
    const papel = async () => {
        const r = await s.c.request.get(B + 'comprobantePOS?' + new URL(p.url()).searchParams.toString().replace(/clase=[^&]*&/, '') + '&tico=1');
        const cuerpo = await r.body();
        if (cuerpo.slice(0, 4).toString() !== '%PDF') return limpio(cuerpo.toString('utf8').replace(/<style[\s\S]*?<\/style>|<[^>]+>/g, ' '));
        fs.writeFileSync(PDF, cuerpo);
        return limpio(execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', PDF, '-']).toString());
    };
    const ficha = async (c) => {
        await p.goto(B + 'consulta_compras?numero=' + c.numero, { waitUntil: 'networkidle' });
        const sel = nueva ? '#cfContrato' : '#mesesContrato';
        await p.waitForSelector(sel + ':visible', { timeout: 8000 }).catch(() => {});
        return limpio(await p.innerText(sel, { timeout: 1500 }).catch(() => ''));
    };

    // ---------- Los once casos ----------
    for (const debe of process.env.SOLO === 'otros' ? [] : [4, 5]) {
        for (let paga = 0; paga <= debe; paga++) {
            const c = crear(debe),
                queda = debe - paga,
                t = `debe ${debe}, paga ${paga}`;
            if (paga === 0) {
                const f = await ficha(c);
                ver(`${t}: la ficha dice En remate y ${debe} meses pendientes`, /En remate/.test(f) && new RegExp(`Meses pendientes ${debe}\\b`).test(f), f);
                await foto(`contrato-${debe}-en-remate`, nueva ? '#cfContrato h3' : '#mesesContrato');
                await abrirPantalla();
                await buscar(c);
                if (nueva) ver('  la renovación avisa que está en remate y cómo sale', /En remate/.test(await p.innerText('#rnContrato')) && /Con pagar un mes sale/.test(await p.innerText('#rnContrato')), await p.innerText('#rnContrato'));
                await foto(`renovacion-${debe}-en-remate`, '#rnContrato');
                await p.goto(B + 'dashboard', { waitUntil: 'load' });
                ver('  sin pagar, sigue en remate', base(c) === `8|1000000|0|0|0|${debe}`, base(c));
                continue;
            }
            await abrirPantalla();
            await pagar(c, paga);
            const r = await resultado();
            const espera = [`Meses que debía ${debe}`, `Meses que paga ${paga}`, 'Valor de un mes $70.000', `Total de los meses $${(70 * paga).toLocaleString('de-DE')}.000`, `Queda debiendo ${meses(queda)}`, 'saldrá automáticamente de remate', `En remate pasa a ${queda ? 'Desbloqueado' : 'Al día'}`]
                .concat(queda ? [`Meses hábiles ${queda}`] : []);
            ver(`${t}: antes de cobrar dice que queda debiendo ${queda}`, espera.every((e) => r.includes(e)), r + ' / falta: ' + espera.filter((e) => !r.includes(e)));
            if (paga === 1 || queda === 0) await foto(`resultado-${debe}-paga-${paga}`, '#resultadoRenovacion');
            await terminar();
            const dice = await aviso();
            ver('  el aviso', queda ? dice.includes(`salió de remate y conserva ${queda} ${queda === 1 ? 'mes pendiente' : 'meses pendientes'}`) : /salió de remate y se encuentra al día/.test(dice), dice);
            if (paga === 1) await foto(`aviso-${debe}-paga-${paga}`);
            ver('  la base: fuera de remate, mismo capital, un solo pago', base(c) === `1|1000000|1|${70000 * paga}|0|${queda}`, base(c));
            const recibo = await papel();
            ver('  el comprobante', /SALIÓ DE REMATE/.test(recibo) && (queda ? recibo.includes(`debe ${meses(queda)}`) : /al día/.test(recibo)), recibo);
            await cerrar();
            const f = await ficha(c);
            ver('  la ficha del contrato', !/Estado actual En remate/.test(f) && new RegExp(`Meses pagados ${paga} `).test(f) && new RegExp(`Meses pendientes ${queda}\\b`).test(f) && /Salió/.test(f), f);
            if (debe === 5 && paga === 1) await foto('contrato-5-despues-de-pagar-1', nueva ? '#cfContrato h3' : '#mesesContrato');
        }
    }

    // ---------- Formas de pago y errores ----------
    const medio = async (cual, banco) => {
        await p.locator(`input[name=medio_pago][value=${cual}]`).evaluate((e) => e.click());
        if (banco) await p.fill('#dlValorBanco', banco);
    };
    let c = crear(5);
    await abrirPantalla();
    await pagar(c, 1);
    await medio('BANCO');
    await terminar();
    ver('por banco: sale de remate y no suma efectivo', base(c) === '1|1000000|1|70000|70000|4', base(c));
    await cerrar();
    c = crear(5);
    await abrirPantalla();
    await pagar(c, 2);
    await medio('MIXTO', '40000');
    await terminar();
    ver('mixto: sale de remate, $40.000 por banco', base(c) === '1|1000000|1|140000|40000|3', base(c));
    await cerrar();
    c = crear(5);
    await abrirPantalla();
    await pagar(c, 1);
    await medio('MIXTO', '90000');
    await terminar();
    const mal = await aviso();
    ver('mixto con más banco que el pago: no guarda y sigue en remate', base(c) === '8|1000000|0|0|0|5' && !/salió de remate/.test(mal), base(c) + ' ' + mal);
    await cerrar();
    await abrirPantalla();
    await p.evaluate(() => document.getElementById('btnLimpiar').click());
    c = crear(5);
    await pagar(c, 1);
    await terminar(true);
    ver('doble clic: un solo pago', base(c) === '1|1000000|1|70000|0|4', base(c));
    await cerrar();
    const [a, b] = [crear(4), crear(5)];
    await abrirPantalla();
    await pagar(a, 1);
    await pagar(b, 5);
    const dos = await resultado();
    ver('dos contratos: el resultado de cada uno', dos.includes('Contrato ' + a.numero) && dos.includes('Contrato ' + b.numero) && /Queda debiendo 3 meses/.test(dos) && /Queda debiendo 0 meses/.test(dos), dos);
    await terminar();
    const ambos = await aviso();
    ver('  y el aviso de cada uno', base(a).startsWith('1|') && base(b).startsWith('1|') && ambos.includes(`${a.numero} salió de remate y conserva 3 meses`) && ambos.includes(`${b.numero} salió de remate y se encuentra al día`), ambos + base(a) + base(b));
    await cerrar();

    // ---------- Pago desde otra sucursal ----------
    const irSede = async (n) => {
        await p.goto(B + 'compras', { waitUntil: 'networkidle' });
        await p.evaluate((x) => $.post(base_url('cambiar_negocio'), { negocio: x }).then(() => 1), n).catch(() => {});
        await p.waitForTimeout(1000);
    };
    c = crear(5);
    await irSede(otra);
    await abrirPantalla();
    if (nueva) await p.selectOption('#rnSede', negocio);
    else await p.evaluate((n) => $('#negocio_id').val(n).trigger('change'), negocio);
    await p.waitForTimeout(500);
    await pagar(c, 1);
    ver('otra sucursal: antes de cobrar dice que sale de remate', /saldrá automáticamente de remate/.test(await resultado()), await resultado());
    await terminar();
    const lejos = await aviso();
    const entre = sql(`select fk_negocio_recibe||'|'||estado from dipei.prorroga_sede where fk_compra=${c.id}`);
    ver('  sale de remate en su sede y el dinero queda por entregar', base(c) === '1|1000000|1|70000|0|4' && entre === `${otra}|PENDIENTE`, base(c) + ' ' + entre);
    ver('  el aviso trae las dos cosas', /salió de remate y conserva 4 meses/.test(lejos) && /NO son de esta sucursal/.test(lejos), lejos);
    await foto('otra-sucursal');
    await cerrar();
    await irSede(negocio);

    // ---------- Renovaciones seguidas ----------
    c = crear(5);
    for (const [paga, queda] of [[1, 4], [2, 2], [2, 0]]) {
        await abrirPantalla();
        await pagar(c, paga);
        const r = await resultado();
        await terminar();
        const d = await aviso();
        await cerrar();
        ver(`seguidas: paga ${paga} y quedan ${queda}`, new RegExp(`Queda debiendo ${meses(queda)}`).test(r) && base(c).endsWith('|' + queda) && base(c).startsWith('1|1000000|') && /salió de remate/.test(d) === (paga === 1), base(c) + ' ' + d + ' ' + r);
    }
    ver('  una sola salida de remate en la historia', sql(`select count(*) from dipei.fn_contrato_remates(${c.id}) where movimiento='SALIDA'`) === '1');

    // ---------- La pantalla anterior de vencidos no lo vuelve a incluir (entrega de Codex, continuidad67) ----------
    const [pago1, sinPagar] = [crear(7), crear(7)]; // Con siete meses, el corte de esa pantalla los trae a los dos aunque uno pague
    await abrirPantalla();
    await pagar(pago1, 1);
    await terminar();
    await cerrar();
    const lista = await p.evaluate(
        (hoy) => $.post(base_url('rematar'), { tiposVencidos: 1, fechaVencidos: hoy }).then((t) => t),
        sql('select current_date'),
    );
    ver('Proceso de Remate en la pantalla anterior: entra el que no pagó y no el que acaba de pagar', base(sinPagar) === '8|1000000|0|0|0|7' && base(pago1) === '1|1000000|1|70000|0|6', `${base(sinPagar)} ${base(pago1)} ${lista}`);
    await p.evaluate(() => $.post(base_url('cancelar_remate')).then(() => 1));

    // ---------- Corte de conexión y pago que no alcanza un mes ----------
    c = crear(5);
    await abrirPantalla();
    await pagar(c, 1);
    await p.route('**/guardar_renovacion', (r) => r.abort('internetdisconnected'));
    await terminar();
    ver('sin conexión: no cobra y sigue en remate', base(c) === '8|1000000|0|0|0|5', base(c));
    await p.unroute('**/guardar_renovacion');
    await abrirPantalla();
    await p.evaluate(() => document.getElementById('btnLimpiar').click());
    await pagar(c, 1);
    await p.evaluate(() => { for (const e of document.querySelectorAll('[name^=valor_]:not([name=valor_banco])')) e.value = '40000'; });
    await terminar();
    const poco = await aviso();
    ver('menos de un mes: no guarda y sigue en remate', base(c) === '8|1000000|0|0|0|5' && !/salió de remate/.test(poco), base(c) + ' ' + poco);
    await cerrar();

    // ---------- Tamaños de pantalla ----------
    await abrirPantalla();
    await p.evaluate(() => document.getElementById('btnLimpiar').click());
    await pagar(c, 1);
    for (const [w, h, z] of [[360, 800, 1], [390, 844, 1], [768, 1024, 1], [1024, 768, 1], [1366, 768, 1], [1920, 1080, 1], [1366, 768, 1.5], [1366, 768, 2]]) {
        await p.setViewportSize({ width: Math.round(w / z), height: Math.round(h / z) });
        await p.waitForTimeout(250);
        const mal = await p.evaluate(() => {
            const caja = document.getElementById('resultadoRenovacion'), ancho = document.documentElement.clientWidth;
            return [caja, ...caja.querySelectorAll('*')].filter((e) => { const r = e.getBoundingClientRect(); return r.width && (r.right > ancho + 1 || r.left < -1 || e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline'); }).map((e) => e.className || e.tagName).slice(0, 4);
        });
        ver(`${w} × ${h} al ${z * 100} %: nada se corta`, mal.length === 0, mal.join(', '));
        if (w === 390) await foto('resultado-celular', '#resultadoRenovacion');
    }
    await p.setViewportSize({ width: 1366, height: 1000 });

    // ---------- Anular la renovación ----------
    await terminar();
    await cerrar();
    const d = sql(`select coalesce(f.factura_factura::text, p.prorroga_key::text)||'|'||(p.fk_factura is not null) from dipei.prorroga p left join dipei.factura f on f.factura_id=p.fk_factura where p.fk_compra=${c.id}`).split('|');
    ver('se renueva y sale de remate', base(c).startsWith('1|1000000|1|70000|'), base(c));
    await p.goto(B + 'anular', { waitUntil: 'networkidle' });
    await p.locator('label:has(#renovacion)').click();
    await p.selectOption('#tipoOperacion', '1');
    if (d[1] === 'true') await p.locator('#resolucion').selectOption({ index: 1 }).catch(() => {});
    await p.fill('#numeroAnulado', d[0]);
    await p.click('button:has-text("Información")');
    await p.waitForSelector('.swal-overlay--show-modal .swal-modal, #modalAnular.show', { timeout: 10000 });
    await p.waitForTimeout(400);
    if (await p.isVisible('#modalAnular.show')) {
        await p.fill('#modalAnular textarea[name=observacion]', 'PRUEBA DE LABORATORIO');
        await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#btnConfirmarAnular')]);
    }
    // Sin un remate abierto que lo reclame queda como candidato (estado 1); con él vuelve al 8 (tests/Financiero/remates.php)
    ver('al anular el pago vuelve a ser de remate y a deber cinco meses', base(c) === '1|1000000|0|0|0|5' && sql(`select estado_antes from dipei.fn_contrato_meses(${c.id}, current_date, 0)`) === 'CANDIDATO', base(c) + ' ' + (await aviso()));
    await cerrar();
    const f = await ficha(c);
    ver('  la ficha conserva la salida y dice que el pago se anuló', /Candidato a remate/.test(f) && /Salió de remate \(pago anulado\)/.test(f), f);
    await foto('contrato-pago-anulado', nueva ? '#cfContrato h3' : '#mesesContrato');

    const errores = s.err.filter((e) => !/Failed to load|ERR_INTERNET/.test(e));
    console.log(malas ? malas + ' fallas' : `TODO OK ${buenas} de ${buenas}`, errores.slice(0, 5));
    await s.b.close();
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
