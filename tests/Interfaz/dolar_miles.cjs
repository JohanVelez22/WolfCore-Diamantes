/* WCD-UX-044 · El dólar del día se escribe y se muestra con punto de mil, y se guarda el mismo número. Al terminar deja el valor que había. */
const {abrir} = require('./laboratorio.cjs');
let fallas = 0;
const revisar = (nombre, bien, dato) => { console.log((bien ? 'OK     ' : 'FALLA  ') + nombre + (bien ? '' : ' ' + JSON.stringify(dato))); if (!bien) { fallas++; } };
(async () => {
	const {b, p, B} = await abrir({usuario: 'prueba.admin', ancho: 1440});
	const abrirPantalla = () => p.goto(B + 'avaluo_joyas');
	const vigente = () => p.evaluate(async url => (await (await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}})).json()).dolar.valor, B + 'precios_oro_vigentes');
	const escribir = async t => { await p.click('#prDolar'); await p.keyboard.press('Control+A'); await p.keyboard.press('Delete'); await p.keyboard.type(t); return p.inputValue('#prDolar'); };
	const guardar = async () => { const r = p.waitForResponse(/precios_oro_guardar/); await p.click('#btnGuardarPrecios'); return (await r).json(); };
	await abrirPantalla();
	const antes = await vigente();
	for (const [tecla, queda] of [['4000', '4.000'], ['950', '950'], ['4012,5', '4.012,5'], ['4012.75', '4.012,75'], ['12345', '12.345'], ['4a0b00', '4.000']]) {
		const v = await escribir(tecla);
		revisar(`al escribir ${tecla} queda ${queda}`, v === queda, v);
	}
	await p.keyboard.press('Backspace');
	revisar('al borrar un número se acomoda el punto', await p.inputValue('#prDolar') === '400', await p.inputValue('#prDolar'));
	for (const [tecla, numero, queda] of [['4321', 4321, '4.321'], ['4321,5', 4321.5, '4.321,50']]) {
		await escribir(tecla);
		const r = await guardar();
		await abrirPantalla();
		revisar(`${tecla} se guarda como ${numero} y vuelve como ${queda}`, r.ok && await vigente() === numero && await p.inputValue('#prDolar') === queda, [r, await vigente(), await p.inputValue('#prDolar')]);
	}
	await escribir(String(antes).replace('.', ','));
	await guardar();
	revisar('queda el valor que había', await vigente() === antes, [antes, await vigente()]);
	await b.close();
	console.log(fallas ? `\n${fallas} por revisar.` : '\nTodo bien.');
	process.exit(fallas ? 1 : 0);
})();
