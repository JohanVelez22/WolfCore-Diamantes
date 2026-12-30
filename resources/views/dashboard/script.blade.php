{{-- dashboard/V_Script_Dashboard (referencia). Último bloque de la página: cierra </body></html>. --}}
<script nonce="{{ csp_nonce() }}">
@verbatim
/*Tablero: pide las cifras a GET dashboard/estadisticas y llena las tarjetas (dl-kpi) y el
	carrusel de gráficos (Chart.js 2.9.4, vendor/chart.js, cargado al vuelo). Sin HTML del servidor: solo números
	(textContent). Los bloques que el usuario no puede ver llegan en null y no se dibujan.
	Carrusel accesible: flechas, puntos (tablist), teclas ← → y deslizar con el dedo; sin
	avance automático. Los gráficos toman los colores de la skin (variables CSS) y se repintan
	al cambiar el tema claro/oscuro.*/
(function ($) {
	'use strict';
	var datos = null, graficos = {};
	var dinero = function (v) { var n = Math.round(Number(v) || 0); return (n < 0 ? '-$' : '$') + Math.abs(n).toLocaleString('es-CO'); };
	var entero = function (v) { return (Number(v) || 0).toLocaleString('es-CO'); };
	/*Cifra corta para ejes y tarjetas estrechas: 1,2 M / 350 mil*/
	var corto = function (v) {
		v = Number(v) || 0;
		var a = Math.abs(v), s = v < 0 ? '-$' : '$';
		if (a >= 1e9) { return s + (a / 1e9).toLocaleString('es-CO', { maximumFractionDigits: 1 }) + ' mil M'; }
		if (a >= 1e6) { return s + (a / 1e6).toLocaleString('es-CO', { maximumFractionDigits: 1 }) + ' M'; }
		if (a >= 1e3) { return s + Math.round(a / 1e3).toLocaleString('es-CO') + ' mil'; }
		return s + Math.round(a);
	};
	/*Escribe valor y pie de una tarjeta (si existe en la página)*/
	var tarjeta = function (id, valor, pie) {
		var v = document.getElementById('kpi-' + id), p = document.getElementById('kpi-' + id + '-pie');
		if (v) { v.textContent = valor; v.closest('.dl-kpi').classList.add('dl-kpi-listo'); }
		if (p && pie !== undefined) { p.textContent = pie; }
	};
	/*Color de una variable CSS de la skin (cambia con el tema)*/
	var css = function (nombre, defecto) {
		var v = getComputedStyle(document.documentElement).getPropertyValue(nombre);
		return (v && v.trim()) || defecto;
	};

	function llenarTarjetas(d) {
		if (d.cartera) {
			var c = d.cartera;
			tarjeta('vigentes', entero(c.vigentes), 'Capital ' + dinero(c.capital));
			tarjeta('porvencer', entero(c.por_vencer), 'Próximos ' + c.dias + ' días · ' + dinero(c.por_vencer_valor));
			tarjeta('vencidos', entero(c.vencidos), dinero(c.vencidos_valor));
			tarjeta('remate', entero(c.en_remate), c.en_remate ? 'Pendientes de decisión o retiro' : 'Ninguno');
		}
		if (d.almacen) {
			tarjeta('venta', entero(d.almacen.para_venta), 'Valor ' + dinero(d.almacen.para_venta_valor));
			tarjeta('separados', entero(d.almacen.separados), 'Saldo por cobrar ' + dinero(d.almacen.separados_saldo));
		}
		if (d.caja) {
			var k = d.caja;
			tarjeta('renovaciones', dinero(k.renovaciones.valor), entero(k.renovaciones.n) + ' operaciones');
			tarjeta('retroventas', dinero(k.retroventas.valor), entero(k.retroventas.n) + ' operaciones');
			tarjeta('ventas', dinero(k.ventas.valor), entero(k.ventas.n) + ' operaciones');
			tarjeta('recibidos', dinero(k.recibidos.valor), entero(k.recibidos.n) + ' contratos');
			tarjeta('ingresoshoy', dinero(k.ingresos_hoy), 'Egresos del día ' + dinero(k.egresos_hoy));
			tarjeta('saldo', dinero(k.saldo), 'Ingresos del mes ' + corto(k.ingresos_mes));
		}
	}

	/*Opciones comunes de Chart.js con los colores del tema actual*/
	function opcionesBase(conLeyenda) {
		var texto = css('--dl-texto-suave', '#57616a'), linea = css('--dl-borde', 'rgba(0,0,0,.08)');
		Chart.defaults.global.defaultFontFamily = getComputedStyle(document.body).fontFamily;
		Chart.defaults.global.defaultFontColor = texto;
		return {
			responsive: true, maintainAspectRatio: false, animation: { duration: 400 },
			legend: { display: !!conLeyenda, position: 'bottom', labels: { fontColor: texto, boxWidth: 12, padding: 16 } },
			tooltips: { backgroundColor: css('--dl-inverse', '#0f1c28'), cornerRadius: 10, xPadding: 12, yPadding: 10, displayColors: true },
			scales: {
				xAxes: [{ maxBarThickness: 34, gridLines: { display: false, color: linea }, ticks: { fontColor: texto, maxRotation: 0, autoSkipPadding: 8 } }],
				yAxes: [{ gridLines: { color: linea, zeroLineColor: linea, drawBorder: false }, ticks: { fontColor: texto, beginAtZero: true, maxTicksLimit: 6 } }]
			}
		};
	}

	function dibujarGraficos(d) {
		if (typeof Chart === 'undefined') { return; }
		Object.keys(graficos).forEach(function (k) { graficos[k].destroy(); });
		graficos = {};
		var verde = css('--dl-azul-500', '#1c8c64'), oro = css('--dl-oro-400', '#dfa72e'), rojo = css('--dl-danger', '#b42318'),
			zafiro = css('--dl-info', '#1d65a6'), amatista = css('--dl-purple', '#6b45b0');
		var g = d.graficos, el, o;
		if ((el = document.getElementById('graf-caja')) && g.caja_dia) {
			o = opcionesBase(true);
			o.scales.yAxes[0].ticks.callback = corto;
			o.tooltips.callbacks = { label: function (t, x) { return x.datasets[t.datasetIndex].label + ': ' + dinero(t.yLabel); } };
			graficos.caja = new Chart(el, { type: 'bar', options: o, data: {
				labels: g.caja_dia.map(function (x) { return x.fecha.slice(8); }),
				datasets: [
					{ label: 'Ingresos', data: g.caja_dia.map(function (x) { return x.ingresos; }), backgroundColor: verde },
					{ label: 'Egresos', data: g.caja_dia.map(function (x) { return x.egresos; }), backgroundColor: oro }
				] } });
		}
		if ((el = document.getElementById('graf-operaciones')) && g.operaciones) {
			o = opcionesBase(false);
			o.scales.xAxes[0].ticks.callback = corto;
			o.scales.xAxes[0].gridLines.display = true;
			delete o.scales.xAxes[0].maxBarThickness;
			o.scales.yAxes[0].maxBarThickness = 26;
			o.scales.yAxes[0].gridLines.display = false;
			o.tooltips.callbacks = { label: function (t) { var x = g.operaciones[t.index]; return dinero(x.valor) + ' · ' + entero(x.n) + ' operaciones'; } };
			graficos.operaciones = new Chart(el, { type: 'horizontalBar', options: o, data: {
				labels: g.operaciones.map(function (x) { return x.nombre; }),
				datasets: [{ data: g.operaciones.map(function (x) { return x.valor; }), backgroundColor: [verde, zafiro, css('--dl-success', '#1e7f3a'), oro, amatista] }] } });
		}
		if ((el = document.getElementById('graf-vencimientos')) && g.vencimientos) {
			o = opcionesBase(false);
			o.scales.yAxes[0].ticks.precision = 0;
			o.tooltips.callbacks = { label: function (t) { var x = g.vencimientos[t.index]; return entero(x.cantidad) + ' contratos · ' + dinero(x.valor); } };
			graficos.vencimientos = new Chart(el, { type: 'bar', options: o, data: {
				labels: g.vencimientos.map(function (x, i) { return i === 0 ? 'Esta semana' : 'Desde ' + x.desde.slice(5).split('-').reverse().join('/'); }),
				datasets: [{ data: g.vencimientos.map(function (x) { return x.cantidad; }), backgroundColor: g.vencimientos.map(function (x, i) { return i === 0 ? oro : verde; }) }] } });
		}
		if ((el = document.getElementById('graf-cartera')) && g.cartera_tipo) {
			o = opcionesBase(true);
			delete o.scales;
			o.cutoutPercentage = 64;
			o.legend.position = 'right';
			o.tooltips.callbacks = { label: function (t) { var x = g.cartera_tipo[t.index]; return x.tipo + ': ' + dinero(x.capital) + ' · ' + entero(x.contratos) + ' contratos'; } };
			graficos.cartera = new Chart(el, { type: 'doughnut', options: o, data: {
				labels: g.cartera_tipo.map(function (x) { return x.tipo; }),
				datasets: [{ data: g.cartera_tipo.map(function (x) { return x.capital; }), backgroundColor: [verde, oro, zafiro], borderColor: css('--dl-superficie-solida', '#fff'), borderWidth: 3 }] } });
		}
	}

	/*Carrusel: mueve la pista con transform; los puntos son pestañas (aria-selected)*/
	function iniciarCarrusel() {
		var raiz = document.getElementById('dl-carrusel');
		if (!raiz) { return; }
		var pista = document.getElementById('dl-carrusel-pista'), puntos = document.getElementById('dl-carrusel-puntos');
		var diapos = pista.children, n = diapos.length, actual = 0;
		if (n < 2) { raiz.classList.add('dl-carrusel-uno'); }
		for (var i = 0; i < n; i++) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'dl-carrusel-punto';
			b.setAttribute('role', 'tab');
			b.setAttribute('aria-label', diapos[i].getAttribute('aria-label'));
			b.setAttribute('data-i', i);
			puntos.appendChild(b);
		}
		var ir = function (i) {
			actual = (i + n) % n;
			pista.style.transform = 'translateX(' + (-100 * actual) + '%)';
			for (var j = 0; j < n; j++) {
				diapos[j].setAttribute('aria-hidden', j === actual ? 'false' : 'true');
				puntos.children[j].setAttribute('aria-selected', j === actual ? 'true' : 'false');
				puntos.children[j].tabIndex = j === actual ? 0 : -1;
			}
		};
		document.getElementById('dl-carrusel-ant').addEventListener('click', function () { ir(actual - 1); });
		document.getElementById('dl-carrusel-sig').addEventListener('click', function () { ir(actual + 1); });
		puntos.addEventListener('click', function (e) { var b = e.target.closest('[data-i]'); if (b) { ir(Number(b.getAttribute('data-i'))); } });
		raiz.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowLeft') { ir(actual - 1); e.preventDefault(); }
			if (e.key === 'ArrowRight') { ir(actual + 1); e.preventDefault(); }
		});
		//Deslizar con el dedo (más de 40 px en horizontal)
		var x0 = null;
		pista.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		pista.addEventListener('touchend', function (e) {
			if (x0 === null) { return; }
			var dx = e.changedTouches[0].clientX - x0;
			if (Math.abs(dx) > 40) { ir(actual + (dx < 0 ? 1 : -1)); }
			x0 = null;
		}, { passive: true });
		ir(0);
	}

	/*Carga Chart.js (vendor/chart.js, 2.9.4) una sola vez y después de que app.js inicializó la
		página: si estuviera cargado antes, la demo de gráficos de app.js (initChartJS) buscaría sus
		lienzos de ejemplo y fallaría. Así además no retrasa el primer pintado del Dashboard.*/
	function cargarChart(listo) {
		if (typeof Chart !== 'undefined') { listo(); return; }
		var s = document.createElement('script');
		s.src = base_url('vendor/chart.js/dist/Chart.js?v=2.9.4');
		s.onload = listo;
		document.body.appendChild(s);
	}

	function cargar() {
		document.getElementById('dl-tablero-error').hidden = true;
		$.ajax({ url: base_url('dashboard/estadisticas'), dataType: 'json', headers: { Accept: 'application/json' } })
			.done(function (d) {
				if (!d || !d.ok) { document.getElementById('dl-tablero-error').hidden = false; return; }
				datos = d;
				llenarTarjetas(d);
				cargarChart(function () { dibujarGraficos(d); });
			})
			.fail(function () { document.getElementById('dl-tablero-error').hidden = false; });
	}

	iniciarCarrusel();
	cargar();
	document.getElementById('dl-tablero-reintentar').addEventListener('click', cargar);
	//Repintar los gráficos con los colores del tema nuevo
	new MutationObserver(function () { if (datos) { dibujarGraficos(datos); } })
		.observe(document.documentElement, { attributes: true, attributeFilter: ['data-tema'] });
})(jQuery);
@endverbatim
</script>
</body>
</html>
