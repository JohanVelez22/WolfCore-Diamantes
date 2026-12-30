{{-- C_Compras (referencia): compras/vencidos/V_Compras_Vencidas_Almacen dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div class="text-justify">
					{!! html_escape($tittle) !!} <i class="fa fa-calendar-times"></i>
					<small>Ingreso de información de {!! html_escape($tittle) !!}</small>
				</div>
			</div>
			{{-- WCD-REQ-019 · Libro de remate mayores: lo comprado hoy, listo para imprimir --}}
			@if ((string) $tipo_compra === '5' && \App\Support\Interfaz::nueva())
				<p class="text-right"><a class="btn btn-secondary btn-lg" href="{{ base_url('libro_remate_mayores') }}"><i class="fa fa-book" aria-hidden="true"></i> Libro de remate</a></p>
			@endif
			{!! form_open('guardar_compras','class="form-horizontal"') !!}
			
				<!-- START card-->
				<div class="card border-{!! html_escape($cardColor) !!}">
					<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
						<strong>
							Información del Artículo <i class="icon-social-dropbox"></i>
						</strong>
					</div>
					<div class="card-body text-dark bg-secondary">
						<div class="form-inline">
							<label for="fecha" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Fecha </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-check"></i>
										</div>
									</div>
										{!! form_input($Fecha_Compra = array(
												'type'     => 'date',
												'id'       => 'fecha',
												'name'     => 'Fecha_Compra',
												'class'    => 'form-control',
												'value'    => $sesion->get('fechaUsuario'),
												'min'      => $sesion->get('fechaMin'),
												'max'      => $sesion->get('fechaMax'),
												'required' => 'ok'
											)) !!}
								</div>
							</div>

							<label for="avaluador" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Avaluador </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-user-tie"></i>
										</div>
									</div>
										@php $select_avaluador  = array(
											'id'       => 'avaluador', 
											'name'     => 'Avaluador_Articulo', 
											'class'    => 'form-control',
											'required' => 'true'
										); 
										echo form_dropdown('Avaluador_Articulo', $avaluador,'0', $select_avaluador); @endphp
								</div>
							</div>
						</div>
						<div class="form-inline">
							
							<label for="numero" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Compra Nº</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fas fa-box-open"></i>
										</div>
									</div>
									@php if($sesion->get('manual')=='t'): @endphp
										{!! form_input($Numero_Compra = array(
												'type'     => 'number',
												'id'       => 'numero',
												'name'     => 'Numero_Compra',
												'data-dl-change' => 'consultarNumeroCompra(this.value)',
												'class'    => 'form-control',
												'required' => 'ok'
											)) !!}
									@php else: @endphp
										{!! form_input($Numero_Compra = array(
												'type'     => 'number',
												'id'       => 'numero',
												'name'     => 'Numero_Compra',
												'class'    => 'form-control',
												'value'	   => isset($numeroCompra)?$numeroCompra:'',
												'readonly' => 'ok'
											)) !!}
									@php endif; @endphp
								</div>
							</div>
							
							@php if ($tipo_compra==2 || $tipo_compra==5): @endphp
								<label for="contrato" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Contrato Nº</label>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-file-signature"></i>
											</div>
										</div>
											{!! form_input($Contrato_Compra = array(
													'type'     => 'number',
													'id'       => 'contrato',
													'name'     => 'Compra_Origen',
													'class'    => 'form-control',
													'required' => 'true'
												)) !!}
									</div>
								</div>
							@php else: @endphp
								{!! form_input($Contrato_Compra = array(
										'type'  => 'hidden',
										'id'    => 'contrato',
										'name'  => 'Compra_Origen',
										'value' => -999
									)) !!}
							@php endif; @endphp
							{!! form_input($Compra_Vencida = array(
									'type'  => 'hidden',
									'id'    => 'compraVencida',
									'name'  => 'compraVencida',
									'value' => 'true'
								)) !!}
						</div>
						
						<div class="row justify-content-center align-items-center mb-4">
							<div class="col-lg-10 col-md-10 col-sm-10">
								<table id="tablaArticulos" class=" table table-sm">
									<thead class="text-center">
										<tr class="font-weight-bold">
											<th> Artículo <i class="fa fa-sort-numeric-down"></i> </th>
											<th> Grupo <i class="fa fa-object-ungroup"></i> </th>
											<th> Subgrupo <i class="fa fa-object-group"></i> </th>
											<th> Detalle <i class="fa fa-info-circle"></i> </th>
											<th> Peso <i class="fa fa-weight"></i> </th>
											<th> Valor Costo <i class="fa fa-money-bill-alt"></i> </th>
											<th> Valor Venta <i class="fa fa-money-bill-alt"></i> </th>
											<th>
												<button id="AgregarArticuloAlmacen" aria-label="Agregar otro artículo" title="Agregar otro artículo" type="button" data-dl-click="agregarArticulo({!! html_escape($tipo_compra) !!})" class="btn btn-success btn-sm"> 
													<em class="fa fa-plus-circle"></em>
												</button> 
											</th>
										</tr>
									</thead>
									<tbody class='text-center'>
										<tr>
											<td class="font-weight-bold"> 1 </td>
											<td>
												@php $select_grupo  = array(
													'id'       => 'grupo1', 'autofocus' => 'autofocus', 'aria-label' => 'Grupo del artículo 1', 
													'name'     => 'Grupo_Articulo1', 
													'data-dl-change' => 'consultarSubgrupo(1)',
													'data-dl-blur'   => 'habilitarPeso(1)',
													'class'    => 'form-control',
													'required' => 'true'
												);
												echo form_dropdown('Grupo_Articulo1', $grupos, 3, $select_grupo); @endphp
											</td>
											<td>
												@php $select_subgrupo  = array(
													'id'       => 'subgrupo1', 'aria-label' => 'Subgrupo del artículo 1', 
													'name'     => 'Subgrupo_Articulo1', 
													'data-dl-blur'   => 'quitarPeso(1)',
													'class'    => 'form-control',
													'required' => 'true'
												); 
												$subgrupo = array('0' => 'Primero Seleccione el Grupo');
												echo form_dropdown('Subgrupo_Articulo1', $subgrupo,'0', $select_subgrupo); @endphp
											</td>
											<td>
												{!! form_input($Detalle_Articulo = array(
														'type'     => 'text',
														'id'       => 'detalle1', 'aria-label' => 'Detalle del artículo 1',
														'name'     => 'Detalle_Articulo1', 'maxlength' => '200',
														'class'    => 'form-control',
														'required' => 'true'
													)) !!}
											</td>
											<td>
												{!! form_input($Peso_Articulo = array(
														'type'     => 'number',
														'id'       => 'peso1', 'aria-label' => 'Peso del artículo 1',
														'name'     => 'Peso_Articulo1',
														'class'    => 'form-control',
														'step'     => 'any',
														'min'      => '0',
														'required' => 'true'
													)) !!}
											</td>
											<td>
												{!! form_input($Valor_Articulo = array(
														'type'     => 'text',
														'id'       => 'valor1', 'aria-label' => 'Valor de costo del artículo 1',
														'name'     => 'Valor_Articulo1',
														'data-dl-keyup'  => 'autoFormato(this)',
														'data-dl-change' => 'recalcularValorTotal()',
														'class'    => 'form-control subtotal_valor',
														'required' => 'true',
														'min'      => '0'
													)) !!}
											</td>
											<td>
												{!! form_input($Venta_Articulo = array(
														'type'       => 'text',
														'id'         => 'valorMinimo1', 'aria-label' => 'Valor de venta del artículo 1',
														'name'       => 'ValorMinimo_Articulo1',
														'class'      => 'form-control subtotal_venta',
														'data-dl-keyup'    => 'autoFormato(this)',
														'data-dl-change'   => 'recalcularValorTotal()',
														'data-dl-keypress' => "agregarFila('$tipo_compra')",
														'required'   => 'true',
														'min'        => '0'
													)) !!}
											</td>
										</tr>
									</tbody>
								</table>
								<input type="hidden" name="TotalFilas" id="TotalFilas" value="">
								<input type="hidden" name="idCompra" id="idCompra" value="{!! isset($_GET['idCompra'])?html_escape($_GET['idCompra']):'false' !!}">
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="valor" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Compra  </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-money-bill-alt"></i>
										</div>
									</div>
										{!! form_input($Valor_Compra = array(
												'type'     => 'text',
												'id'       => 'valor',
												'name'     => 'Valor_Compra',
												'class'    => 'form-control',
												'required' => 'ok',
												'readonly' => 'ok'
											)) !!}
								</div>
							</div>

							<label for="venta" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Venta </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-shopping-cart"></i>
										</div>
									</div>
									{!! form_input($Venta_Compra = array(
											'type'     => 'text',
											'id'       => 'venta',
											'name'     => 'Venta_Compra',
											'class'    => 'form-control',
											'required' => 'ok',
											'readonly' => 'ok'
										)) !!}
								</div>
							</div>
						</div>
					</div>
					<input type="hidden" name="tipo_compra" id="tipo_compra" value="{!! html_escape($tipo_compra) !!}">
					<input type="hidden" name="rutaCompras" id="rutaCompras" value="{!! html_escape($rutaCompras) !!}">
					<div class="card-footer bg-{!! html_escape($cardColor) !!}">
						<div class="dl-acciones">
							<button type="submit" class="btn btn-success btn-lg"> 
								<em class="fa fa-save"></em> Aceptar 
							</button>
							<button type="reset" class="btn btn-secondary btn-lg"> 
								<em class="fa fa-times-circle"></em> Cancelar 
							</button>
						</div>
					</div>
				</div>
				<!--- END CARD ---->	
			{!! form_close() !!}
		</div>
	</section>
<!-- END Main section-->
@endsection

@section('scripts')
@include('compras.script')
@endsection
