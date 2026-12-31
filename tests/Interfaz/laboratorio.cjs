// Navegador y base de laboratorio para las pruebas de esta carpeta. Solo contra copias _prueba; usuario y clave de .env.paridad.
const { execFileSync } = require('child_process');
const { chromium } = require('playwright');
const fs = require('fs'),
    path = require('path'),
    zlib = require('zlib');
const env = Object.fromEntries(
    fs
        .readFileSync(path.join(__dirname, '..', '..', '.env.paridad'), 'utf8')
        .split('\n')
        .map((l) => l.match(/^([A-Z_]+)=(.*)$/))
        .filter(Boolean)
        .map((m) => [m[1], m[2]]),
);
const B = process.env.BASE || 'http://127.0.0.1:8200/';
const ESPERA = Number(process.env.ESPERA_MS) || 60000; // En un equipo muy cargado se alarga la espera, no lo que se comprueba
async function abrir({ nueva = true, movil = false, usuario = 'prueba.admin', escala = 1, oscuro = false, alto = 900, ancho = 1366, args = [] } = {}) {
    const b = await chromium.launch({ args });
    const c = await b.newContext(
        movil
            ? { viewport: { width: 390, height: 844 }, deviceScaleFactor: escala, isMobile: true, hasTouch: true }
            : { viewport: { width: ancho, height: alto }, deviceScaleFactor: escala },
    );
    if (nueva) await c.addCookies([{ name: 'wc_interfaz', value: 'nueva', url: B }]);
    if (oscuro) await c.addInitScript(() => localStorage.setItem('dl-tema', 'oscuro'));
    const p = await c.newPage();
    c.setDefaultTimeout(ESPERA);
    p.setDefaultTimeout(ESPERA); // Equipos de mostrador lentos; cada prueba puede fijar el suyo
    // Con doble clic, el segundo envío cancela la navegación del primero (ERR_ABORTED): se espera la que la reemplaza, no se da por terminada
    const navegacion = p.waitForNavigation.bind(p);
    p.waitForNavigation = async (o = {}) => {
        const fin = Date.now() + (o.timeout || ESPERA);
        for (;;) {
            try {
                return await navegacion({ ...o, timeout: Math.max(1, fin - Date.now()) });
            } catch (e) {
                if (!/ERR_ABORTED|interrupted by another navigation/.test(e.message) || Date.now() >= fin) throw e;
            }
        }
    };
    const err = [];
    p.on('pageerror', (e) => err.push('JS ' + e.message + ' ' + p.url() + ' ' + (e.stack || '').slice(0, 300)));
    p.on('response', (r) => {
        if (r.status() >= 500) err.push(r.status() + ' ' + r.url());
    });
    p.on('console', (m) => {
        if (m.type() === 'error') err.push('C ' + m.text().slice(0, 200));
    });
    await p.goto(B);
    await p.fill('#usuario', usuario);
    await p.fill('#password', env.PARIDAD_CLAVE);
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('button[type=submit]')]);
    return { b, c, p, err, B };
}
/** Consulta a la copia de laboratorio (nombre terminado en _prueba) con el rol de la paridad. */
const sql = (q) => {
    const base = process.env.WC_BASE || 'diamond_app_prueba';
    if (!/_prueba$/.test(base)) throw new Error('Solo en una base _prueba');
    return execFileSync('psql', ['-h', process.env.WC_PG_HOST || '127.0.0.1', '-U', process.env.WC_PG_USUARIO || env.PARIDAD_PG_USUARIO || 'wolfcore', base, '-At', '-1', '-v', 'ON_ERROR_STOP=1', '-f', '-'], {
        input: q, // por la entrada y en UTF-8: en Windows los argumentos llegan en la codificación del sistema y dañan las tildes
        env: { ...process.env, PGPASSWORD: env.PARIDAD_PG_CLAVE, PGCLIENTENCODING: 'UTF8' },
    })
        .toString()
        .replace(/\r/g, '') // Windows termina cada línea con un retorno de carro
        .trim();
};
/** Texto de los archivos de un .xlsx (es un ZIP), sin depender de unzip, que Windows no trae. */
const xlsx = (archivo, carpeta = '') => {
    const z = fs.readFileSync(archivo);
    const salida = [];
    let i = z.readUInt32LE(z.lastIndexOf(Buffer.from('PK\x05\x06', 'latin1')) + 16);
    while (z.readUInt32LE(i) === 0x02014b50) {
        const [nombre, extra, nota] = [28, 30, 32].map((n) => z.readUInt16LE(i + n));
        if (z.toString('utf8', i + 46, i + 46 + nombre).startsWith(carpeta)) {
            const local = z.readUInt32LE(i + 42);
            const desde = local + 30 + z.readUInt16LE(local + 26) + z.readUInt16LE(local + 28);
            const datos = z.subarray(desde, desde + z.readUInt32LE(i + 20));
            salida.push((z.readUInt16LE(i + 10) ? zlib.inflateRawSync(datos) : datos).toString());
        }
        i += 46 + nombre + extra + nota;
    }
    return salida.join('\n');
};
module.exports = { abrir, B, sql, xlsx, CLAVE: env.PARIDAD_CLAVE };
