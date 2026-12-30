/**
 * WCD-UX-017: contratos de mayores y de vehículos de punta a punta en el navegador: crear con doble clic, consultar,
 * imprimir, renovar y retirar. Compara la pantalla con la base y la caja, y revisa que el contrato normal del mismo número no cambie.
 *
 *   node tests/Interfaz/mayores_vehiculos.cjs            diseño nuevo      FOTOS=/carpeta
 *
 * Necesita los contratos de `php artisan wolfcore:demostracion`; cada corrida usa uno de mayores y uno de vehículo. Solo en una copia _prueba.
 */
const { abrir, B, sql } = require('./laboratorio.cjs');
const fs = require('fs');
let malas = 0;
const ver = (t, ok, d = '') => {
    if (!ok) malas++;
    console.log((ok ? 'OK    ' : 'FALLA ') + t + (ok ? '' : ' ' + String(d).replace(/\s+/g, ' ').slice(0, 600)));
};
const numero = (t) => +String(t).replace(/\D/g, '');
(async () => {
    const dir = process.env.FOTOS;
    const s = await abrir({ alto: 1000, escala: dir ? 2 : 1 });
    const p = s.p;
    if (dir) fs.mkdirSync(dir, { recursive: true });
    const foto = async (n) => {
        if (dir) await p.screenshot({ path: `${dir}/${n}.png` });
    };
    const negocio = sql("select fk_negocio_id from dipei.usuario where usuario_usuario='prueba.admin'");
    const aviso = () => p.evaluate(() => [...document.querySelectorAll('.swal-overlay--show-modal, #wcFalla')].map((e) => e.innerText).join(' '));
    const cerrar = async () => {
        for (const b of await p.$$('.swal-overlay--show-modal .swal-button').catch(async () => (await p.waitForLoadState('load'), p.$$('.swal-overlay--show-modal .swal-button')))) await b.click().catch(() => {});
        await p.waitForTimeout(300);
    };
    const envia = async (accion) => {
        const n = p.waitForNavigation({ waitUntil: 'load', timeout: 15000 }).catch(() => 0);
        await accion();
        await n;
        await p.waitForTimeout(900);
    };
    const caja = (id) =>
        sql(`select coalesce(sum(caja_ingreso),0)::int||'|'||coalesce(sum(caja_egreso),0)::int||'|'||count(*) from dipei.caja where fk_compra=${id} and caja_activa`);
    for (const [tipo, sufijo, nombre] of [
        [3, '_mayores', 'mayores'],
        [4, '_vehiculos', 'vehículo'],
    ]) {
        // Crear
        const ced = '99015' + String(Date.now()).slice(-6);
        await p.goto(B + 'compras' + sufijo, { waitUntil: 'networkidle' });
        await p.fill('#cedula', ced);
        await p.press('#cedula', 'Tab');
        await p.waitForTimeout(900);
        await cerrar();
        for (const [c, v] of [
            ['#telefono', '3001234567'],
            ['#nombres', 'PRUEBA'],
            ['#apellidos', nombre.toUpperCase()],
            ['#direccion', 'CALLE 1'],
            ['#email', 'cliente@prueba.local'],
        ])
            await p.fill(c, v);
        await p.evaluate(() => {
            const o = [...document.querySelector('#avaluador').options].find((x) => +x.value > 0);
            $('#avaluador').val(o.value).trigger('change');
            if (!+$('#idCiudad').val()) $('#idCiudad').val('66001').trigger('change');
        });
        let espera;
        if (tipo === 3) {
            espera = 3000000;
            for (let i = 0; i < 3; i++) {
                if (i) {
                    await p.locator('.dl-agregar-articulo button').click();
                    await p.waitForTimeout(900);
                }
                const f = p.locator('#tablaArticulos > tbody > tr').nth(i);
                await f.locator('[name^=Detalle_Articulo]').fill('LOTE ' + (i + 1));
                for (const c of ['Precioso_Oro', 'Peso_Articulo']) if (await f.locator(`[name^=${c}]`).isEnabled()) await f.locator(`[name^=${c}]`).fill('50');
                await f.locator('[name^=Valor_Articulo]').fill('1000000');
            }
        } else {
            espera = 8500000;
            const v = {
                Placa: 'PRB' + String(Date.now()).slice(-3),
                Clase: 'MOTOCICLETA',
                Marca: 'MARCA PRUEBA',
                Servicio: 'PARTICULAR',
                Modelo: '2020',
                Color: 'ROJO',
                Linea: 'LINEA 150',
                Ciudad: 'PEREIRA',
                Cilindraje: '150',
                Motor: 'MOTOR123',
                Chasis: 'CHASIS456',
                Kilometraje: '12000',
            };
            for (const k in v) await p.fill(`[name=${k}_Vehiculo]`, v[k]);
            await p.fill('[name=Valor_Articulo1]', String(espera));
        }
        await p.click('#guardarContrato');
        await p.waitForTimeout(600);
        const dialogo = await p.innerText('dialog[open]').catch(() => '');
        ver(`${nombre}: la confirmación muestra el valor`, dialogo.includes(String(espera).replace(/\B(?=(\d{3})+$)/g, '.')), dialogo + (await aviso()));
        await foto(`${nombre}-1-confirmar`);
        await envia(async () => {
            await p.dblclick('dialog[open] [data-wc-confirmar]', { timeout: 10000 }).catch(() => {});
            await p.locator('.swal-button:has-text("Guardar sin foto")').click({ timeout: 12000 }).catch(() => {});
        });
        const deCliente = `from dipei.compra join dipei.persona on persona_id=fk_persona where persona_cedula='${ced}'`;
        const fila = sql(`select count(*)||'|'||coalesce(sum(compra_valactual),0)::int||'|'||coalesce(min(fk_tipo_compra),0) ${deCliente}`);
        ver(`${nombre}: doble clic crea un solo contrato`, fila === `1|${espera}|${tipo}`, fila + (await aviso()));
        await cerrar();
        if (!fila.startsWith('1|')) continue;
        const [id, num] = sql(`select compra_id||'|'||compra_compra ${deCliente}`).split('|');
        ver(`${nombre}: egreso de caja igual al contrato`, caja(id) === `0|${espera}|1`, caja(id));
        // Consultar e imprimir
        await p.goto(B + 'consulta_compras' + sufijo, { waitUntil: 'networkidle' });
        await p.fill('#cfTexto', num);
        await p.press('#cfTexto', 'Enter');
        await p.waitForSelector(`#cfContrato:not([hidden]) h2:has-text("${num}")`, { timeout: 10000 }).catch(() => {});
        const ficha = await p.innerText('#cfContrato');
        ver(
            `${nombre}: la consulta abre con el número exacto y trae sus datos`,
            (tipo === 3 ? ['LOTE 1', 'LOTE 2', 'LOTE 3', '3.000.000'] : ['MOTOR123', 'CHASIS456', '8.500.000']).every((x) => ficha.includes(x)),
            ficha,
        );
        await foto(`${nombre}-2-consulta`);
        const papel = await s.c.request.get(B + (tipo === 4 ? 'contrato_vehiculo' : 'contrato') + '?idCompra=' + id);
        ver(`${nombre}: contrato impreso`, papel.status() === 200 && (await papel.body()).subarray(0, 4).toString() === '%PDF', papel.status());

        // Renovar uno de la demostración y retirarlo
        const [viejo, vnum, capital] = sql(
            `select compra_id||'|'||compra_compra||'|'||compra_valactual::int from dipei.compra join dipei.persona on persona_id=fk_persona where persona_apellido='DEMOSTRACION' and fk_tipo_compra=${tipo} and fk_estado_compra=1 and fk_negocio=${negocio} and compra_compra>10000000 and (dipei.fn_compra_liquidacion(compra_id, current_date)).debe>0 order by 1 limit 1`,
        ).split('|');
        if (!viejo) {
            ver(`${nombre}: hace falta correr wolfcore:demostracion`, false);
            continue;
        }
        const gemelos = () => sql(`select string_agg(compra_id||':'||compra_fecvenci||':'||fk_estado_compra, ',' order by compra_id) from dipei.compra where compra_compra=${vnum} and fk_negocio=${negocio} and compra_id<>${viejo}`);
        const antes = gemelos(),
            c0 = caja(viejo).split('|').map(Number);
        await p.goto(B + 'renovacion_compras' + sufijo, { waitUntil: 'networkidle' });
        await p.fill('#rnTexto', vnum);
        await p.press('#rnTexto', 'Enter');
        await p.waitForSelector(`#rnContrato h2:has-text("${vnum}")`, { timeout: 10000 }).catch(() => {});
        const mes = numero(await p.locator('.rn-mes:has-text("Pagar 1 mes") strong.rn-num').first().innerText());
        await p.locator('.rn-mes:has-text("Pagar 1 mes")').first().click();
        await p.waitForTimeout(400);
        await foto(`${nombre}-3-renovar`);
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        await envia(() => p.dblclick('dialog[open] [data-wc-confirmar]', { timeout: 10000 }).catch(() => {}));
        const c1 = caja(viejo).split('|').map(Number);
        ver(`${nombre}: renovar un mes entra una vez a caja (${mes})`, c1[0] - c0[0] === mes && c1[2] - c0[2] === 1, c1 + ' ' + (await aviso()));
        await cerrar();
        // Retirar
        await p.goto(B + 'retroventa_compras' + sufijo, { waitUntil: 'networkidle' });
        await p.locator('#compra_compra').first().fill(vnum);
        await p.locator('#compra_compra').first().press('Tab');
        await p.waitForTimeout(1200);
        await p.waitForFunction(() => !window.jQuery.active);
        await cerrar();
        await p.click('#btnAgregar');
        await p.waitForTimeout(600);
        const total = numero(await p.inputValue('[name=Total_Retroventa]'));
        await foto(`${nombre}-4-retirar`);
        await p.locator('.card-footer button[type=submit]:visible').last().click();
        await p.waitForTimeout(500);
        await envia(async () => {
            if (await p.isVisible('dialog[open] [data-wc-confirmar]')) await p.dblclick('dialog[open] [data-wc-confirmar]', { timeout: 10000 }).catch(() => {});
        });
        const c2 = caja(viejo).split('|').map(Number);
        ver(
            `${nombre}: retirar cobra el total de la pantalla (${total}, capital ${capital}) y cierra el contrato`,
            total >= +capital && c2[0] - c1[0] === total && sql(`select fk_estado_compra from dipei.compra where compra_id=${viejo}`) !== '1',
            c2 + ' ' + (await aviso()),
        );
        await foto(`${nombre}-5-retirado`);
        ver(`${nombre}: los contratos del mismo número en los otros tipos no cambiaron`, gemelos() === antes, gemelos() + ' / ' + antes);
        await cerrar();
    }
    const errores = s.err.filter((e) => !/Failed to load|cámara/.test(e));
    console.log(malas ? malas + ' fallas' : 'TODO OK', errores.slice(0, 5));
    await s.b.close();
    process.exit(malas || errores.length ? 1 : 0);
})().catch((e) => {
    console.log('ERROR', e.message.slice(0, 900));
    process.exit(1);
});
