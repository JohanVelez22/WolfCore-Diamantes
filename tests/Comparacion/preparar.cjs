/**
 * WCD-QA-007: crea las dos copias de la base para comparar el original y el nuevo (docs/enterprise/LADO-A-LADO.md).
 *
 *   node tests/Comparacion/preparar.cjs           del respaldo: restaura, cambia los datos personales, crea los usuarios de prueba, aplica al
 *                                                 nuevo las migraciones y copia la carpeta del original con la conexión a su copia
 *   node tests/Comparacion/preparar.cjs reponer   deja las dos copias como recién preparadas (unos segundos). Antes de cada corrida
 *
 * Solo crea o borra bases cuyo nombre termina en _prueba.
 */
const { env, LADOS } = require('./entorno.cjs');
const { spawnSync } = require('child_process');
const fs = require('fs'),
    path = require('path');
const falta = ['PG_ADMIN', 'CLAVE'].filter((k) => !env[k]);
if (falta.length) throw new Error('Falta en .env.comparacion: ' + falta.join(', '));
const bin = (x) => (env.PG_BIN ? path.join(env.PG_BIN, x) : x);
const url = (base) => Object.assign(new URL(env.PG_ADMIN), { pathname: '/' + base }).href;
const correr = (que, programa, args, tolera = false) => {
    const r = spawnSync(bin(programa), args, { encoding: 'utf8', maxBuffer: 1 << 28, env: { ...process.env, PGCLIENTENCODING: 'UTF8' } });
    if (r.error) throw new Error(`No se pudo ejecutar ${programa}: ${r.error.code}. Revise PG_BIN`);
    if (r.status && !tolera) throw new Error(`${que}: ${r.stderr.trim().split('\n').slice(-6).join('\n')}`);
    return r;
};
const sql = (que, base, ...args) => correr(que, 'psql', ['-X', '-q', '-v', 'ON_ERROR_STOP=1', '-d', url(base), ...args]).stdout.trim();
const [original, nuevo] = LADOS.map((l) => l.base);
const plantilla = (b) => b.replace(/_prueba$/, '_plantilla_prueba');
const crear = (base, desde) => {
    if (!/^[a-z0-9_]+_prueba$/.test(base)) throw new Error(`"${base}" no es una copia de prueba`);
    sql(`Borrar ${base}`, 'postgres', '-c', `drop database if exists ${base} with (force)`);
    sql(`Crear ${base}`, 'postgres', '-c', `create database ${base}${desde ? ` template ${desde}` : ''}`);
    sql(`Hora de ${base}`, 'postgres', '-c', `alter database ${base} set timezone='America/Bogota'`);
};
const reponer = () => {
    for (const l of LADOS) {
        crear(l.base, plantilla(l.base));
        console.log(`Lista ${l.base}, para el programa ${l.nombre}`);
    }
};
/** El rol con que entra cada programa, si no es el superusuario, necesita permiso sobre su copia. */
const permisos = (l) => {
    const rol = decodeURIComponent(new URL(l.pg).username);
    if (rol !== decodeURIComponent(new URL(env.PG_ADMIN).username)) sql(`Permisos de ${rol}`, plantilla(l.base), '-c', `grant all on schema dipei to "${rol}"; grant all on all tables in schema dipei to "${rol}"; grant all on all sequences in schema dipei to "${rol}"; grant all on all functions in schema dipei to "${rol}"`);
};
const copiarOriginal = () => {
    if (!env.ORIGINAL_CARPETA || !env.ORIGINAL_COPIA) return console.log('Sin ORIGINAL_CARPETA y ORIGINAL_COPIA: no se copió el programa original');
    // Las fotos y los comprobantes de clientes no hacen falta, y no deben andar en más carpetas
    const fuera = /[\\/]public[\\/](imagen|planos)[\\/].*\.\w+$|[\\/]\.git([\\/]|$)|[\\/]application[\\/]logs[\\/].*\.php$/i;
    fs.cpSync(env.ORIGINAL_CARPETA, env.ORIGINAL_COPIA, { recursive: true, filter: (f) => !fuera.test(f) });
    const pg = new URL(LADOS[0].pg);
    const cambiar = (archivo, cambios) => {
        const f = path.join(env.ORIGINAL_COPIA, 'application', 'config', archivo);
        let t = fs.readFileSync(f, 'utf8');
        for (const [de, a] of cambios) {
            if (!de.test(t)) throw new Error(`No se encontró ${de} en ${archivo} del original`);
            t = t.replace(de, a);
        }
        fs.writeFileSync(f, t);
    };
    const php = (v) => `'${decodeURIComponent(v).replace(/['\\]/g, '\\$&')}'`;
    cambiar('database.php', [['hostname', pg.hostname], ['username', pg.username], ['password', pg.password], ['database', original]].map(([k, v]) => [new RegExp(`^(\\s*'${k}'\\s*=>\\s*)(?:'[^']*'|"[^"]*")`, 'm'), (_, x) => x + php(v)]));
    if (pg.port && pg.port !== '5432') cambiar('database.php', [[/^(\s*)('hostname'.*)$/m, `$1$2\n$1'port' => ${pg.port},`]]);
    cambiar('config.php', [[/^[ \t]*\$config\['base_url'\]\s*=.*;/m, `$config['base_url'] = '${LADOS[0].url}';`]]);
    console.log(`Original copiado en ${env.ORIGINAL_COPIA}`);
};

if (process.argv[2] === 'reponer') reponer();
else {
    if (!fs.existsSync(env.RESPALDO || '')) throw new Error('RESPALDO no apunta a un archivo');
    if (!/^\d+$/.test(env.SEDE || '')) throw new Error('SEDE debe ser el número (negocio_id) de la sede en la que se prueba');
    const pd = env.PROYECTODIAMANTES || path.join(__dirname, '..', '..', '..', 'proyectodiamantes');
    // El orden de las migraciones es el de la lista de despliegue; las de WolfCore van después
    const migraciones = [...fs.readFileSync(path.join(pd, 'DEPLOY_CHECKLIST.md'), 'utf8').matchAll(/^psql .*-d <base> -f (sql\/\S+\.sql)/gm)].map((m) => path.join(pd, m[1]));
    const propias = path.join(__dirname, '..', '..', 'database', 'sql');
    // WCD-FIX-030: primero las que otras necesitan (alfabético no sirve: se paran por falta de una función); una nueva sin lugar aquí va al final
    const orden = ['peticiones', 'reglas_caja', 'dias_atras', 'renovacion_adelantada', 'abono_capital', 'contrato_alto', 'contrato_valor', 'descuento_retiro', 'descuento_dias_gracia', 'prorrogas_entre', 'inventario_traslados', 'controles_contratos'];
    const puesto = (f) => (orden.findIndex((n) => f.includes(n)) + orden.length + 1) % (orden.length + 1);
    migraciones.push(...fs.readdirSync(propias).filter((f) => f.endsWith('.sql')).sort((a, b) => puesto(a) - puesto(b) || a.localeCompare(b)).map((f) => path.join(propias, f)));
    if (migraciones.length < 10) throw new Error('No se encontró la lista de migraciones en DEPLOY_CHECKLIST.md de Proyectodiamantes');
    const [po, pn] = [plantilla(original), plantilla(nuevo)];
    crear(po);
    console.log('Restaurando el respaldo (unos minutos)…');
    correr('Restaurar', 'pg_restore', ['--no-owner', '--no-privileges', '-j', '4', '-d', url(po), env.RESPALDO], true);
    const contratos = sql('Comprobar el respaldo', po, '-At', '-c', 'select count(*) from dipei.compra');
    if (!+contratos) throw new Error('El respaldo no trae contratos: no se restauró bien');
    if (sql('Comprobar el respaldo', po, '-At', '-c', "select count(*) from pg_tables where schemaname='dipei' and tablename='configuracion'") !== '0') throw new Error('Ese respaldo ya tiene las migraciones del programa nuevo: se necesita uno del programa original');
    sql('Cambiar los datos personales', po, '-v', `clave=${env.CLAVE}`, '-v', `sede=${env.SEDE}`, '-v', `admin=${env.USUARIO}`, '-v', `cajero=${env.CAJERO || 'prueba.cajero'}`, '-f', path.join(__dirname, 'anonimizar.sql'));
    console.log(`${contratos} contratos; datos personales cambiados`);
    crear(pn, po);
    for (const m of migraciones) sql(path.basename(m), pn, '-f', m);
    // Con estas dos reglas encendidas el nuevo guarda a propósito otra cosa (D-08, D-09 y D-14)
    sql('Interruptores', pn, '-c', "update dipei.configuracion set valor='0' where clave in ('abono_capital_mismo_contrato','prorroga_entre_sedes','cierre_diferencia_aprueba','baja_con_aprobacion')");
    console.log(`${migraciones.length} migraciones aplicadas a la copia del programa nuevo`);
    LADOS.forEach(permisos);
    reponer();
    copiarOriginal();
}
