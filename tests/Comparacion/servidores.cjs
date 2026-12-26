/**
 * WCD-QA-007: levanta los dos programas, cada uno contra su copia y sin envíos (Mekano, DIAN, correo, WhatsApp).
 *
 *   node tests/Comparacion/servidores.cjs         quedan abiertos hasta cerrar la ventana o pulsar Ctrl+C
 */
const { env, LADOS } = require('./entorno.cjs');
const { spawn } = require('child_process');
const fs = require('fs'),
    os = require('os'),
    path = require('path');
const raiz = path.join(__dirname, '..', '..');
const temporal = path.join(os.tmpdir(), 'wolfcore-comparacion');
const carpeta = (n) => {
    const c = path.join(temporal, n);
    fs.mkdirSync(c, { recursive: true });
    return c;
};
const comunes = ['-d', 'allow_url_fopen=0', '-d', 'date.timezone=America/Bogota', '-d', 'max_input_vars=10000', '-d', 'memory_limit=1G'];
const levantar = (l, php, opciones, cwd, guion, variables) => {
    const registro = path.join(carpeta('registros'), `${l.nombre}.log`);
    const salida = fs.openSync(registro, 'w');
    const p = spawn(php, [...comunes, ...opciones, '-S', new URL(l.url).host, '-t', cwd, path.join(__dirname, guion)], { cwd, stdio: ['ignore', salida, salida], env: { ...process.env, ...variables } });
    p.on('error', (e) => console.log(`No se pudo iniciar el programa ${l.nombre} con ${php}: ${e.code}`));
    p.on('exit', (c) => c && console.log(`El programa ${l.nombre} se cerró (código ${c}). Detalle en ${registro}`));
    return p;
};
const [original, nuevo] = LADOS;
const pg = new URL(nuevo.pg);
const procesos = [
    levantar(original, env.PHP_ORIGINAL || 'php', ['-d', 'disable_functions=mail', '-d', 'display_errors=0', '-d', `session.save_path=${carpeta('sesiones_original')}`], env.ORIGINAL_COPIA, 'servidor_original.php', { SIN_ENVIOS_REGISTRO: path.join(carpeta('registros'), 'envios_evitados.log') }),
    levantar(nuevo, env.PHP_NUEVO || 'php', ['-d', 'disable_functions=curl_exec,curl_multi_exec,mail'], path.join(raiz, 'public'), 'servidor_nuevo.php', {
        WOLFCORE_INSTANCIA: 'diamantes',
        PROYECTODIAMANTES: env.PROYECTODIAMANTES || path.join(raiz, '..', 'proyectodiamantes'),
        CI_RUTA_PUBLICA: env.PROYECTODIAMANTES || path.join(raiz, '..', 'proyectodiamantes'),
        CI_SESION_RUTA: carpeta('sesiones_nuevo'),
        CI_SESION_COOKIE: 'ci_session_comparacion',
        APP_URL: nuevo.url.replace(/\/$/, ''),
        CI_BASE_URL: nuevo.url,
        DB_HOST: pg.hostname,
        DB_PORT: pg.port || '5432',
        DB_DATABASE: nuevo.base,
        DB_USERNAME: decodeURIComponent(pg.username),
        DB_PASSWORD: decodeURIComponent(pg.password),
        INTEGRACIONES_EXTERNAS: '0',
    }),
];
const cerrar = () => {
    procesos.forEach((p) => p.kill());
    process.exit(0);
};
process.on('SIGINT', cerrar);
process.on('SIGTERM', cerrar);
(async () => {
    for (const l of LADOS) {
        let estado = 0;
        for (let i = 0; i < 40 && !estado; i++) {
            await new Promise((ok) => setTimeout(ok, 250));
            estado = await fetch(l.url).then((r) => r.status, () => 0);
        }
        console.log(estado === 200 ? `Programa ${l.nombre}: ${l.url} (base ${l.base})` : `El programa ${l.nombre} no abrió bien (respuesta ${estado || 'ninguna'}). Registros en ${path.join(temporal, 'registros')}`);
    }
    console.log(`Usuario de prueba: ${env.USUARIO}. Deje esta ventana abierta; Ctrl+C cierra los dos programas.`);
})();
