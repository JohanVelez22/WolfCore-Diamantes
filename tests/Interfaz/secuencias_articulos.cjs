/**
 * WCD-UX-016 y WCD-FIX-016: contratos con muchos artículos y cambios en cualquier orden.
 *  1. Caso del dueño: cinco artículos por 1.500.000, sin el televisor 1.300.000 y con un reloj de 150.000, 1.450.000.
 *  2. Secuencias al azar (con semilla) de agregar, cambiar valor, detalle o grupo, quitar y deshacer; compara la
 *     pantalla con un modelo después de cada acción.
 *  3. Contratos de 1, 3, 5, 10 y 20 artículos guardados con doble clic: base, consulta, caja, inventario, impresión y
 *     reimpresión. Un contrato sin artículos no se envía.
 *
 *   node tests/Interfaz/secuencias_articulos.cjs            diseño nuevo
 *   ACTUAL=1 ...   BASE=http://127.0.0.1:8204/ ACTUAL=1 ... diseño de siempre y CodeIgniter
 *   SEMILLA=7 PASOS=60 FOTOS=/carpeta
 *
 * Crea clientes y contratos ficticios: usar solo en una copia _prueba. Necesita pdftotext.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs'),
    os = require('os'),
    path = require('path');
let malas = 0,
    semilla = +process.env.SEMILLA || 20261224;
const azar = (n) => {
    semilla = (semilla * 1103515245 + 12345) % 2147483648;
    return Math.floor((semilla / 2147483648) * n);
};
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
    return ok;
};
const miles = (n) => String(n).replace(/\B(?=(\d{3})+$)/g, '.');
(async () => {
    const s = await abrir({ alto: 1000, nueva: !process.env.ACTUAL, escala: process.env.FOTOS ? 2 : 1 });
    const p = s.p,
        dir = process.env.FOTOS;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const foto = async (n) => {
        if (!dir) return;
        await p.evaluate(() => document.querySelector('#conteoArticulos').scrollIntoView({ block: 'end' }));
        await p.evaluate(() => scrollBy(0, 110));
        await p.waitForTimeout(300);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const filas = () => p.locator('#tablaArticulos > tbody > tr');
    const campo = (i, n) => filas().nth(i).locator(`[name^="${n}"]`);
    const quieto = () => p.waitForFunction(() => !window.jQuery.active, null, { timeout: 15000 });
    const agregar = async () => {
        await p.click('.dl-agregar-articulo button');
        await quieto();
    };
    const poner = async (i, a) => {
        if (a.grupo) {
            await campo(i, 'Grupo_Articulo').selectOption(a.grupo);
            await quieto();
            await campo(i, 'Subgrupo_Articulo').evaluate((e, n) => {
                e.value = e.options[1 + (n % (e.options.length - 1))].value;
                e.dispatchEvent(new Event('change', { bubbles: true }));
                e.dispatchEvent(new Event('focusout', { bubbles: true }));
            }, azar(5));
            a.subgrupo = await campo(i, 'Subgrupo_Articulo').inputValue();
            a.peso = '';
        }
        if (a.detalle !== undefined) await campo(i, 'Detalle_Articulo').fill(a.detalle);
        for (const c of ['Peso_Articulo', 'Precioso_Oro'])
            if (a.peso === '' && (await campo(i, c).isEnabled())) await campo(i, c).fill(c === 'Peso_Articulo' ? '9.8' : '9');
        a.peso = await campo(i, 'Peso_Articulo').inputValue();
        if (a.valor) await campo(i, 'Valor_Articulo').fill(String(a.valor));
    };
    const pantalla = () =>
        p.evaluate(() => {
            window.conteoArticulos.actualizar();
            const q = (t, n) => t.querySelector(`[name^="${n}"]`);
            const pie = [...document.querySelectorAll('#conteoArticulos strong')].map((e) => e.textContent);
            return {
                filas: [...document.querySelectorAll('#tablaArticulos > tbody > tr')].map((t) => ({
                    grupo: q(t, 'Grupo_Articulo').value,
                    subgrupo: q(t, 'Subgrupo_Articulo').value,
                    detalle: q(t, 'Detalle_Articulo').value,
                    peso: q(t, 'Peso_Articulo').value,
                    valor: +q(t, 'Valor_Articulo').value.replace(/\D/g, ''),
                    n: q(t, 'Valor_Articulo').name.replace(/\D/g, ''),
                    quitar: t.querySelector('[id=EliminarFila]').getAttribute('aria-label'),
                })),
                nombres: [...document.querySelectorAll('#tablaArticulos [name]')].map((e) => e.name),
                pie,
            };
        });
    const igual = async (modelo) => {
        const v = await pantalla(),
            falla = [];
        if (v.filas.length !== modelo.length) falla.push(`filas ${v.filas.length}/${modelo.length}`);
        v.filas.forEach((f, i) => {
            const m = modelo[i] || {};
            if (+f.n !== i + 1) falla.push(`número ${f.n} en la fila ${i + 1}`);
            for (const k of ['grupo', 'subgrupo', 'detalle', 'peso', 'valor']) if (f[k] !== m[k]) falla.push(`${i + 1}.${k} ${f[k]}/${m[k]}`);
            if (f.quitar !== `Quitar el artículo ${i + 1}${m.detalle ? ': ' + m.detalle : ''}`) falla.push('nombre ' + f.quitar);
        });
        if (new Set(v.nombres).size !== v.nombres.length) falla.push('nombres repetidos');
        const total = modelo.reduce((a, x) => a + x.valor, 0);
        if (v.pie[0] !== String(modelo.length) || v.pie[1] !== '$ ' + miles(total)) falla.push(`pie ${v.pie} / ${modelo.length} ${miles(total)}`);
        return falla;
    };
    const quitar = (i) => filas().nth(i).locator('[id=EliminarFila]').click();
    const nuevo = (d, v, g) => ({ detalle: d, valor: v, grupo: g });

    // 1. Caso del dueño
    await p.goto(B + 'compras', { waitUntil: 'networkidle' });
    let m = [];
    for (const [i, a] of [
        ['ANILLO DE ORO', 100000, '3'],
        ['TELEVISOR', 200000, '1'],
        ['CADENA DE ORO', 300000, '3'],
        ['CELULAR', 400000, '2'],
        ['COMPUTADOR', 500000, '4'],
    ].entries()) {
        if (i) await agregar();
        const x = nuevo(...a);
        await poner(i, x);
        m.push(x);
    }
    let f = await igual(m);
    ver('dueño: 5 artículos por 1.500.000', !f.length, f);
    await foto('1-cinco-articulos-1500000');
    await quitar(1);
    const televisor = m.splice(1, 1)[0];
    f = await igual(m);
    ver('dueño: sin el televisor, 4 por 1.300.000', !f.length && m.length === 4, f);
    await foto('2-sin-televisor-1300000');
    await p.click('#avisoQuitado button');
    m.splice(1, 0, televisor);
    f = await igual(m);
    ver('deshacer lo devuelve a su lugar, 1.500.000', !f.length, f);
    await quitar(1);
    m.splice(1, 1);
    await agregar();
    const reloj = nuevo('RELOJ', 150000, '3');
    await poner(4, reloj);
    m.push(reloj);
    f = await igual(m);
    ver('dueño: con el reloj, 5 por 1.450.000', !f.length, f);
    await foto('3-con-reloj-1450000');

    // 2. Secuencias al azar
    const pasos = +process.env.PASOS || 60,
        pila = [],
        hechos = {};
    let malos = 0;
    for (let k = 0; k < pasos; k++) {
        const i = m.length ? azar(m.length) : 0;
        let op = ['agregar', 'agregar', 'valor', 'detalle', 'grupo', 'quitar', 'quitar', 'deshacer', 'carrera'][azar(9)];
        if (!m.length || (op === 'deshacer' && !pila.length)) op = 'agregar';
        if (m.length > 11 && /agregar|carrera/.test(op)) op = 'quitar';
        hechos[op] = (hechos[op] || 0) + 1;
        if (op === 'agregar') {
            await agregar();
            const x = nuevo('ART ' + k, 1000 * (1 + azar(900)), String(1 + azar(4)));
            await poner(m.length, x);
            m.push(x);
        } else if (op === 'valor') {
            m[i].valor = 500 * (1 + azar(5000));
            await campo(i, 'Valor_Articulo').fill(String(m[i].valor));
        } else if (op === 'detalle') {
            m[i].detalle = 'CAMBIO ' + k;
            await campo(i, 'Detalle_Articulo').fill(m[i].detalle);
        } else if (op === 'grupo') {
            const x = { grupo: String(1 + azar(4)) };
            await poner(i, x);
            Object.assign(m[i], x);
        } else if (op === 'quitar') {
            await quitar(i);
            pila.push([i, m.splice(i, 1)[0]]);
        } else if (op === 'deshacer') {
            await p.click('#avisoQuitado button');
            const [j, x] = pila.pop();
            m.splice(Math.min(j, m.length), 0, x);
        } else {
            // Agrega y quita otra fila antes de que lleguen las listas de grupos de la nueva
            await p.click('.dl-agregar-articulo button');
            await quitar(i);
            pila.push([i, m.splice(i, 1)[0]]);
            await quieto();
            const x = nuevo('RAPIDO ' + k, 7000, '3');
            await poner(m.length, x);
            m.push(x);
        }
        f = await igual(m);
        if (f.length) {
            malos++;
            console.log(`  paso ${k} ${op} ${i}: ${f.slice(0, 4).join('; ')}`);
            if (malos > 4) break;
        }
    }
    ver(`${pasos} pasos al azar ${JSON.stringify(hechos)}`, !malos, malos);

    // Sin artículos no se envía
    while (await filas().count()) await quitar(0);
    let pie = (await p.innerText('#conteoArticulos')).replace(/\s+/g, ' ');
    const url = p.url();
    await p.click('#guardarContrato');
    await p.waitForTimeout(600);
    const aviso = await p.innerText('.swal-overlay--show-modal').catch(() => '');
    ver('un contrato sin artículos no se envía', /registrados 0 .*agregue al menos uno/.test(pie) && /Agregue al menos un artículo/.test(aviso) && p.url() === url, pie + aviso);
    await p.keyboard.press('Escape');

    // 3. De la pantalla a la base, la caja, el inventario y el papel
    const pide = (ruta, datos) =>
        p.evaluate(
            ({ u, d }) => new Promise((r) => $.ajax({ url: u, type: 'post', data: d, dataType: 'text' }).always((a) => r(typeof a === 'string' ? a : a.responseText || ''))),
            { u: B + ruta, d: datos },
        );
    for (const n of (process.env.CANTIDADES || '1,2,3,5,10,20,25,45').split(',').map(Number)) {
        const ced = '9902' + n + String(Date.now()).slice(-6);
        await p.goto(B + 'compras', { waitUntil: 'networkidle' });
        await p.fill('#cedula', ced);
        await p.press('#cedula', 'Tab');
        await p.waitForTimeout(700);
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: 'CLIENTE', apellidos: 'FICTICIO', direccion: 'CALLE 1', email: 'cliente@prueba.local' })) await p.fill('#' + k, v);
        await p.evaluate(() => {
            $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
            if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
        });
        // Se escriben n + 3 y se quitan el primero, uno del medio y el último
        const extra = n > 1 ? 3 : 0;
        m = [];
        for (let i = 0; i < n + extra; i++) {
            if (i) await agregar();
            const x = nuevo(`PRUEBA ${n} NUMERO ${i + 1}`, 10000 * (i + 1) + 500, i % 2 ? '1' : '3');
            await poner(i, x);
            m.push(x);
        }
        if (extra)
            for (const i of [0, Math.floor(m.length / 2) - 1, m.length - 3]) {
                await quitar(i);
                m.splice(i, 1);
            }
        f = await igual(m);
        const total = m.reduce((a, x) => a + x.valor, 0);
        ver(`${n} artículos: la pantalla suma ${miles(total)}`, !f.length, f);
        if (n === 20) await foto('4-veinte-articulos');
        const nav = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        if (process.env.ACTUAL) await p.dblclick('#guardarContrato');
        else {
            await p.click('#guardarContrato');
            await p.locator('[data-wc-confirmar]').dblclick();
        }
        const sinFoto = p.locator('button:has-text("sin foto")').first();
        // La pregunta sale después de la confirmación; en un equipo lento tarda más de un instante
        if (await sinFoto.waitFor({ timeout: 8000 }).then(() => 1, () => 0)) await sinFoto.dblclick().catch(() => {});
        await nav;
        // El segundo clic cancela la navegación del primero: se espera el contrato en la base y dos segundos más, por si llegara otro
        for (let i = 0; i < 50 && sql(`select count(*) from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`) === '0'; i++) await p.waitForTimeout(500);
        await p.waitForTimeout(2000);
        await p.waitForLoadState('load').catch(() => {});
        const compras = sql(`select compra_id||'|'||compra_compra||'|'||compra_valorico::int||'|'||compra_valactual::int||'|'||compra_fechaco from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`).split('\n');
        const [id, num, valorico, actual, hoy] = compras[0].split('|');
        ver('  doble clic: un solo contrato por el total', compras.length === 1 && +valorico === total && +actual === total, compras.join(' '));
        if (!id) continue;
        const base = sql(`select deco_conse||'|'||trim(deco_descrip)||'|'||deco_valor::int||'|'||fk_subgrupo from dipei.deco where fk_compra=${id} and deco_estado order by deco_conse`);
        const debe = m.map((x, i) => [i + 1, x.detalle, x.valor, x.subgrupo].join('|')).join('\n');
        ver('  inventario: los mismos artículos, grupos y valores', base === debe, base + ' / ' + debe);
        const con = JSON.parse(await pide('compras/C_ConsultaCompras/consultarDetallesCompra', { compra: id }));
        ver('  consulta', con.length === n && con.reduce((a, x) => a + Number(x.valor), 0) === total, JSON.stringify(con).slice(0, 300));
        const caja = (await pide('informe_caja', { cajaDiaria: 'detallada', tipoInforme: '1', fechaDesde: hoy })).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
        const i = caja.indexOf(num);
        ver('  egreso en caja', i > 0 && caja.slice(i, i + 700).replace(/[.,]/g, '').includes(String(total)), caja.slice(i, i + 300));
        const papel = async () => {
            const a = path.join(os.tmpdir(), `wc_sec_${n}.pdf`);
            fs.writeFileSync(a, await (await s.c.request.get(B + 'contrato?idCompra=' + id)).body());
            return execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', a, '-']).toString().replace(/\s+/g, ' ');
        };
        const uno = await papel(),
            dos = await papel();
        const faltan = m.filter((x) => !uno.includes(x.detalle) );
        ver('  impresión con todos los artículos y el total', !faltan.length && uno.replace(/[.,]/g, '').includes(String(total)), faltan.map((x) => x.detalle).join() + uno.slice(0, 500));
        ver('  reimpresión igual', uno === dos);
    }
    const errores = s.err.filter((e) => !/Failed to load/.test(e));
    console.log(malas ? malas + ' fallas' : 'TODO OK', errores.slice(0, 5));
    await s.b.close();
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 700));
    process.exit(1);
});
