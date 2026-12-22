{{-- V_Footer de CodeIgniter. Variables: $conDatatables, $sinMasScripts, $avisoMostrado, $consultasCompras,
     $consultasClientes, $modificarCompras. Lee y consume los avisos de la sesión compartida. --}}
@php
	$sesion = app(\App\Support\CodeIgniter\SesionCi::class);
@endphp
		<!-- Page footer-->
		<footer class="footer-container dl-pie">
			<span><em class="fas fa-gem" aria-hidden="true"></em> {{ config('marca.producto') }}</span>
			<span class="dl-pie-sep" aria-hidden="true">·</span>
			<span>{{ config('marca.nombre') }} &copy; {{ date('Y') }}</span>
		</footer>
		<!-- Solo al imprimir (assets/css/skin/_print.css): quién y cuándo -->
		<div class="dl-pie-impresion">{{ config('marca.producto') }} · {{ $sesion->get('negocio') }} · impreso por {{ $sesion->get('usuario') }} el {{ date('Y-m-d H:i') }} (fecha de trabajo {{ $sesion->get('fechaUsuario') }})</div>
	</div>
	<div id="sweet_alert"></div>
	<!-- =============== VENDOR SCRIPTS ===============-->
	<!-- MODERNIZR-->
	<script src="{!! base_url() !!}vendor/modernizr/modernizr.custom.js"></script>
	<!-- STORAGE API-->
	<script src="{!! base_url() !!}vendor/js-storage/js.storage.js"></script>
	<!-- BOOTSTRAP 4.6.2 (el bundle trae Popper 1.16.1; docs/DISENO.md "Librerías")-->
	<script src="{!! base_url() !!}vendor/bootstrap/dist/js/bootstrap.bundle.js?v=4.6.2"></script>
	<!--        =============== PAGE VENDOR SCRIPTS ===============-->
	@if (isset($conDatatables) && $conDatatables == true)
		<!-- Datatables-->
		<script src="{!! base_url() !!}vendor/datatables.net/js/jquery.dataTables.js?v=1.13.11"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-bs4/js/dataTables.bootstrap4.js?v=1.13.11"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-buttons/js/dataTables.buttons.js?v=2.4.3"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-buttons-bs4/js/buttons.bootstrap4.js?v=2.4.3"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-buttons/js/buttons.colVis.js?v=2.4.3"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-buttons/js/buttons.html5.js?v=2.4.3"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-buttons/js/buttons.print.js?v=2.4.3"></script>
		<script nonce="{{ csp_nonce() }}">
			//Buttons 2 con Bootstrap 4 pone "btn-secondary" a cada botón, "flex-wrap" a la barra, "dropdown-toggle" (flecha) a las
			//colecciones y las envuelve en un btn-group: se conservan las clases de Buttons 1.5 (docs/DISENO.md "Librerías")
			$.fn.dataTable.Buttons.defaults.dom.container.className = "dt-buttons btn-group";
			$.fn.dataTable.Buttons.defaults.dom.button.className = "btn btn-secondary";
			$.fn.dataTable.Buttons.defaults.buttonCreated = function (config, boton) { return boton; };
			$.fn.dataTable.ext.buttons.collection.className = $.fn.dataTable.ext.buttons.collection.className.replace(" dropdown-toggle", "");
			//Buttons 2.4 guarda las fechas AAAA-MM-DD del Excel como fecha (estilo 67: Excel las muestra con el formato regional);
			//Buttons 1.5 las dejaba como texto: se vuelven a texto para que el .xlsx traiga lo mismo que antes. Ninguna
			//pantalla define su propio customize para Excel (si alguna lo hace, reemplaza este).
			$.fn.dataTable.ext.buttons.excelHtml5.customize = function (xlsx) {
				var hoja = xlsx.xl.worksheets["sheet1.xml"];
				$("c[s=\"67\"]", hoja).each(function () {
					var celda = this, serie = Number($("v", celda).text());
					var fecha = new Date((serie - 25569) * 86400000).toISOString().slice(0, 10);
					var is = hoja.createElement("is"), t = hoja.createElement("t");
					t.setAttribute("xml:space", "preserve");
					t.appendChild(hoja.createTextNode(fecha));
					is.appendChild(t);
					$(celda).empty().removeAttr("s").attr("t", "inlineStr").append(is);
				});
			};
		</script>
		<script src="{!! base_url() !!}vendor/datatables.net-responsive/js/dataTables.responsive.js?v=2.5.1"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-responsive-bs4/js/responsive.bootstrap4.js?v=2.5.1"></script>
		<script src="{!! base_url() !!}vendor/datatables.net-select/js/dataTables.select.js?v=1.7.1"></script>
		<script src="{!! base_url() !!}vendor/jszip/dist/jszip.js"></script>
		<script src="{!! base_url() !!}vendor/pdfmake/build/pdfmake.js"></script>
		<script src="{!! base_url() !!}vendor/pdfmake/build/vfs_fonts.js"></script>
	@endif
	<!-- SWEET ALERT-->
	<script src="{!! base_url() !!}vendor/sweetalert/dist/sweetalert.min.js"></script>
	<!-- MOMENT JS (moment-with-locales ya trae el español)-->
	<script src="{!! base_url() !!}vendor/moment/min/moment-with-locales.js"></script>
	<!-- DATETIMEPICKER-->
	<script src="{!! base_url() !!}vendor/bootstrap-datepicker/dist/js/bootstrap-datepicker.js"></script>
	<script src="{!! base_url() !!}vendor/bootstrap-datepicker/dist/locale/bootstrap-datepicker.es.min.js"></script>
	<!-- DATE RANGE PICKER-->
	<script src="{!! base_url() !!}vendor/bootstrap-daterangepicker/dist/daterangepicker.js"></script>
	<!-- SELECT2-->
	<script src="{!! base_url() !!}vendor/select2/dist/js/select2.full.js"></script>
	<!-- Controles v6: desplegables con búsqueda (select2, tema "dl") y calendario de los campos de fecha (docs/DISENO.md)-->
	<script src="{!! asset_v('assets/js/controles.js') !!}"></script>
	<!-- =============== APP SCRIPTS ===============-->
	<script src="{!! asset_v('assets/js/app.js') !!}"></script>
	<!-- Custom Diamond JavaScript -->
	<script src="{!! asset_v('assets/js/diamond.js') !!}"></script>
	@include('ci.parciales.busqueda_global')
	@include('ci.parciales.inactividad')
	<!-- Interfaz v5: hojas de la barra, buscador del menú, atajos, avisos y formularios (docs/DISENO.md) -->
	<script src="{!! asset_v('assets/js/interfaz.js') !!}"></script>
	@php $alertaFlash = (string) $sesion->flashdata('alerta'); @endphp
	@if ($alertaFlash)
		{{-- Los controladores de CodeIgniter dejan aquí una llamada fija entre etiquetas script (avaluadores, usuarios):
		     se vuelve a envolver con el nonce de esta página (CSP, V-15); otro texto, como antes. --}}
		@if (preg_match('#^\s*<script[^>]*>(.*)</script>\s*$#s', $alertaFlash, $alertaJs))
		{!! csp_script($alertaJs[1]) !!}
		@elseif (preg_match('/^\s*swal\(/', $alertaFlash))
		{!! csp_script($alertaFlash) !!}
		@elseif (empty($avisoMostrado))
	<script nonce="{{ csp_nonce() }}">swal("Aviso", {!! json_encode($alertaFlash, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, "warning");</script>
		@endif
	@endif
	@if (empty($avisoMostrado))
		@foreach (array('ok' => array('Hecho', 'success'), 'error' => array('Error', 'error')) as $claveAviso => $aviso)
			@if (is_string($sesion->flashdata($claveAviso)) && $sesion->flashdata($claveAviso) !== '')
	<script nonce="{{ csp_nonce() }}">swal({!! json_encode($aviso[0]) !!}, {!! json_encode($sesion->flashdata($claveAviso), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {!! json_encode($aviso[1]) !!});</script>
				@break
			@endif
		@endforeach
	@endif
	@php $avisoPendiente = $sesion->get('dl_aviso_pendiente'); @endphp
	@if (! empty($avisoPendiente) && is_array($avisoPendiente))
		@php [$tituloAviso, $textoAviso, $iconoAviso] = $avisoPendiente; $sesion->forget('dl_aviso_pendiente'); @endphp
	<script nonce="{{ csp_nonce() }}">swal({!! json_encode($tituloAviso) !!}, {!! json_encode($textoAviso, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {!! json_encode($iconoAviso) !!});</script>
	@endif
	@if (isset($consultasCompras) && $consultasCompras == true)
		<!-- Consulta Compras JavaScript -->
		<script src="{!! asset_v('assets/js/consultaCompras.js') !!}"></script>
	@endif
	@if (isset($consultasClientes) && $consultasClientes == true)
		<!-- Consulta Clientes JavaScript -->
		<script src="{!! asset_v('assets/js/consultaClientes.js') !!}"></script>
	@endif
	@if (isset($modificarCompras) && $modificarCompras == true)
		<!-- Consulta Compras JavaScript -->
		<script src="{!! asset_v('assets/js/modificarCompras.js') !!}"></script>
		<script nonce="{{ csp_nonce() }}">
			$('#compra_compra').focus();
			var admin_usuario = "{!! js_texto($sesion->get('admin')) !!}";
		</script>
	@endif
	<script nonce="{{ csp_nonce() }}">
		var fechaUsuario = "{!! js_texto($sesion->get('fechaUsuario')) !!}";
		var fechaMin     = "{!! js_texto($sesion->get('fechaMin')) !!}";
		var fechaMax     = "{!! js_texto($sesion->get('fechaMax')) !!}";
		$('#datetimepicker').datepicker({
			orientation     : 'bottom',
			language        : 'es',
			format          : 'yyyy-mm-dd',
			startDate       : fechaMin,
			defaultViewDate : fechaUsuario,
			endDate         : fechaMax,
			todayHighlight  : true,
			weekStart       : 1,
			icons           : {
				time     : 'fa fa-clock-o',
				date     : 'fa fa-calendar',
				up       : 'fa fa-chevron-up',
				down     : 'fa fa-chevron-down',
				previous : 'fa fa-chevron-left',
				next     : 'fa fa-chevron-right',
				today    : 'fa fa-crosshairs',
				clear    : 'fa fa-trash'
			}
		});
		$('#datetimepicker').on('changeDate', function() {
			fechaUsuario = $('#fechaUsuario').val();
			var consulta = $.ajax({
				type  : 'POST',
				url   : base_url()+'misc/C_GlobalMisc/cambiarFecha',
				data  : {fechaUsuario: fechaUsuario}
			});
			consulta.done(function(data){
				var json = JSON.parse(data);
				$('#sweet_alert').html(json.error);
			});
			consulta.fail(function(data){
				var json = JSON.parse(data);
				$('#sweet_alert').html(json.error);
			});
		});
	</script>
	@if (! empty($sinMasScripts))
		</body>
	</html>
	@endif
