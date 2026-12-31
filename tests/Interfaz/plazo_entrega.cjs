/**
 * WCD-NOT-003 en la pantalla (R-024 y R-025): la sede que cobró dinero de otra ve cuánto lleva y hasta cuándo tiene plazo cada vez
 * que abre el Panel si ya se pasó; el administrador ve las demás sedes atrasadas; con un día fijo cambia el plazo; al recibir, la
 * pantalla dice qué hacer si llegó más dinero.
 *
 *   node tests/Interfaz/plazo_entrega.cjs   (MOVIL=1 en celular; FOTOS=/carpeta; OSCURO=1)
 *
 * Crea contratos ficticios en tres sedes: usar solo en una copia _prueba con los usuarios prueba.admin y prueba.cajero en la misma sede.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).slice(0, 700)));
};
(async () => {
    const dir = process.env.FOTOS;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const opciones = { alto: 1000, movil: !!process.env.MOVIL, oscuro: !!process.env.OSCURO, escala: dir ? 2 : 1 };
    const foto = async (pag, n) => {
        if (!dir) return;
        await pag.waitForTimeout(500);
        await pag.screenshot({ path: `${dir}/${n}.png` });
    };
    const [usuario, mia] = sql("select usuario_id||'|'||fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'").split('|');
    const [otra, tercera] = sql(`select a.fk_negocio from dipei.avaluador a join dipei.negocio n on n.negocio_id=a.fk_negocio where a.fk_negocio<>${mia} and a.avaluador_estado group by 1 order by 1 limit 2`).split('\n');
    const nombre = (n) => sql(`select dipei.fn_sede_nombre(${n})`);
    const persona = sql(
        `insert into dipei.persona (persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email) values ('99022${String(Date.now()).slice(-6)}','CLIENTE','ENTREGAS',66001,'CALLE 1','3001234567','cliente@prueba.local') returning persona_id`,
    ).split('\n')[0];
    // Prórroga de $100.000 de un contrato de mayores de «dueno» (sin factura) cobrada en «recibe» hace esos días
    let numero = 10000900 + (Date.now() % 90000);
    const cobrar = (dueno, recibe, dias) => {
        numero++;
        const avaluador = sql(`select min(avaluador_id) from dipei.avaluador where fk_negocio=${dueno} and avaluador_estado`);
        const id = sql(`select dipei.fn_compra_nueva(${persona},${dueno},${usuario},${avaluador},${numero},3,current_date - 25,4,1000000,10,'PRUEBA ENTREGAS','47',1,null,false,0)`);
        sql(`select dipei.fn_prorroga_nueva(${id},${dueno},${usuario},current_date - ${dias},100000,1)`);
        sql(`select dipei.fn_prorroga_sede_nueva((select max(prorroga_id) from dipei.prorroga where fk_compra=${id}),${recibe},${usuario})`);
    };
    const dma = (cuenta) => sql(`select to_char(${cuenta},'DD/MM/YYYY')`);
    const fijo = (v) => sql(`update dipei.configuracion set valor='${v}' where clave='traslado_sede_dias_entrega'`);
    const texto = async (pag, sel) => (await pag.innerText(sel).catch(() => '')).replace(/\s+/g, ' ');
    fijo('');
    try {
        // ---------------------------------------------------- la sede que tiene el dinero
        cobrar(otra, mia, 5);
        const caja = await abrir({ ...opciones, usuario: 'prueba.cajero' });
        const p = caja.p;
        await p.goto(B + 'dashboard', { waitUntil: 'networkidle' });
        let v = await texto(p, '#wc-sedes');
        ver('al entrar dice de quién es, cuántos días lleva y que está atrasado', v.includes(`NO son de esta sucursal: son de ${nombre(otra)}`) && v.includes(`Lleva 5 días aquí. ATRASADO: debió entregarse el ${dma('current_date - 3')}`), v);
        await foto(p, '1-ventana-atrasado');
        await p.goto(B + 'dashboard', { waitUntil: 'networkidle' });
        ver('mientras esté atrasado sale cada vez que se abre el Panel', /ATRASADO/.test(await texto(p, '#wc-sedes')));
        const manana = +sql(`select extract(day from current_date + 1)`);
        fijo(String(manana));
        await p.goto(B + 'cuentas_sedes?ver=entregar', { waitUntil: 'networkidle' });
        v = await texto(p, '.ds-entregar');
        ver('con un día fijo el plazo es ese día', v.includes(`Se debe entregar a más tardar el ${dma('current_date + 1')}`), v);
        await foto(p, '2-dia-fijo');
        await p.goto(B + 'dashboard', { waitUntil: 'networkidle' });
        ver('sin atraso, la ventana ya vista hoy no interrumpe', (await p.locator('#wc-sedes').count()) === 0);
        fijo('');

        // ---------------------------------------------------- el administrador ve las demás
        cobrar(tercera, otra, 6);
        cobrar(otra, tercera, 0);
        const jefe = await abrir({ ...opciones, usuario: 'prueba.admin' });
        const q = jefe.p;
        await q.goto(B + 'dashboard', { waitUntil: 'networkidle' });
        v = await texto(q, '#wc-sedes');
        ver('el administrador ve la otra sede atrasada, no la que cobró hoy', new RegExp(`${nombre(otra)} tiene \\$\\s?[\\d.]+ de ${nombre(tercera)}`).test(v) && /Lleva 6 días sin entregarlo\. ATRASADO/.test(v) && !v.includes(`${nombre(tercera)} tiene`), v);
        await foto(q, '3-administrador');
        const campana = JSON.stringify(await (await jefe.c.request.get(B + 'notificaciones', { headers: { Accept: 'application/json' } })).json());
        ver('y también en la campana', campana.includes('sin entregarlo. ATRASADO') && campana.includes('"tono":"danger"'), campana.slice(0, 600));
        await q.goto(B + 'cuentas_sedes?ver=reporte', { waitUntil: 'networkidle' });
        ver('y en el reporte de todas las sucursales', /sin entregarlo\. ATRASADO/.test(await texto(q, '.ds')));
        await foto(q, '4-reporte');
        await q.goto(B + 'centro_configuracion', { waitUntil: 'networkidle' });
        const campo = q.locator('#cfg-traslado_sede_dias_entrega');
        ver('los días se cambian desde Configuración', (await campo.count()) === 1, q.url());
        if (dir) {
            await q.click('#cfg-tab-operaciones');
            await q.waitForTimeout(500);
            await campo.scrollIntoViewIfNeeded();
        }
        await foto(q, '5-configuracion');

        // ---------------------------------------------------- recibir: si llegó más
        cobrar(mia, otra, 1);
        sql(`select dipei.fn_traslado_sede_entregar(array(select s.prorroga_sede_id from dipei.prorroga_sede s join dipei.compra c on c.compra_id=s.fk_compra where c.compra_compra=${numero} and s.fk_negocio_dueno=${mia}),${otra},${usuario},current_date,'MENSAJERO','')`);
        await p.goto(B + 'cuentas_sedes?ver=recibir', { waitUntil: 'networkidle' });
        v = await texto(p, '.ds-transito');
        ver('al recibir dice qué hacer si llegó más dinero', /Si llegó más, reciba solo los \$\s?100\.000 y devuélvale el resto al mensajero/.test(v), v);
        await foto(p, '6-recibir');
        const ancho = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        ver('sin desplazamiento horizontal', ancho <= 1, ancho);
        const errores = [...caja.err, ...jefe.err].filter((x) => !/Failed to load resource|favicon/.test(x));
        ver('sin errores de JavaScript ni del servidor', errores.length === 0, errores.join(' | '));
        await caja.b.close();
        await jefe.b.close();
    } finally {
        fijo('');
    }
    console.log(malas ? `${malas} fallas` : 'TODO CUMPLE');
    process.exit(malas ? 1 : 0);
})();
