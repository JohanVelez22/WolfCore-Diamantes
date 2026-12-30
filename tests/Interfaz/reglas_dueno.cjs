/**
 * WCD-QA-006: recorrido de las reglas del dueño R-004, R-006, R-009, R-010 y R-057 en el navegador y contra la base.
 *
 *  Caja: un cierre con diferencia queda pendiente, no lo aprueba la persona que cerró, lo aprueba la oficina desde otra sede y
 *  otro se rechaza y se reabre. Lo del propio administrador lo aprueba él, solo con motivo (WCD-REQ-009). Baja: solicitud, artículo todavía en inventario, aprobación, constancia e informe con Excel. Sede de
 *  consulta: habilitar, registro y volver a cerrarla. Copias: descarga un administrador, no descarga otra persona, se da y se quita.
 *  Días hacia atrás: 3 para todos, ampliar una sede sin volver a iniciar sesión y quitar la ampliación.
 *
 *   node tests/Interfaz/reglas_dueno.cjs     ACTUAL=1 (diseño de siempre)   MOVIL=1   FOTOS=/carpeta
 *   CI_URL=http://127.0.0.1:8201/   en su lugar, el cierre, la solicitud de baja y la descarga negada en CodeIgniter
 *
 * Solo en una copia _prueba con database/sql/2026-12_reglas_caja_bajas_permisos.sql y 2026-12_dias_atras.sql, los usuarios
 * prueba.admin (sede 13, administrador), prueba.jefe (sede 13, perfil 2, no administrador) y prueba.oficina (administrador de otra
 * sede) y al menos una copia en dipei.respaldo. Crea compras ficticias y reabre los cierres que hace.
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
    const envia = async (accion) => {
        const n = p.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => 0);
        await accion();
        await n;
        await p.waitForTimeout(600);
    };
    return Object.assign(s, {
        envia,
        // Cierra el aviso pendiente de la acción anterior (sale en la primera pantalla que se abre)
        ir: async (r, base = B) => {
            await p.goto(base + r, { waitUntil: 'networkidle' });
            if (await p.locator('.swal-overlay--show-modal').count()) {
                await p.locator('.swal-overlay--show-modal .swal-button').last().click().catch(() => {});
                await p.waitForTimeout(400);
            }
        },
        texto: async () => limpio(await p.innerText('#dl-contenido').catch(() => p.innerText('body'))),
        aviso: async () => limpio(await p.innerText('.swal-overlay--show-modal', { timeout: 2500 }).catch(() => '')),
        ok: async () => {
            await p.locator('.swal-overlay--show-modal .swal-button').last().click({ timeout: 2000 }).catch(() => {});
            await p.waitForTimeout(500);
        },
        foto: async (n, sel) => {
            if (!dir) return;
            if (sel) await p.locator(sel).first().evaluate((e) => e.scrollIntoView({ block: 'center' })).catch(() => {});
            await p.waitForTimeout(500);
            await p.screenshot({ path: `${dir}/${n}.png` });
        },
    });
};
const reabrir = (sede) => sql(`update dipei.caja_cierre set cierre_activo=false, cierre_motivo_reabre='FIN DE LA PRUEBA', cierre_reabierto=now() where fk_negocio=${sede} and cierre_activo`);
const peticion = (tipo) => sql(`select peticion_id||'|'||peticion_estado from dipei.peticion where peticion_tipo='${tipo}' order by peticion_id desc limit 1`).split('|');
const compra = () => {
    const [id, numero] = sql(`insert into dipei.compra (fk_negocio,fk_usuario,fk_avaluador,fk_persona,compra_compra,compra_sobre,compra_fechaco,compra_plazo,compra_fecvenci,
        compra_feculpago,compra_valorico,compra_valactual,compra_valpro,compra_valabon,compra_valsal,compra_fechaorig,compra_tipo,fk_tipo_compra,fk_estado_compra)
        select 13, u.usuario_id, a.avaluador_id, p.persona_id, 1 + (select coalesce(max(compra_compra), 70000) from dipei.compra where fk_tipo_compra=2 and fk_negocio=13), 0, current_date - 30, 0,
        current_date - 30, current_date - 30, 350000, 350000, 0, 0, 520000, current_date - 30, 'C', 2, 3
        from (select usuario_id from dipei.usuario where usuario_usuario='prueba.jefe') u, (select min(avaluador_id) avaluador_id from dipei.avaluador) a, (select min(persona_id) persona_id from dipei.persona where persona_id >= 900000 or persona_cedula::text = '99000001') p
        returning compra_id||'|'||compra_compra`)
        .split('\n')[0]
        .split('|');
    sql(`insert into dipei.deco (deco_conse,fk_compra,deco_descrip,deco_valor) values (1,${id},'CADENA DE ORO CON EL BROCHE ROTO',350000)`);
    return { id, numero };
};

(async () => {
    const jefe = await entrar('prueba.jefe'),
        admin = await entrar('prueba.admin'),
        oficina = await entrar('prueba.oficina');
    const cerrarCaja = async (s, base = B) => {
        await s.ir('cierre_caja', base);
        const esperado = +(await s.p.getAttribute('#ccEsperado', 'data-esperado'));
        await s.p.fill('#ccOtros', String(Math.max(0, esperado) + 1));
        await s.p.fill('#ccObservacion', 'Sobró una moneda al contar');
        await s.p.click('#btnCerrarCaja');
        await s.p.waitForTimeout(700);
        const t = await s.aviso();
        if (!/pendiente/.test(t)) await s.p.locator('.swal-overlay--show-modal .swal-button--confirm').click().catch(() => {});
        await s.p.waitForTimeout(1500);
        const final = await s.aviso();
        await s.envia(() => s.ok());
        return t + ' ' + final;
    };
    const resolver = async (s, id, accion, texto = '') => {
        await s.ir('peticiones');
        const f = s.p.locator(`form[action$="peticiones/${accion}"]:has(input[name=peticion][value="${id}"])`);
        if (!(await f.count())) return 'sin botón';
        if (texto) await f.locator('input.form-control').fill(texto);
        await s.envia(async () => {
            await f.locator('button').click();
            await s.p.waitForTimeout(400);
            if (accion === 'aprobar') await s.p.locator('.swal-overlay--show-modal .swal-button--confirm').click();
        });
        return peticion_estado(id);
    };
    const peticion_estado = (id) => sql(`select peticion_estado from dipei.peticion where peticion_id=${id}`);

    // Lo que haya dejado un recorrido interrumpido
    if (sql('select negocio_solo_consulta from dipei.negocio where negocio_id=18') === 'f')
        sql("select dipei.fn_negocio_cambiar_consulta(18,(select usuario_id from dipei.usuario where usuario_usuario='prueba.admin'),true,'INICIO DE LA PRUEBA')");

    // El cierre no depende de lo que otros recorridos dejaron ese día: compras sin foto o la caja de la copia en negativo
    const fotosMinimas = sql("select valor from dipei.configuracion where clave='fotos_minimas'");
    process.on('exit', () => sql(`update dipei.configuracion set valor='${fotosMinimas}' where clave='fotos_minimas'`));
    sql("update dipei.configuracion set valor='0' where clave='fotos_minimas'");
    process.on('exit', () => reabrir(13)); // Si se corta a la mitad, la caja no queda cerrada para las demás pruebas
    const saldo = +sql('select coalesce(sum(caja_ingreso - caja_egreso - caja_valor_banco), 0)::bigint from dipei.caja where fk_negocio=13 and caja_activa and caja_fecha<=current_date');
    if (saldo <= 0)
        sql(`insert into dipei.caja (fk_negocio,caja_descripcion,caja_ingreso,caja_egreso,caja_fecha,caja_activa) values (13,'SALDO FICTICIO DE LA PRUEBA',${1000000 - saldo},0,current_date,true)`);

    const solicitarBaja = async (s, c, base = B) => {
        await s.ir('baja_compras_almacen', base);
        await s.p.fill('#compra_compra', c.numero);
        await s.p.press('#compra_compra', 'Tab');
        await s.p.waitForTimeout(1500);
        await s.p.locator('#btnDarBaja, #btn_dar_baja, #darBaja').first().click();
        await s.p.waitForTimeout(500);
        await s.p.fill('.swal-overlay--show-modal .swal-content__input', 'Broche roto, no se puede vender');
        await s.p.locator('.swal-overlay--show-modal .swal-button--confirm').click();
        await s.p.waitForTimeout(1500);
        const a = await s.aviso();
        return a;
    };
    const descargar = async (s, base = B) => {
        await s.ir('respaldos', base);
        const antes = +sql('select count(*) from dipei.respaldo_descarga where descarga_permitida');
        const r = await s.p.evaluate(async () => {
            const f = document.querySelector('form[action$="respaldos_descargar"]');
            const d = new FormData(f || undefined);
            d.set('id', window.WC_RESPALDO || '1');
            d.set('parte', 'bd');
            if (!f) d.set('csrf_diamond', document.cookie.match(/csrf_diamond=([^;]+)/)[1]);
            const x = await fetch(base_url('respaldos_descargar'), { method: 'POST', body: new URLSearchParams(d), redirect: 'manual' });
            return (x.headers.get('content-disposition') || '') + ' ' + x.status;
        });
        return { r, anotada: +sql('select count(*) from dipei.respaldo_descarga where descarga_permitida') > antes, intentos: +sql('select count(*) from dipei.respaldo_descarga where not descarga_permitida') };
    };
    // Pide cambiar la fecha de trabajo a N días atrás, como el calendario de la barra
    const dias = (n) => sql(`select ((now() at time zone 'America/Bogota')::date - ${n})::text`);
    const cambiarFecha = async (s, n, base = B) => {
        await s.ir('dashboard', base);
        const ficha = (await s.c.cookies(base)).find((k) => k.name === 'csrf_diamond').value;
        return s.p.evaluate(async ([fecha, ficha]) => {
            const d = new URLSearchParams({ fechaUsuario: fecha, csrf_diamond: ficha });
            const x = await fetch(base_url('misc/C_GlobalMisc/cambiarFecha'), { method: 'POST', body: d, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const t = await x.text();
            return /error_fecha/.test(t) ? 'no' : /cambiar_fecha/.test(t) ? 'si' : x.status + t.slice(0, 200);
        }, [dias(n), ficha]);
    };
    const sinAmpliaciones = () => sql("select dipei.fn_dias_atras_quitar((select usuario_id from dipei.usuario where usuario_usuario='prueba.admin'), ampliacion_id) from dipei.dias_atras_ampliacion where retira_fecha is null");
    sinAmpliaciones();
    if (CI) {
        // La misma sesión sirve en CodeIgniter: mismas reglas, sin pantallas nuevas
        reabrir(13);
        let t = await cerrarCaja(jefe, CI);
        ver('CI: el cierre con diferencia avisa y queda pendiente', /administrador debe aprobar/.test(t) && peticion('diferencia_caja')[1] === 'pendiente', t);
        await jefe.ir('cierre_caja', CI);
        ver('CI: el cierre muestra que está pendiente', /Pendiente de aprobación/i.test(await jefe.p.innerText('#ccAprobacion').catch(() => '')));
        await jefe.foto('20-ci-cierre', '#ccCerrado');
        const c2 = compra();
        t = await solicitarBaja(jefe, c2, CI);
        ver('CI: la baja queda como solicitud', /pendiente con la petición/.test(t) && sql(`select fk_estado_compra from dipei.compra where compra_id=${c2.id}`) === '3', t);
        await jefe.foto('21-ci-baja');
        const n = +sql('select count(*) from dipei.respaldo_descarga where not descarga_permitida');
        const d = await descargar(jefe, CI);
        ver('CI: tampoco descarga copias sin autorización', !/attachment/.test(d.r) && d.intentos === n + 1, d.r);
        t = [await cambiarFecha(jefe, 3, CI), await cambiarFecha(jefe, 4, CI)];
        ver('CI: 3 días hacia atrás sí, 4 no', t.join() === 'si,no', t);
        sql(`select dipei.fn_dias_atras_ampliar((select usuario_id from dipei.usuario where usuario_usuario='prueba.admin'),null,13,7,'${dias(0)}','PRUEBA DE LOS DÍAS')`);
        t = await cambiarFecha(jefe, 7, CI);
        sinAmpliaciones();
        ver('CI: la ampliación sirve sin volver a iniciar sesión y al quitarla se acaba', t === 'si' && (await cambiarFecha(jefe, 7, CI)) === 'no', t);
    } else {
        // R-006
        reabrir(13);
        let t = await cerrarCaja(jefe);
        let [id, estado] = peticion('diferencia_caja');
        ver('Cierre con $ 1 de diferencia: avisa y queda pendiente', /administrador debe aprobar/.test(t) && estado === 'pendiente', t + estado);
        await jefe.ir('cierre_caja');
        ver('La pantalla del cierre dice que está pendiente', /Pendiente de aprobación/i.test(await jefe.p.innerText('#ccAprobacion').catch(() => '')), await jefe.texto());
        await jefe.foto('01-cierre-pendiente', '#ccCerrado');
        await jefe.ir('peticiones');
        ver('Quien cerró ve su solicitud y no la puede aprobar', new RegExp('sobrante de \\$ 1').test(await jefe.texto()) && !(await jefe.p.locator('form[action$="peticiones/aprobar"]').count()));
        await jefe.foto('02-mis-solicitudes');
        await oficina.ir('peticiones');
        await oficina.foto('03-oficina-por-resolver');
        ver('La oficina la aprueba desde su sede', (await resolver(oficina, id, 'aprobar', 'Verificado con la sede')) === 'aprobada', await oficina.texto());
        await jefe.ir('cierre_caja');
        ver('El cierre dice quién la aprobó', /prueba\.oficina/.test(await jefe.p.innerText('#ccAprobacion').catch(() => '')));
        await jefe.foto('04-cierre-aprobado', '#ccCerrado');
        reabrir(13);
        await cerrarCaja(admin);
        [id] = peticion('diferencia_caja');
        await admin.ir('peticiones');
        await admin.foto('17-propia-por-aprobar', `#propia-${id}`);
        await admin.p.locator(`form[action$="peticiones/aprobar"]:has(input[name=peticion][value="${id}"]) button`).click();
        await admin.p.waitForTimeout(500);
        ver('Un administrador no aprueba su propio cierre sin motivo', !(await admin.p.locator('.swal-overlay--show-modal').count()) && peticion_estado(id) === 'pendiente');
        ver('Al rechazar, el cierre se reabre', (await resolver(oficina, id, 'rechazar', 'Vuelva a contar las monedas')) === 'rechazada' && sql('select count(*) from dipei.caja_cierre where fk_negocio=13 and cierre_activo') === '0');

        await cerrarCaja(admin);
        [id] = peticion('diferencia_caja');
        ver('Con motivo sí lo aprueba', (await resolver(admin, id, 'aprobar', 'Se contó dos veces y cuadra')) === 'aprobada', await admin.texto());
        await admin.ir('cierre_caja');
        t = limpio(await admin.p.innerText('#ccAprobacion').catch(() => ''));
        ver('El cierre dice que la aprobó quien la pidió', /Aprobada por quien la pidió: Se contó dos veces/.test(t), t);
        await admin.foto('18-propia-aprobada', '#ccCerrado');
        reabrir(13);

        // R-009
        const c = compra();
        t = await solicitarBaja(jefe, c);
        await jefe.foto('05-baja-solicitada');
        [id, estado] = peticion('baja_articulo');
        const enVenta = () => sql(`select fk_estado_compra from dipei.compra where compra_id=${c.id}`);
        ver('La baja queda como solicitud y el artículo sigue en inventario', /pendiente con la petición/.test(t) && estado === 'pendiente' && enVenta() === '3', t);
        t = await solicitarBaja(jefe, c);
        ver('No se pide dos veces', /ya tiene una solicitud/.test(t), t);
        await admin.ir('peticiones');
        await admin.foto('06-baja-por-aprobar');
        ver('Al aprobar, sale del inventario', (await resolver(admin, id, 'aprobar')) === 'aprobada' && enVenta() === '6', await admin.texto());
        await admin.ir('constancia_baja?compra=' + c.id);
        t = limpio(await admin.p.innerText('body'));
        ver('La constancia dice quién solicitó y quién aprobó', /prueba\.jefe/i.test(t) && /prueba\.admin/i.test(t), t);
        await admin.foto('07-constancia');
        await admin.ir('informe_bajas');
        t = await admin.texto();
        ver('El informe trae costo, valor de venta, motivo y personas', t.includes(c.numero) && /350\.000/.test(t) && /520\.000/.test(t) && /Broche roto/i.test(t) && /prueba\.jefe/.test(t), t);
        await admin.foto('08-informe-bajas');
        const [x] = await Promise.all([admin.p.waitForEvent('download', { timeout: 10000 }).catch(() => 0), admin.p.click('#bajExcel')]);
        ver('El informe baja en Excel', !!x && fs.statSync(await x.path()).size > 1500);

        // R-004
        const cambiarSede = async (n) => {
            await admin.ir('dashboard');
            await admin.p.evaluate((v) => $.post(base_url('cambiar_negocio'), { negocio: v }).then(() => 1), n).catch(() => {});
            await admin.p.waitForTimeout(1200);
        };
        await cambiarSede(18);
        await admin.ir('dashboard');
        t = limpio(await admin.p.innerText('.dl-cerrado').catch(() => ''));
        ver('D14 avisa que es solo consulta y ofrece habilitarla', /solo consulta/.test(t) && /Habilitar para operar/.test(t), t);
        await jefe.ir('sedes_consulta');
        ver('Quien no es administrador no entra', !/Sedes en Consulta/.test(limpio(await jefe.p.innerText('.content-heading').catch(() => ''))));
        const intentar = () => sql(`do $$ begin insert into dipei.caja_cierre (fk_negocio,cierre_fecha,fk_usuario,cierre_saldo_inicial,cierre_ingresos,cierre_egresos,cierre_saldo_sistema,cierre_efectivo_esperado,cierre_efectivo_contado,cierre_diferencia,cierre_activo)
            select 18,'2001-01-01',usuario_id,0,0,0,0,0,0,0,false from dipei.usuario where usuario_usuario='prueba.admin'; raise exception 'ACEPTADO'; end $$`);
        const acepta = () => {
            try {
                intentar();
            } catch (e) {
                return /ACEPTADO/.test(String(e.stderr));
            }
            return false;
        };
        ver('La base no deja escribir en D14', !acepta());
        await admin.ir('sedes_consulta');
        await admin.foto('09-sede-solo-consulta');
        const cambio = async (motivo) => {
            await admin.p.fill('#motivo-18', motivo);
            await admin.envia(() => admin.p.click('#sede-18 button[type=submit]'));
            await admin.ir('sedes_consulta');
        };
        await cambio('Entregar un artículo que quedó pendiente');
        ver('Habilitada: la base deja escribir', acepta(), await admin.texto());
        await admin.foto('10-sede-habilitada');
        await cambio('Se entregó el artículo pendiente');
        ver('De vuelta a solo consulta, con los dos cambios en el historial', !acepta() && (await admin.p.locator('#tblSedesConsulta tbody tr').count()) >= 2, await admin.texto());
        await admin.foto('11-sede-historial', '#tblSedesConsulta');
        await cambiarSede(13);

        // R-010
        let d = await descargar(admin);
        ver('Un administrador descarga y queda anotado', /attachment/.test(d.r) && d.anotada, d.r);
        const previos = d.intentos;
        d = await descargar(jefe);
        ver('Otra persona no descarga aunque tenga el permiso 102, y el intento queda anotado', !/attachment/.test(d.r) && d.intentos === previos + 1, d.r);
        await jefe.ir('respaldos');
        ver('Quien no es administrador no ve la lista ni el registro', !(await jefe.p.locator('#formAutorizar, #tblDescargas').count()));
        await admin.ir('respaldos');
        await admin.p.selectOption('#autUsuario', { label: (await admin.p.locator('#autUsuario option', { hasText: 'prueba.jefe' }).innerText()).trim() });
        await admin.p.fill('#autMotivo', 'Guarda la copia de la oficina');
        await admin.foto('12-dar-permiso', '#resPermiso');
        await admin.envia(() => admin.p.click('#formAutorizar button[type=submit]'));
        d = await descargar(jefe);
        ver('Autorizada por un administrador, sí descarga', /attachment/.test(d.r), d.r);
        await admin.ir('respaldos');
        await admin.foto('13-registro', '#resPermiso');
        const quitar = admin.p.locator('form[action$="respaldos_desautorizar"]').first();
        await quitar.locator('input.form-control').fill('Ya no guarda la copia');
        await admin.envia(() => quitar.locator('button').click());
        ver('Al quitar el permiso deja de descargar', !/attachment/.test((await descargar(jefe)).r));

        // R-057
        t = [await cambiarFecha(jefe, 3), await cambiarFecha(jefe, 4), await cambiarFecha(admin, 4)];
        ver('3 días hacia atrás sí, 4 no, tampoco un administrador', t.join() === 'si,no,no', t);
        await jefe.ir('dias_atras');
        ver('Quien no es administrador no entra a Días hacia Atrás', !(await jefe.p.locator('#formDias').count()));
        await admin.ir('dias_atras');
        await admin.foto('14-dias-atras');
        await admin.p.selectOption('#diasNegocio', '13');
        await admin.p.fill('#diasDias', '7');
        await admin.p.fill('#diasVence', dias(-1));
        await admin.p.fill('#diasMotivo', 'La sede estuvo una semana sin internet');
        t = limpio(await admin.p.innerText('#diasResumen'));
        const corta = (f) => f.split('-').reverse().join('/');
        ver('Antes de guardar dice desde y hasta cuándo', t.includes(corta(dias(7))) && t.includes(corta(dias(-1))), t);
        await admin.foto('15-dias-resumen', '#diasResumen');
        await admin.envia(() => admin.p.click('#formDias button[type=submit]'));
        ver('La sede usa 7 días sin volver a iniciar sesión', (await cambiarFecha(jefe, 7)) === 'si' && (await cambiarFecha(jefe, 8)) === 'no');
        ver('Otra sede sigue con 3', (await cambiarFecha(oficina, 4)) === 'no');
        await admin.ir('dias_atras');
        await admin.foto('16-dias-vigente');
        await admin.envia(() => admin.p.locator('form[action$="dias_atras_quitar"] button').first().click());
        ver('Al quitarla vuelven los 3 días', (await cambiarFecha(jefe, 4)) === 'no');
        await admin.ir('dias_atras');
        ver('Queda en el historial con quién la quitó', /La quitó prueba\.admin/.test(await admin.p.innerText('#tblDiasAtras')));
        const ancho = await admin.p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        ver('La pantalla no se sale de ancho', ancho <= 1, ancho);
    }
    reabrir(13);
    for (const [n, s] of Object.entries({ jefe, admin, oficina })) {
        const e = s.err.filter((m) => !/favicon|ERR_|manifest/.test(m));
        ver('Sin errores del navegador (' + n + ')', !e.length, [...new Set(e)].join(' | '));
        await s.b.close();
    }
    console.log(malas ? `\n${malas} falla(s)` : '\nTodo bien');
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.error(e);
    process.exit(2);
});
