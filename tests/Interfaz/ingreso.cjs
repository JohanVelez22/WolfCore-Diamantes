/**
 * WCD-QA-030: inicio de sesión en el navegador. Correcto, clave mala, usuario que no existe, campos vacíos, texto malicioso y nombre larguísimo,
 * bloqueo por intentos y recuperación con el administrador, salir, volver atrás, recargar, sesión vencida, dos pestañas y dos usuarios de
 * sucursales distintas a la vez.
 *
 *   node tests/Interfaz/ingreso.cjs            diseño nuevo
 *   ACTUAL=1 node tests/Interfaz/ingreso.cjs   diseño de siempre
 *
 * Bloquea a prueba.cajero y lo desbloquea al terminar: solo en una copia _prueba. OTRO=usuario de otra sucursal (por defecto prueba.oficina).
 */
const { abrir, B, sql, CLAVE } = require('./laboratorio.cjs');
const nueva = !process.env.ACTUAL,
    CAJERO = 'prueba.cajero',
    OTRO = process.env.OTRO || 'prueba.oficina';
let malas = 0;
const limpio = (t) => String(t).replace(/\s+/g, ' ').trim();
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' · ' + limpio(d).slice(0, 400)));
};
const dato = (u, campo) => sql(`select ${campo} from dipei.usuario where usuario_usuario='${u}'`);
const soltar = () => sql(`update dipei.usuario set usuario_fallos=0, usuario_bloqueo_hasta=null where usuario_usuario='${CAJERO}'`);
(async () => {
    soltar();
    const jefe = await abrir({ nueva }); // Entra como administrador: ya prueba el ingreso correcto
    const errores = [];
    ver('el administrador entra y queda en el tablero', /\/dashboard/.test(jefe.p.url()), jefe.p.url());
    const persona = async () => {
        const c = await jefe.b.newContext({ viewport: { width: 1366, height: 900 } });
        c.setDefaultTimeout(Number(process.env.ESPERA_MS) || 60000);
        if (nueva) await c.addCookies([{ name: 'wc_interfaz', value: 'nueva', url: B }]);
        const p = await c.newPage();
        vigilar(p);
        return { c, p };
    };
    const vigilar = (p) => {
        p.on('pageerror', (e) => errores.push('JS ' + e.message + ' ' + p.url()));
        p.on('response', (r) => r.status() >= 500 && errores.push(r.status() + ' ' + r.url()));
    };
    vigilar(jefe.p);
    const entrar = async (p, usuario, clave) => {
        await p.goto(B, { waitUntil: 'load' });
        await p.fill('#usuario', usuario);
        await p.fill('#password', clave);
        await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginForm button[type=submit]')]);
    };
    const adentro = (p) => /\/dashboard/.test(p.url());
    const enIngreso = async (p) => (await p.locator('#loginForm').count()) === 1;
    // Sin sesión el servidor contesta con «Refresh: 0» y el navegador pasa solo al inicio
    const llegaAlIngreso = (p) =>
        p.waitForSelector('#loginForm', { timeout: 20000 }).then(
            () => true,
            () => false,
        );
    const aviso = (p) =>
        p
            .waitForSelector('.swal-overlay--show-modal', { timeout: 20000 })
            .then((e) => e.innerText())
            .then(limpio, () => '(sin aviso)');

    const { c, p } = await persona();
    // 1. Datos que no sirven: el mismo aviso para la clave mala y para el usuario que no existe
    await entrar(p, CAJERO, 'clave-que-no-es');
    const mala = await aviso(p);
    ver('clave incorrecta: avisa y no entra', /Datos incorrectos/.test(mala) && (await enIngreso(p)), mala);
    await entrar(p, 'nadie.con.este.nombre', CLAVE);
    const nadie = await aviso(p);
    ver('usuario que no existe: el mismo aviso, sin decir cuál dato está mal', nadie === mala && (await enIngreso(p)), nadie);
    await p.goto(B, { waitUntil: 'load' });
    let envios = 0;
    p.on('request', (r) => r.method() === 'POST' && /iniciar_sesion/.test(r.url()) && envios++);
    await p.click('#loginForm button[type=submit]');
    await p.waitForTimeout(1500);
    ver('campos vacíos: no entra', !adentro(p) && (await enIngreso(p)), p.url() + ' envíos ' + envios);
    for (const [que, texto] of [
        ['comillas de SQL', "' or 1=1 --"],
        ['etiquetas HTML', '<img src=x onerror=window.daño=1>'],
        ['nombre de 5.000 letras', 'ñ'.repeat(5000)],
    ]) {
        await entrar(p, texto, "' or '1'='1");
        ver(`usuario con ${que}: no entra ni falla`, /Datos incorrectos/.test(await aviso(p)) && (await enIngreso(p)) && !(await p.evaluate(() => window.daño)), p.url());
    }
    ver('un ingreso sin clave válida no abre las pantallas', await p.goto(B + 'renovacion_compras').then(() => llegaAlIngreso(p)), p.url());

    // 2. Bloqueo: van uno; con cinco queda bloqueado aunque después escriba la clave correcta
    for (let i = Number(dato(CAJERO, 'usuario_fallos')); i < 5; i++) await entrar(p, CAJERO, 'clave-que-no-es');
    const bloqueo = limpio(await p.locator('#dl-bloqueo').innerText().catch(() => ''));
    ver('cinco intentos: queda bloqueado y dice cuánto falta', /bloqueado temporalmente/.test(bloqueo), bloqueo);
    await entrar(p, CAJERO, CLAVE);
    ver('bloqueado: no entra ni con la clave correcta', !adentro(p) && (await enIngreso(p)), p.url());

    // 3. Recuperación: el administrador lo desbloquea desde Usuarios, sin cambiar la clave
    const antes = dato(CAJERO, 'md5(usuario_password)');
    const r = await jefe.p.evaluate(async (id) => {
        const d = new URLSearchParams({ idUsuario: id, csrf_diamond: document.querySelector('meta[name=csrf-token]').content });
        return (await fetch(base_url('desbloquear_usuario'), { method: 'POST', body: d })).status;
    }, dato(CAJERO, 'usuario_id'));
    ver('el administrador lo desbloquea sin tocar la clave', dato(CAJERO, 'usuario_fallos') === '0' && dato(CAJERO, 'md5(usuario_password)') === antes, 'respuesta ' + r);
    await entrar(p, CAJERO, CLAVE);
    ver('desbloqueado: entra con su clave de siempre', adentro(p), p.url());

    // 4. Recargar y otra pestaña conservan la sesión
    await p.reload({ waitUntil: 'load' });
    ver('recargar conserva la sesión', adentro(p) && !(await enIngreso(p)), p.url());
    const q = await c.newPage();
    vigilar(q);
    await q.goto(B + 'renovacion_compras', { waitUntil: 'load' });
    ver('otra pestaña usa la misma sesión', /renovacion_compras/.test(q.url()) && !(await enIngreso(q)), q.url());

    // 5. Otra persona, en otra sucursal, al mismo tiempo
    const z = await persona();
    await entrar(z.p, OTRO, CLAVE);
    const quien = (x) => x.evaluate(() => document.body.innerText).then(limpio);
    const sede = (u) => sql(`select i.negocio_nombre from dipei.usuario u join dipei.info_factura i on i.fk_negocio=u.fk_negocio_id and i.info_estado where usuario_usuario='${u}' limit 1`);
    await p.reload({ waitUntil: 'load' });
    const [uno, dos] = [await quien(p), await quien(z.p)].map((t) => t.toUpperCase());
    ver(
        'dos usuarios a la vez: cada uno ve su sucursal',
        adentro(p) && adentro(z.p) && sede(CAJERO) !== sede(OTRO) && uno.includes(sede(CAJERO).toUpperCase()) && dos.includes(sede(OTRO).toUpperCase()),
        `${sede(CAJERO)} / ${sede(OTRO)} · ${uno.slice(0, 150)} · ${dos.slice(0, 150)}`,
    );

    // 6. Salir en una pestaña cierra la otra; volver atrás no deja trabajar
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.evaluate(() => document.querySelector('[data-dl-salir]').click())]);
    ver('salir: vuelve al inicio y lo dice', (await enIngreso(p)) && /sesi[oó]n/i.test(await aviso(p)), p.url());
    await p.goBack({ waitUntil: 'load' }).catch(() => {});
    ver('volver atrás después de salir: no muestra el tablero', await llegaAlIngreso(p), p.url());
    await q.reload({ waitUntil: 'load' });
    ver('la otra pestaña también quedó sin sesión', await llegaAlIngreso(q), q.url());
    await z.p.reload({ waitUntil: 'load' });
    ver('la otra persona sigue trabajando', adentro(z.p) && !(await enIngreso(z.p)), z.p.url());

    // 7. Sesión vencida: el servidor ya no la conoce
    await z.p.goto(B + 'renovacion_compras', { waitUntil: 'load' });
    const caja = sql('select count(*) from dipei.caja');
    await z.c.clearCookies({ name: 'ci_session_diamond' });
    await Promise.all([
        z.p.waitForNavigation({ waitUntil: 'load' }),
        z.p.evaluate(() => HTMLFormElement.prototype.submit.call(document.querySelector('form[action$="guardar_renovacion"]'))),
    ]);
    ver('sesión vencida: pide ingresar y no registra nada', (await llegaAlIngreso(z.p)) && sql('select count(*) from dipei.caja') === caja, z.p.url());
    await entrar(z.p, OTRO, CLAVE);
    ver('después de vencida puede volver a entrar', adentro(z.p), z.p.url());

    ver('sin errores del servidor ni de JavaScript', errores.length === 0, errores.join(' | '));
    await jefe.b.close();
})()
    .catch((e) => {
        malas++;
        console.log('FALLA la prueba no terminó · ' + limpio(e.stack).slice(0, 700));
    })
    .finally(() => {
        soltar();
        console.log(malas ? `HAY ${malas} FALLA(S)` : 'TODO CUADRA');
        process.exit(malas ? 1 : 0);
    });
