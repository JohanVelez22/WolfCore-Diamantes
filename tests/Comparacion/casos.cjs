/**
 * WCD-QA-006: operaciones que se repiten en los dos programas. Los contratos y artículos se escogen de la copia con consultas, así que sirven en
 * cualquier copia de la base. Cada caso: { grupo, nombre, hace, datos(ctx) , sabida? }. `sabida` nombra la regla por la que el resultado cambia a
 * propósito (conocidas.cjs) y los campos en que se admite: se ejecuta igual y se informa aparte, sin contarla como descuadre.
 */
const { LADOS, filas } = require('./entorno.cjs');
const { CONOCIDAS } = require('./conocidas.cjs');
const uno = (q) => filas(LADOS[0], q)[0];
const usados = new Set([0]);
const CLIENTE = 99018000000 + (Date.now() % 900000);
let sede, hoy;
const iniciar = (usuario) => {
    ({ sede, hoy } = uno(`select fk_negocio_id sede, current_date::text hoy from dipei.usuario where usuario_usuario='${usuario}'`));
    return { sede, hoy };
};
/** Un contrato vigente de la sede que cumpla la condición y que ninguna otra operación haya tocado. */
const contrato = (tipo, donde = 'true', orden = 'compra_id desc') => {
    const c = uno(`select compra_id id, compra_compra numero, compra_valactual::int valor, persona_id, persona_cedula cedula, l.* from dipei.compra c join dipei.persona on persona_id=c.fk_persona,
        lateral (select (date_part('year',age(current_date,compra_fechaco))*12+date_part('month',age(current_date,compra_fechaco))+(date_part('day',age(current_date,compra_fechaco))>0)::int)::int
                 - floor(coalesce(compra_valpro,0)/nullif(compra_valactual*compra_sobre,0))::int as debe, coalesce(compra_valpro,0)::int pagado) l
        where c.fk_negocio=${sede} and fk_tipo_compra=${tipo} and fk_estado_compra=1 and compra_estado and compra_fechaco>'2025-01-01' and compra_id not in (${[...usados].join()})
          and (select count(*) from dipei.compra x where x.fk_negocio=c.fk_negocio and x.fk_tipo_compra=c.fk_tipo_compra and x.compra_compra=c.compra_compra)=1 and (${donde}) order by ${orden} limit 1`);
    if (!c) throw new Error('SIN DATOS: no hay contrato que cumpla ' + donde);
    usados.add(c.id);
    return c;
};
const pareja = (tipo, donde) => {
    const a = contrato(tipo, `${donde} and exists (select 1 from dipei.compra y where y.fk_persona=c.fk_persona and y.compra_id<>c.compra_id and y.fk_negocio=c.fk_negocio and y.fk_tipo_compra=${tipo} and y.fk_estado_compra=1 and y.compra_estado and y.compra_fechaco>'2025-01-01' and y.compra_id not in (${[...usados].join()}))`);
    return [a, contrato(tipo, `c.fk_persona=${a.persona_id}`)];
};
const articulo = (tipo, donde = 'true') => {
    const c = uno(`select compra_id id, compra_compra numero, compra_valactual::int valor, compra_valsal::int venta, coalesce((select sum(coalesce(nullif(deco_valor_min_admin,0),deco_valminven)) from dipei.deco where fk_compra=compra_id and deco_estado),0)::int minimo
        from dipei.compra c where fk_negocio=${sede} and fk_tipo_compra=${tipo} and fk_estado_compra=3 and compra_estado and compra_valsal>compra_valactual and compra_id not in (${[...usados].join()})
          and (select count(*) from dipei.compra x where x.fk_negocio=c.fk_negocio and x.fk_tipo_compra=c.fk_tipo_compra and x.compra_compra=c.compra_compra)=1 and (${donde}) order by compra_id desc limit 1`);
    if (!c) throw new Error('SIN DATOS: no hay artículo que cumpla ' + donde);
    usados.add(c.id);
    return c;
};
const dia = (n) => uno(`select (current_date + ${n})::text d`).d;
const oro = (detalle, valor, peso = 5) => ({ grupo: 3, subgrupo: 47, detalle, peso, oro: peso, valor });
const ultimo = (tabla, campo, donde) => uno(`select ${campo} n from dipei.${tabla} where fk_negocio=${sede} and ${donde} order by ${tabla}_id desc limit 1`).n;
const caja = (tipo) => uno(`select cod_numero n from dipei.caja where fk_negocio=${sede} and fk_caja_tipo=${tipo} order by caja_id desc limit 1`).n;
const resolucion = (t) => uno(`select max(resolucion_id) r from dipei.resolucion where fk_negocio=${sede} and resolucion_estado and resolucion_tipo='${t}'`).r;
const V = CONOCIDAS;

const casos = [];
const caso = (grupo, nombre, hace, datos, sabida) => casos.push({ grupo, nombre, hace, datos, sabida });

// ---- Contratos
caso('contratos', 'menor, un artículo, cliente nuevo, 10 %', 'contrato', () => ({ cedula: CLIENTE, articulos: [oro('CADENA', 500000)], plazo: 4, porcentaje: 10 }));
caso('contratos', 'menor, tres artículos, cliente conocido, 5 %', 'contrato', () => ({ cedula: contrato(1).cedula, articulos: [oro('CADENA', 300000), oro('ANILLO', 251000, 3), { grupo: 1, subgrupo: 9, detalle: 'TELEVISOR', valor: 149999 }], plazo: 4, porcentaje: 5 }));
caso('contratos', 'menor, fecha de ayer, un mes, 7 %', 'contrato', () => ({ cedula: CLIENTE, fecha: dia(-1), articulos: [oro('PULSERA', 333333)], plazo: 1, porcentaje: 7 }));
caso('contratos', 'menor que vence en domingo', 'contrato', () => ({ cedula: CLIENTE, fecha: uno(`select max(d)::date::text d from generate_series(current_date-3,current_date,'1 day') d where extract(dow from d + interval '1 month')=0`).d || dia(0), articulos: [oro('ARETES', 80000)], plazo: 1, porcentaje: 10 }), V.contrato);
caso('contratos', 'mayor, dos artículos', 'contrato', () => ({ tipo: 'mayor', cedula: CLIENTE, articulos: [oro('LOTE', 5000000, 40), oro('LOTE DOS', 2500000, 20)], plazo: 4, porcentaje: 4 }));
caso('contratos', 'vehículo', 'contrato', () => ({ tipo: 'vehiculo', cedula: CLIENTE, valor: 3000000, plazo: 4, porcentaje: 5 }));
// ---- Renovaciones
for (const t of [4, 5, 7, 10]) caso('renovaciones', `un mes al ${t} %`, 'renovacion', () => ({ contratos: [{ ...contrato(1, `compra_sobre=${t / 100} and debe>=1`), meses: 1 }] }), V.contrato);
caso('renovaciones', 'todos los meses que debe', 'renovacion', () => { const c = contrato(1, 'debe>=3'); return { contratos: [{ ...c, meses: c.debe }] }; }, V.contrato);
caso('renovaciones', 'contrato con renovaciones anteriores', 'renovacion', () => ({ contratos: [{ ...contrato(1, 'debe>=2 and pagado>0'), meses: 2 }] }), V.contrato);
caso('renovaciones', 'dos contratos del mismo cliente en una factura', 'renovacion', () => ({ contratos: pareja(1, 'debe>=1').map((c) => ({ ...c, meses: Math.max(1, Math.min(2, c.debe)) })) }), V.contrato);
caso('renovaciones', 'hecho el 29, 30 o 31', 'renovacion', () => ({ contratos: [{ ...contrato(1, 'debe>=1 and extract(day from compra_fechaco)>=29'), meses: 1 }] }), V.contrato);
caso('renovaciones', 'valor que no es redondo', 'renovacion', () => ({ contratos: [{ ...contrato(1, 'debe>=1 and mod(compra_valactual,10000)<>0'), meses: 1 }] }), V.contrato);
caso('renovaciones', 'fecha de ayer', 'renovacion', () => ({ fecha: dia(-1), contratos: [{ ...contrato(1, 'debe>=2'), meses: 1 }] }), V.contrato);
caso('renovaciones', 'mayor', 'renovacion', () => ({ tipo: 'mayor', contratos: [{ ...contrato(3, 'debe>=1'), meses: 1 }] }), V.contrato);
caso('renovaciones', 'vehículo', 'renovacion', () => ({ tipo: 'vehiculo', contratos: [{ ...contrato(4, 'debe>=1'), meses: 1 }] }), V.contrato);
// ---- Retroventas
caso('retroventas', 'debe varios meses', 'retroventa', () => ({ contratos: [contrato(1, 'debe>=3')] }));
caso('retroventas', 'con descuento', 'retroventa', () => { const c = contrato(1, 'debe>=2 and compra_valactual>=200000'); return { contratos: [{ ...c, descuento: 5000 }] }; });
caso('retroventas', 'al día, sin sobrecosto', 'retroventa', () => ({ contratos: [contrato(1, 'debe=0 and pagado>0')] }));
caso('retroventas', 'con renovaciones anteriores', 'retroventa', () => ({ contratos: [contrato(1, 'debe>=1 and pagado>0')] }));
caso('retroventas', 'dos contratos del mismo cliente', 'retroventa', () => ({ contratos: pareja(1, 'debe>=1') }));
caso('retroventas', 'valor que no es redondo', 'retroventa', () => ({ contratos: [contrato(1, 'debe>=1 and mod(compra_valactual,10000)<>0')] }));
caso('retroventas', 'mayor', 'retroventa', () => ({ tipo: 'mayor', contratos: [contrato(3, 'debe>=1')] }));
caso('retroventas', 'vehículo', 'retroventa', () => ({ tipo: 'vehiculo', contratos: [contrato(4)] }));
// ---- Almacén
caso('almacen', 'compra directa, un artículo', 'almacen', () => ({ articulos: [{ ...oro('ANILLO ALMACEN', 200000), minimo: 350000 }] }));
caso('almacen', 'compra directa, dos artículos', 'almacen', () => ({ articulos: [{ ...oro('CADENA ALMACEN', 200000), minimo: 350000 }, { ...oro('PULSERA ALMACEN', 123456), minimo: 234567 }] }));
caso('almacen', 'compra directa mayor', 'almacen', () => ({ tipo: 'mayor', articulos: [{ ...oro('LOTE ALMACEN', 2000000, 20), minimo: 2500000 }] }));
// ---- Ventas
caso('ventas', 'un artículo por su valor', 'venta', () => { const c = articulo(2, 'compra_valsal>=100000'); return { cedula: CLIENTE, compras: [{ ...c, valor: Math.max(c.venta, c.minimo) }] }; }, V.pago);
caso('ventas', 'un artículo por más de su valor', 'venta', () => { const c = articulo(2); return { cedula: contrato(1).cedula, compras: [{ ...c, valor: Math.max(c.venta, c.minimo) + 33333 }] }; }, V.pago);
caso('ventas', 'dos artículos en una factura', 'venta', () => ({ cedula: CLIENTE, compras: [articulo(2), articulo(2)].map((c) => ({ ...c, valor: Math.max(c.venta, c.minimo) })) }), V.pago);
caso('ventas', 'por debajo del mínimo (los dos la rechazan)', 'venta', () => { const c = articulo(2, 'compra_valsal>compra_valactual*1.5'); return { cedula: CLIENTE, compras: [{ ...c, valor: Math.round(c.valor * 1.25) }] }; });
caso('ventas', 'mayor', 'venta', () => { const c = articulo(5); return { tipo: 'mayor', cedula: CLIENTE, compras: [{ ...c, valor: Math.max(c.venta, c.minimo) }] }; }, V.pago);
// ---- Separados
let sep, sep2, sep3;
caso('separados', 'separar con abono inicial', 'separado', () => { sep = articulo(2, 'compra_valsal>=100000'); sep.v = Math.max(sep.venta, sep.minimo) + 1000; return { numero: sep.numero, cedula: CLIENTE, valor: sep.v, abono: 30000, limite: dia(30) }; });
caso('separados', 'abonar', 'abono', () => ({ numero: sep.numero, valor: 20000 }));
caso('separados', 'abono que completa el valor', 'abono', () => ({ numero: sep.numero, valor: sep.v - 50000 }));
caso('separados', 'separar otro', 'separado', () => { sep2 = articulo(2, 'compra_valsal>=100000'); return { numero: sep2.numero, cedula: CLIENTE, valor: Math.max(sep2.venta, sep2.minimo) + 1000, abono: 30000, limite: dia(30) }; });
caso('separados', 'cancelarlo a pedido del cliente', 'cancelarSeparado', () => ({ numero: sep2.numero, quien: 1 }));
caso('separados', 'separar un tercero', 'separado', () => { sep3 = articulo(2, 'compra_valsal>=100000'); return { numero: sep3.numero, cedula: CLIENTE, valor: Math.max(sep3.venta, sep3.minimo) + 1000, abono: 30000, limite: dia(30) }; });
caso('separados', 'cancelarlo por el negocio', 'cancelarSeparado', () => ({ numero: sep3.numero, quien: 2 }));
// ---- Caja
caso('caja', 'ingreso', 'movimiento', () => ({ clase: 'ingresos', cedula: CLIENTE, concepto: 3, valor: 45000 }));
caso('caja', 'egreso', 'movimiento', () => ({ clase: 'egresos', cedula: CLIENTE, concepto: 18, valor: 12500 }));
caso('caja', 'ingreso M', 'movimiento', () => ({ clase: 'movimientos_m', tipo: 1, cedula: CLIENTE, concepto: 3, valor: 700000 }));
caso('caja', 'egreso M', 'movimiento', () => ({ clase: 'movimientos_m', tipo: -1, cedula: CLIENTE, concepto: 14, valor: 350000 }));
// ---- Anulaciones: de lo que se acaba de hacer
const hacerYAnular = (nombre, hace, datos, tipo, codigo, sabida) => {
    caso('anulaciones', `hacer ${nombre}`, hace, datos, sabida);
    caso('anulaciones', `anular ${nombre}`, 'anular', () => ({ clase: 'compra', tipo, numero: caja(codigo) }));
};
caso('anulaciones', 'contrato con renovación o retiro (los dos lo rechazan)', 'anular', () => ({ clase: 'compra', tipo: 1, numero: contrato(1, 'pagado>0').numero }));
hacerYAnular('un contrato menor', 'contrato', () => ({ cedula: CLIENTE, articulos: [oro('ANULAR', 90000)], plazo: 4, porcentaje: 10 }), 1, 12, V.contrato);
hacerYAnular('un contrato mayor', 'contrato', () => ({ tipo: 'mayor', cedula: CLIENTE, articulos: [oro('ANULAR', 1900000, 20)], plazo: 4, porcentaje: 4 }), 3, 13, V.contrato);
hacerYAnular('un contrato de vehículo', 'contrato', () => ({ tipo: 'vehiculo', cedula: CLIENTE, valor: 1000000, plazo: 4, porcentaje: 5 }), 4, 14, V.contrato);
hacerYAnular('una compra de almacén', 'almacen', () => ({ articulos: [{ ...oro('ANULAR', 70000), minimo: 90000 }] }), 2, 4);
caso('anulaciones', 'renovación menor', 'anular', () => ({ clase: 'renovacion', tipo: 1, numero: caja(15), resolucion: resolucion('S') }), V.contrato);
caso('anulaciones', 'renovación mayor', 'anular', () => ({ clase: 'renovacion', tipo: 3, numero: caja(16) }), V.contrato);
caso('anulaciones', 'retroventa menor', 'anular', () => ({ clase: 'retroventa', tipo: 1, numero: caja(19), resolucion: resolucion('S') }));
caso('anulaciones', 'retroventa mayor', 'anular', () => ({ clase: 'retroventa', tipo: 3, numero: caja(20) }));
caso('anulaciones', 'venta', 'anular', () => ({ clase: 'venta', tipo: 2, numero: ultimo('factura', 'factura_factura', "fk_tipo_compra=2 and factura_estado"), resolucion: resolucion('V') }));
caso('anulaciones', 'ingreso', 'anular', () => ({ clase: 'movimiento', tipo: 1, numero: ultimo('movimiento', 'movimiento_numero', 'fk_tipo_compra=1 and fk_movimiento_tipo=3') }));
caso('anulaciones', 'egreso', 'anular', () => ({ clase: 'movimiento', tipo: 2, numero: ultimo('movimiento', 'movimiento_numero', 'fk_tipo_compra=1 and fk_movimiento_tipo=18') }));
// ---- Un día de trabajo de la sede: los contratos, las compras y los movimientos de caja que de verdad se hicieron ese día, con sus artículos y
// valores, y otras tantas renovaciones y retroventas de contratos que deben. DIA=2026-12-17 escoge el día; si no, el último completo
const diaReal = () => {
    const hecho = process.env.DIA || uno(`select caja_fecha::date::text d from dipei.caja where fk_negocio=${sede} and caja_fecha<current_date and caja_activa group by 1 having count(*)>=20 order by 1 desc limit 1`).d;
    const lista = [];
    const agregar = (nombre, hace, datos, sabida) => lista.push({ grupo: 'dia', nombre: `${hecho}, ${nombre}`, hace, datos, sabida });
    const NOMBRE = { 1: 'menor', 3: 'mayor', 2: 'menor', 5: 'mayor' };
    for (const c of filas(LADOS[0], `select compra_id id, compra_compra numero, fk_tipo_compra tipo, persona_cedula cedula, compra_plazo plazo, round(compra_sobre*100) porcentaje,
        (select json_agg(json_build_object('grupo',fk_grupo,'subgrupo',fk_subgrupo,'detalle',trim(deco_descrip),'peso',deco_peso,'oro',deco_peso_oro,'valor',deco_valor::int,'minimo',coalesce(nullif(deco_valor_min_admin,0),deco_valminven)::int) order by deco_conse) from dipei.deco join dipei.subgrupo on subgrupo_id=fk_subgrupo where fk_compra=compra_id and deco_estado) articulos
        from dipei.compra left join dipei.persona on persona_id=fk_persona where fk_negocio=${sede} and compra_fechaco='${hecho}' and fk_tipo_compra in (1,2,3,5) and compra_estado and fk_compra_origen is null order by compra_id`)) {
        const articulos = c.articulos.map((a) => Object.fromEntries(Object.entries(a).filter(([k, v]) => v !== null && (k !== 'minimo' || c.tipo % 3 === 2))));
        if (c.tipo % 3 === 2) agregar(`compra de almacén ${c.numero}`, 'almacen', () => ({ tipo: NOMBRE[c.tipo], articulos }));
        else agregar(`contrato ${c.numero}`, 'contrato', () => ({ tipo: NOMBRE[c.tipo], cedula: c.cedula, articulos, plazo: c.plazo, porcentaje: c.porcentaje }), V.contrato);
    }
    for (const m of filas(LADOS[0], `select m.fk_movimiento_tipo concepto, movimiento_descripcion obs, persona_cedula cedula, (caja_ingreso+caja_egreso)::int valor, fk_caja_tipo tipo from dipei.movimiento m join dipei.caja k on m.fk_caja=k.caja_id left join dipei.persona on persona_id=m.fk_persona where m.fk_negocio=${sede} and k.caja_fecha='${hecho}' and k.caja_activa and fk_caja_tipo in (8,9,10,11) order by m.movimiento_id`))
        agregar(`${m.tipo < 10 ? 'egreso' : 'ingreso'} de ${m.valor}`, 'movimiento', () => ({ clase: { 8: 'egresos', 9: 'movimientos_m', 10: 'ingresos', 11: 'movimientos_m' }[m.tipo], ...(m.tipo % 2 ? { tipo: m.tipo === 9 ? -1 : 1 } : {}), cedula: m.cedula || CLIENTE, concepto: m.concepto, valor: m.valor, obs: m.obs }));
    const cuantos = Object.fromEntries(filas(LADOS[0], `select fk_caja_tipo t, count(*)::int n from dipei.caja where fk_negocio=${sede} and caja_fecha='${hecho}' and caja_activa group by 1`).map((r) => [r.t, r.n]));
    for (let i = 1; i <= (cuantos[15] || 0); i++) agregar(`renovación ${i} de ${cuantos[15]}`, 'renovacion', () => { const c = contrato(1, 'debe>=1', 'md5(compra_id::text)'); return { contratos: [{ ...c, meses: Math.ceil(c.debe / 2) }] }; }, V.contrato);
    for (let i = 1; i <= (cuantos[19] || 0); i++) agregar(`retroventa ${i} de ${cuantos[19]}`, 'retroventa', () => ({ contratos: [contrato(1, 'true', 'md5(compra_id::text)')] }));
    return lista;
};
// ---- Reglas en las que los dos programas hacen algo distinto a propósito. Van al final: desde aquí los consecutivos y la caja ya no coinciden
caso('reglas', 'retroventa de vehículo', 'retroventa', () => ({ tipo: 'vehiculo', contratos: [contrato(4)] }));
caso('reglas', 'anular la retroventa de vehículo', 'anular', () => ({ clase: 'retroventa', tipo: 4, numero: caja(21) }), V.vehiculo);
caso('reglas', 'más meses de los que debe', 'renovacion', () => { const c = contrato(1, 'debe=1'); return { contratos: [{ ...c, meses: 3 }] }; }, V.tope);
caso('reglas', 'abono a capital', 'retroventa', () => { const c = contrato(1, 'debe=0 and compra_valactual>=300000'); return { contratos: [{ ...c, abono: 100000 }] }; }, V.abono);
module.exports = { casos, diaReal, iniciar };
