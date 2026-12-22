/**
 * WCD-QA-002. Renderiza solo los identificadores del catálogo y los conteos.
 * Uso: node tests/Paridad/panel.mjs registro-paridad registro-phpunit salida.html [--seguir]
 */
import {readFileSync, writeFileSync, renameSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {resolve} from 'node:path';
import {catalogo, controlar, requisitosActuales} from './control.mjs';

export function panel(resultado, ids, seguir = false) {
    const {paridad:p, php} = resultado;
    const pendientes = new Set(p.faltan);
    const fallos = new Set(p.fallos);
    const grupos = new Map();
    for (const id of ids) {
        const grupo = /^\d-/.test(id) ? id.split('.')[0] : '0-transversales';
        if (!grupos.has(grupo)) grupos.set(grupo, {total:0, pendientes:0, errores:0});
        const fila = grupos.get(grupo);
        fila.total++;
        if (pendientes.has(id)) fila.pendientes++;
        if (fallos.has(id)) fila.errores++;
    }
    for (const [id, extra] of Object.entries(p.adicionales)) {
        grupos.set((id==='otros'?'0-otros':id)+' (adicionales)',{total:extra.total,pendientes:0,errores:extra.errores});
    }
    const filas = [...grupos].sort(([a],[b])=>a.localeCompare(b)).map(([id,f])=>{
        const nombre = id.slice(2).replaceAll('-',' ');
        const n = f.total-f.pendientes;
        return `<tr><td>${id[0]==='0'?'General':'Ola '+id[0]}</td><th scope="row">${nombre}</th><td>${n} / ${f.total}</td><td><progress aria-label="${nombre}" max="${f.total}" value="${n}"></progress></td><td class="${f.errores?'rojo':''}">${f.errores}</td></tr>`;
    }).join('');
    const recibidos = ids.length-pendientes.size;
    const sello = new Date().toLocaleString('es-CO');
    const titulo = resultado.codigo===0?'Ejecución conforme':p.errores?'Diferencias detectadas':resultado.codigo===1?'Revisar PHPUnit':'Verificación pendiente';
    return `<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${seguir?'<meta http-equiv="refresh" content="20">':''}
<title>Diamantes · Control de pruebas</title>
<style>
*{box-sizing:border-box}body{background:#edf3f7;color:#17364d;font:16px/1.45 system-ui;margin:0 auto;padding:3vw;max-width:1100px}header,section{padding:clamp(16px,3vw,32px);border-radius:15px;margin:14px 0;background:white}header{background:#12334c;color:white}small{font-weight:600;letter-spacing:.06em}h1{line-height:1.1;margin:.55em 0}h2{margin:0 0 10px}aside{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}article{background:#fff;padding:18px;border-radius:12px}b{display:block;font-size:clamp(22px,3vw,33px);color:#066353}.rojo{color:#a33121;font-weight:700}section{overflow:auto}table{width:100%;text-align:left;border-collapse:collapse}th,td{padding:.62em .45em;border-bottom:1px solid #dbe6e9}thead{background:#e3f4f0}tbody th:first-letter{text-transform:uppercase}progress{width:100%;accent-color:#067968}code{overflow-wrap:anywhere}summary{cursor:pointer} @media(max-width:650px){aside{grid-template-columns:1fr 1fr}table{font-size:13px}td:nth-child(4),th:nth-child(4){display:none}}@media print{tr{break-inside:avoid}header{color:black}}
</style>
<header><small>WOLFCORE DIAMANTES · LABORATORIO LOCAL</small><h1>${titulo}</h1>Lectura del ${sello} · ${seguir?'Recarga automática cada 20 segundos':'Corte de resultados'}</header>
<aside><article>PHPUnit<b>${php?php.aprobadas+' / '+php.total:'Sin cierre'}</b></article><article>Referencia histórica<b>${recibidos} / ${ids.length}</b></article><article>Sin ejecutar de la referencia<b>${pendientes.size}</b></article><article>Diferencias<b class="${p.errores?'rojo':''}">${p.errores}</b></article></aside>
<section><h2>Lectura del resultado</h2>
<p>Casos únicos del registro completo: ${p.recibidos}. De ellos, ${p.nuevos} son adicionales a la referencia histórica.</p>
${php?'<p>PHPUnit registró '+php.comprobaciones+' comprobaciones. '+(php.conforme?'Todas las pruebas declaradas pasaron.':'Hay pruebas PHP sin aprobar.')+'</p>':''}
${resultado.problemas.length?'<p>'+resultado.problemas.join(' · ')+'</p>':''}
${p.fallos.length?'<p class="rojo">Casos con diferencias</p><code>'+p.fallos.join('<br>')+'</code>':''}
<p>Las filas adicionales cuentan resultados observados fuera del catálogo histórico. Su cobertura total requiere contrastar el inventario actual.</p>
<p>Se evalúa un registro de paridad y un resumen de PHPUnit. Los archivos no acreditan por sí solos que procedan de la misma revisión. Este control no autoriza el despliegue.</p></section>
<section><h2>Paridad entre CodeIgniter y Laravel</h2><table><thead><tr><th>Etapa</th><th>Módulo</th><th>Recibidos</th><th>Avance</th><th>Fallos</th></tr></thead><tbody>${filas}</tbody></table></section>
${pendientes.size?'<section><details><summary>Ver casos pendientes</summary><code>'+p.faltan.join('<br>')+'</code></details></section>':''}</html>`;
}

if (process.argv[1] && resolve(process.argv[1])===fileURLToPath(import.meta.url)) {
    const [log, resumen, destino, modo] = process.argv.slice(2);
    if (!log || !resumen || !destino?.endsWith('.html') || (modo && modo!=='--seguir')) {
        throw Error('Se requieren dos registros y un archivo de salida .html');
    }
    const ids = catalogo();
    const hasta = Date.now()+3600000;
    const leer = ruta => {
        const bin = readFileSync(ruta);
        return bin.toString(bin[0]===255 && bin[1]===254?'utf16le':'utf8');
    };
    function actualizar() {
        const texto = leer(log);
        const r = controlar(texto,leer(resumen),ids,requisitosActuales());
        const terminado = /^((\d+) FALLA\(S\)|TODO IGUAL).*reporte:/m.test(texto);
        const seguir = modo==='--seguir' && !terminado && Date.now()<hasta;
        const tmp = destino+'.'+process.pid+'.tmp';
        writeFileSync(tmp,panel(r,ids,seguir));
        renameSync(tmp,destino);
        if (seguir) setTimeout(actualizar,15000);
        else process.exitCode = r.codigo;
    }
    actualizar();
}
