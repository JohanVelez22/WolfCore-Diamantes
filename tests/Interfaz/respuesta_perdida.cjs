/**
 * WCD-QA-026: el servidor guardó pero la respuesta no llegó, y dos cajeros guardan lo mismo en el mismo instante.
 *
 *  Para contrato, renovación, abono a capital, retroventa, anulación (contrato, renovación, abono), entrega y recepción de dinero entre
 *  sucursales, confirmación de remate (AJAX) y compra de lo rematado:
 *   1. Respuesta perdida: el envío llega y se registra, el navegador recibe un corte. Se recarga, se vuelve atrás y se guarda otra vez.
 *   2. Carrera: el mismo envío sale seis veces a la vez, desde dos sesiones distintas, cada una con su identificador, a varios servidores.
 *  En los dos casos la base debe quedar con la operación registrada una sola vez: caja, prórrogas, retiros, artículos y traslados.
 *  El corte se hace dentro del navegador de pruebas; no se toca la red del computador.
 *
 *   node tests/Interfaz/respuesta_perdida.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/respuesta_perdida.cjs   diseño de siempre
 *   PARALELOS=http://127.0.0.1:8421/,http://127.0.0.1:8422/   más servidores del mismo programa (el de PHP atiende uno a la vez en Windows)
 *   SOLO=renovacion,abono   CARRERA=1 (solo los envíos simultáneos)   FOTOS=/carpeta   OTRA=22
 *
 * Crea un cliente y contratos ficticios: solo en una copia _prueba. Necesita prueba.admin y prueba.jefe en la misma sede.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
const nueva = !process.env.ACTUAL,
    dir = process.env.FOTOS,
    solo = (process.env.SOLO || '').split(',').filter(Boolean),
    servidores = [B, ...(process.env.PARALELOS || '').split(',').filter(Boolean)];
let malas = 0,
    hechas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, obtenido, esperado = true) => {
    const ok = JSON.stringify(obtenido) === JSON.stringify(esperado);
    hechas++;
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ` · esperado ${JSON.stringify(esperado)}, obtenido ${JSON.stringify(obtenido)}`.slice(0, 700)));
};
const uno = (q) => sql(q).split('\n')[0];
if (dir) fs.mkdirSync(dir, { recursive: true });

(async () => {
    const [usuario, propia] = uno("select usuario_id, fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const otra = process.env.OTRA || '22';
    const persona = uno(`insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email)
        values ('99026${String(Date.now()).slice(-6)}', 'CLIENTE', 'SIN RESPUESTA', 66001, 'CALLE 1', '3001234567', 'cliente@prueba.local') returning persona_id`);
    const avaluador = uno(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${propia} and avaluador_estado`);
    let numero = +uno(`select greatest(coalesce(max(compra_compra),0),10005000) from dipei.compra where fk_negocio=${propia} and compra_compra between 10000001 and 10099999`);
    const crear = (meses, articulos = ['CADENA', 'ANILLO']) => {
        numero++;
        const id = uno(`select dipei.fn_compra_nueva(${persona},${propia},${usuario},${avaluador},${numero},1,(current_date - interval '${meses} months')::date,4,1000000,10,'PRUEBA SIN RESPUESTA','47',1,null,false,0)`);
        const v = 1000000 / articulos.length;
        articulos.forEach((a, i) => sql(`insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (${i + 1},${id},47,'${a}',5,5,${v},${v},true,${v})`));
        return { id, numero: String(numero) };
    };

    const a = await abrir({ nueva, alto: 1000 }),
        b = await abrir({ nueva, alto: 1000, usuario: 'prueba.jefe' });
    let p = a.p;
    p.setDefaultTimeout(Number(process.env.ESPERA_MS) || 15000);
    p.on('dialog', (d) => d.accept().catch(() => {}));
    const quieto = (q = p) => q.waitForFunction(() => !window.jQuery || !window.jQuery.active, null, { timeout: 15000 }).catch(() => {});
    const ir = async (r, q = p) => {
        await q.goto(B + r, { waitUntil: 'load' });
        await quieto(q);
    };
    const cerrar = async (q = p) => {
        for (const x of await q.$$('.swal-overlay--show-modal .swal-button').catch(() => [])) await x.click({ timeout: 800 }).catch(() => {});
        await q.waitForTimeout(300);
    };
    const texto = async (q = p) => limpio(await q.evaluate(() => document.body.innerText).catch(() => ''));
    const sede = async (n) => {
        for (const s of [a, b]) {
            await ir('dashboard', s.p);
            await s.p.evaluate((x) => $.post(base_url('cambiar_negocio'), { negocio: x }).then(() => 1), n).catch(() => {});
            await ir('dashboard', s.p);
        }
    };
    const caja = (n = propia) => uno(`select count(*) filter (where caja_activa), coalesce(sum(caja_ingreso) filter (where caja_activa),0)::bigint, coalesce(sum(caja_egreso) filter (where caja_activa),0)::bigint from dipei.caja where fk_negocio=${n}`).split('|').map(Number);
    const resta = (x, y) => x.map((v, i) => v - y[i]);

    // ---------- Llenar cada pantalla como lo hace el cajero ----------
    const buscar = async (c, ruta = 'renovacion_compras') => {
        await ir(ruta);
        if (nueva && ruta === 'renovacion_compras') {
            await p.fill('#rnTexto', c.numero);
            await p.press('#rnTexto', 'Enter');
            await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
        } else {
            await p.fill('#compra_compra', c.numero);
            await p.press('#compra_compra', 'Tab');
            await p.waitForTimeout(600);
        }
        await quieto();
    };
    const guardar = async () => {
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: nueva ? 6000 : 1000 }).catch(() => {});
    };
    const consultarAnular = async (clase, tipo, { codigo, resolucion }, q = p) => {
        await ir('anular', q);
        await q.locator(`label:has(#${clase})`).click();
        await q.selectOption('#tipoOperacion', String(tipo));
        if (resolucion) await q.selectOption('#resolucion', resolucion);
        await q.fill('#numeroAnulado', String(codigo));
        await q.click('button:has-text("Información")');
        await q.waitForSelector('.swal-overlay--show-modal .swal-modal, #modalAnular.show');
        await q.waitForTimeout(400);
        if (await q.isVisible('#modalAnular.show')) await q.fill('#modalAnular textarea[name=observacion]', 'PRUEBA DE LABORATORIO');
    };
    const anulacion = (clase, tipo, preparar, contar, esperado) => ({
        ruta: 'anular_operacion',
        preparar,
        llenar: async (c) => (await consultarAnular(clase, tipo, c, b.p), await consultarAnular(clase, tipo, c)),
        enviar: () => p.click('#btnConfirmarAnular'),
        contar,
        esperado,
    });
    const renovarBase = (c) => {
        // La renovación que después se anula: se hace por la pantalla, sin cortes
        return (async () => {
            await buscar(c);
            await elegirMes();
            const n = p.waitForNavigation({ waitUntil: 'load', timeout: 8000 }).catch(() => 0);
            await guardar();
            await n;
            await cerrar();
        })();
    };
    const elegirMes = async () => {
        if (nueva) await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        else {
            await p.fill('#mesesRenovar', '1');
            await p.click('#btnAgregar');
        }
        await p.waitForTimeout(700);
    };
    const abrirAbono = async (c) => {
        if (nueva) {
            await buscar(c);
            const n = p.waitForNavigation({ waitUntil: 'load', timeout: 8000 }).catch(() => 0);
            await p.click('button:has-text("Abonar a capital")');
            await n;
            await p.waitForTimeout(1800);
        } else {
            await buscar(c, 'retroventa_compras');
            await p.check('#toggleAbono');
        }
        await p.click('#abono');
        await p.press('#abono', 'ControlOrMeta+a');
        await p.keyboard.type('300000');
        await p.click('#btnAgregar');
        await p.waitForTimeout(1300);
    };
    const guardarAbono = async () => {
        if (nueva) {
            await p.click('button:has-text("Revisar y guardar el abono")');
            await p.click('dialog[open] button.btn-success');
        } else await p.locator('.card-footer button[type=submit]:visible').last().click();
    };
    const abonos = (c) => uno(`select count(*) filter (where abono_activo), coalesce(sum(abono_valor) filter (where abono_activo),0)::int, (select compra_valactual::int from dipei.compra where compra_id=${c.id}) from dipei.abono_capital where fk_compra=${c.id}`);
    const cajaDe = (c, antes) => resta(caja(), antes);

    const operaciones = {
        contrato: {
            ruta: 'guardar_compras',
            mismo: true,
            preparar: async () => ({ ced: '99027' + String(Date.now()).slice(-6), antes: caja() }),
            llenar: async (c) => {
                await ir('compras');
                await p.fill('#cedula', c.ced);
                await p.press('#cedula', 'Tab');
                await p.waitForTimeout(900);
                await cerrar();
                for (const [k, v] of Object.entries({ telefono: '3001234567', nombres: 'CLIENTE', apellidos: 'SIN RESPUESTA', direccion: 'CALLE 1', email: 'cliente@prueba.local' })) await p.fill('#' + k, v);
                await p.locator('[name^=Grupo_Articulo]').first().selectOption('3');
                await quieto();
                await p.locator('[name^=Subgrupo_Articulo]').first().evaluate((e) => {
                    e.value = e.options[1].value;
                    for (const n of ['change', 'focusout']) e.dispatchEvent(new Event(n, { bubbles: true }));
                });
                await p.locator('[name^=Detalle_Articulo]').first().fill('CADENA');
                for (const n of ['Precioso_Oro', 'Peso_Articulo']) {
                    const e = p.locator(`[name^=${n}]`).first();
                    if (await e.isEnabled()) await e.fill('5.5');
                }
                await p.locator('[name^=Valor_Articulo]').first().fill('400000');
                await p.evaluate(() => {
                    $('#avaluador').val([...document.querySelector('#avaluador').options].find((o) => +o.value > 0).value).trigger('change');
                    if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
                });
            },
            enviar: async () => {
                await p.click('#guardarContrato');
                await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: nueva ? 4000 : 1000 }).catch(() => {});
                await p.locator('button:has-text("sin foto")').first().click({ timeout: 12000 }).catch(() => {});
            },
            contar: (c) => [+uno(`select count(*) from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${c.ced}' and compra_estado`), cajaDe(c, c.antes)],
            esperado: [1, [1, 0, 400000]],
        },
        // Un ingreso de caja no tiene estado que lo frene: solo lo protege el identificador del formulario
        movimiento: {
            ruta: 'guardar_movimientos',
            mismo: true,
            preparar: async () => ({ ced: '99028' + String(Date.now()).slice(-6), antes: caja() }),
            llenar: async (c) => {
                await ir('ingresos');
                await p.fill('[name=Cedula_Cliente]', c.ced);
                await p.press('[name=Cedula_Cliente]', 'Tab');
                await p.waitForTimeout(900);
                await cerrar();
                const datos = { Telefono_Cliente: '3001234567', Nombres_Cliente: 'CLIENTE', Apellidos_Cliente: 'SIN RESPUESTA', Direccion_Cliente: 'CALLE 1', Email_Cliente: 'cliente@prueba.local' };
                for (const [k, v] of Object.entries(datos)) await p.fill(`[name=${k}]`, v);
                await p.evaluate(() => {
                    if (!+$('[name=Municipio_Cliente]').val()) $('[name=Municipio_Cliente]').val('66001').trigger('change');
                    const s = document.querySelector('[name=Concepto_Movimiento]');
                    if (s.options && !+s.value) $(s).val([...s.options].find((o) => +o.value > 0).value).trigger('change');
                });
                await p.fill('[name=Valor_Movimiento]', '10000');
                await p.fill('[name=obs]', 'RESPUESTA PERDIDA ' + c.ced);
            },
            enviar: async () => {
                await p.locator('form[action$="guardar_movimientos"] button[type=submit]').last().click();
                await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: nueva ? 4000 : 1000 }).catch(() => {});
            },
            contar: (c) => [+uno(`select count(*) from dipei.movimiento where movimiento_descripcion like '%RESPUESTA PERDIDA ${c.ced}%'`), cajaDe(c, c.antes)],
            esperado: [1, [1, 10000, 0]],
        },
        renovacion: {
            ruta: 'guardar_renovacion',
            preparar: async () => ({ ...crear(3), antes: caja() }),
            llenar: async (c) => (await buscar(c), await elegirMes()),
            enviar: guardar,
            contar: (c) => [uno(`select count(*), coalesce(sum(prorroga_valor),0)::int from dipei.prorroga where fk_compra=${c.id} and prorroga_activa`), cajaDe(c, c.antes)],
            esperado: ['1|100000', [1, 100000, 0]],
        },
        abono: {
            ruta: 'guardar_retroventa',
            preparar: async () => ({ ...crear(0), antes: caja() }),
            llenar: abrirAbono,
            enviar: guardarAbono,
            contar: (c) => [abonos(c), cajaDe(c, c.antes)],
            esperado: ['1|300000|700000', [2, 400000, 0]], // el abono y el mes en curso
        },
        retroventa: {
            ruta: 'guardar_retroventa',
            preparar: async () => ({ ...crear(1), antes: caja() }),
            llenar: async (c) => {
                await buscar(c, 'retroventa_compras');
                await p.waitForTimeout(700);
                await cerrar();
                await p.click('#btnAgregar');
                await p.waitForTimeout(900);
            },
            enviar: guardar,
            contar: (c) => [uno(`select count(*) filter (where retiro_estado), (select fk_estado_compra from dipei.compra where compra_id=${c.id}) from dipei.retiro where fk_compra=${c.id}`), cajaDe(c, c.antes)[0]],
            esperado: ['1|2', 1],
        },
        anular_contrato: anulacion(
            'compra', 1,
            async () => {
                const c = crear(0);
                return { ...c, codigo: c.numero, antes: caja() };
            },
            (c) => [uno(`select compra_estado, fk_estado_compra, (select count(*) from dipei.caja where fk_compra=compra_id and caja_activa) from dipei.compra where compra_id=${c.id}`), cajaDe(c, c.antes)],
            ['f|7|0', [-1, 0, -1000000]],
        ),
        anular_renovacion: anulacion(
            'renovacion', 1,
            async () => {
                const c = crear(3);
                await renovarBase(c);
                const [codigo, resolucion] = uno(`select f.factura_factura, f.fk_resolucion from dipei.prorroga r join dipei.factura f on f.factura_id=r.fk_factura where r.fk_compra=${c.id} and r.prorroga_activa`).split('|');
                return { ...c, codigo, resolucion, antes: caja() };
            },
            (c) => [uno(`select count(*) filter (where prorroga_activa) from dipei.prorroga where fk_compra=${c.id}`), cajaDe(c, c.antes)],
            ['0', [-1, -100000, 0]],
        ),
        anular_abono: {
            ruta: 'abono_capital_anular',
            preparar: async () => {
                const c = crear(0);
                await abrirAbono(c);
                const n = p.waitForNavigation({ waitUntil: 'load', timeout: 8000 }).catch(() => 0);
                await guardarAbono();
                await n;
                await cerrar();
                return { ...c, abono: uno(`select max(abono_capital_id) from dipei.abono_capital where fk_compra=${c.id}`), antes: caja() };
            },
            llenar: async (c) => {
                await ir('abonos_capital');
                await p.locator(`form[action*=abono_capital_anular]:has([name=id][value="${c.abono}"])`).evaluate((f) => {
                    for (let e = f; e; e = e.parentElement) if (e.tagName === 'DETAILS') e.open = true;
                });
                await p.locator(`form[action*=abono_capital_anular]:has([name=id][value="${c.abono}"]) [name=motivo]`).fill('PRUEBA DE LABORATORIO');
            },
            enviar: async (c) => {
                await p.locator(`form[action*=abono_capital_anular]:has([name=id][value="${c.abono}"]) button[type=submit]`).click();
                await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 1000 }).catch(() => {});
            },
            contar: (c) => [abonos(c), cajaDe(c, c.antes)],
            esperado: ['0|0|1000000', [-1, -300000, 0]],
        },
        remate: {
            ruta: 'centro_remates_confirmar',
            preparar: async () => {
                const c = crear(6);
                await ir('centro_remates');
                await p.waitForTimeout(800);
                await p.click((await p.isVisible('#rmPreparar')) ? '#rmPreparar' : '#rmActualizar');
                await p.waitForSelector('.swal-overlay--show-modal');
                await cerrar();
                return { ...c, antes: caja(), actas: +uno('select count(*) from dipei.remate_acta') };
            },
            llenar: async (c) => {
                await ir('centro_remates');
                await p.waitForTimeout(800);
                await p.selectOption('#rmVer', 'TODOS');
                await p.fill('#rmBuscar', c.numero);
                await p.waitForTimeout(400);
                await p.locator(`#rmFilas tr[data-id="${c.id}"] input[type=checkbox]`).check();
                await p.click('#rmConfirmar');
                await p.waitForSelector('#rmVResumen[open]');
                await p.waitForTimeout(500);
                // Con más de 5 meses sin pagar la justificación es obligatoria
                if (await p.isVisible('#rmRNota')) await p.fill('#rmRNota', 'PRUEBA DE LABORATORIO');
                await p.check('#rmRSeguro');
            },
            enviar: () => p.click('#rmRConfirmar'),
            contar: (c) => [uno(`select count(*) from dipei.retiro where fk_compra=${c.id} and retiro_estado`), uno(`select count(*), min(estado) from dipei.fn_remate_articulos(${propia}) where compra=${c.id}`), cajaDe(c, c.antes)[0], +uno('select count(*) from dipei.remate_acta') - c.actas],
            esperado: ['1', '2|EN_REMATE', 1, 1],
        },
        comprar_rematado: {
            ruta: 'remates_comprar',
            preparar: async () => ({ ...rematados.shift(), antes: caja(), compras: +uno('select count(*) from dipei.compra') }),
            llenar: async (c) => {
                await ir('remates_articulos');
                const f = p.locator('tr[data-grupo=EN_REMATE]').filter({ has: p.locator(`input[data-contrato="${c.numero}"]`) });
                for (let i = 0; i < (await f.count()); i++) {
                    await f.nth(i).locator('input[type=checkbox]').check();
                    await f.nth(i).locator('.rm-precio').fill('350000');
                }
                await p.check('[name=juntos]');
            },
            enviar: () => p.click('#rmComprar'),
            contar: (c) => [uno(`select count(*), min(estado) from dipei.fn_remate_articulos(${propia}) where compra=${c.id}`), +uno('select count(*) from dipei.compra') - c.compras, cajaDe(c, c.antes)],
            esperado: ['2|COMPRADO', 1, [1, 0, 1000000]],
        },
    };
    const rematados = [];

    // ---------- Los dos cortes ----------
    /** El envío llega al servidor y se registra, pero el navegador recibe un corte. */
    const perder = async (o, c) => {
        let estado = 0,
            fin;
        const listo = new Promise((x) => (fin = x));
        const patron = (u) => u.pathname.endsWith('/' + o.ruta);
        const cortar = async (r) => {
            if (r.request().method() !== 'POST') return r.continue();
            // Lo que tarda el servidor no es la falla que se busca: se espera más y, si no contesta, se anota
            estado = await r.fetch({ maxRedirects: 0, timeout: 60000 }).then((x) => x.status()).catch((e) => 'sin respuesta: ' + e.message.slice(0, 60));
            await r.abort('connectionreset').catch(() => {});
            fin();
        };
        await p.route(patron, cortar);
        await o.enviar(c);
        await Promise.race([listo, new Promise((x) => setTimeout(x, 62000))]);
        await p.waitForTimeout(700);
        await p.unroute(patron, cortar);
        return estado;
    };
    /** El mismo envío, seis veces a la vez, desde dos sesiones y varios servidores, cada uno con su identificador. */
    const carrera = async (o, c) => {
        let pet, fin;
        const listo = new Promise((x) => (fin = x));
        const patron = (u) => u.pathname.endsWith('/' + o.ruta);
        const tomar = async (r) => {
            if (r.request().method() !== 'POST') return r.continue();
            pet = { cuerpo: r.request().postDataBuffer(), tipo: r.request().headers()['content-type'], ajax: r.request().headers()['x-requested-with'], origen: r.request().headers().referer };
            await r.abort('connectionreset').catch(() => {});
            fin();
        };
        const token = (q) => q.evaluate(() => document.querySelector('meta[name=csrf-token]').content);
        const [ta, tb] = [await token(p), await token(b.p)];
        await p.route(patron, tomar);
        await o.enviar(c);
        await Promise.race([listo, new Promise((x) => setTimeout(x, 62000))]);
        await p.unroute(patron, tomar);
        if (!pet) return ['no salió el envío'];
        const enviar = async (i) => {
            const s = i % 2 ? b : a,
                base = servidores[i % servidores.length];
            let cuerpo = pet.cuerpo.toString('latin1');
            // Un contrato nuevo no tiene con qué compararse: dos formularios son dos contratos. Allí se repite el mismo formulario
            if (!o.mismo) cuerpo = cuerpo.replace(/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}/g, () => crypto.randomUUID());
            if (i % 2) cuerpo = cuerpo.split(ta).join(tb);
            const r = await s.c.request.post(base + o.ruta, {
                data: Buffer.from(cuerpo, 'latin1'),
                maxRedirects: 0,
                timeout: 60000,
                headers: { 'content-type': pet.tipo, referer: (pet.origen || B).replace(B, base), origin: new URL(base).origin, ...(pet.ajax ? { 'x-requested-with': pet.ajax } : {}) },
            });
            if (process.env.DEPURAR) console.log(`      ${i} ${r.status()} ${r.headers().location || ''} ${limpio((await r.text()).replace(/<[^>]+>/g, ' ')).slice(0, 200)}`);
            return r.status();
        };
        return Promise.all([0, 1, 2, 3, 4, 5].map((i) => enviar(i).catch((e) => e.message.slice(0, 80))));
    };

    for (const [nombre, o] of Object.entries(operaciones)) {
        if (solo.length && !solo.includes(nombre)) continue;
        try {
            // 1. Respuesta perdida
            let c;
            if (!process.env.CARRERA) {
            c = await o.preparar();
            await o.llenar(c);
            const estado = await perder(o, c);
            ver(`${nombre}: se registró aunque la respuesta no llegó (HTTP ${estado})`, o.contar(c), o.esperado);
            if (dir) await p.screenshot({ path: `${dir}/${nueva ? 'nuevo' : 'siempre'}-${nombre}-corte.png` }).catch(() => {});
            await p.reload({ waitUntil: 'load' }).catch(() => {});
            await p.waitForTimeout(500);
            ver('  recargar no lo repite', o.contar(c), o.esperado);
            if (dir) await p.screenshot({ path: `${dir}/${nueva ? 'nuevo' : 'siempre'}-${nombre}-recarga.png` }).catch(() => {});
            await cerrar();
            await p.goBack({ waitUntil: 'load' }).catch(() => {});
            await p.waitForTimeout(700);
            const n = p.waitForNavigation({ waitUntil: 'load', timeout: 5000 }).catch(() => 0);
            // El clic vence antes de seguir: uno que quedara esperando un botón desactivado se cumpliría en el paso siguiente
            p.setDefaultTimeout(4000);
            await Promise.resolve(o.enviar(c)).catch(() => 0);
            p.setDefaultTimeout(Number(process.env.ESPERA_MS) || 15000);
            await n;
            ver('  volver atrás y guardar otra vez no lo repite', o.contar(c), o.esperado);
            await cerrar();
            // Empezar de cero, como haría quien no sabe si quedó
            p.setDefaultTimeout(4000);
            const otraVez = await Promise.race([o.llenar(c).then(() => 'la pantalla deja repetirlo', () => 'la pantalla ya no lo ofrece'), new Promise((x) => setTimeout(() => x('la pantalla ya no lo ofrece'), 16000))]);
            p.setDefaultTimeout(Number(process.env.ESPERA_MS) || 15000);
            console.log(`      al buscarlo de nuevo: ${otraVez} · ${(await texto()).slice(-160)}`);
            await cerrar();
            if (nombre === 'remate') rematados.push(c);
            }

            // 2. Carrera entre dos sesiones. La lista de renovaciones guarda en el navegador el contrato anterior: se empieza limpio
            await p.evaluate(() => sessionStorage.clear()).catch(() => {});
            c = await o.preparar();
            await o.llenar(c);
            const estados = await carrera(o, c);
            ver(`  seis envíos a la vez desde dos sesiones: una sola vez (HTTP ${estados.join(' ')})`, o.contar(c), o.esperado);
            if (process.env.DEPURAR) {
                for (const s of [a, b]) {
                    await s.p.goto(B + 'dashboard', { waitUntil: 'load' });
                    await s.p.waitForTimeout(900);
                    console.log('      aviso: ' + limpio(await s.p.innerText('.swal-overlay--show-modal', { timeout: 2500 }).catch(() => 'ninguno')).slice(0, 300));
                    await cerrar(s.p);
                }
            }
            if (nombre === 'remate') rematados.push(c);
            await cerrar();
        } catch (e) {
            ver(`${nombre}: la prueba se pudo hacer`, limpio(e.message).slice(0, 400));
            if (dir) await p.screenshot({ path: `${dir}/${nueva ? 'nuevo' : 'siempre'}-${nombre}-error.png` }).catch(() => {});
        }
    }

    // ---------- Dinero entre sucursales: entregar y recibir ----------
    if (!solo.length || solo.includes('traslado')) {
        try {
            const pagoEnOtra = async () => {
                const c = crear(3);
                await ir('renovacion_compras');
                if (nueva) {
                    await p.selectOption('#rnSede', propia);
                    await p.fill('#rnTexto', c.numero);
                    await p.press('#rnTexto', 'Enter');
                    await p.waitForSelector(`#rnContrato h2:has-text("${c.numero}")`);
                } else {
                    await p.selectOption('#negocio_id', propia);
                    await p.fill('#compra_compra', c.numero);
                    await p.press('#compra_compra', 'Tab');
                    await p.waitForTimeout(600);
                }
                await quieto();
                await elegirMes();
                const n = p.waitForNavigation({ waitUntil: 'load', timeout: 8000 }).catch(() => 0);
                await guardar();
                await n;
                await cerrar();
                return c;
            };
            const traslados = (c) => uno(`select count(*), coalesce(sum(valor),0)::int, coalesce(string_agg(estado, ','), '') from dipei.traslado_sede where traslado_sede_id > ${c.ultimo}`);
            const formulario = (c) => p.locator('form.ds-entrega').filter({ hasText: c.numero }).first();
            const entregar = {
                ruta: 'traslado_entregar',
                llenar: async (c) => {
                    await ir('cuentas_sedes?ver=entregar');
                    await p.evaluate((x) => document.querySelectorAll('[name="prorrogas[]"]').forEach((e) => { if (e.checked !== e.getAttribute('aria-label').endsWith(' ' + x)) e.click(); }), c.numero);
                    await formulario(c).locator('[name=mensajero]').fill('MENSAJERO PRUEBA');
                },
                enviar: async (c) => {
                    await formulario(c).locator('button[type=submit]').click();
                    await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 1000 }).catch(() => {});
                },
            };
            const recibir = {
                ruta: 'traslado_recibir',
                llenar: () => ir('cuentas_sedes?ver=recibir'),
                enviar: async (c) => {
                    await p.locator('form[action*=traslado_recibir]').filter({ has: p.locator(`[name=traslado][value="${c.traslado}"]`) }).first().locator('button[type=submit]').click();
                    await p.locator('dialog[open] [data-wc-confirmar]').click({ timeout: 1000 }).catch(() => {});
                },
            };
            for (const [modo, hacer] of [['respuesta perdida', perder], ['seis envíos a la vez', carrera]]) {
                await sede(otra);
                const c = await pagoEnOtra();
                c.ultimo = uno('select coalesce(max(traslado_sede_id),0) from dipei.traslado_sede');
                const antes = [caja(otra), caja(propia)];
                const cambio = () => [caja(otra), caja(propia)].map((x, i) => x[1] - x[2] - antes[i][1] + antes[i][2]);
                await entregar.llenar(c);
                let r = await hacer(entregar, c);
                ver(`entregar a la otra sucursal, ${modo} (HTTP ${[].concat(r).join(' ')}): un traslado, una salida`, [traslados(c), cambio()], ['1|100000|TRANSITO', [-100000, 0]]);
                if (hacer === perder) {
                    await p.reload({ waitUntil: 'load' }).catch(() => {});
                    await p.goBack({ waitUntil: 'load' }).catch(() => {});
                    p.setDefaultTimeout(4000);
                    await entregar.enviar(c).catch(() => 0);
                    p.setDefaultTimeout(Number(process.env.ESPERA_MS) || 15000);
                    await p.waitForTimeout(1500);
                    ver('  recargar, volver atrás y entregar otra vez no lo repite', [traslados(c), cambio()], ['1|100000|TRANSITO', [-100000, 0]]);
                }
                c.traslado = uno('select max(traslado_sede_id) from dipei.traslado_sede');
                await sede(propia);
                await recibir.llenar();
                r = await hacer(recibir, c);
                ver(`recibir, ${modo} (HTTP ${[].concat(r).join(' ')}): entra una sola vez`, [traslados(c).split('|')[0], cambio()], ['1', [-100000, 100000]]);
                if (hacer === perder) {
                    await p.reload({ waitUntil: 'load' }).catch(() => {});
                    await p.goBack({ waitUntil: 'load' }).catch(() => {});
                    p.setDefaultTimeout(4000);
                    await recibir.enviar(c).catch(() => 0);
                    p.setDefaultTimeout(Number(process.env.ESPERA_MS) || 15000);
                    await p.waitForTimeout(1500);
                    ver('  recargar, volver atrás y recibir otra vez no lo repite', [traslados(c).split('|')[0], cambio()], ['1', [-100000, 100000]]);
                }
            }
        } catch (e) {
            ver('traslado: la prueba se pudo hacer', limpio(e.message).slice(0, 400));
            if (dir) await p.screenshot({ path: `${dir}/traslado-error.png` }).catch(() => {});
        }
        await sede(propia).catch(() => {});
    }
    ver('sin errores del servidor', [...a.err, ...b.err].filter((e) => /^5\d\d /.test(e)), []);
    await a.b.close();
    await b.b.close();
    console.log(`\n${malas ? 'HAY FALLAS' : 'TODO CUADRA'} (${nueva ? 'diseño nuevo' : 'diseño de siempre'}): ${hechas} comprobaciones, ${malas} fallas, ${servidores.length} servidores`);
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.log('FALLA  ' + e.message.slice(0, 900));
    process.exit(1);
});
