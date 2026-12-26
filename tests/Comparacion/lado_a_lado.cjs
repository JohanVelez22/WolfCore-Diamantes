/**
 * WCD-QA-006: hace las mismas operaciones en el programa original y en el nuevo, cada uno sobre su copia, y compara lo que mostró la pantalla
 * y todo lo que quedó escrito en la base.
 *
 *   node tests/Comparacion/lado_a_lado.cjs                 todas
 *   node tests/Comparacion/lado_a_lado.cjs caja ventas     solo esos grupos
 *   DIA=2026-12-17 node tests/Comparacion/lado_a_lado.cjs dia   repite lo que se hizo ese día en la sede (sin DIA, el último día completo)
 *   INFORME=/ruta/informe.md                               deja además el detalle en un archivo (no versionarlo: lleva datos de la copia)
 *
 * Las dos copias deben partir iguales: vuelva a crearlas antes de cada corrida (docs/enterprise/LADO-A-LADO.md).
 */
const { env, LADOS, marcar, cambios, comparar } = require('./entorno.cjs');
const pantallas = require('./pantallas.cjs');
const { conocida } = require('./conocidas.cjs');
const { casos, diaReal, iniciar } = require('./casos.cjs');
const fs = require('fs');
/** {a: {b: 1}} pasa a {'a.b': '1'}: así cada diferencia nombra el campo exacto de la pantalla. */
const hojas = (o, antes = '') => Object.assign({}, ...Object.entries(o).map(([k, v]) => (v && typeof v === 'object' ? hojas(v, `${antes}${k}.`) : /^(aviso|agregar|alternar)$/.test(k) ? { [antes + k]: v ? 'avisó' : '' } : { [antes + k]: String(v ?? '') })));
(async () => {
    const grupos = process.argv.slice(2);
    const { sede, hoy } = iniciar(env.USUARIO);
    const S = await Promise.all(LADOS.map((l) => pantallas.abrir(l, env)));
    const cuenta = { igual: 0, sabida: 0, distinto: 0, 'sin datos': 0 };
    const informe = [`# Lado a lado, sede ${sede}, ${hoy}`, ''];
    const nuevas = new Set();
    // Las del día real se leen de la copia; se hacen antes de las reglas, que descuadran los consecutivos
    const todas = [...casos.filter((c) => c.grupo !== 'reglas'), ...(!grupos.length || grupos.includes('dia') ? diaReal() : []), ...casos.filter((c) => c.grupo === 'reglas')];
    for (const c of todas.filter((c) => !grupos.length || grupos.includes(c.grupo))) {
        let datos;
        try {
            datos = c.datos();
        } catch (e) {
            cuenta['sin datos']++;
            console.log(`SIN DATOS  ${c.grupo}: ${c.nombre} · ${e.message.slice(0, 160)}`);
            continue;
        }
        const antes = LADOS.map(marcar);
        const r = await Promise.all(S.map((s) => pantallas[c.hace](s, datos).catch((e) => ({ excepcion: e.message.split('\n')[0] }))));
        await S[0].p.waitForTimeout(150);
        const despues = LADOS.map((l, i) => cambios(l, antes[i]));
        const dif = comparar(despues[0], despues[1], nuevas);
        const visto = r.map((x) => hojas(x.visto || {}));
        for (const n of new Set(visto.flatMap(Object.keys))) if (visto[0][n] !== visto[1][n]) dif.push(`pantalla.${n}: original «${visto[0][n] ?? ''}», nuevo «${visto[1][n] ?? ''}»`);
        // De los avisos importa si el programa aceptó, rechazó o falló; la redacción cambia entre los dos y solo va al informe
        for (const k of ['rechazo', 'falla', 'excepcion']) if (!r[0][k] !== !r[1][k]) dif.push(`${k}: original «${r[0][k] || 'no'}», nuevo «${r[1][k] || 'no'}»`);
        if (!r[0].rechazo && (r[0].url || '') !== (r[1].url || '')) dif.push(`página siguiente: original «${r[0].url}», nuevo «${r[1].url}»`);
        const errores = S.flatMap((s, i) => s.p.errores.splice(0).map((e) => `${LADOS[i].nombre}: ${e}`));
        const escritas = Object.entries(despues[0]).filter(([, x]) => x.filas.length).map(([t, x]) => `${t} ${x.filas.length}`).join(', ');
        const nada = !escritas && !r[0].rechazo && !r[0].aviso && !/estado=null/.test(r[0].url || '');
        const estado = nada || r.some((x) => x.falla || x.excepcion) ? 'distinto' : !dif.length ? 'igual' : dif.every((d) => conocida(d, c.sabida)) ? 'sabida' : 'distinto';
        const reglas = [...new Set(dif.map((d) => conocida(d, c.sabida)?.regla).filter(Boolean))].join('; ');
        cuenta[estado]++;
        const linea = { igual: 'IGUAL    ', sabida: 'SABIDA   ', distinto: 'DISTINTO ' }[estado] + ` ${c.grupo}: ${c.nombre}`;
        console.log(linea + (estado === 'igual' ? '' : `${reglas ? ` · ${reglas}` : ''}${nada ? ' · no se escribió nada' : ''}\n    ${[...dif, ...errores].map((x) => x.slice(0, 420)).join('\n    ')}`));
        informe.push(`## ${linea}`, '', `Datos: \`${JSON.stringify(datos)}\``, '', `Escribió: ${escritas || 'nada'}. ${r[0].rechazo || r[0].aviso ? `El original avisó: «${r[0].rechazo || r[0].aviso}». El nuevo: «${r[1].rechazo || r[1].aviso || 'nada'}».` : ''}`, '', ...[...dif, ...errores].map((x) => `* ${x}`), '');
    }
    const resumen = `${cuenta.igual} iguales, ${cuenta.sabida} con diferencia ya conocida, ${cuenta.distinto} distintas, ${cuenta['sin datos']} sin datos para probar`;
    console.log(`\n${resumen}\nColumnas que solo tiene el nuevo: ${[...nuevas].sort().join(', ') || 'ninguna'}`);
    if (process.env.INFORME) fs.writeFileSync(process.env.INFORME, [...informe, resumen, ''].join('\n'));
    for (const s of S) await s.b.close();
    process.exit(cuenta.distinto ? 1 : 0);
})();
