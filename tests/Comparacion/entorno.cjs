/**
 * WCD-QA-007: entorno de la comparación lado a lado entre el programa original (CodeIgniter) y el nuevo (Laravel).
 *
 * Cada programa trabaja sobre SU copia de la misma base. Los datos salen de .env.comparacion (no se versiona; ver docs/enterprise/LADO-A-LADO.md):
 *   ORIGINAL_URL, NUEVO_URL, PG_ORIGINAL, PG_NUEVO (conexiones postgresql://), USUARIO, CLAVE
 * Se niega a trabajar si el nombre de alguna de las dos bases no termina en _prueba.
 */
const { execFileSync } = require('child_process');
const fs = require('fs'),
    path = require('path');
const archivo = process.env.COMPARACION_ENV || path.join(__dirname, '..', '..', '.env.comparacion');
const env = Object.fromEntries(
    fs
        .readFileSync(archivo, 'utf8')
        .split(/\r?\n/)
        .map((l) => l.match(/^([A-Z_]+)=(.*)$/))
        .filter(Boolean)
        .map((m) => [m[1], m[2].trim()]),
);
const lado = (clave, nombre) => {
    const u = new URL(env['PG_' + clave]);
    const base = u.pathname.slice(1);
    if (!/_prueba$/.test(base)) throw new Error(`La base del programa ${nombre} se llama "${base}": solo se trabaja con copias terminadas en _prueba`);
    return { nombre, url: env[clave + '_URL'].replace(/\/?$/, '/'), pg: u.href, base };
};
const LADOS = [lado('ORIGINAL', 'original'), lado('NUEVO', 'nuevo')];
if (LADOS[0].pg === LADOS[1].pg) throw new Error('Los dos programas apuntan a la misma base: cada uno debe tener su copia');
const psql = process.env.PSQL || env.PSQL || 'psql';
const sql = (l, q) => {
    try {
        return execFileSync(psql, ['-X', '-q', '-At', '-v', 'ON_ERROR_STOP=1', '-d', l.pg], { input: q, maxBuffer: 1 << 30 }).toString().replace(/\r/g, '').trim();
    } catch (e) {
        // El mensaje de Node trae la conexión completa, con la clave: se deja solo lo que dijo PostgreSQL
        throw new Error(`Consulta en la base del programa ${l.nombre}: ${String(e.stderr || e.code || 'psql no respondió').trim()}`);
    }
};
const filas = (l, q) => JSON.parse(sql(l, `select coalesce(json_agg(x),'[]') from (${q}) x`));

/** Tablas de dipei que existen en los dos lados. Las que solo tiene el nuevo (avisos, configuración…) no se comparan. */
let tablas = null;
const comunes = () => {
    if (tablas) return tablas;
    const [a, b] = LADOS.map((l) => new Set(sql(l, "select tablename from pg_tables where schemaname='dipei' order by 1").split('\n')));
    return (tablas = [...a].filter((t) => b.has(t)));
};
/** Lo que PostgreSQL ha contado por tabla: evita leer completas las tablas que la operación no tocó. */
const contadores = (l) => Object.fromEntries(filas(l, "select relname t, n_tup_ins + n_tup_upd c, n_tup_del d from pg_stat_user_tables where schemaname='dipei'").map((r) => [r.t, r]));
/** Punto de partida: número de transacción (lo escrito después lleva uno mayor) y contadores por tabla. */
const marcar = (l) => ({ tx: sql(l, 'select txid_current()'), antes: contadores(l) });
/** Filas nuevas o cambiadas desde la marca, por tabla, y cuántas se borraron. */
const cambios = (l, m) => {
    const ahora = contadores(l);
    const tocadas = comunes().filter((t) => ahora[t] && (ahora[t].c !== m.antes[t]?.c || ahora[t].d !== m.antes[t]?.d));
    const r = Object.fromEntries(comunes().map((t) => [t, { borradas: (ahora[t]?.d || 0) - (m.antes[t]?.d || 0), filas: [] }]));
    if (!tocadas.length) return r;
    const q = tocadas.map((t) => `select '${t}' t, (select coalesce(json_agg(to_jsonb(x)),'[]') from dipei."${t}" x where x.xmin::text::bigint >= (${m.tx}::bigint % 4294967296)) f`);
    for (const f of filas(l, q.join(' union all '))) r[f.t].filas = f.f;
    return r;
};
/** Campos que cambian con el reloj (la hora de guardado), no con la operación. */
const RELOJ = /^(compra_fechaorig|.*_creacion|fecha_creacion.*|created_at|vence|persona_fecha|conexion_fecha|invdetalle_fecha|inv_fecha.*|estado_dian|evento_fecha|fecha_hora_modificacion)$/;
// `evento` es la bitácora de auditoría: el nuevo anota más detalle que el original, a propósito. `log_facte_fe` y
// `factura.estado_dian` son el envío a Mekano, que el nuevo todavía no hace (aplazado por el dueño)
// `usuario` cambia al ingresar: el nuevo guarda la clave con un cifrado más fuerte
const SESION = new Set(['conexion', 'usuario', 'evento', 'log_facte_fe']);
const valor = (v) => (v === null || v === undefined ? '' : typeof v === 'object' ? JSON.stringify(v) : /^-?\d+(\.\d+)?$/.test(String(v)) ? String(+v) : String(v).trim());
/** Diferencias entre los cambios de los dos lados. `solo` recoge las columnas que solo existen en uno. */
function comparar(a, b, solo = new Set()) {
    const dif = [];
    for (const t of comunes()) {
        if (SESION.has(t)) continue;
        const x = a[t],
            y = b[t];
        if (x.borradas !== y.borradas) dif.push(`${t}: el original borró ${x.borradas} filas y el nuevo ${y.borradas}`);
        if (x.filas.length !== y.filas.length) dif.push(`${t}: el original escribió ${x.filas.length} filas y el nuevo ${y.filas.length}`);
        const llave = Object.keys(x.filas[0] || y.filas[0] || {}).find((k) => k === t + '_id' || k === t.replace(/_detalle$/, '') + '_id') || null;
        const orden = (f) => [...f].sort((p, q) => (llave ? p[llave] - q[llave] : 0) || (JSON.stringify(p) < JSON.stringify(q) ? -1 : 1));
        const fx = orden(x.filas),
            fy = orden(y.filas);
        for (let i = 0; i < Math.min(fx.length, fy.length); i++)
            for (const c of new Set([...Object.keys(fx[i]), ...Object.keys(fy[i])])) {
                if (!(c in fx[i]) || !(c in fy[i])) solo.add(`${t}.${c}`);
                else if (!RELOJ.test(c) && valor(fx[i][c]) !== valor(fy[i][c])) dif.push(`${t}.${c}: original «${valor(fx[i][c])}», nuevo «${valor(fy[i][c])}»`);
            }
    }
    return dif;
}
module.exports = { archivo, env, LADOS, sql, filas, marcar, cambios, comparar, comunes };
