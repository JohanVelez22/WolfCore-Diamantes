/**
 * WCD-QA-002. Valida una sola ejecución sin copiar mensajes, datos ni respuestas.
 * node tests/Paridad/control.mjs paridad-completa.log phpunit-completo.log
 * 0: conforme, 1: diferencias, 2: evidencia incompleta o inconsistente.
 */
import {readFileSync, readdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';

export function catalogo() {
    const ids = readFileSync(new URL('./casos-diamantes.txt', import.meta.url), 'utf8').trim().split(/\r?\n/);
    if (ids.length < 1304 || ids.some(id => !/^[\w.-]+$/.test(id))) throw Error('Referencia incompleta');
    return ids;
}

// WCD-QA-003. El catálogo histórico no cubre los módulos incorporados en el PR 4.
export function requisitosActuales() {
    const modulos = readdirSync(new URL('./casos/', import.meta.url))
        .filter(nombre => nombre.endsWith('.php')).map(nombre => nombre.slice(0, -4));
    return {modulos, minimoCasos:2077, minimoPHP:290};
}

export function controlar(texto, resumen, referencia, requisitos = {modulos:[], minimoCasos:0, minimoPHP:207}) {
    const problemas = new Set();
    const vistos = new Set();
    const modulosVistos = new Set();
    const fallos = [];
    const adicionales = {};
    const base = new Set(referencia);
    if (!base.size || base.size !== referencia.length) problemas.add('Referencia vacía o repetida');
    let errores = 0;
    let abierto = false;
    let cerrado = false;
    let nuevos = 0;
    let inicio = false;
    for (const linea of texto.replace(/^\uFEFF/, '').split(/\r?\n/)) {
        if (!linea.trim()) continue;
        if (linea.startsWith('== Paridad ')) {
            if (inicio) problemas.add('Hay más de una ejecución');
            inicio = true;
            abierto = linea.startsWith('== Paridad diamantes: ');
            if (!abierto) problemas.add('Instancia incorrecta');
            continue;
        }
        const fin = linea.match(/^(TODO IGUAL|([1-9]\d*) FALLA\(S\))\s+.*reporte: tests\/Paridad\/salida\/diamantes\/reporte\.md\s*$/);
        if (fin) {
            if (!abierto || cerrado || Number(fin[2] ?? 0) !== errores) problemas.add('Cierre inconsistente');
            cerrado = true;
            abierto = false;
            continue;
        }
        const caso = linea.match(/^(OK|FALLA)\s+([\w.-]+)(?:\s|$)/);
        if (!caso) {
            if (/^(OK|FALLA|SKIP|OMITID|PHP Fatal|Fatal error|TODO IGUAL)/i.test(linea)) problemas.add('Salida incompleta o no reconocida');
            continue;
        }
        if (!abierto) problemas.add('Caso fuera de la ejecución');
        const id = caso[2];
        if (vistos.has(id)) problemas.add('Caso duplicado');
        vistos.add(id);
        modulosVistos.add(id.split('.')[0]);
        if (!base.has(id)) {
            nuevos++;
            const prefijo = id.split('.')[0];
            const grupo = requisitos.modulos.includes(prefijo) ? prefijo : 'otros';
            adicionales[grupo] ??= {total:0, errores:0};
            adicionales[grupo].total++;
            if (caso[1] === 'FALLA') adicionales[grupo].errores++;
        }
        if (caso[1] === 'FALLA') {
            errores++;
            if (base.has(id)) fallos.push(id);
        }
    }
    if (!inicio || !cerrado) problemas.add('Falta inicio o cierre');
    const faltan = referencia.filter(id => !vistos.has(id));
    if (faltan.length) problemas.add('Faltan casos de referencia');
    const ausentes = requisitos.modulos.filter(id => !modulosVistos.has(id));
    if (ausentes.length) problemas.add('Módulos sin resultados: '+ausentes.join(', '));
    if (vistos.size < requisitos.minimoCasos) problemas.add('Se requieren al menos '+requisitos.minimoCasos+' casos distintos');
    let php = null;
    try {
        const j = JSON.parse(resumen.trim());
        if (j.tool !== 'phpunit' || !Number.isSafeInteger(j.tests) || j.tests < 1 ||
            !Number.isSafeInteger(j.passed) || j.passed < 0 || j.passed > j.tests ||
            !Number.isSafeInteger(j.assertions) || j.assertions < 1 ||
            !['passed','failed'].includes(j.result)) throw Error();
        php = {total:j.tests, aprobadas:j.passed, comprobaciones:j.assertions, conforme:j.result==='passed' && j.passed===j.tests};
        if (j.tests < requisitos.minimoPHP) problemas.add('Se requieren al menos '+requisitos.minimoPHP+' pruebas PHP');
    } catch {
        problemas.add('Resumen PHPUnit inválido');
    }
    const codigo = problemas.size ? 2 : (errores || !php?.conforme ? 1 : 0);
    return {codigo, estado:['conforme','diferencias','incompleto'][codigo], php,
        paridad:{referencia:base.size, recibidos:vistos.size, nuevos, adicionales, errores, fallos, faltan},
        problemas:[...problemas]};
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    try {
        if (process.argv.length !== 4) throw Error();
        const leer = ruta => readFileSync(ruta, 'utf8');
        const referencia = catalogo();
        const resultado = controlar(leer(process.argv[2]), leer(process.argv[3]), referencia, requisitosActuales());
        console.log(JSON.stringify(resultado,null,2));
        process.exitCode = resultado.codigo;
    } catch {
        console.error('Indique un registro de paridad y un resumen PHPUnit legibles.');
        process.exitCode = 2;
    }
}
