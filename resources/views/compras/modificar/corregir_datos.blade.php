{{-- compras/modificar/V_Corregir_Datos de CodeIgniter (referencia) --}}
	{{--
	 * Modificar compras > Corregir datos (sin valores). Ventana que llena assets/js/modificarCompras.js
	 * con modificar_compras_datos y guarda con corregir_datos_compra (C_ModificarCompras). Se incluye en
	 * V_Modificar_Compras_Vigentes y V_Modificar_Compras_Almacen. Usa $avaluador y $estados de la pantalla.
		 --}}
	<div class="modal fade" id="modalCorregir" tabindex="-1" role="dialog" aria-labelledby="corTitulo" aria-hidden="true">
		<div class="modal-dialog modal-lg" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h4 class="modal-title" id="corTitulo">Corregir datos</h4>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<form id="formCorregir" autocomplete="off">
					<div class="modal-body">
						<div class="alert alert-info">
							<i class="fa fa-circle-info"></i> Corrige datos mal escritos <strong>sin cambiar valores</strong>: el valor, la fecha, el plazo,
							el porcentaje, las renovaciones, la caja y las facturas quedan igual. Funciona también en contratos ya renovados.
						</div>
						<input type="hidden" name="compra" id="corCompra">
						<input type="hidden" name="tipo" id="corTipo">
						<div class="form-row">
							<div class="col-md-4 mb-3">
								<label for="corAvaluador">Avaluador</label>
								<select class="form-control" id="corAvaluador" name="avaluador">
									@foreach ((array) $avaluador as $id => $nombre)
										<option value="{!! html_escape($id) !!}">{!! html_escape($nombre) !!}</option>
									@endforeach
								</select>
							</div>
							<div class="col-md-8 mb-3">
								<label for="corObservacion">Observación del contrato</label>
								<input type="text" class="form-control" id="corObservacion" name="observacion" maxlength="250">
							</div>
						</div>
						<fieldset id="corCliente" class="d-none">
							<legend class="h5">Contacto del cliente <small class="text-muted" id="corClienteNombre"></small></legend>
							<div class="form-row">
								<div class="col-md-3 mb-3">
									<label for="corTelefono">Teléfono</label>
									<input type="text" class="form-control" id="corTelefono" name="telefono" maxlength="20" inputmode="tel">
								</div>
								<div class="col-md-5 mb-3">
									<label for="corDireccion">Dirección</label>
									<input type="text" class="form-control" id="corDireccion" name="direccion" maxlength="80">
								</div>
								<div class="col-md-4 mb-3">
									<label for="corEmail">Email</label>
									<input type="email" class="form-control" id="corEmail" name="email" maxlength="50">
								</div>
								<div class="col-md-4 mb-3">
									<label for="corDepartamento">Departamento</label>
									<select class="form-control" id="corDepartamento">
										@foreach ((array) $estados as $id => $nombre)
											<option value="{!! html_escape($id) !!}">{!! html_escape($nombre) !!}</option>
										@endforeach
									</select>
								</div>
								<div class="col-md-4 mb-3">
									<label for="corCiudad">Ciudad</label>
									<select class="form-control" id="corCiudad" name="ciudad"></select>
								</div>
							</div>
						</fieldset>
						<div id="corArticulos" class="d-none">
							<h5>Artículos</h5>
							<p class="text-muted small d-none" id="corFacturas"><i class="fa fa-lock"></i> Este contrato ya tiene facturas: la descripción de los artículos no se puede cambiar (sí el subgrupo y los pesos).</p>
							<div class="table-responsive">
								<table class="table table-sm">
									<thead><tr><th>#</th><th>Descripción</th><th>Subgrupo (kilataje)</th><th>Peso</th><th>Peso estimado</th></tr></thead>
									<tbody id="corArticulosCuerpo"></tbody>
								</table>
							</div>
						</div>
						<div id="corVehiculo" class="d-none">
							<h5>Vehículo</h5>
							<div class="form-row" id="corVehiculoCampos"></div>
						</div>
						<div class="form-group">
							<label for="corMotivo">Motivo de la corrección <span class="text-danger">*</span></label>
							<input type="text" class="form-control" id="corMotivo" name="motivo" minlength="10" maxlength="200" required placeholder="Ej.: el teléfono quedó mal escrito">
						</div>
					</div>
					<div class="modal-footer">
						<a class="btn btn-secondary d-none" id="corContrato" href="#" target="_blank" rel="noopener"><i class="fa fa-print"></i> Reimprimir contrato</a>
						<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
						<button type="submit" class="btn btn-success" id="btnGuardarCorreccion"><i class="fa fa-save"></i> Guardar corrección</button>
					</div>
				</form>
			</div>
		</div>
	</div>
