{{-- C_InformesAcumuladoUsuario::informeXUsuario: V_Header + V_Menu + V_AcumuladoXUsuario_data + V_Footer +
     V_Modal_Negocio + V_Script_AcumuladoXUsuario --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Informe {{ $tittle }} <i class="fas fa-file-alt"></i>
					<small>Resultado del informe por usuario</small>
				</div>
			</div>
			<div class="container-fluid">
				<!-- START card-->
				<div class="card mb-3">
					<!-- START card-header-->
					<div class="card-header">
						<p class="text-center">
							@if ($sesion->get('negocio') != $sesion->get('negocioPropietario'))
								<b>{{ $sesion->get('negocioPropietario') }}</b>
								<br>
							@endif
							<b>{{ $sesion->get('negocio') }}</b>
							<br>
							<b>{{ $sesion->get('negocioNit') }}</b>
							<br>
							<b>{{ $sesion->get('negocioDireccion') }}</b>
							<br>
							<b>{{ $sesion->get('negocioTelefono') }}</b>
						</p>
						<p class="text-center font-weight-bold">
							{{ $tittle }}
						</p>
						<p class="text-right">
							<span class="text-right">
								<b> Impresión:</b> {{ date('Y-m-d') }}
								<br>
								<b> Fecha:</b> {{ $datosReporte['fechaReporte'] }}
							</span>
						</p>
					</div>
					<!-- END card-header-->
					<!-- START card-body-->
					<div class="card-body">
						<div class="table-responsive">
							<table  class="table table-sm table-bordered table-hover" id="tblTotales" width="100%">
								<thead>
									<th>USUARIO</th>
									<th>NEGOCIO</th>
									<th>TIPO CAJA</th>
									<th>VALOR</th>
								</thead>
								<tbody>
								@foreach ($data as $row)
									<tr>
										<td>{{ $row->usuario_usuario }}</td>
										<td>{{ $row->negocio_nombre }}</td>
										<td>{{ $row->caja_tipo }}</td>
										<td>${{ pesos($row->total) }}</td>
									</tr>
								@endforeach
								</tbody>
							</table>
						</div>
					</div>
					<!-- END card-body-->
				</div>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
	<script nonce="{{ csp_nonce() }}">
		var titulo            = "{!! js_texto($tittle) !!}";
		var cabecera          = "{!! js_texto($sesion->get('negocioPropietario')) !!}\n {!! js_texto($sesion->get('negocio')) !!}\n {!! js_texto($sesion->get('negocioNit')) !!}\n {!! js_texto($sesion->get('negocioDireccion')) !!}\n {!! js_texto($sesion->get('negocioTelefono')) !!}\n";
		var dataReporte       = "Impresión: {{ date('Y-m-d') }}\n";
		var cabeceraImpresion = "<center><h2>{!! js_texto(html_escape($sesion->get('negocioPropietario'))) !!}</h2> <h2>{!! js_texto(html_escape($sesion->get('negocio'))) !!}</h2> <h3>{!! js_texto(html_escape($sesion->get('negocioNit'))) !!}</h3> <h3>{!! js_texto(html_escape($sesion->get('negocioDireccion'))) !!}</h3> <h3>{!! js_texto(html_escape($sesion->get('negocioTelefono'))) !!}</h3></center> <br> <b> Impresión:</b> {{ date('Y-m-d') }}";
		var tamañoHoja        = '{!! js_texto($datosReporte['tamañoHoja']) !!}';
		var orientacionHoja   = '{!! js_texto($datosReporte['orientacionHoja']) !!}';
		$(document).ready(function() {
			var table = $('#tblTotales').DataTable( {
				scrollX        : true,
				scrollCollapse : true,
				ordering       : false,
				pageLength     : 35,
				pagingType     : "full_numbers",
				language       : {
					"url": "{!! base_url() !!}assets/js/spanish.json",
				},
				dom: 'Bfrtip',
				buttons: [
					{
						titleAttr:'Atrás',
						text: '<i class="fas fa-arrow-circle-left"></i>',
						action: function () {
							window.location.href= base_url()+ruta;
						},
						className: 'btn btn-primary'
					},{
						titleAttr     : 'Exportar a Excel',
						text          : '<i class="fas fa-file-excel"></i>',
						extend        : 'excelHtml5',
						messageTop    : dataReporte,
						className     : 'btn btn-success',
						filename      : {!! \App\Support\Interfaz::nueva() ? 'titulo' : "'Caja Detallado'" !!},
						exportOptions : {
							header  : true,
							columns : ':visible'
						}
					},{
						titleAttr     : 'Exportar a PDF',
						text          : '<i class="fas fa-file-pdf"></i>',
						extend        : 'pdfHtml5',
						orientation   : orientacionHoja,
						pageSize      : tamañoHoja,
						title         : cabecera,
						margin        : [10, 5, 5, 10],
						messageTop    : dataReporte,
						filename      : titulo,
						className     : 'btn btn-danger',
						messageBottom : 'PDF creado por {!! js_texto(config('marca.producto')) !!}',
						customize: function(doc) {
							doc['body'] = {
								tableBody: {
									fontSize  : 8,
								},
							};
							doc['footer'] = (function(page, pages) {
								return {
									columns: [
										{
											alignment: 'center',
											text: [
												' Pagina ',
												{ text: page.toString(), italics: true },' de ',
												{ text: pages.toString(), italics: true },
												' Paginas '
											]
									}],
									margin: [10, 0]
								}
							});
						}
					},{
						titleAttr  : 'Imprimir',
						text       : '<i class="fa fa-lg fa-print"></i>',
						title      : titulo,
						messageTop : cabeceraImpresion,
						message    : cabeceraImpresion,
						extend     : 'print',
						className  : 'btn btn-warning',
						customize: function(doc) {
							doc['body'] = {
								tableBody: {
									fontSize  : 8,
								},
							};
							doc['footer'] = (function(page, pages) {
								return {
									columns: [
										{
											alignment: 'center',
											text: [
												' Pagina ',
												{ text: page.toString(), italics: true },' de ',
												{ text: pages.toString(), italics: true },
												' Paginas '
											]
									}],
									margin: [10, 0]
								}
							});
						}
					}
				]
			})
		})
	</script>
</body>
</html>
@endsection
