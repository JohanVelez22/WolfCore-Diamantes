/**
 * WCD-QA-007: pide las mismas consultas e informes a los dos programas y compara las cifras, fila por fila. Solo lee (los archivos planos se
 * generan en public/planos de cada programa).
 *
 *   node tests/Comparacion/consultas.cjs                       todo
 *   node tests/Comparacion/consultas.cjs contratos caja        solo esos grupos
 *   CONTRATOS=500                                              cuántos contratos de cada tipo se consultan (100)
 *   INFORME=/ruta/informe.md                                   deja el detalle en un archivo (no versionarlo: lleva datos de la copia)
 *
 * Sirve con las copias recién creadas y también después de lado_a_lado.cjs, sin el grupo "reglas".
 */
const { env, LADOS, filas } = require('./entorno.cjs');
const { abrir, limpio } = require('./pantallas.cjs');
const { iniciar } = require('./casos.cjs');
const { CONOCIDAS_CONSULTAS } = require('./conocidas.cjs');
const fs = require('fs');

/** Pide una dirección con la sesión abierta, como la pantalla: las peticiones AJAX llevan la protección que ponga cada programa. */
const pedir = (s, ruta, datos, metodo = 'POST') =>
    s.p.evaluate(([ruta, datos, metodo]) => new Promise((ok) => {
        $.ajax({ url: base_url() + ruta, type: metodo, data: datos, dataType: 'text' }).always((a, estado, b) => ok(estado === 'success' ? { texto: a } : { texto: a.responseText || '', falla: a.status }));
    }), [ruta, datos, metodo]);
/** Filas de las tablas (o los renglones, si no hay tablas) de una página, sin menú, guiones ni formularios. */
const leer = (s, html) =>
    s.p.evaluate((html) => {
        // Las consultas AJAX responden JSON: una fila por registro
        if (/^\s*[[{]/.test(html)) return [].concat(JSON.parse(html)).map((f) => Object.keys(f).sort().map((k) => `${k}: ${f[k] ?? ''}`).join(' | '));
        const d = new DOMParser().parseFromString(html, 'text/html');
        d.querySelectorAll('script,style,nav,header,footer,aside,.modal,dialog,select,noscript,button,svg,template').forEach((e) => e.remove());
        const cuerpo = d.querySelector('.content-wrapper, main') || d.body;
        d.querySelectorAll('br').forEach((e) => e.replaceWith('\n'));
        const t = (e) => e.textContent.replace(/[\s\u00a0]+/g, ' ').trim();
        const filas = [...cuerpo.querySelectorAll('tr')].filter((f) => !f.querySelector('table') && f.querySelector('td')).map((f) => [...f.children].map(t).filter((x) => x !== '').join(' | '));
        const renglones = cuerpo.textContent.split('\n').map((x) => x.replace(/[\s\u00a0]+/g, ' ').trim());
        return (filas.length ? filas : renglones).filter((x) => x && x !== 'Resultado del informe por usuario');
    }, html);
/** 1.234.567 · $1,234,567 · 1234567.00 son la misma cifra: se compara el valor, no los separadores. */
const cifras = (t) => t.replace(/\$\s*/g, '').replace(/(\d)[.,](?=\d{3}(?!\d))/g, '$1').replace(/(\d)[.,]0{1,2}(?!\d)/g, '$1').replace(/(\d),(\d)/g, '$1.$2').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
/**
 * Lo que se compara de una fila: sus textos y cifras, sin las celdas en cero (el original las deja vacías) ni lo que el nuevo agregó: la columna
 * del medio de pago («Efectivo», «Banco»), que el original no muestra, y los rótulos que cambiaron de redacción.
 */
const ROTULOS = [[/^total migrados:/, 'total mi:'], [/^migrados:/, 'total mi:'], [/^factura inical:/, 'factura inicial:'], [/^doc. equi. a factura no./, 'doc. equiv. a factura no.']];
const clave = (f) => cifras(f).split(' | ').map((c) => ROTULOS.reduce((x, [de, a]) => x.replace(de, a), c.trim())).filter((c) => c && c !== '0' && c !== '-' && !/^(efectivo|banco|mixto)$/.test(c)).join(' | ');
/** Filas que están en uno y no en el otro, contando repetidas. */
const faltantes = (a, b) => {
    const n = new Map();
    for (const x of b) n.set(clave(x), (n.get(clave(x)) || 0) + 1);
    return a.filter((x) => { const k = clave(x), c = n.get(k) || 0; if (c) n.set(k, c - 1); return k && !c; });
};
/** Diferencias entre dos listados. Dos filas iguales salvo una fecha de 1 a 4 días después en el nuevo son el mismo contrato con otro vencimiento. */
const FECHA = /\b(?:20)?(\d\d)-(\d\d)-(\d\d)\b/g;
const diferencias = (a, b) => {
    const solo = [faltantes(a, b), faltantes(b, a)];
    const dias = (f) => [...f.matchAll(FECHA)].map((m) => Date.UTC(2000 + +m[1], m[2] - 1, m[3]) / 864e5);
    const vence = [];
    solo[0] = solo[0].filter((x) => {
        const i = solo[1].findIndex((y) => clave(x.replace(FECHA, 'F')) === clave(y.replace(FECHA, 'F')) && dias(x).every((d, n) => dias(y)[n] - d >= 0 && dias(y)[n] - d <= 4));
        if (i < 0) return true;
        vence.push(`solo cambia el vencimiento: original ${x}, nuevo ${solo[1].splice(i, 1)[0]}`);
        return false;
    });
    return [...solo[0].map((x) => `solo en el original: ${x}`), ...solo[1].map((x) => `solo en el nuevo: ${x}`), ...vence];
};

(async () => {
    const grupos = process.argv.slice(2);
    const { sede, hoy } = iniciar(env.USUARIO);
    const uno = (q) => filas(LADOS[0], q)[0];
    const S = await Promise.all(LADOS.map((l) => abrir(l, env)));
    const cuenta = { igual: 0, sabida: 0, distinto: 0 };
    const informe = [`# Consultas e informes, sede ${sede}, ${hoy}`, ''];
    const quiere = (g) => !grupos.length || grupos.includes(g);
    const anotar = (nombre, todas, detalle = '') => {
        const regla = (d) => CONOCIDAS_CONSULTAS.find((c) => c.es.test(`${nombre} · ${d}`) && (!c.si || todas.some((x) => c.si.test(x))))?.regla;
        const dif = todas.filter((d) => !regla(d)),
            sabidas = [...new Set(todas.map(regla).filter(Boolean))].map((r) => `${r}: ${todas.filter((d) => regla(d) === r).length} datos`);
        const estado = dif.length ? 'distinto' : sabidas.length ? 'sabida' : 'igual';
        cuenta[estado]++;
        console.log(`${estado.toUpperCase().padEnd(9)} ${[nombre, detalle, ...sabidas].filter(Boolean).join(' · ')}${dif.length ? '\n    ' + dif.slice(0, 8).map((x) => x.slice(0, 300)).join('\n    ') + (dif.length > 8 ? `\n    … y ${dif.length - 8} más` : '') : ''}`);
        informe.push(`## ${estado.toUpperCase()}: ${nombre}`, '', detalle, '', ...todas.map((x) => `* ${x}`), '');
    };
    const tabla = async (nombre, ruta, datos, metodo = 'POST') => {
        const r = await Promise.all(S.map((s) => pedir(s, ruta, datos, metodo)));
        const [a, b] = await Promise.all(S.map((s, i) => leer(s, r[i].texto)));
        const dif = diferencias(a, b);
        r.forEach((x, i) => x.falla && dif.unshift(`${LADOS[i].nombre} respondió ${x.falla}`));
        anotar(nombre, dif, `${a.length} filas`);
    };
    const { desde } = uno(`select (max(caja_fecha) - 25)::date::text desde from dipei.caja where fk_negocio=${sede} and caja_fecha<=current_date`);
    const { dia: ultimo } = uno(`select caja_fecha::date::text dia from dipei.caja where fk_negocio=${sede} and caja_fecha<current_date group by 1 having count(*)>20 order by 1 desc limit 1`);

    if (quiere('contratos')) {
        const cuantos = +(process.env.CONTRATOS || 100);
        const campos = [['consultarCompras', 'lo que debe, retroventa, vencimiento y estado'], ...[['consultarDetallesCompra', 'artículos'], ['consultarRenovacionesCompra', 'renovaciones'], ['consultarRetirosCompra', 'retiros'], ['consultarSeparadosCompra', 'separados']].map(([f, q]) => ['compras/C_ConsultaCompras/' + f, q])];
        for (const [tipo, nombre] of [[1, 'menores'], [3, 'mayores'], [4, 'de vehículos'], [2, 'de almacén'], [5, 'de almacén mayores']]) {
            // La mitad vigentes y la mitad en cualquier estado, repartidos en el tiempo
            const lista = filas(LADOS[0], `(select compra_id id, compra_compra numero, fk_estado_compra estado from dipei.compra where fk_negocio=${sede} and fk_tipo_compra=${tipo} and compra_estado and fk_estado_compra in (1,8) order by md5(compra_id::text) limit ${cuantos}) union (select compra_id, compra_compra, fk_estado_compra from dipei.compra where fk_negocio=${sede} and fk_tipo_compra=${tipo} order by md5(compra_id::text) limit ${cuantos})`);
            for (const [ruta, que] of campos) {
                const dif = [];
                for (let i = 0; i < lista.length; i += 1) {
                    const c = lista[i];
                    const datos = ruta === 'consultarCompras' ? { compra: c.numero, tipo } : { compra: c.id };
                    const [a, b] = await Promise.all(S.map((s) => pedir(s, ruta, datos)));
                    let x, y;
                    try { [x, y] = [JSON.parse(a.texto), JSON.parse(b.texto)]; } catch { dif.push(`contrato ${c.numero}: respuesta que no es JSON: original «${limpio(a.texto).slice(0, 90)}», nuevo «${limpio(b.texto).slice(0, 90)}»`); continue; }
                    if (x?.error && y?.error) continue;
                    const [fx, fy] = [x, y].map((v) => (Array.isArray(v) ? v : [v]));
                    if (fx.length !== fy.length) dif.push(`contrato ${c.numero}: ${fx.length} filas en el original y ${fy.length} en el nuevo`);
                    fx.forEach((f, n) => { for (const k of Object.keys(f || {})) if (fy[n] && cifras(JSON.stringify(f[k] ?? '')) !== cifras(JSON.stringify(fy[n][k] ?? ''))) dif.push(`contrato ${c.numero} (estado ${c.estado}) ${k}: original ${JSON.stringify(f[k])}, nuevo ${JSON.stringify(fy[n][k])}`); });
                }
                anotar(`contratos ${nombre}: ${que}`, dif, `${lista.length} contratos`);
            }
        }
    }
    if (quiere('caja'))
        for (const [tipoInforme, n] of [['1', 'menores'], ['5', 'mayores']]) {
            for (const fechaDesde of [ultimo, hoy]) await tabla(`caja ${n}: diaria detallada del ${fechaDesde}`, 'informe_caja', { cajaDiaria: 'detallada', tipoInforme, fechaDesde });
            for (const cajaDiaria of ['acumulado', 'acumuladoFechas', 'detalladoGramo']) await tabla(`caja ${n}: ${cajaDiaria}`, 'informe_caja', { cajaDiaria, tipoInforme, fechaDesde: desde, fechaHasta: hoy });
            for (const [operacionTipo, o] of Object.entries({ 1: 'renovaciones', 2: 'retroventas', 3: 'ventas', 4: 'recibidos', 5: 'ingresos', 6: 'egresos' })) await tabla(`caja ${n}: operaciones, ${o}`, 'informe_caja', { cajaDiaria: 'cajaOperaciones', operacionTipo, tipoInforme, fechaDesde: desde, fechaHasta: hoy });
        }
    if (quiere('usuarios'))
        for (const tipoInforme of ['1', '5']) for (const propio of ['1', '0']) await tabla(`acumulado por usuario, ${propio === '1' ? 'propio' : 'de otras sedes'}${tipoInforme === '5' ? ', mayores' : ''}`, 'informe_usuarios', { tipoInforme, propio, fechaDesde: desde, fechaHasta: hoy });
    if (quiere('inventario')) {
        for (const [tipoInventario, tipoCompras, n, opciones] of [['1', '1', 'contratos', ['oro', 'joye', 'tecno', 'electro', 'tools', 'bici', 'otros']], ['1', '3', 'mayores', ['todo']], ['1', '4', 'vehículos', ['vehiculos']], ['2', '2', 'almacén', ['todo', 'oro', 'electro']], ['2', '5', 'almacén mayores', ['todo']]])
            for (const opcionInventario of opciones) for (const opcionDescripcion of ['', '1']) await tabla(`inventario ${n}: ${opcionInventario}${opcionDescripcion ? ', por artículo' : ''}`, 'inventario_detallado', { tipoInventario, tipoCompras, opcionInventario, opcionDescripcion, ...(tipoInventario === '2' ? { estadoArticulos: '3' } : {}) });
        await tabla('inventario contratos: oro con fecha límite', 'inventario_detallado', { tipoInventario: '1', tipoCompras: '1', opcionInventario: 'oro', opcionFechas: '2', fechaLimite: desde });
        for (const [tipoInventario, tipoAcumulado, n] of [['1', '1', 'contratos'], ['1', '3', 'mayores'], ['1', '4', 'vehículos'], ['2', '2', 'almacén'], ['2', '5', 'almacén mayores']]) for (const fechaAcumulado of ['', desde]) await tabla(`inventario acumulado ${n}${fechaAcumulado ? ` al ${fechaAcumulado}` : ''}`, 'inventario_acumulado', { tipoInventario, tipoAcumulado, fechaAcumulado });
    }
    if (quiere('facturas'))
        for (const fechaFacturas of [ultimo, hoy]) for (const tipoFacturas of ['S', 'V', '']) {
            for (const estadoFacturas of ['T', 'F', '']) await tabla(`zeta ${tipoFacturas || 'todas'} ${estadoFacturas || 'cualquier estado'} del ${fechaFacturas}`, 'zeta', { fechaFacturas, tipoFacturas, estadoFacturas }, 'GET');
            await tabla(`comprobante diario ${tipoFacturas || 'todas'} del ${fechaFacturas}`, 'comprobante_ventas', { fechaFacturas, tipoFacturas, estadoFacturas: 'T' }, 'GET');
        }
    if (quiere('tiquetes')) {
        for (const [n, donde] of [['de renovación', "factura_detalle.detalle_factura_descripcion='PRORROGA'"], ['de retroventa', "factura_detalle.detalle_factura_descripcion='SOBRECOSTO'"], ['de venta', "factura_detalle.detalle_factura_descripcion not in ('PRORROGA','SOBRECOSTO')"]])
            for (const f of filas(LADOS[0], `select distinct factura_id id from dipei.factura join dipei.factura_detalle on fk_factura=factura_id where fk_negocio=${sede} and ${donde} order by 1 desc limit 5`)) await tabla(`tiquete ${n}, factura ${f.id}`, 'facturaPOS', { idFactura: f.id, tipo: n.includes('venta') && !n.includes('retro') ? 'VENTA' : 'PRORROGA' }, 'GET');
        for (const f of filas(LADOS[0], `select compra_id id from dipei.compra where fk_negocio=${sede} and fk_tipo_compra=1 and compra_valpro>0 order by compra_id desc limit 5`)) await tabla(`historial del contrato ${f.id}`, 'historialPOS', { compraId: f.id }, 'GET');
        for (const f of filas(LADOS[0], `select retiro_id id from dipei.retiro where fk_negocio=${sede} order by retiro_id desc limit 5`)) await tabla(`comprobante de retiro ${f.id}`, 'comprobantePOS', { idTipo: f.id, tipo: 'Retiro', n: sede }, 'GET');
    }
    if (quiere('clientes'))
        for (const c of filas(LADOS[0], `select fk_persona id, count(*) n from dipei.compra where fk_negocio=${sede} and fk_tipo_compra=1 group by 1 having count(*) between 3 and 40 order by md5(fk_persona::text) limit 10`)) for (const ruta of ['consultarInformacionCompras', 'consultarInformacionRetiros']) await tabla(`cliente ${c.id}: ${ruta === 'consultarInformacionCompras' ? 'contratos' : 'retiros'}`, ruta, { idCliente: c.id, tipo: 1 });
    if (quiere('planos'))
        for (const [tipo, n] of [['1', 'menores'], ['2', 'mayores'], ['3', 'NIIF'], ['4', 'NIIF todos']]) {
            const datos = { fechaInicial: desde, fechaFinal: hoy, tipo, prefijo: 'DTE1', consecutivoInicial: '100', negocioId: sede };
            const r = await Promise.all(S.map((s) => pedir(s, 'contables', datos)));
            const [a, b] = (await Promise.all([pedir(S[0], `public/planos/${sede}.csv`, { x: Date.now() }, 'GET'), pedir(S[1], 'descargar_plano', {}, 'GET')])).map((x) => x.texto.split(/\r?\n/).filter(Boolean));
            anotar(`archivo plano ${n}`, [...r.map((x, i) => x.falla && `${LADOS[i].nombre} respondió ${x.falla}`).filter(Boolean), ...diferencias(a, b)], `${a.length} renglones`);
        }
    const resumen = `${cuenta.igual} iguales, ${cuenta.sabida} con diferencia ya conocida, ${cuenta.distinto} distintas`;
    console.log(`\n${resumen}`);
    if (process.env.INFORME) fs.writeFileSync(process.env.INFORME, [...informe, resumen, ''].join('\n'));
    for (const s of S) await s.b.close();
    process.exit(cuenta.distinto ? 1 : 0);
})();
