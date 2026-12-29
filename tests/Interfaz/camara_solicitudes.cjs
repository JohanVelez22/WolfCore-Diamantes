/**
 * WCD-FIX-039 (caso preparado por Codex, avance 69): solicitudes de cámara. Aislada y sin cámara real: la respuesta del
 * navegador se simula. Doble apertura, respuesta tardía, salir de la página, cancelar, permiso negado y reintento.
 *
 *   node tests/Interfaz/camara_solicitudes.cjs
 *   VISTA=/ruta/V_Fotos_Compra.php   la misma prueba contra la vista de CodeIgniter
 */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_PACKAGE || 'playwright');
const vista = fs.readFileSync(process.env.VISTA || path.resolve(__dirname, '../../resources/views/compras/ingresos/fotos_compra.blade.php'), 'utf8');
(async () => {
    const browser = await chromium.launch({ channel: process.env.CHROME_CHANNEL || undefined });
    try {
        const page = await browser.newPage();
        await page.setContent(vista.slice(vista.indexOf('<!-- INICIO'), vista.indexOf('<script')));
        await page.addScriptTag({ content: vista.slice(vista.indexOf('let video ='), vista.indexOf('function tomarFoto()')) });
        await page.evaluate(async () => {
            const peticiones = [],
                avisos = [];
            window.swal = (...args) => avisos.push(args);
            const verificar = (ok, texto) => {
                if (!ok) throw new Error(texto);
            };
            const captura = () => {
                const pista = {
                    parada: false,
                    stop() {
                        this.parada = true;
                    },
                };
                return { pista, getTracks: () => [pista] };
            };
            const video = document.getElementById('video'),
                abrir = document.getElementById('btnAbrirCamara');
            Object.defineProperty(video, 'srcObject', { value: null, writable: true });
            Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: () => new Promise((resolve, reject) => peticiones.push({ resolve, reject })) } });
            const primera = abrirCamara();
            abrirCamara();
            verificar(peticiones.length === 1, 'Doble apertura');
            cerrarCamara();
            const segunda = abrirCamara(),
                anterior = captura(),
                actual = captura();
            peticiones[1].resolve(actual);
            await segunda;
            peticiones[0].resolve(anterior);
            await primera;
            verificar(anterior.pista.parada && !actual.pista.parada && video.srcObject === actual, 'La respuesta tardía reemplazó la cámara');
            dispatchEvent(new Event('pagehide'));
            verificar(actual.pista.parada && !video.srcObject && !abrir.disabled, 'No se liberó la cámara');
            const cancelada = abrirCamara();
            cerrarCamara();
            peticiones[2].reject({ name: 'NotAllowedError' });
            await cancelada;
            verificar(!avisos.length, 'Aviso tras cancelar');
            const intento = abrirCamara();
            peticiones[3].reject({ name: 'NotAllowedError' });
            await intento;
            verificar(avisos.length === 1 && !abrir.disabled && /permiso/.test(avisos[0][1]), 'Permiso denegado');
            const ultimo = abrirCamara(),
                final = captura();
            peticiones[4].resolve(final);
            await ultimo;
            cerrarCamara();
            verificar(final.pista.parada && !abrir.disabled, 'Reintento o cierre');
        });
        console.log('OK    doble apertura, respuesta tardía, salida, cancelación, permiso denegado y reintento');
        console.log('TODO CUMPLE');
    } finally {
        await browser.close();
    }
})().catch((e) => {
    console.error('FALLA', e);
    process.exitCode = 1;
});
