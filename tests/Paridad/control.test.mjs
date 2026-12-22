import {test} from 'node:test';
import assert from 'node:assert/strict';
import {controlar} from './control.mjs';

const php = JSON.stringify({tool:'phpunit',result:'passed',tests:207,passed:207,assertions:946});
const cabecera = '== Paridad diamantes: CodeIgniter A ↔ Laravel B';
const pie = 'TODO IGUAL · reporte: tests/Paridad/salida/diamantes/reporte.md';
const normal = [cabecera,'OK   a','OK   b',pie].join('\r\n');
const caso = (texto, informe=php) => controlar(texto, informe, ['a','b']);

test('acepta CRLF, BOM y casos adicionales',()=>{
    const r=caso('\uFEFF'+normal.replace(pie,'OK   c\n'+pie));
    assert.equal(r.codigo,0);
    assert.equal(r.paridad.nuevos,1);
});
test('conserva fallos sin divulgar detalles',()=>{
    const r=caso(normal.replace('OK   b','FALLA b privado').replace('TODO IGUAL','1 FALLA(S)'));
    assert.equal(r.codigo,1);
    assert.deepEqual(r.paridad.fallos,['b']);
    assert.ok(!JSON.stringify(r).includes('privado'));
});
for (const [nombre,texto] of [
    ['lote parcial con igual total',normal.replace('OK   b','OK   c')],
    ['duplicado',normal.replace(pie,'OK   a\n'+pie)],
    ['ejecuciones concatenadas',normal+'\n'+normal],
    ['fallo oculto por el pie',normal.replace('OK   b','FALLA b')],
    ['registro en curso',normal.replace(pie,'')],
    ['caso omitido',normal.replace(pie,'SKIP c\n'+pie)],
    ['instancia incorrecta',normal.replace('diamantes','otra')],
    ['caso después del cierre',normal+'\nOK c']
]) test(nombre,()=>assert.equal(caso(texto).codigo,2));
test('no acepta resúmenes parciales ni datos malformados',()=>{
    for (const x of ['', '{}',php.replaceAll('207','10'),php+php]) assert.equal(caso(normal,x).codigo,2);
});
test('una prueba PHP sin aprobar impide el estado conforme',()=>{
    assert.equal(caso(normal,php.replace('"passed":207','"passed":206')).codigo,1);
});

import {catalogo} from './control.mjs';
import {panel} from './panel.mjs';

test('el catálogo vigente acepta una pasada completa en orden inverso',()=>{
    const ids=catalogo();
    const texto=[cabecera,...ids.toReversed().map(id=>'OK   '+id),pie].join('\n');
    assert.equal(controlar(texto,php,ids).codigo,0);
});
test('el panel excluye identificadores desconocidos y texto del registro',()=>{
    const r=caso(normal.replace(pie,'FALLA caso_externo detalle_sensible\n'+pie.replace('TODO IGUAL','1 FALLA(S)')));
    const html=panel(r,['a','b']);
    assert.match(html,/Diferencias detectadas/);
    assert.doesNotMatch(html,/caso_externo|detalle_sensible|http-equiv/);
});
test('el panel distingue avance de aprobación',()=>{
    const r=caso(cabecera+'\nFALLA a');
    assert.match(panel(r,['a','b'],true),/1 \/ 2/);
    assert.equal(r.codigo,2);
});

import {requisitosActuales} from './control.mjs';

test('la referencia anterior ya no aprueba por sí sola la versión integrada',()=>{
    const ids=catalogo();
    const texto=[cabecera,...ids.map(id=>'OK   '+id),pie].join('\n');
    const r=controlar(texto,php,ids,requisitosActuales());
    assert.equal(r.codigo,2);
    assert.ok(r.problemas.some(p=>p.includes('4-retroventas')));
    assert.ok(r.problemas.some(p=>p.includes('290')));
    assert.ok(r.problemas.some(p=>p.includes('2077')));
});
test('comprueba presencia de módulos incluso con un recuento suficiente',()=>{
    const requisitos={minimoPHP:207,minimoCasos:3,modulos:['4-ventas']};
    const conCaso=id=>controlar(normal.replace(pie,'OK '+id+'.movimiento\n'+pie),php,['a','b'],requisitos);
    assert.equal(conCaso('4-ventas').codigo,0);
    assert.equal(conCaso('4-otra').codigo,2);
});
