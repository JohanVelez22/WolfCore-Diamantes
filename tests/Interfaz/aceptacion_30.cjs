/**
 * WCD-UX-017: prueba de aceptación del dueño (orden del 2026-12-24, §12): 30 pasos de Contratos y Renovaciones, en
 * orden, en el navegador y con la misma versión. Incluye la secuencia de artículos de $1.500.000 a $1.250.000 (§4.3).
 *
 *   node tests/Interfaz/aceptacion_30.cjs            diseño nuevo     MOVIL=1 celular con letra extragrande     FOTOS=/carpeta     JSON=/ruta.json
 *   ACTUAL=1 node tests/Interfaz/aceptacion_30.cjs   diseño de siempre (WCD-QA-010): los mismos 30 pasos por sus pantallas
 *
 * Necesita contratos recién creados con `php artisan wolfcore:demostracion` y pdftotext. Solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { execFileSync } = require('child_process');
const fs = require('fs'),
    os = require('os'),
    path = require('path');
const dir = process.env.FOTOS,
    movil = !!process.env.MOVIL,
    nueva = !process.env.ACTUAL,
    resultados = [];
if (dir) fs.mkdirSync(dir, { recursive: true });
const miles = (n) => String(n).replace(/\B(?=(\d{3})+$)/g, '.');
const digitos = (t) => +String(t).replace(/\D/g, '');
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const paso = (n, t, ok, detalle = '') => {
    resultados.push({ paso: n, nombre: t, ok: !!ok, detalle: limpio(detalle).slice(0, 300) });
    console.log(`${ok ? 'OK    ' : 'FALLA '}${String(n).padStart(2)} ${t}${detalle && !ok ? ' · ' + limpio(detalle).slice(0, 500) : ''}`);
};
(async () => {
    const [propia, otra] = [sql("select fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'"), process.env.OTRA || '22'];
    const inicio = sql('select now()'); // Lo que se cuenta es de este recorrido, tarde lo que tarde
    const s = await abrir({ alto: 1000, nueva, movil, escala: dir ? 2 : 1 });
    const p = s.p;
    const hoy = sql('select current_date');
    const ultimaCaja = +sql('select max(caja_id) from dipei.caja');
    const neto = (n) => +sql(`select coalesce(sum(caja_ingreso-caja_egreso),0)::int from dipei.caja where caja_id>${ultimaCaja} and fk_negocio=${n} and caja_activa`);
    const foto = async (n, sel) => {
        if (!dir) return;
        if (sel) await p.locator(sel).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
        await p.waitForTimeout(350);
        await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const ir = (r) => p.goto(B + r, { waitUntil: 'networkidle' });
    const quieto = () => p.waitForFunction(() => !window.jQuery || !window.jQuery.active, null, { timeout: 15000 });
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(300);
    };
    const envia = async (accion) => {
        const n = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        await accion();
        await n;
        await p.waitForTimeout(1000);
    };
    const sede = async (n) => {
        await p.evaluate((x) => $.post(base_url('cambiar_negocio'), { negocio: x }).then(() => 1), n).catch(() => {});
        await p.waitForTimeout(1200);
        await ir('compras');
    };
    const papel = async (ruta) => {
        const r = await s.c.request.get(B + ruta);
        // El contrato es PDF; el tiquete es una página para la impresora de 80 mm
        if (!/pdf/.test(r.headers()['content-type'])) return limpio((await r.text()).replace(/<style[\s\S]*?<\/style>|<[^>]+>/g, ' '));
        const
            a = path.join(os.tmpdir(), 'wc_30.pdf');
        fs.writeFileSync(a, await r.body());
        return limpio(execFileSync('pdftotext', ['-enc', 'UTF-8', '-layout', a, '-']).toString());
    };

    // 1 a 3
    paso(1, 'Iniciar sesión', !(await p.locator('#password').count()), p.url());
    if (movil && nueva)
        await p.evaluate(() => localStorage.setItem('wc-pref', JSON.stringify({ letra: 'extragrande' })));
    await sede(propia);
    paso(2, 'Seleccionar la sucursal', (await p.evaluate(() => document.body.innerText)).length > 0 && (await p.locator('#avaluador option').count()) > 1);
    const ced = '99016' + String(Date.now()).slice(-6);
    await p.fill('#cedula', ced);
    await p.press('#cedula', 'Tab');
    await p.waitForTimeout(900);
    await cerrar();
    for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: 'ACEPTACION', apellidos: 'TREINTA PASOS', direccion: 'CALLE 1', email: 'cliente@prueba.local' }))
        await p.fill('#' + k, v);
    await p.evaluate(() => {
        $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
        if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
    });
    paso(3, 'Crear un cliente de prueba', (await p.inputValue('#nombres')) === 'ACEPTACION');

    // 4 a 8: artículos
    const filas = p.locator('#tablaArticulos > tbody > tr');
    const campo = (i, n) => filas.nth(i).locator(`[name^="${n}"]`);
    const escribir = async (c, valor) => {
        await c.click();
        await p.keyboard.press('ControlOrMeta+a');
        await p.keyboard.type(String(valor));
    };
    let modelo = [];
    const poner = async (nombre, valor, grupo) => {
        const i = modelo.length;
        if (i) {
            await p.locator('.dl-agregar-articulo button').click();
            await quieto();
        }
        await campo(i, 'Grupo_Articulo').selectOption(grupo);
        await quieto();
        await campo(i, 'Subgrupo_Articulo').evaluate((e) => {
            e.value = e.options[1].value;
            e.dispatchEvent(new Event('change', { bubbles: true }));
            e.dispatchEvent(new Event('focusout', { bubbles: true }));
        });
        await campo(i, 'Detalle_Articulo').fill(nombre);
        for (const c of ['Precioso_Oro', 'Peso_Articulo']) if (await campo(i, c).isEnabled()) await campo(i, c).fill('5.5');
        await escribir(campo(i, 'Valor_Articulo'), valor);
        modelo.push({ nombre, valor, grupo, subgrupo: await campo(i, 'Subgrupo_Articulo').inputValue(), peso: await campo(i, 'Peso_Articulo').inputValue() });
    };
    const quitar = async (nombre) => {
        const i = modelo.findIndex((x) => x.nombre === nombre);
        await filas.nth(i).locator('[id=EliminarFila]').click();
        modelo.splice(i, 1);
    };
    const igual = async (n, total) => {
        await p.waitForTimeout(250);
        const v = await p.evaluate(() => ({
            filas: [...document.querySelectorAll('#tablaArticulos > tbody > tr')].map((t) => {
                const q = (k) => t.querySelector(`[name^="${k}"]`);
                return {
                    nombre: q('Detalle_Articulo').value,
                    valor: +q('Valor_Articulo').value.replace(/\D/g, ''),
                    grupo: q('Grupo_Articulo').value,
                    subgrupo: q('Subgrupo_Articulo').value,
                    peso: q('Peso_Articulo').value,
                    numero: q('Valor_Articulo').name.replace(/\D/g, ''),
                };
            }),
            pie: [...document.querySelectorAll('#conteoArticulos strong')].map((e) => e.textContent),
        }));
        const bien =
            JSON.stringify(v.filas) === JSON.stringify(modelo.map((x, i) => ({ nombre: x.nombre, valor: x.valor, grupo: x.grupo, subgrupo: x.subgrupo, peso: x.peso, numero: String(i + 1) }))) &&
            v.pie[0] === String(n) &&
            digitos(v.pie[1]) === total;
        return [bien, JSON.stringify(v)];
    };
    await poner('ANILLO', 100000, '3');
    await poner('TELEVISOR', 200000, '1');
    await poner('CADENA', 300000, '3');
    await poner('CELULAR', 400000, '2');
    await poner('COMPUTADOR', 500000, '4');
    let r = await igual(5, 1500000);
    paso(4, 'Registrar cinco artículos: 5 por $1.500.000', ...r);
    await foto('04-cinco-articulos', '#conteoArticulos');
    await quitar('TELEVISOR');
    r = await igual(4, 1300000);
    paso(5, 'Eliminar el televisor: 4 por $1.300.000', ...r);
    await foto('05-sin-televisor', '#conteoArticulos');
    await poner('RELOJ', 150000, '3');
    r = await igual(5, 1450000);
    paso(6, 'Agregar un reloj: 5 por $1.450.000', ...r);
    await quitar('CADENA');
    const r7 = [await igual(4, 1150000)];
    await escribir(campo(1, 'Valor_Articulo'), 600000);
    modelo[1].valor = 600000;
    r7.push(await igual(4, 1350000));
    paso(7, 'Eliminar la cadena ($1.150.000) y cambiar el celular a $600.000: 4 por $1.350.000', r7.every((x) => x[0]), r7.map((x) => x[1]).join());
    await quitar('ANILLO');
    r = await igual(3, 1250000);
    paso(8, 'Eliminar el anillo: 3 por $1.250.000, con sus datos originales', ...r);
    await foto('08-tres-articulos-1250000', '#conteoArticulos');

    // 9 a 15: precontrato, contrato, caja, inventario, papel y consulta
    await p.click('#btnPrecontrato');
    await p.waitForTimeout(2000);
    await cerrar();
    const pre = sql(`select compra_tmp_id||'|'||compra_valactual::int||'|'||json_array_length(deco_tmp::json->'Articulos') from dipei.compra_tmp join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`);
    paso(9, 'Guardar un precontrato', pre.endsWith('|1250000|3'), pre);
    await ir('compras');
    // La lista llega por AJAX: se elige cuando ya está, como hace una persona
    await p.waitForSelector(`#listaPreContratos option[value="${pre.split('|')[0]}"]`, { state: 'attached' });
    await p.evaluate((id) => $('#listaPreContratos').val(id).trigger('change'), pre.split('|')[0]);
    await p.waitForTimeout(2500);
    await quieto();
    r = await igual(3, 1250000);
    paso(10, 'Recuperar el precontrato: mismos artículos y valores', ...r);
    await foto('10-precontrato-recuperado', '#conteoArticulos');
    // El diseño de siempre no tiene ventana de confirmación: el total que se ve antes de guardar es el del pie
    let resumen = await p.innerText('#conteoArticulos');
    if (nueva) {
        await p.click('#guardarContrato');
        await p.waitForSelector('dialog[open] [data-wc-confirmar]', { timeout: 20000 }).catch(async (e) => {
            if (dir) await p.screenshot({ path: dir + '/falla.png' });
            throw e;
        });
        resumen = await p.innerText('dialog[open]');
    }
    await foto('11-confirmar-contrato', nueva ? null : '#conteoArticulos');
    await envia(async () => {
        await p.dblclick(nueva ? 'dialog[open] [data-wc-confirmar]' : '#guardarContrato', { timeout: 10000 }).catch(() => {});
        await p.locator('.swal-button:has-text("Guardar sin foto")').click({ timeout: 12000 }).catch(() => {});
    });
    const compra = sql(`select compra_id||'|'||compra_compra||'|'||compra_valorico::int||'|'||compra_valactual::int from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`).split('\n');
    const [id, numero, inicial, capital] = compra[0].split('|');
    paso(11, 'Generar el contrato con doble clic: uno solo por $1.250.000', compra.length === 1 && inicial === '1250000' && capital === '1250000' && /1\.250\.000/.test(resumen), compra.join() + resumen);
    await cerrar();
    const caja = sql(`select count(*)||'|'||sum(caja_egreso)::int||'|'||sum(caja_ingreso)::int from dipei.caja where fk_compra=${id} and caja_activa`);
    paso(12, 'Egreso de caja de $1.250.000, una vez', caja === '1|1250000|0', caja);
    const inventario = sql(`select deco_conse||'|'||trim(deco_descrip)||'|'||deco_valor::int||'|'||fk_subgrupo from dipei.deco where fk_compra=${id} and deco_estado order by deco_conse`);
    paso(13, 'Inventario: los tres artículos con su subgrupo y valor', inventario === modelo.map((x, i) => [i + 1, x.nombre, x.valor, x.subgrupo].join('|')).join('\n'), inventario);
    const impreso = await papel('contrato?idCompra=' + id);
    paso(14, 'Imprimir el contrato: los tres artículos y el total', modelo.every((x) => impreso.includes(x.nombre)) && !/TELEVISOR|CADENA|ANILLO/.test(impreso) && impreso.replace(/[.,]/g, '').includes('1250000'), impreso);
    const consulta = async (n) => {
        await ir('consulta_compras');
        if (!nueva) {
            await p.fill('#compra_compra', n);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(800);
            await quieto();
            await p.click('#dl-tab-rvaciones');
            await p.waitForTimeout(300);
            // Los datos van en campos de solo lectura: se leen junto con el texto, con los miles como en el diseño nuevo
            const [texto, campos] = await p.evaluate(() => [document.querySelector('.section-container').innerText, [...document.querySelectorAll('.section-container input, .section-container textarea')].map((e) => e.value).join(' ')]);
            return limpio(`${texto} ${campos}`).replace(/(\d),(?=\d{3})/g, '$1.');
        }
        await p.fill('#cfTexto', n);
        await p.press('#cfTexto', 'Enter');
        await p.waitForSelector(`#cfContrato:not([hidden]) h2:has-text("${n}")`, { timeout: 12000 }).catch(() => {});
        return limpio(await p.locator('#cfContrato').innerText());
    };
    const peso = nueva ? '$' : ' ';
    const ficha = await consulta(numero);
    paso(15, 'Consultarlo: mismos artículos y valor', modelo.every((x) => ficha.includes(x.nombre) && ficha.includes(peso + miles(x.valor))) && ficha.includes(peso + '1.250.000'), ficha);
    await foto('15-consulta');

    // 16 a 18: renovar un contrato de la demostración que debe meses
    const deDemo = (donde) =>
        sql(`select compra_id||'|'||compra_compra||'|'||compra_valactual::int||'|'||(compra_sobre*100)::int||'|'||compra_fecvenci||'|'||compra_fechaco::date from dipei.compra join dipei.persona on persona_id=fk_persona where persona_apellido='DEMOSTRACION' and fk_tipo_compra=1 and fk_estado_compra=1 and fk_negocio=${propia} and ${donde} order by compra_valactual*compra_sobre=100000 desc, compra_id desc limit 1`).split('|');
    const debe = '(dipei.fn_compra_liquidacion(compra_id, current_date)).debe';
    const viejo = deDemo(`${debe} >= 2*compra_valactual*compra_sobre`);
    const buscar = async (n, negocio) => {
        await ir('renovacion_compras');
        if (!nueva) {
            if (negocio) await p.selectOption('#negocio_id', negocio);
            await p.fill('#compra_compra', n);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(500);
            return quieto();
        }
        if (negocio) await p.selectOption('#rnSede', negocio);
        await p.fill('#rnTexto', n);
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${n}")`, { timeout: 12000 });
        await quieto();
    };
    const renovar = async () => {
        if (!nueva) {
            await p.fill('#mesesRenovar', '1');
            await p.click('#btnAgregar');
            await p.waitForTimeout(500);
            return Math.round(+(await p.locator('#datosRenovacion [name^=valor_]').first().inputValue()));
        }
        const valor = digitos(await p.locator('.rn-mes:has-text("Pagar 1 mes") .rn-num').first().innerText());
        await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        await p.waitForTimeout(500);
        await p.locator('.card-footer button[type=submit]:has-text("Revisar y renovar")').click();
        await p.waitForSelector('dialog[open]');
        return valor;
    };
    await buscar(viejo[1]);
    await foto('16-contrato-por-renovar', nueva ? '#rnContrato' : '#compra_compra');
    const confirmar = () => (nueva ? p.dblclick('dialog[open] [data-wc-confirmar]', { timeout: 10000 }) : p.locator('.card-footer button[type=submit]:visible').last().dblclick({ timeout: 2500 })).catch(() => {});
    const mes = await renovar();
    await foto('16-confirmar-renovacion');
    await envia(confirmar);
    const prorrogas = (c) => sql(`select count(*)||'|'||coalesce(sum(prorroga_valor),0)::int from dipei.prorroga where fk_compra=${c} and prorroga_activa and prorroga_fecha_creacion > '${inicio}'`);
    const urlRenovacion = new URL(p.url()).searchParams;
    paso(16, 'Renovar un mes con doble clic: una sola renovación', prorrogas(viejo[0]) === `1|${mes}`, prorrogas(viejo[0]) + p.url());
    await cerrar();
    paso(17, `Interés del mes: capital $${miles(viejo[2])} al ${viejo[3]} %`, mes === (viejo[2] * viejo[3]) / 100, mes);
    const vence = sql(`select compra_fecvenci||'|'||dipei.fn_vencimiento_mover(compra_fechaco, '${viejo[4]}'::date, 1) from dipei.compra where compra_id=${viejo[0]}`).split('|');
    paso(18, 'Nuevo vencimiento: un mes después', vence[0] === vence[1] && vence[0] !== viejo[4], vence.join());

    // 19 a 21: abono a capital en un contrato del día 31
    const c31 = deDemo(`extract(day from compra_fechaco)=31 and ${debe}=0 and not exists (select from dipei.abono_capital where abono_capital.fk_compra=compra_id)`);
    if (nueva) {
        await buscar(c31[1]);
        await envia(() => p.click('button:has-text("Abonar a capital")'));
        await p.waitForTimeout(1800);
    } else {
        await ir('retroventa_compras');
        await p.fill('#compra_compra', c31[1]);
        await p.press('#compra_compra', 'Tab');
        await p.waitForTimeout(500);
        await quieto();
        await p.check('#toggleAbono');
    }
    await p.click('#abono');
    await p.press('#abono', 'ControlOrMeta+a');
    await p.keyboard.type('500000');
    await p.click('#btnAgregar');
    await p.waitForTimeout(1300);
    await foto('19-abono', '#abonoPanel');
    const cortes = limpio(await p.innerText('#abCortes'));
    if (nueva) {
        await p.click('button:has-text("Revisar y guardar el abono")');
        await p.waitForSelector('dialog[open]');
        await envia(() => p.dblclick('dialog[open] button.btn-success', { timeout: 2500 }).catch(() => {}));
    } else await envia(confirmar);
    const abono = sql(`select count(*)||'|'||sum(abono_valor)::int||'|'||min(capital_antes)::int||'|'||min(capital_despues)::int from dipei.abono_capital where fk_compra=${c31[0]} and abono_activo`);
    paso(19, 'Abonar $500.000 a capital con doble clic: un solo abono', abono.startsWith('1|500000|'), abono);
    await cerrar();
    const despues = deDemo(`compra_id=${c31[0]}`);
    paso(20, `Capital: de $${miles(c31[2])} a $${miles(c31[2] - 500000)}`, +despues[2] === c31[2] - 500000 && abono.endsWith(`${c31[2]}|${c31[2] - 500000}`), despues.join() + abono);
    const dia31 = cortes.split(', ').every((f) => {
        const [d, m, a] = f.split('/').map(Number);
        return d === new Date(a, m, 0).getDate(); // El 31, o el último día de un mes más corto
    });
    paso(21, `Conserva el día 31 y su número: próximos cortes ${cortes}`, despues[5] === c31[5] && despues[1] === c31[1] && dia31, despues.join() + cortes);

    // 22 a 26: pago en otra sucursal
    const antes = [neto(propia), neto(otra)];
    await sede(otra);
    await buscar(viejo[1], propia);
    const pago = await renovar();
    const avisoOtra = limpio(await p.locator('#avisoOtraSede').innerText().catch(() => ''));
    await foto('22-pago-en-otra-sucursal');
    await envia(confirmar);
    await cerrar();
    const dinero = () => [neto(otra) - antes[1], +sql(`select coalesce(sum(valor),0)::int from dipei.traslado_sede where estado='TRANSITO' and entregado > '${inicio}' and fk_negocio_recibe=${otra} and fk_negocio_dueno=${propia}`), neto(propia) - antes[0]].join('|');
    paso(22, `Renovar desde otra sucursal: $${miles(pago)} quedan allá`, dinero() === `${pago}|0|0` && prorrogas(viejo[0]) === `2|${mes + pago}`, dinero() + prorrogas(viejo[0]) + avisoOtra);
    await ir('cuentas_sedes');
    const enOtra = limpio(await p.innerText('.section-container'));
    await foto('23-por-entregar');
    await sede(propia);
    await ir('cuentas_sedes?ver=recibir');
    const enPropia = limpio(await p.innerText('.section-container'));
    await foto('23-por-recibir');
    paso(23, 'Las dos sucursales ven el pago del contrato', enOtra.includes(viejo[1]) && enPropia.includes(viejo[1]), enOtra.slice(0, 200) + ' // ' + enPropia.slice(0, 200));
    await sede(otra);
    await ir('cuentas_sedes');
    // Solo esta prórroga
    await p.evaluate((n) => document.querySelectorAll('[name="prorrogas[]"]').forEach((c) => { if (c.checked !== c.getAttribute('aria-label').endsWith(' ' + n)) c.click(); }), viejo[1]);
    const f = p.locator('form.ds-entrega').filter({ hasText: viejo[1] }).first();
    await f.locator('[name=mensajero]').fill('MENSAJERO ACEPTACION');
    await foto('24-entrega', 'form.ds-entrega [name=mensajero]');
    await envia(() => f.locator('button[type=submit]').click());
    await cerrar();
    paso(24, `Entregar al mensajero: $${miles(pago)} en tránsito`, dinero() === `0|${pago}|0`, dinero());
    await sede(propia);
    await ir('cuentas_sedes?ver=recibir');
    const tr = p.locator('form[action*=traslado_recibir]').filter({ has: p.locator(`[name=traslado][value="${sql('select max(traslado_sede_id) from dipei.traslado_sede')}"]`) }).first();
    await foto('25-recibir', 'form[action*=traslado_recibir]');
    await envia(() => tr.locator('button[type=submit]').click());
    await cerrar();
    const estado = sql('select estado from dipei.traslado_sede order by 1 desc, traslado_sede_id desc limit 1');
    paso(25, 'Confirmar la recepción', dinero() === `0|0|${pago}`, dinero() + estado);
    paso(26, `Cuadre: la sucursal que cobró queda en $0 y la del contrato con $${miles(pago)}`, neto(otra) === antes[1] && neto(propia) === antes[0] + pago, `${neto(otra)} ${neto(propia)}`);

    // 27 a 30
    const historia = await consulta(viejo[1]);
    await foto('27-historial', nueva ? '#cfContrato' : undefined);
    paso(27, 'El historial muestra las dos renovaciones', nueva ? (historia.match(/Renovación N/g) || []).length >= 2 && historia.includes('$' + miles(mes)) : (await p.locator('#bodyRenovacionesCompra tr').count()) >= 2 && historia.includes(peso + miles(mes)), historia);
    const tiquete = 'comprobantePOS?' + urlRenovacion.toString().replace(/tipo=[^&]*/, 'tipo=PRORROGA') + '&tico=1';
    const [t1, t2, c2] = [await papel(tiquete), await papel(tiquete), await papel('contrato?idCompra=' + id)];
    paso(28, 'Reimprimir el comprobante y el contrato: iguales', t1 === t2 && t1.includes(viejo[1]) && t1.includes('$ ' + miles(mes)) && c2 === impreso, t1);
    const dobles = [
        sql(`select count(*) from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`),
        sql(`select count(*) from dipei.persona where persona_cedula='${ced}'`),
        sql(`select count(*) from dipei.compra_tmp join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`),
        prorrogas(viejo[0]).split('|')[0],
        abono.split('|')[0],
    ].join();
    paso(29, 'Sin duplicados: un cliente, un contrato, ningún precontrato, dos renovaciones y un abono', dobles === '1,1,0,2,1', dobles);
    const espera = -1250000 + mes + 500000 + pago;
    paso(30, `Registros financieros: caja propia $${miles(espera)} = −1.250.000 + ${miles(mes)} + 500.000 + ${miles(pago)}; la otra, $0`.replace('$-', '−$'), neto(propia) === espera && neto(otra) === 0, `${neto(propia)} ${neto(otra)}`);

    const errores = s.err.filter((e) => !/Failed to load|cámara/.test(e));
    const malas = resultados.filter((x) => !x.ok).length;
    console.log(`${resultados.length - malas} de 30 pasos satisfactorios`, errores.slice(0, 5));
    if (process.env.JSON) fs.writeFileSync(process.env.JSON, JSON.stringify(resultados, null, 1));
    await s.b.close();
    process.exit(malas || errores.length || resultados.length !== 30 ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
