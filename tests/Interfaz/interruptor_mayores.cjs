// WCD-UX-040, 041 y 039 · Interruptor «M», fecha de los precios y gramos entre paréntesis.
//   BASE=http://127.0.0.1:8400/ node tests/Interfaz/interruptor_mayores.cjs [carpeta-de-fotos]
// El ingreso en MAYÚSCULAS se prueba en InterruptorMayoresTest: los usuarios de laboratorio llevan punto y el programa no los toma así.
// No guarda nada. CONTRATO= número de un contrato vigente de la sede (por defecto 1001, el de la demostración desde cero).
const {abrir} = require('./laboratorio.cjs');
const fotos = process.argv[2] || '', contrato = process.env.CONTRATO || '1001';
let fallas = 0;
const revisar = (nombre, bien, dato) => { fallas += bien ? 0 : 1; console.log((bien ? 'OK     ' : 'FALLA  ') + nombre + (bien ? '' : '  ' + JSON.stringify(dato))); };
const estado = p => p.$eval('.wc-mayores', e => e.getAttribute('aria-checked')).catch(() => null);
const mayores = p => p.$$eval('aside a[href]', a => a.filter(x => /mayores|vehiculo/.test(x.getAttribute('href'))).length);
(async () => {
	await Promise.all([['prueba.cajero', 1440, 'false'], ['prueba.cajero', 1024, 'false'], ['prueba.jefe', 390, 'false'], ['prueba.admin', 768, 'true']].map(async ([usuario, ancho, inicial]) => {
		const {b, p, err, B} = await abrir({usuario, ancho});
		p.setDefaultTimeout(Number(process.env.ESPERA_MS) || 8000);
		const quien = `${usuario} a ${ancho}: `;
		await p.goto(B + 'dashboard');
		await p.waitForSelector('#wc-cinta-fecha:not([hidden])');
		revisar(quien + 'empieza ' + (inicial === 'true' ? 'con lo mayor' : 'solo con lo menor'), await estado(p) === inicial && (await mayores(p) > 0) === (inicial === 'true'), [await estado(p), await mayores(p)]);
		revisar(quien + 'la franja dice la fecha de los precios', /^(Actualizado: )?\d\d\/\d\d\/\d{4}$/.test(await p.$eval('#wc-cinta-fecha', e => e.innerText.trim())));
		const orden = await p.evaluate(() => ['.dl-buscar-item', '.wc-mayores-item', '.dl-fecha-item', '.dl-barra-der > li:last-child'].map(s => document.querySelector(s).getBoundingClientRect()).map(r => [r.left, r.right]));
		revisar(quien + 'cabe entre el buscador y lo demás', orden[0][1] <= orden[1][0] + 1 && orden[1][1] <= orden[2][0] + 1 && orden[3][1] <= ancho, orden);
		const aire = await p.evaluate(() => { const r = s => document.querySelector(s).getBoundingClientRect(), m = r('.wc-mayores'), marco = innerWidth < 768 ? r('.topnavbar') : r('.dl-barra');
			return {arriba: Math.min(m.top, r('.dl-buscar').top) - marco.top, letraPrimero: r('.wc-mayores > span:first-child').right <= r('.wc-mayores-caja').left}; });
		revisar(quien + 'la M va antes de la casilla y nada queda pegado al borde de arriba', aire.arriba >= 5 && aire.letraPrimero, aire);
		if (fotos) { await p.screenshot({path: `${fotos}/mayores-${usuario}-${ancho}.png`}); }
		await p.goto(B + 'renovacion_compras');
		await Promise.all([p.waitForNavigation(), p.click('.wc-mayores')]);
		revisar(quien + 'cambia y vuelve a la misma pantalla', await estado(p) !== inicial && /renovacion_compras$/.test(p.url()) && (await mayores(p) > 0) !== (inicial === 'true'), [await estado(p), p.url()]);
		if (ancho === 1440) {
			await p.goto(B + 'renovacion_compras_mayores');
			revisar(quien + 'encendido entra a Renovación de mayores', /renovacion_compras_mayores$/.test(p.url()), p.url());
			await Promise.all([p.waitForNavigation(), p.click('.wc-mayores')]);
			revisar(quien + 'al apagarlo en una pantalla de mayores va al panel', /dashboard$/.test(p.url()), p.url());
			await p.goto(B + 'renovacion_compras_mayores');
			await p.waitForURL(/dashboard$/);
			revisar(quien + 'apagado no entra a Renovación de mayores', true);
			await p.waitForLoadState();
			await p.goto(B + 'compras');
			await p.locator('.content-wrapper form #cedula').type('1');
			await p.click('.wc-mayores');
			await p.waitForSelector('.swal-modal');
			revisar(quien + 'con algo escrito pregunta antes de cambiar', /sin guardar/.test(await p.innerText('.swal-modal')) && /compras$/.test(p.url()));
			await p.click('.swal-button--cancel');
		}
		if (usuario === 'prueba.admin') {
			await p.goto(B + 'consulta_compras');
			const ficha = await p.evaluate(async n => { const r = await fetch(base_url('contrato_ficha?tipo=1&numero=' + n), {headers: {'X-Requested-With': 'XMLHttpRequest'}}); return r.text(); }, contrato);
			revisar(quien + 'la ficha trae los gramos en la descripción', /\([\d,]+ g\)/.test(ficha), ficha.slice(0, 200));
		}
		revisar(quien + 'sin errores', err.length === 0, err);
		await b.close();
	}));
	console.log(fallas ? `\nFallas: ${fallas}` : '\nTodo bien.');
	process.exit(fallas ? 1 : 0);
})();
