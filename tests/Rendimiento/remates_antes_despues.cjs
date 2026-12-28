// WCD-PERF-004 · El mismo remate con el proceso de siempre y con el Centro de Remates: clics, datos escritos, pantallas y espera.
//
//   node tests/Rendimiento/remates_antes_despues.cjs [100] [500]     (solo contra una copia _prueba; deja los remates hechos en las sedes 23 a 28)
//
// Cada tamaño usa dos sedes sin contratos: en una se hace con «Con Restricción» y «Retirar Vencidos», en la otra con el Centro de Remates.
// Son los mismos contratos sintéticos (un artículo; de cinco meses y medio para el proceso de siempre y de cuatro y medio para el Centro, porque cada uno pide un plazo distinto) y la misma tarea: uno de cada diez se aplaza hasta fin de mes y el resto se
// remata. «Espera» es lo que tarda el programa; no incluye el tiempo de leer o decidir de una persona, que no se puede medir aquí.
const L = require('../Interfaz/laboratorio.cjs');
const tamanos = process.argv.slice(2).map(Number).filter(Boolean);
const SEDES = [
    [23, 25],
    [26, 27],
];
const fecha = (d) => d.toISOString().slice(0, 10);
const hoy = L.sql('SELECT current_date');

const sembrar = (sede, cuantos, desde, edad) => {
    // Lo que quedó de una medición anterior se archiva; cualquier otro contrato vivo detiene la prueba
    L.sql(`UPDATE dipei.compra SET fk_estado_compra = 2, compra_obser = 'MEDICION ANTERIOR' WHERE fk_negocio = ${sede} AND compra_obser LIKE 'MEDICION%'`);
    L.sql(`UPDATE dipei.remate_lote SET lote_estado = 'C' WHERE fk_negocio = ${sede} AND lote_estado = 'A'`);
    if (Number(L.sql(`SELECT count(*) FROM dipei.compra WHERE fk_negocio = ${sede} AND fk_estado_compra IN (1, 8)`))) throw new Error('La sede ' + sede + ' tiene otros contratos');
    L.sql(`WITH c AS (INSERT INTO dipei.compra (fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_compra, compra_sobre, compra_fechaco, compra_plazo, compra_fecvenci, compra_feculpago, compra_valorico,
            compra_valactual, compra_valpro, compra_valabon, compra_valsal, compra_obser, compra_fechaorig, compra_tipo, fk_tipo_compra, fk_estado_compra)
        SELECT ${sede}, 101, (SELECT max(fk_avaluador) FROM dipei.compra), (SELECT max(persona_id) FROM dipei.persona), ${desde} + n, 0.05, f, 4, dipei.fn_vencimiento(f, 4), f, 100000, 100000, 0, 0, 0, 'MEDICION REMATES', f, 'C', 1, 1
        FROM generate_series(1, ${cuantos}) n, (SELECT (current_date - interval '${edad}')::date AS f) x RETURNING compra_id)
        INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_valsal, deco_valor_min_admin)
        SELECT 1, compra_id, (SELECT min(subgrupo_id) FROM dipei.subgrupo WHERE fk_grupo IS NOT NULL), 'ARTICULO DE MEDICION', 2, 100000, 100000, 100000, 100000 FROM c`);
    return Array.from({ length: Math.round(cuantos / 10) }, (_, i) => desde + 1 + i * 10);
};

/** Cuenta lo que hace la persona y cronometra lo que hace el programa. */
function persona(p) {
    const n = { clics: 0, datos: 0, pantallas: 0, espera: 0 };
    const medir = async (accion, listo) => {
        const t = Date.now();
        await accion();
        if (listo) await listo();
        n.espera += Date.now() - t;
    };
    return {
        n,
        abrir: (ruta, listo) => (n.pantallas++, medir(() => p.goto(L.B + ruta), listo)),
        clic: (q, listo) => (n.clics++, medir(() => p.locator(q).first().click(), listo)),
        escribir: (q, v) => (n.datos++, p.fill(q, v)),
        elegir: (q, v) => (n.datos++, p.selectOption(q, v)),
        aviso: async () => {
            await p.waitForSelector('.swal-overlay--show-modal .swal-button');
            n.clics++;
            await p.locator('.swal-overlay--show-modal .swal-button--confirm').click();
            await p.waitForSelector('.swal-overlay--show-modal', { state: 'hidden' });
        },
    };
}
const finDeMes = fecha(new Date(Date.UTC(+hoy.slice(0, 4), +hoy.slice(5, 7), 0)));

async function deSiempre(sede, excepciones) {
    const { b, p } = await entrar(sede);
    const u = persona(p);
    const tabla = () => p.waitForFunction(() => document.querySelectorAll('#tblVencidos .remate-sel').length > 0);
    const resumen = (t) => p.waitForFunction((x) => document.getElementById('remateResumen').textContent.includes(x), t);
    await u.abrir('compras_vencidas_restriccion');
    await u.clic('label:has(#todos)');
    await u.clic('#btnComprasRemate', () => p.waitForSelector('.swal-overlay--show-modal .swal-button', { timeout: 60000 }));
    await u.aviso();
    await u.abrir('retirar_vencidos', tabla);
    await u.clic('[data-seleccion=ninguno]'); // la tabla abre con todo marcado
    for (const e of excepciones) {
        await u.escribir('#tblVencidos_filter input', String(e));
        await u.clic('#tblVencidos .remate-sel');
    }
    await u.clic('.btnRemateDecidir[data-decision=APLAZAR]', () => p.waitForSelector('#remateMotivo'));
    if (await p.locator('#remateConcepto').count()) await u.elegir('#remateConcepto', { index: 1 });
    await u.escribir('#remateFecha', finDeMes);
    await u.clic('.swal-button--guardar', () => p.waitForSelector('.swal-title:has-text("Hecho")'));
    await u.aviso();
    await resumen('Aplazados: ' + excepciones.length);
    await u.escribir('#tblVencidos_filter input', '');
    await u.clic('[data-seleccion=PENDIENTE]');
    await u.clic('.btnRemateDecidir[data-decision=SI]', () => p.waitForSelector('#remateMotivo'));
    await u.clic('.swal-button--guardar', () => p.waitForSelector('.swal-title:has-text("Hecho")', { timeout: 60000 }));
    await u.aviso();
    await resumen('Pendientes: 0');
    await u.clic('[data-seleccion=SI]');
    await u.clic('#btnRetirarVencidos', () => p.waitForSelector('.swal-button--danger, .swal-button--confirm'));
    await u.clic('.swal-overlay--show-modal .swal-button--confirm', () => p.waitForSelector('#remateConfirmarTexto'));
    await u.escribir('#remateConfirmarTexto', 'RETIRAR');
    await u.clic('.swal-overlay--show-modal .swal-button--confirm', () => p.waitForResponse(/remate_retirar/, { timeout: 60000 }));
    await p.waitForTimeout(300);
    await b.close();
    return u.n;
}
async function centro(sede, excepciones) {
    const { b, p } = await entrar(sede);
    const u = persona(p);
    await u.abrir('centro_remates');
    await u.clic('#rmPreparar', () => p.waitForSelector('.swal-overlay--show-modal .swal-button'));
    await u.aviso();
    for (const e of excepciones) {
        await u.escribir('#rmBuscar', String(e));
        await p.press('#rmBuscar', 'Enter'); // escribir y Enter se cuenta como un dato
    }
    await u.clic('#rmAplazarVarios', () => p.waitForSelector('#rmVAplazar[open]'));
    await u.clic('input[value=AP10]');
    await u.clic('#rmAGuardar', () => p.waitForSelector('#rmVAplazar', { state: 'hidden' }));
    await u.escribir('#rmBuscar', '');
    await p.waitForTimeout(400);
    await u.clic('#rmElegibles');
    await u.clic('#rmConfirmar', () => p.waitForSelector('#rmVResumen[open]'));
    await u.clic('#rmRSeguro');
    await u.clic('#rmRConfirmar', () => p.waitForURL(/remates_acta/, { timeout: 60000 }));
    u.n.pantallas++;
    await b.close();
    return u.n;
}
async function entrar(sede) {
    L.sql(`UPDATE dipei.usuario SET fk_negocio_id = ${sede} WHERE usuario_usuario = 'prueba.admin'`);
    const s = await L.abrir({ alto: 768 });
    s.p.setDefaultTimeout(20000);
    return s;
}

(async () => {
    const sedeAntes = L.sql("SELECT fk_negocio_id FROM dipei.usuario WHERE usuario_usuario = 'prueba.admin'");
    const filas = [];
    try {
        for (const cuantos of tamanos.length ? tamanos : [100, 500]) {
            const [vieja, nueva] = SEDES[cuantos > 100 ? 1 : 0];
            for (const [nombre, sede, hacer, edad] of [
                ['de siempre', vieja, deSiempre, '5 months 15 days'],
                ['centro', nueva, centro, '4 months 15 days'],
            ]) {
                const excepciones = sembrar(sede, cuantos, Number(L.sql('SELECT max(compra_compra) FROM dipei.compra WHERE compra_compra < 2000000000')), edad);
                const n = await hacer(sede, excepciones);
                const [rematados, vigentes] = L.sql(`SELECT count(*) FILTER (WHERE fk_estado_compra = 2), count(*) FILTER (WHERE fk_estado_compra IN (1, 8)) FROM dipei.compra WHERE fk_negocio = ${sede} AND compra_obser LIKE 'MEDICION REMATES%'`).split('|');
                filas.push({ contratos: cuantos, proceso: nombre, clics: n.clics, datos: n.datos, pantallas: n.pantallas, 'espera (s)': +(n.espera / 1000).toFixed(1), rematados: +rematados, aplazados: +vigentes });
                console.log(JSON.stringify(filas.at(-1)));
            }
        }
    } finally {
        L.sql(`UPDATE dipei.usuario SET fk_negocio_id = ${sedeAntes} WHERE usuario_usuario = 'prueba.admin'`);
    }
    console.table(filas);
})().catch((e) => {
    console.log('FALLA ' + e.message.slice(0, 600));
    process.exit(1);
});
