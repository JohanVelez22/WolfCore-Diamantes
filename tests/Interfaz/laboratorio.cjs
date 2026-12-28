// Navegador y base de laboratorio para las pruebas de esta carpeta. Solo contra copias _prueba; usuario y clave de .env.paridad.
const { execFileSync } = require('child_process');
const { chromium } = require('playwright');
const fs = require('fs'),
    path = require('path');
const env = Object.fromEntries(
    fs
        .readFileSync(path.join(__dirname, '..', '..', '.env.paridad'), 'utf8')
        .split('\n')
        .map((l) => l.match(/^([A-Z_]+)=(.*)$/))
        .filter(Boolean)
        .map((m) => [m[1], m[2]]),
);
const B = process.env.BASE || 'http://127.0.0.1:8200/';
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
    return execFileSync('psql', ['-h', process.env.WC_PG_HOST || '127.0.0.1', '-U', process.env.WC_PG_USUARIO || env.PARIDAD_PG_USUARIO || 'wolfcore', base, '-At', '-c', q], {
        env: { ...process.env, PGPASSWORD: env.PARIDAD_PG_CLAVE },
    })
        .toString()
        .trim();
};
module.exports = { abrir, B, sql, CLAVE: env.PARIDAD_CLAVE };
