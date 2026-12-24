/**
 * WCD-FIX-019: en Anular, una renovación y una retroventa no se confunden. Con el número de la otra operación la pantalla
 * explica cuál es y de qué contrato, y no toca la factura, la caja ni el contrato; con el de la elegida dice qué va a
 * anular y lo anula. Contratos menores (por factura) y mayores (por número).
 *
 *   node tests/Interfaz/anular_distingue.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/anular_distingue.cjs   diseño de siempre (BASE=http://127.0.0.1:8204/ para CodeIgniter)
 *   FOTOS=/carpeta   MOVIL=1
 *
 * Crea un cliente y contratos ficticios: usar solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
(async () => {
    const nueva = !process.env.ACTUAL,
        dir = process.env.FOTOS;
    const s = await abrir({ nueva, movil: !!process.env.MOVIL, escala: dir ? 2 : 1 });
    const p = s.p;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const foto = async (n) => {
        await p.waitForTimeout(500);
        if (dir) await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const [usuario, negocio] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99016${String(Date.now()).slice(-6)}','CLIENTE','ANULAR',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${negocio} and avaluador_estado`);
    const crear = (tipo) => {
        const numero = sql(`select greatest(max(compra_compra), 10000400)+1 from dipei.compra where fk_negocio=${negocio} and fk_tipo_compra=${tipo} and compra_compra between 10000001 and 10099999`) || '10000401';
        const id = sql(`select dipei.fn_compra_nueva(${persona},${negocio},${usuario},${avaluador},${numero},${tipo},(current_date - interval '2 months')::date,4,1000000,10,'PRUEBA ANULAR','47',1,null,false,0)`);
        sql(`insert into dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) values (1,${id},47,'CADENA',5,5,1000000,1000000,true,1000000)`);
        return { id, numero };
    };
    const renovar = (c) => sql(`select dipei.fn_prorroga_nueva(${c.id},${negocio},${usuario},current_date,100000,1,0,0,null,null)`);
    const retirar = (c) => sql(`select dipei.fn_retiro_nuevo(${c.id},${negocio},${usuario},current_date,1000000,l.meses,l.debe,null,0) from dipei.fn_compra_liquidacion(${c.id},current_date) l`);
    const dato = (tabla, c) => {
        const numero = tabla === 'prorroga' ? 'prorroga_numero' : 'retiro_retiro';
        const [n, factura, resolucion] = sql(`select t.${numero}||'|'||coalesce(f.factura_factura::text,'')||'|'||coalesce(f.fk_resolucion::text,'') from dipei.${tabla} t left join dipei.factura f on f.factura_id=t.fk_factura where t.fk_compra=${c.id}`).split('|');
        return { n, factura, resolucion };
    };
    // Todo lo que una anulación puede tocar
    const estado = (c) =>
        sql(`select json_build_object('contrato',(select fk_estado_compra||' '||compra_fecvenci||' '||compra_valpro from dipei.compra where compra_id=${c.id}),
            'caja',(select json_agg(caja_activa order by caja_id) from dipei.caja where fk_compra=${c.id}),
            'renovacion',(select json_agg(p.prorroga_activa||' '||coalesce(f.factura_estado::text,'')) from dipei.prorroga p left join dipei.factura f on f.factura_id=p.fk_factura where p.fk_compra=${c.id}),
            'retiro',(select json_agg(r.retiro_estado||' '||coalesce(f.factura_estado::text,'')) from dipei.retiro r left join dipei.factura f on f.factura_id=r.fk_factura where r.fk_compra=${c.id}))`);
    const consultar = async (operacion, tipo, numero, resolucion) => {
        await p.goto(B + 'anular');
        await p.waitForLoadState('networkidle').catch(() => 0);
        await p.locator(`label:has(#${operacion})`).click();
        await p.selectOption('#tipoOperacion', String(tipo));
        if (resolucion) await p.selectOption('#resolucion', resolucion);
        await p.fill('#numeroAnulado', numero);
        await p.click('button:has-text("Información")');
        await p.waitForSelector('.swal-overlay--show-modal .swal-modal, #modalAnular.show', { timeout: 10000 });
        await p.waitForTimeout(400);
    };
    const nombres = { renovacion: ['renovación', 'Renovación', 'RENOVACIÓN'], retroventa: ['retroventa', 'Retroventa', 'RETROVENTA'] };
    for (const [clase, tipo] of [['menor', 1], ['mayor', 3]]) {
        const renovado = crear(tipo),
            retirado = crear(tipo);
        renovar(renovado);
        retirar(retirado);
        const pares = [
            { operacion: 'renovacion', c: renovado, otra: 'retroventa', d: dato('prorroga', renovado) },
            { operacion: 'retroventa', c: retirado, otra: 'renovacion', d: dato('retiro', retirado) },
        ];
        for (const { operacion, c, otra, d } of pares) {
            const porFactura = tipo === 1 && d.factura !== '';
            const numero = porFactura ? d.factura : d.n;
            const antes = estado(c);
            // Con el tipo equivocado
            await consultar(otra, tipo, numero, porFactura ? d.resolucion : '');
            const aviso = (await p.innerText('.swal-overlay--show-modal').catch(() => '')).replace(/\s+/g, ' ');
            ver(`${clase}: ${operacion} pedida como ${otra}: explica cuál es y de qué contrato`,
                aviso.includes(`es de una ${nombres[operacion][0]} (contrato ${c.numero}`) && aviso.includes(`escoja «${nombres[operacion][1]}»`), aviso || 'abrió la ventana de anular');
            await foto(`${clase}-${operacion}-pedida-como-${otra}`);
            ver('  factura, caja y contrato intactos', estado(c) === antes, estado(c));
            // Con el correcto
            await consultar(operacion, tipo, numero, porFactura ? d.resolucion : '');
            const detalle = await p.innerText('#operacionDetalle').catch(() => '');
            const boton = (await p.innerText('#btnConfirmarAnular').catch(() => '')).trim();
            ver(`  como ${operacion}: dice qué va a anular`, detalle.includes(nombres[operacion][2]) && detalle.includes(c.numero) && detalle.includes('CLIENTE ANULAR') && boton === `Anular ${nombres[operacion][0]}`, detalle + ' / ' + boton);
            await foto(`${clase}-${operacion}-correcta`);
            await p.fill('#modalAnular textarea[name=observacion]', 'PRUEBA DE LABORATORIO');
            await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#btnConfirmarAnular')]);
            const fin = JSON.parse(estado(c));
            const bien = operacion === 'renovacion' ? /^false/.test(fin.renovacion[0]) && !/true/.test(fin.renovacion[0]) : /^false/.test(fin.retiro[0]) && !/true/.test(fin.retiro[0]) && fin.contrato.startsWith('1 ');
            ver('  y la anula completa', bien, JSON.stringify(fin));
        }
    }
    // Otra operación no muestra el detalle de la anterior
    await p.goto(B + 'anular');
    ver('un número que no existe dice que no existe', await (async () => {
        await consultar('renovacion', 1, '999999999', '');
        return !/es de una/.test(await p.innerText('.swal-overlay--show-modal'));
    })());
    console.log(malas ? `${malas} FALLAS` : 'TODO OK', s.err);
    await s.b.close();
    process.exit(malas ? 1 : 0);
})().catch((e) => {
    console.error('ERROR', e.message);
    process.exit(1);
});
