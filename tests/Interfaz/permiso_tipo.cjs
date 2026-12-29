/**
 * WCD-SEC-018: renovar y retirar exigen el permiso del tipo de contrato (decisión 066). Con el perfil Administrador, que consulta
 * vehículos pero no los renueva: los botones no salen y la operación enviada a mano se rechaza sin escribir. Los contratos normales siguen igual.
 *
 *   node tests/Interfaz/permiso_tipo.cjs            diseño nuevo      ACTUAL=1 el de siempre      FOTOS=/carpeta
 *      DESTINO=http://127.0.0.1:8201/ envía las operaciones a mano al programa actual
 *
 * Necesita los contratos de `php artisan wolfcore:demostracion`. Presta el perfil a prueba.cajero y se lo devuelve al terminar. Solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const { randomUUID } = require('crypto');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).replace(/\s+/g, ' ').slice(0, 400)));
};
const antes = sql("select fk_perfil from dipei.usuario where usuario_usuario='prueba.cajero'");
(async () => {
    const nueva = process.env.ACTUAL !== '1';
    let s, p;
    const errores = [];
    const entrar = async (perfil) => {
        sql(`update dipei.usuario set fk_perfil=(select perfil_id from dipei.perfil where perfil_nombre='${perfil}') where usuario_usuario='prueba.cajero'`);
        s = await abrir({ usuario: 'prueba.cajero', nueva, escala: process.env.FOTOS ? 2 : 1 });
        p = s.p;
    };
    const salir = async () => {
        if (!s) return;
        errores.push(...s.err.filter((e) => !/Failed to load/.test(e)));
        await s.b.close();
        s = null;
    };
    const negocio = sql("select fk_negocio_id from dipei.usuario where usuario_usuario='prueba.cajero'");
    const contrato = (tipo) =>
        sql(`select compra_id||'|'||compra_compra from dipei.compra where fk_tipo_compra=${tipo} and fk_estado_compra=1 and fk_negocio=${negocio} order by compra_id desc limit 1`).split('|');
    const huella = (id) =>
        sql(`select fk_estado_compra||'|'||compra_fecvenci||'|'||(select count(*) from dipei.caja where fk_compra=compra_id)||'|'||(select count(*) from dipei.prorroga where fk_compra=compra_id) from dipei.compra where compra_id=${id}`);
    const enviar = async (ruta, campos) => {
        const ficha = (await s.c.cookies(B)).find((c) => c.name.startsWith('csrf'));
        return (await s.c.request.post((process.env.DESTINO || B) + ruta, { form: { [ficha.name.replace('_cookie', '')]: ficha.value, ...campos } })).text();
    };
    const hoy = sql('select current_date');
    try {
        for (const [tipo, sufijo, nombre, puede, perfil] of [
            [1, '', 'normal', true, 'ESTANDAR'],
            [4, '_vehiculos', 'vehículo', false, 'ADMINISTRADOR'],
        ]) {
            await salir();
            await entrar(perfil);
            const [id, num] = contrato(tipo);
            await p.goto(B + 'consulta_compras' + sufijo, { waitUntil: 'networkidle' });
            if (nueva) {
                await p.fill('#cfTexto', num);
                await p.press('#cfTexto', 'Enter');
                await p.waitForSelector(`#cfContrato:not([hidden]) h2:has-text("${num}")`, { timeout: 10000 }).catch(() => {});
            }
            const zona = nueva ? '#cfContrato' : '.card-footer';
            const botones = await p.locator(`${zona} button`).allInnerTexts();
            const estan = ['Renovar', 'Retirar'].map((x) => botones.some((b) => b.includes(x)));
            ver(`${nombre}: Consulta ${puede ? 'ofrece' : 'no ofrece'} Renovar y Retirar`, estan.every((x) => x === puede), botones);
            if (process.env.FOTOS) await p.screenshot({ path: `${process.env.FOTOS}/permiso-${nombre}.png`, fullPage: false });
            if (puede) continue;
            const h = huella(id);
            const renovar = await enviar('guardar_renovacion', {
                dl_envio: randomUUID(), ruta: 'renovacion_compras', negocio_id: negocio, numeroContratos: '1', fechaProrroga: hoy, numContrato_1: id, valor_1: '100000', numMeses_1: '1', medio_pago: 'EFECTIVO',
            });
            ver(`${nombre}: renovar enviado a mano se rechaza`, renovar.includes('Su usuario no puede renovar ese tipo de contrato'), renovar.slice(0, 300));
            const retirar = await enviar('guardar_retroventa', {
                dl_envio: randomUUID(), ruta: 'retroventa_compras', numeroContratos: '1', fechaRetiro: hoy, numContrato_1: id, valorContrato_1: '1000000', sobreContrato_1: '0', numMeses_1: '0', descuentoContrato_1: '0', medio_pago: 'EFECTIVO',
            });
            ver(`${nombre}: retirar enviado a mano se rechaza`, retirar.includes('Su usuario no puede retirar ese tipo de contrato'), retirar.slice(0, 300));
            ver(`${nombre}: el contrato y la caja quedan iguales`, huella(id) === h, h + ' / ' + huella(id));
            const boton = await enviar('renovar_compras', { tipoCompra: String(tipo), numeroCompra: num });
            ver(`${nombre}: el botón Renovar enviado a mano no abre la pantalla`, !/name="fechaProrroga"/.test(boton), 'abrió la renovación');
        }
    } finally {
        sql(`update dipei.usuario set fk_perfil=${antes} where usuario_usuario='prueba.cajero'`);
        await salir();
    }
    console.log(malas ? malas + ' fallas' : 'TODO OK', errores.slice(0, 5));
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 600));
    process.exit(1);
});
