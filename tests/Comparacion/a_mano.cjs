/**
 * WCD-QA-006: para comparar operaciones hechas a mano. La persona hace lo mismo en los dos programas, en el mismo orden, y este guion dice si las
 * dos bases quedaron iguales.
 *
 *   node tests/Comparacion/a_mano.cjs empezar     anota el punto de partida
 *   (se hacen las operaciones en los dos programas)
 *   node tests/Comparacion/a_mano.cjs comparar    compara todo lo escrito desde ese punto; se puede repetir
 *
 * El punto de partida se guarda en .env.comparacion.inicio, que no se versiona.
 */
const { LADOS, marcar, cambios, comparar, archivo } = require('./entorno.cjs');
const { CONOCIDAS } = require('./conocidas.cjs');
const fs = require('fs');
const inicio = archivo + '.inicio';
const orden = process.argv[2];
if (orden === 'empezar') {
    fs.writeFileSync(inicio, JSON.stringify({ bases: LADOS.map((l) => l.base), marcas: LADOS.map(marcar) }));
    console.log('Listo. Haga las mismas operaciones, en el mismo orden, en los dos programas y después ejecute: node tests/Comparacion/a_mano.cjs comparar');
} else if (orden === 'comparar') {
    if (!fs.existsSync(inicio)) throw new Error('Primero ejecute: node tests/Comparacion/a_mano.cjs empezar');
    const { bases, marcas } = JSON.parse(fs.readFileSync(inicio, 'utf8'));
    if (bases.join() !== LADOS.map((l) => l.base).join()) throw new Error('El punto de partida es de otras bases: ejecute de nuevo "empezar"');
    const [a, b] = LADOS.map((l, i) => cambios(l, marcas[i]));
    const dif = comparar(a, b).map((d) => [d, Object.values(CONOCIDAS).find((c) => c.siempre && c.campos.test(d.split(': ')[0]))]);
    for (const [t, x] of Object.entries(a)) if (x.filas.length || b[t].filas.length) console.log(`${t}: ${x.filas.length} filas en el original, ${b[t].filas.length} en el nuevo`);
    const nuevas = dif.filter(([, c]) => !c);
    for (const [d, c] of dif) console.log(`${c ? 'SABIDA   ' : 'DISTINTO '} ${d}${c ? ` · ${c.regla}` : ''}`);
    console.log(nuevas.length ? `\n${nuevas.length} diferencias por revisar. Si una operación se hizo en distinto orden o solo en un programa, es lo primero que hay que mirar.` : `\nSin descuadres${dif.length ? `: ${dif.length} diferencias, todas conocidas` : ''}`);
    process.exit(nuevas.length ? 1 : 0);
} else console.log('Use: node tests/Comparacion/a_mano.cjs empezar | comparar');
