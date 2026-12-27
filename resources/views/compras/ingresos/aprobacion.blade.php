{{-- WCD-FIN-015 · Contrato de valor alto (R-013): lo aprueba un administrador. El cajero lo pide aquí con el motivo y lo
     escrito queda como precontrato. La regla la aplica la base (dipei.fn_compra_nueva).
     WCD-FIN-018 · También cuando un artículo queda por su valor sugerido o por menos; por encima solo se avisa (R-015). --}}
<style nonce="{!! csp_nonce() !!}">
	.wc-apr { margin: 0 1.25rem 1.25rem; padding: 16px 18px; border: 1px solid var(--dl-borde, #c5d0dc); border-left: 8px solid #175cd3; border-radius: 12px; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); font-size: 1.125rem; }
	.wc-apr[data-estado="aprobado"] { border-left-color: #157347; } .wc-apr[data-estado="pendiente"], .wc-apr[data-estado="pedir"] { border-left-color: #b54708; }
	.wc-apr p { margin: 0; overflow-wrap: anywhere; } .wc-apr-titulo { font-size: 1.25rem; font-weight: 700; }
	.wc-apr-lista { margin: 8px 0 0; padding-left: 1.25rem; font-weight: 600; } .wc-apr-lista:empty { display: none; }
	.wc-apr-campos { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 12px 16px; align-items: end; margin-top: 12px; }
	.wc-apr-campos label { display: block; margin: 0 0 4px; font-weight: 700; justify-content: flex-start; }
	.wc-apr-campos .form-control { width: 100%; min-height: 52px; font-size: 1.125rem; }
	.wc-apr .btn { min-height: 52px; padding: 10px 20px; font-size: 1.125rem; font-weight: 700; white-space: normal; }
	.wc-apr :focus-visible { outline: 3px solid #175cd3; outline-offset: 2px; }
	@media (max-width: 991.98px) { .wc-apr-campos { grid-template-columns: minmax(0, 1fr); } .wc-apr .btn { width: 100%; } }
</style>
<section class="wc-apr" id="aprobacionContrato" aria-label="Aprobación del contrato" hidden>
	<p class="wc-apr-titulo" id="aprTitulo"></p>
	<p id="aprTexto" role="status" aria-live="polite"></p>
	<ul class="wc-apr-lista" id="aprArticulos"></ul>
	<div class="wc-apr-campos" id="aprPedir" hidden>
		<div><label for="aprMotivo">Motivo</label><input type="text" class="form-control" id="aprMotivo" maxlength="300" autocomplete="off" placeholder="Por qué se recibe por ese valor"></div>
		<button type="button" class="btn btn-primary" id="aprEnviar"><i class="fa fa-paper-plane" aria-hidden="true"></i> Pedir aprobación</button>
	</div>
	<p id="aprFalla" class="text-danger font-weight-bold mt-2" role="alert"></p>
</section>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var DESDE = {{ (int) $contratoDesde }}, ADMINISTRADOR = {{ $esAdministrador ? 'true' : 'false' }}, SUGERIDOS = @json((object) $sugeridos);
		var porId = function (id) { return document.getElementById(id); };
		var caja = porId('aprobacionContrato'), enviar = porId('aprEnviar'), falla = porId('aprFalla'), aceptar = porId('guardarContrato');
		var formulario = aceptar.form, estado = null, pedido = '', vuelta = 0, reloj = null, firma = '', necesitaba = false;
		function pesos(v) { return '$ ' + Math.round(v).toLocaleString('es-CO'); }
		function total() { return porId('tablaArticulos') ? conteoArticulos.leer().total : parseInt(porId('valor1').value.replace(/\D/g, ''), 10) || 0; }
		function alto(valor) { return DESDE > 0 && valor >= DESDE; }
		/** Artículos con valor sugerido, separados en los que lo pasan y los que no. El que se está escribiendo no cuenta todavía. */
		function comparar() {
			var r = { bajos: [], encima: [] };
			$('#tablaArticulos > tbody > tr').each(function () {
				var campo = function (nombre) { return $(this).find('[name^="' + nombre + '"]')[0]; }.bind(this);
				var numero = function (c) { return c ? Math.round((parseFloat(String(c.value).replace(',', '.')) || 0) * 100) / 100 : 0; };
				var subgrupo = campo('Subgrupo_Articulo'), valor = campo('Valor_Articulo'), precio = subgrupo && SUGERIDOS[subgrupo.value];
				var peso = Math.max(0, numero(campo('Precioso_Oro'))) || numero(campo('Peso_Articulo')), escrito = valor ? parseInt(valor.value.replace(/\D/g, ''), 10) || 0 : 0;
				if (!precio || peso <= 0 || escrito <= 0 || valor === document.activeElement) { return; }
				var sugerido = Math.round(peso * precio.gramo);
				(escrito <= sugerido ? r.bajos : r.encima).push(((campo('Detalle_Articulo') || {}).value || 'Artículo').trim() + ': vale ' + pesos(escrito) + ', sugerido ' + pesos(sugerido));
			});
			return r;
		}
		function aprobado(valor, bajos) { return !!estado && estado.aprobado > 0 && (bajos.length ? estado.aprobado === valor : estado.aprobado >= valor); }
		function falta() { var valor = total(), bajos = comparar().bajos; return !ADMINISTRADOR && (alto(valor) || bajos.length > 0) && !aprobado(valor, bajos); }
		function poner(id, texto) { if (porId(id).textContent !== texto) { porId(id).textContent = texto; } }

		function pintar() {
			var valor = total(), r = comparar(), bajos = r.bajos, lista = bajos, p = estado && estado.peticion, clase = '', titulo = '', texto = '', pedir = false;
			var razon = bajos.length ? (bajos.length === 1 ? 'Un artículo está' : bajos.length + ' artículos están') + ' por el valor sugerido o por menos' + (alto(valor) ? ' y el contrato llega a ' + pesos(DESDE) : '')
				: 'El contrato vale ' + pesos(valor) + ' y desde ' + pesos(DESDE) + ' necesita aprobación';
			caja.hidden = !alto(valor) && !bajos.length && !r.encima.length;
			if (caja.hidden) { return; }
			if (!alto(valor) && !bajos.length) {
				clase = 'aviso'; lista = r.encima;
				titulo = 'Valor por encima del sugerido';
				texto = 'No necesita aprobación. Revise que el valor esté bien antes de crear el contrato.';
			} else if (ADMINISTRADOR) {
				titulo = 'Queda aprobado por usted';
				texto = razon + '. Eso lo aprueba un administrador: al guardarlo queda a su nombre.';
			} else if (aprobado(valor, bajos)) {
				clase = 'aprobado';
				titulo = 'Contrato aprobado';
				texto = 'El administrador lo aprobó ' + (bajos.length ? 'por ' : 'hasta por ') + pesos(estado.aprobado) + '. Revise los datos y pulse Revisar y crear contrato.';
			} else if (p && p.estado === 'pendiente') {
				clase = 'pendiente';
				titulo = 'En revisión';
				texto = 'La petición N.º ' + p.id + ' por ' + pesos(p.valor) + ' espera al administrador. Cuando la apruebe, aparecerá aquí.';
			} else {
				clase = 'pedir'; pedir = true;
				titulo = 'Este contrato necesita aprobación';
				texto = estado && estado.aprobado > 0 ? 'El administrador aprobó ' + (bajos.length ? '' : 'hasta ') + pesos(estado.aprobado) + ' y ahora vale ' + pesos(valor) + '. Pida la aprobación de nuevo.'
					: (p && p.estado === 'rechazada' ? 'La petición N.º ' + p.id + ' fue rechazada: ' + (p.respuesta || 'sin motivo') + '. Puede corregir el contrato y pedirla de nuevo.'
						: razon + '. Escriba el motivo y pulse Pedir aprobación. Lo que escribió queda guardado.');
			}
			caja.dataset.estado = clase;
			poner('aprTitulo', titulo); poner('aprTexto', texto);
			if (porId('aprArticulos').dataset.lista !== lista.join('|')) {
				porId('aprArticulos').dataset.lista = lista.join('|');
				porId('aprArticulos').replaceChildren.apply(porId('aprArticulos'), lista.map(function (t) { var li = document.createElement('li'); li.textContent = t; return li; }));
			}
			porId('aprPedir').hidden = !pedir;
		}
		function consultar() {
			var mia = ++vuelta, cedula = porId('cedula').value.trim();
			clearTimeout(reloj);
			pedido = cedula;
			if (ADMINISTRADOR || !cedula || !necesitaba) { estado = null; pintar(); return; }
			fetch(base_url('contrato_alto') + '?' + new URLSearchParams({ tipo: porId('tipo_compra').value, cedula: cedula }), {
				headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin'
			}).then(function (r) { return r.json(); }).then(function (d) {
				if (mia !== vuelta) { return; }
				estado = d.ok ? d : null;
				pintar();
				if (estado && estado.peticion && estado.peticion.estado === 'pendiente') { reloj = setTimeout(consultar, 20000); }
			}).catch(function () { if (mia === vuelta) { reloj = setTimeout(consultar, 20000); } });
		}
		enviar.addEventListener('click', function () {
			falla.textContent = '';
			if (!formulario.reportValidity()) { return; }
			if (porId('aprMotivo').value.trim().length < 10) { falla.textContent = 'Escriba el motivo (mínimo 10 letras).'; porId('aprMotivo').focus(); return; }
			if (porId('tablaArticulos')) { conteoArticulos.renumerar(); conteoArticulos.actualizar(); }
			enviar.disabled = true;
			$.ajax({ type: 'POST', url: base_url('contrato_alto_pedir'), dataType: 'json', data: $(formulario).serialize() + '&' + $.param({ motivo: porId('aprMotivo').value }) })
				.done(function (d) { if (d.ok) { window.location = base_url(porId('rutaCompras').value); return; } falla.textContent = d.mensaje; enviar.disabled = false; })
				.fail(function () { falla.textContent = 'No se pudo enviar la petición. Lo escrito sigue en la pantalla; revise la conexión e intente de nuevo.'; enviar.disabled = false; });
		});
		// Sin la aprobación, Aceptar lleva a pedirla: así no se pierden las fotos ya puestas
		document.addEventListener('click', function (e) {
			if (!e.target.closest || e.target.closest('#guardarContrato') !== aceptar || !falta()) { return; }
			e.preventDefault(); e.stopImmediatePropagation();
			pintar();
			caja.scrollIntoView({ block: 'center' });
			if (!porId('aprPedir').hidden) { porId('aprMotivo').focus(); }
		}, true);
		//El cliente, los artículos y el precontrato se llenan por AJAX, sin eventos
		setInterval(function () {
			var valor = total(), r = comparar(), ahora = [valor, porId('cedula').value.trim(), r.bajos, r.encima].join('|');
			if (ahora === firma) { return; }
			var antes = necesitaba;
			firma = ahora;
			necesitaba = alto(valor) || r.bajos.length > 0;
			if (antes !== necesitaba || pedido !== porId('cedula').value.trim()) { consultar(); } else { pintar(); }
		}, 500);
	});
</script>
