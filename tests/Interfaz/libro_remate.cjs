// WCD-REQ-019 · Libro de remate mayores: se compra como siempre, con el contrato escrito a mano, y la compra sale en el libro con su PDF.
//   BASE=http://127.0.0.1:8400/ node tests/Interfaz/libro_remate.cjs [carpeta-de-fotos]
// Guarda una compra ficticia: solo en una copia _prueba.
const fs = require('fs');
const {abrir} = require('./laboratorio.cjs');
// CONTRATO= número de un contrato de la sede; por defecto 1003, el de la demostración desde cero
const fotos = process.argv[2] || '', contrato = process.env.CONTRATO || '1003';
let fallas = 0;
const revisar = (nombre, bien, dato) => { fallas += bien ? 0 : 1; console.log((bien ? 'OK     ' : 'FALLA  ') + nombre + (bien ? '' : '  ' + JSON.stringify(dato))); };
(async () => {
	const {b, p, c, err, B} = await abrir({usuario: 'prueba.admin', ancho: 1440});
	const foto = async n => { if (fotos) { await p.screenshot({path: `${fotos}/libro-${n}.png`, fullPage: true}); } };
	const filas = () => p.$$eval('.rm-tabla tbody tr', t => t.map(f => [...f.children].map(x => x.innerText.trim())));
	await p.goto(B + 'libro_remate_mayores');
	const antes = (await filas()).length;
	await p.goto(B + 'vencidas_compras_almacen_mayores', {waitUntil: 'networkidle'});
	await p.fill('#contrato', contrato);
	await p.press('#contrato', 'Tab');
	await p.waitForTimeout(900);
	await p.evaluate(() => { if (document.querySelector('.swal-overlay--show-modal')) { swal.close(); } const o = [...document.querySelector('#avaluador').options].find(x => +x.value > 0); $('#avaluador').val(o.value).trigger('change'); });
	for (const [k, v] of Object.entries({detalle1: 'CADENA FICTICIA', peso1: '6.1', valor1: '2745000', valorMinimo1: '2928000'})) { await p.fill('#' + k, v); }
	await p.press('#valorMinimo1', 'Tab');
	await foto('compra');
	await Promise.all([p.waitForURL(/print=qr/, {timeout: 20000}), p.locator('.card-footer button[type=submit]').last().click()]);
	await p.waitForTimeout(800);
	const idCompra = new URL(p.url()).searchParams.get('idCompra');
	revisar('la compra se guarda como siempre', Number(idCompra) > 0, p.url());
	await p.goto(B + 'vencidas_compras_almacen_mayores');
	await Promise.all([p.waitForNavigation(), p.click('a[href*=libro_remate_mayores]')]);
	const hoy = await filas(), nueva = hoy.at(-2) || [], total = hoy.at(-1) || [];
	revisar('sale en el libro de hoy con contrato, gramos, compra y venta', hoy.length === (antes || 1) + 1 && nueva[2] === contrato && nueva[3] === 'CADENA FICTICIA (6,1 g)' && nueva[4] === '$2.745.000' && nueva[5] === '$2.928.000' && total[0] === 'Total', hoy);
	await foto('pantalla');
	await p.fill('#rmNumero', nueva[0]);
	await Promise.all([p.waitForNavigation(), p.click('.rm button:has-text("Ver")')]);
	revisar('por número sale solo esa compra', (await filas()).length === 2, await filas());
	const r = await c.request.get(await p.getAttribute('a[href*="formato=pdf"]', 'href'));
	const pdf = await r.body();
	revisar('el PDF abre', r.status() === 200 && pdf.subarray(0, 4).toString() === '%PDF', r.status());
	if (fotos) { fs.writeFileSync(`${fotos}/libro.pdf`, pdf); }
	await p.setViewportSize({width: 390, height: 800});
	revisar('en celular no se sale de lado', await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
	await foto('celular');
	revisar('sin errores', err.length === 0, err);
	await b.close();
	console.log(fallas ? `\nFallas: ${fallas}` : '\nTodo bien.');
	process.exit(fallas ? 1 : 0);
})();
