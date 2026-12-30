{{-- C_ConsultaCompras (referencia): compras/consultas/V_Consulta_Compras_Vigentes dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
<section class="section-container">
	<!-- Page content-->
	<div class="content-wrapper">
		<div class="content-heading">
			<div>
				{!! html_escape($tittle) !!} <i class="fa fa-search-plus"></i> <small>Todo el contrato: cliente, artículos, renovaciones y retiros (F7)</small>
			</div>
		</div>
		@includeWhen(\App\Support\Interfaz::nueva(), 'compras.consultas.ficha')
		<!-- START card-->
		@if ($tipo_compra == 4)
			<div class="card bg-{!! html_escape($cardColor) !!}">
				<!-- START card-header-->
				<div class="card-header text-white">
				@else
					<div class="card bg-{!! html_escape($cardColor) !!}">
						<!-- START card-header-->
						<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
						@endif
						<strong>
							Información del Contrato <i class="far fa-newspaper"></i>
						</strong>
					</div>
					<!-- END end-header-->
					<!-- START card-body-->
					<div class="card-body text-dark bg-secondary" id="comprasConsultas">
						<div class="form-inline mb-2">
							<label for="compra_compra"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Contrato
								Nº</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-sort-numeric-down"></i>
										</div>
									</div>
									{!! form_input($Compra_Compra = array(
										'type' => 'number',
										'id' => 'compra_compra',
										'name' => 'Compra_Compra',
										'class' => 'form-control',
										'value' => isset($numeroCompra) ? $numeroCompra : '',
										'required' => 'ok'
									)) !!}
									<input type="hidden" id="compraCompraQr"
										value="{!! isset($consulta['numero']) ? html_escape($consulta['numero']) : '' !!}">
									{!! form_input($Tipo_Compra = array(
										'type' => 'hidden',
										'id' => 'tipo_compra',
										'name' => 'Tipo_Compra',
										'class' => 'form-control',
										'value' => $tipo_compra,
									)) !!}
									{!! form_input($Id_Compra = array(
										'type' => 'hidden',
										'id' => 'compra_id',
										'class' => 'form-control'
									)) !!}
								</div>
							</div>

							<label for="avaluador"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
								Avaluador </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-user-tie"></i>
										</div>
									</div>
									{!! form_input($Avaluador_Articulo = array(
										'type' => 'text',
										'id' => 'avaluador',
										'name' => 'Avaluador_Articulo',
										'class' => 'form-control',
										'value' => isset($compra->avaluador_nombre) ? $compra->avaluador_nombre : '',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
							<label for="abono"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
								Contrato abono por </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text" id="input_abono">
											<i class="fa fa-sort-numeric-down"></i>
										</div>
									</div>
									{!! form_input($abono = array(
										'type' => 'text',
										'id' => 'abono', 'aria-label' => 'Abono a capital',
										'name' => 'abono',
										'class' => 'form-control',
										'value' => isset($compra->abono) ? $compra->abono : '',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
						</div>
						<div class="form-inline mb-2">
							<label for="estado_compra"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Estado
							</label>
							<div class="col-lg-4 col-md-4 col-sm-4" id="input_group_estado">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text" id="input_estado">
											<i class="fa fa-list-ul"></i>
										</div>
									</div>
									{!! form_input($Estado_Compra = array(
										'type' => 'text',
										'id' => 'estado_compra',
										'name' => 'Estado_Compra',
										'class' => 'form-control font-weight-bold',
										'value' => isset($compra->estado_compra) ? $compra->estado_compra : '',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="estado_compra"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Imágenes
							</label>
							<div class="col-1">
								<button type="button" class="btn btn-primary mr-1" id="btnImagenes" aria-label="Ver imágenes de la compra" title="Ver imágenes de la compra">
									<i class="fas fa-images"></i>
								</button>
								<button type="button" class="btn btn-secondary" data-dl-click="imprimirEtiqueta()"
									title="Imprimir etiqueta" aria-label="Imprimir etiqueta">
									<i class="fa fa-qrcode"></i>
								</button>
							</div>

							<label for="estado_compra"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
								Historial de Prórrogas</label>
							<div class="col-1">
								<button type="button" class="btn btn-secondary" id="btnHistorialProrrogas" aria-label="Imprimir historial de prórrogas" title="Imprimir historial de prórrogas">
									<i class="fas fa-print"></i>
								</button>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="cedula"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Documento
								de Identidad</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-id-card"></i>
										</div>
									</div>
									{!! form_input($Cedula_Cliente = array(
										'type' => 'text',
										'id' => 'cedula',
										'name' => 'Cedula_Cliente',
										'class' => 'form-control',
										'value' => isset($compra->persona_cedula) ? $compra->persona_cedula : '',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="telefono"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Teléfono</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-phone-square"></i>
										</div>
									</div>
									{!! form_input($Telefono_Cliente = array(
										'type' => 'text',
										'id' => 'telefono',
										'name' => 'Telefono_Cliente',
										'class' => 'form-control',
										'value' => isset($compra->persona_telefono) ? $compra->persona_telefono : '',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="nombres"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Nombres</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-font"></i>
										</div>
									</div>
									{!! form_input($Nombres_Cliente = array(
										'type' => 'text',
										'id' => 'nombres',
										'name' => 'Nombres_Cliente',
										'class' => 'form-control',
										'value' => isset($compra->persona_nombre) ? $compra->persona_nombre : '',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="apellidos"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Apellidos</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-bold"></i>
										</div>
									</div>
									{!! form_input($Apellidos_Cliente = array(
										'type' => 'text',
										'id' => 'apellidos',
										'name' => 'Apellidos_Cliente',
										'class' => 'form-control',
										'value' => isset($compra->persona_apellido) ? $compra->persona_apellido : '',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
						</div>
						@if ($tipo_compra == 4)
							<div class="row justify-content-center align-items-center mb-4">
								<div class="col-12">
									<table class=" table table-sm">
										<thead class="text-center">
											<tr>
												<th>
													Placa <i class="fa fa-registered"></i>
												</th>
												<th>
													Clase <i class="fa fa-object-group"></i>
												</th>
												<th>
													Marca <i class="fa fa-tag"></i>
												</th>
												<th>
													Línea <i class="fa fa-barcode"></i>
												</th>
												<th>
													Modelo <i class="fa fa-calendar"></i>
												</th>
												<th>
													Color <i class="fa fa-palette"></i>
												</th>
												<th>
													Kilometraje <i class="fa fa-road"></i>
												</th>
												<th>
													Motor N° <i class="fa fa-cogs"></i>
												</th>
												<th>
													Chasis N° <i class="fa fa-code-branch"></i>
												</th>
											</tr>
										</thead>
										<tbody class='text-center' id="bodyDetallesCompraVehiculo">
										</tbody>
									</table>
								</div>
							</div>
						@else
							<div class="row justify-content-center align-items-center mb-4">
								<div class="col-12">
									<table class=" table table-sm">
										<thead class="text-center">
											<tr>
												<th> Artículo <i class="fa fa-sort-numeric-down"></i> </th>
												<th> Grupo <i class="fa fa-object-ungroup"></i> </th>
												<th> Subgrupo <i class="fa fa-object-group"></i> </th>
												<th width="35%"> Detalle <i class="fa fa-info-circle"></i> </th>
												<th> Peso estimado <i class="fas fa-piggy-bank"></i> </th>
												<th> Peso <i class="fa fa-weight"></i> </th>
												<th> Valor <i class="fa fa-money-bill-alt"></i> </th>
											</tr>
										</thead>
										<tbody class='text-center' id="bodyDetallesCompra">
										</tbody>
									</table>
								</div>
							</div>
						@endif

						<div class="form-inline mb-2">
							<label for="fecha"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Fecha
								Ingreso </label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-check"></i>
										</div>
									</div>
									{!! form_input($Fecha_Compra = array(
										'type' => 'text',
										'id' => 'fecha',
										'name' => 'Fecha_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="vencimiento"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Fecha
								Vencimiento </label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-times"></i>
										</div>
									</div>
									{!! form_input($Vencimiento_Compra = array(
										'type' => 'text',
										'id' => 'vencimiento',
										'name' => 'Vencimiento_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="porcentaje"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
								Porcentaje </label>
							<div class="col-lg-2 col-md-2 col-sm-2">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-percent"></i>
										</div>
									</div>
									{!! form_input($Porcentaje_Compra = array(
										'type' => 'text',
										'id' => 'porcentaje',
										'name' => 'Porcentaje_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="valor"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Valor
								Compra </label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-money-bill-alt"></i>
										</div>
									</div>
									{!! form_input($Valor_Compra = array(
										'type' => 'text',
										'id' => 'valor',
										'name' => 'Valor_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="original"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Valor
								Original </label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-money-bill-wave"></i>
										</div>
									</div>
									{!! form_input($Valor_Original = array(
										'type' => 'text',
										'id' => 'original',
										'name' => 'Valor_Original',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="meses"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Meses
								Transcurridos </label>
							<div class="col-lg-2 col-md-2 col-sm-2">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-clock"></i>
										</div>
									</div>
									{!! form_input($Meses_Compra = array(
										'type' => 'text',
										'id' => 'meses',
										'name' => 'Meses_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="renova_paga"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
								Renovaciones Pagadas</label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-dollar-sign"></i>
										</div>
									</div>
									{!! form_input($Renovaciones_Compra = array(
										'type' => 'text',
										'id' => 'renova_paga',
										'name' => 'Renovaciones_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="renova_debe"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
								Renovaciones Por Pagar </label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-sync-alt"></i>
										</div>
									</div>
									{!! form_input($Total_Renovaciones = array(
										'type' => 'text',
										'id' => 'renova_debe',
										'name' => 'Total_Renovaciones',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="prorrogas"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Meses
								Pagados </label>
							<div class="col-lg-2 col-md-2 col-sm-2">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-clock"></i>
										</div>
									</div>
									{!! form_input($Meses_Compra = array(
										'type' => 'text',
										'id' => 'prorrogas',
										'name' => 'Meses_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="sobrecosto"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
								Sobrecosto Retiro</label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<span class="input-group-text">
											<i class="fa fa-dollar-sign"></i>
										</span>
									</div>
									{!! form_input($Sobrecosto_Compra = array(
										'type' => 'text',
										'id' => 'sobrecosto', 'aria-label' => 'Sobrecosto inferior al 10 %',
										'name' => 'Sobrecosto_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="retroventa"
								class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Total
								Retiro</label>
							<div class="col-lg-3 col-md-3 col-sm-3">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-upload"></i>
										</div>
									</div>
									{!! form_input($Retroventa_Compra = array(
										'type' => 'text',
										'id' => 'retroventa',
										'name' => 'Retroventa_Compra',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>

							<label for="mesesVencidos"
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Meses
								Vencidos </label>
							<div class="col-lg-2 col-md-2 col-sm-2">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fas fa-stopwatch"></i>
										</div>
									</div>
									{!! form_input($Meses_Debe = array(
										'type' => 'text',
										'id' => 'mesesVencidos',
										'name' => 'Meses_Debe',
										'class' => 'form-control',
										'readonly' => 'ok'
									)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label
								class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Observaciones</label>
							<div class="col-md-10">
								<div class="input-group">
									<span class="input-group-append input-group-addon">
										<span class="input-group-text">
											<i class="fa fa-info-circle"></i>
										</span>
									</span>
									<textarea class="form-control note-editor" rows="5" id="observaciones" aria-label="Observaciones del contrato"></textarea>
								</div>
							</div>
						</div>
					</div>
					<!-- END end-body-->
					<!-- START card-body-->
					<div class="card-body bg-secondary">
						<div role="tabpanel">
							<!-- Nav tabs-->
							<ul class="nav nav-tabs" role="tablist">
								<li class="nav-item" role="presentation">
									<a class="nav-link bg-info" href="#rvaciones" aria-controls="rvaciones" role="tab"
										data-toggle="tab" aria-selected="false">
										Información de Renovaciones <em class="fa fa-sync-alt"></em>
									</a>
								</li>
								<li class="nav-item" role="presentation">
									<a class="nav-link bg-success" href="#retiros" aria-controls="retiros" role="tab"
										data-toggle="tab" aria-selected="false">
										Información de Retiros <em class="fa fa-upload"></em>
									</a>
								</li>
								<li class="nav-item" role="presentation">
									<a class="nav-link bg-warning" href="#historial" aria-controls="historial"
										role="tab" data-toggle="tab" aria-selected="false">
										Historial Abonos <em class="fas fa-history"></em>
									</a>
								</li>
							</ul>
							<!-- Tab panes-->
							<div class="tab-content">
								<div class="tab-pane active show" id="rvaciones" role="tabpanel">
									<div class="table-responsive dl-desplazable-200">
										<table class="table table-sm table-hover">
											<thead class="text-center">
												<tr>
													<th width="20%">
														N° <i class="fa fa-sort-numeric-down"></i>
													</th>
													<th width="20%">
														Fecha <i class="fa fa-calendar-plus"></i>
													</th>
													<th width="20%">
														Valor <i class="fa fa-money-bill-alt"></i>
													</th>
													<th width="20%">
														Meses <i class="fa fa-clock"></i>
													</th>
													<th width="20%">
														Estado <i class="fa fa-list-ul"></i>
													</th>
												</tr>
											</thead>
											<tbody class='text-center' id="bodyRenovacionesCompra">
											</tbody>
										</table>
									</div>
								</div>
								<div class="tab-pane" id="retiros" role="tabpanel">
									<div class="table-responsive dl-desplazable-200">
										<table class="table table-sm table-hover">
											<thead class="text-center">
												<tr>
													<th width="10%">
														N° <i class="fa fa-sort-numeric-down"></i>
													</th>
													<th width="14%">
														Fecha <i class="fa fa-calendar-plus"></i>
													</th>
													<th width="15%">
														Sobrecosto <i class="fa fa-money-bill-alt"></i>
													</th>
													<th width="15%">
														Total <i class="fa fa-money-bill-alt"></i>
													</th>
													<th width="10%">
														Meses <i class="fa fa-clock"></i>
													</th>
													<th width="18%">
														Tipo <i class="fa fa-object-group"></i>
													</th>
													<th width="18%">
														Estado <i class="fa fa-list-ul"></i>
													</th>
												</tr>
											</thead>
											<tbody class='text-center' id="bodyRetirosCompra">
											</tbody>
										</table>
									</div>
								</div>
								<div class="tab-pane" id="historial" role="tabpanel">
									<div class="table-responsive dl-desplazable-200">
										<p id="sinAbonosCapital" class="text-center my-4" hidden>Este contrato no tiene abonos a capital.</p>
										<table class="table table-sm table-hover" id="tablaAbonosCapital" hidden>
											<thead class="text-center">
												<tr>
													<th>N° contrato</th>
													<th>Fecha del abono</th>
													<th>Capital antes</th>
													<th>Valor abono</th>
													<th>Capital después</th>
													<th>Estado</th>
												</tr>
											</thead>
											<tbody class='text-center' id="bodyAbonosCapital">
											</tbody>
										</table>
										<table class="table table-sm table-hover" id="tablaHistorialAbono" hidden>
											<thead class="text-center">
												<tr>
													<th width="25%">
														N° contrato <i class="fa fa-sort-numeric-down"></i>
													</th>
													<th width="25%">
														Valor Contrato <i class="fa fa-money-bill-alt"></i>
													</th>
													<th width="25%">
														Valor Abono <i class="fa fa-money-bill-alt"></i>
														<span data-toggle="tooltip" tabindex="0" role="img" aria-label="Este valor representa el abono realizado al contrato anterior" title="Este valor representa el abono realizado al contrato ANTERIOR"><i class="fa fa-info-circle" aria-hidden="true"></i></span>
													</th>
													<th width="25%">
														Fecha Retiro <i class="fa fa-calendar-plus"></i>
													</th>
												</tr>
											</thead>
											<tbody class='text-center' id="bodyHistorialAbono">
											</tbody>
										</table>
									</div>
								</div>
							</div>
						</div>
					</div>
					<!-- END card-body-->
					<!-- START card-footer-->
					<div class="card-footer bg-{!! html_escape($cardColor) !!} text-white">
						<div class="dl-acciones">
							@if (app(\App\Support\Permisos::class)->tiene([1 => 9, 3 => 10, 4 => 11][$tipo_compra] ?? 0))
							<button type="button" class="btn btn-info btn-lg" id="btnRenovar" disabled>
								<em class="fa fa-sync-alt" aria-hidden="true"></em> Renovar
							</button>
							@endif
							@if (app(\App\Support\Permisos::class)->tiene([1 => 13, 3 => 14, 4 => 15][$tipo_compra] ?? 0))
							<button type="button" class="btn btn-success btn-lg" id="btnRetirar" disabled>
								<em class="fa fa-upload"></em> Retirar
							</button>
							@endif
						</div>
					</div>
					{!! form_open('renovar_compras', 'id="renovarCompra"') !!}
					{!! form_input($tipoCompra = array(
						'type' => 'hidden',
						'id' => 'tipoCompraRenovacion',
						'name' => 'tipoCompra',
					)) !!}
					{!! form_input($numeroCompra = array(
						'type' => 'hidden',
						'id' => 'numeroCompraRenovacion',
						'name' => 'numeroCompra'
					)) !!}
					{!! form_close() !!}
					{!! form_open('retirar_compras', 'id="retirarCompra"') !!}
					{!! form_input($tipoCompra = array(
						'type' => 'hidden',
						'id' => 'tipoCompraRetiro',
						'name' => 'tipoCompra',
					)) !!}
					{!! form_input($numeroCompra = array(
						'type' => 'hidden',
						'id' => 'numeroCompraRetiro',
						'name' => 'numeroCompra'
					)) !!}
					{!! form_close() !!}
					<!-- END card-footer-->
				</div>
				<!-- END card-->
				@includeWhen($mesesHabiles && ! \App\Support\Interfaz::nueva(), 'compras.consultas.meses')

			</div>
</section>
<!-- END Main section-->
@endsection

@section('scripts')
@include('compras.script')
@endsection
