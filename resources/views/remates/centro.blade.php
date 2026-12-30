@extends('layouts.ci')

{{-- WCD-REQ-011 · Centro de Remates. Datos de CentroRematesController::pantalla; la lista la pinta remates.centro_script. --}}
@section('contenido')
@include('remates.estilos')
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="container-fluid rm" id="rm">
			<div class="rm-titulo">
				<div><h1>Centro de Remates <i class="fa fa-gavel" aria-hidden="true"></i></h1><strong>{{ $sede }}</strong>@if ($cambiaSede) <button type="button" class="btn btn-link rm-sede" data-toggle="modal" data-target="#Modal_Nego">Cambiar sucursal</button>@endif</div>
				<ol class="rm-pasos" id="rmPasos"><li><strong>Preparar y revisar</strong></li><li><strong>Aplazar excepciones</strong></li><li><strong>Confirmar remate</strong></li></ol>
			</div>
			<div class="rm-cabeza"><div id="rmFechaCaja"><label for="rmFecha">Evaluar al</label><input type="date" class="form-control" id="rmFecha"></div><dl id="rmCabeza"></dl><button type="button" class="btn rm-boton rm-suave" id="rmActualizar"><i class="fa fa-rotate" aria-hidden="true"></i> <span></span></button></div>
			<p class="rm-aviso" id="rmPagaron" role="status" hidden></p>
			<div class="rm-aviso" id="rmPrevia" hidden>
				<p id="rmPreviaT"></p>
				<button type="button" class="btn btn-primary rm-boton" id="rmPreparar"><i class="fa fa-play" aria-hidden="true"></i> Preparar remate</button>
			</div>
			<div class="rm-tarjetas" id="rmTarjetas" role="group" aria-label="Filtrar por estado"></div>
			<div class="rm-filtros">
				<div><label for="rmBuscar">Buscar</label><input type="search" class="form-control" id="rmBuscar" autocomplete="off" placeholder="Contrato, cliente o artículo" aria-describedby="rmBuscarNota"></div>
				<div><label for="rmVer">Mostrar</label>
					<select class="form-control" id="rmVer">
						<option value="">Lo que pide decisión</option>
						<optgroup label="Candidatos"><option value="CANDIDATO">Todos los candidatos</option><option value="M4">4 meses</option><option value="M5">5 meses</option><option value="MAS">Más de 5 meses</option><option value="SELECCION">Seleccionados</option><option value="PAGO_RECIENTE">Pagaron hace poco</option></optgroup>
						<optgroup label="Aplazados"><option value="APLAZADO">Aplazados</option><option value="POR_AUTORIZAR">Falta autorizar</option><option value="PROMESAS">Promesas de pago</option><option value="PROMESA_VENCIDA">Promesas vencidas</option></optgroup>
						<optgroup label="Otros"><option value="REVISAR">Por revisar</option><option value="ORIGINALES">Sin renovaciones</option><option value="RENOVACIONES">Con renovaciones</option><option value="RENOVADO">Renovados en este periodo</option><option value="OTRA_SEDE">Pagos en otra sucursal</option><option value="VIGENTE">No entran todavía</option><option value="TODOS">Todos los contratos</option></optgroup>
					</select></div>
				<div><label for="rmCategoria">Categoría</label><select class="form-control" id="rmCategoria"><option value="">Todas</option></select></div>
				<div><label for="rmOrden">Ordenar por</label><select class="form-control" id="rmOrden"><option value="">Lo que pide atención</option><option value="dias">Más días vencido</option><option value="capital">Mayor capital</option><option value="numero">Número de contrato</option><option value="cliente">Cliente</option></select></div>
				<button type="button" class="btn rm-boton rm-suave" id="rmMas" aria-expanded="false" aria-controls="rmFiltrosMas"><i class="fa fa-filter" aria-hidden="true"></i> Más filtros</button>
			</div>
			<div class="rm-mas" id="rmFiltrosMas" hidden>
				<div><label for="rmDesde">Venció desde</label><input type="date" class="form-control" id="rmDesde"></div>
				<div><label for="rmHasta">Venció hasta</label><input type="date" class="form-control" id="rmHasta"></div>
				<div><label for="rmMin">Capital desde</label><input type="text" inputmode="numeric" class="form-control" id="rmMin" placeholder="$ 0"></div>
				<div><label for="rmMax">Capital hasta</label><input type="text" inputmode="numeric" class="form-control" id="rmMax" placeholder="Sin tope"></div>
				<div><label for="rmMotivo">Motivo</label><select class="form-control" id="rmMotivo"><option value="">Todos</option></select></div>
				<div class="align-self-end"><button type="button" class="btn rm-boton rm-suave w-100" id="rmLimpiar">Quitar filtros</button></div>
			</div>
			<div class="rm-cuenta"><div><p id="rmCuenta" role="status" aria-live="polite"></p><p><span id="rmBuscarNota" role="status">Número y Enter: marca uno.</span> <span id="rmGuardado"></span></p></div><div class="rm-acciones"><button type="button" class="btn rm-boton rm-suave" id="rmElegibles"></button><button type="button" class="btn rm-boton rm-suave" id="rmBorrador"><i class="fa fa-floppy-disk" aria-hidden="true"></i> Guardar borrador</button></div></div>
			<table class="rm-tabla" aria-describedby="rmCuenta">
				<caption class="sr-only">Contratos del remate</caption>
				<thead><tr><th scope="col"><input type="checkbox" id="rmTodos" aria-label="Marcar todos los que se muestran"></th><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Artículo</th><th scope="col" class="rm-num">Capital</th><th scope="col">Sin pagar</th><th scope="col">Estado</th><th scope="col">Acción</th></tr></thead>
				<tbody id="rmFilas"></tbody>
			</table>
			<div class="text-center mt-3"><button type="button" class="btn rm-boton rm-suave" id="rmVerMas" hidden></button></div>
			<details class="rm-otros" id="rmOtros" hidden><summary id="rmOtrosT"></summary>
				<p>No entran en este remate. Se retiran uno por uno en su propia pantalla y después se compran en Compras Vencidas.</p>
				<table class="rm-tabla"><caption class="sr-only">Contratos mayores y de vehículos vencidos</caption><thead><tr><th scope="col">Contrato</th><th scope="col">Tipo</th><th scope="col">Cliente</th><th scope="col">Venció</th><th scope="col" class="rm-num">Capital</th><th scope="col">Acción</th></tr></thead><tbody id="rmOtrosF"></tbody></table>
			</details>
			<div class="rm-barra">
				<p><strong id="rmMarcados"></strong></p>
				<button type="button" class="btn btn-warning rm-boton" id="rmAplazarVarios" hidden>Aplazar seleccionados</button>
				<button type="button" class="btn rm-boton rm-suave" id="rmResumen"><i class="fa fa-list-check" aria-hidden="true"></i> Revisar resumen</button>
				<button type="button" class="btn btn-success rm-boton" id="rmConfirmar" @if (! $puedeConfirmar) data-sin-permiso="1" @endif><i class="fa fa-check" aria-hidden="true"></i> Confirmar remate</button>
			</div>

			<dialog class="rm-ventana" id="rmVAplazar" aria-labelledby="rmVAplazarT">
				<form method="dialog" id="rmFAplazar">
					<header><h2 id="rmVAplazarT"></h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header>
					<div class="rm-cuerpo">
						<div id="rmADatos"></div>
						<fieldset class="rm-motivos"><legend class="h5">¿Por qué se aplaza?</legend>
							@foreach ($plantillas as $p)<label><input type="radio" name="plantilla" value="{{ $p->codigo }}" required> {{ $p->nombre }}</label>@endforeach
						</fieldset>
						<div id="rmAFecha" class="mt-3" hidden>
							<label for="rmAFechaI" id="rmAFechaT">¿Hasta qué fecha?</label>
							<div class="rm-acciones"><button type="button" class="btn rm-boton rm-suave" data-plazo="HOY">Hoy</button><button type="button" class="btn rm-boton rm-suave" data-plazo="MANANA">Mañana</button><button type="button" class="btn rm-boton rm-suave" data-plazo="QUINCENA">Próxima quincena</button><button type="button" class="btn rm-boton rm-suave" data-plazo="FINMES">Fin de mes</button><button type="button" class="btn rm-boton rm-suave" data-plazo="UNMES">Un mes adicional</button><button type="button" class="btn rm-boton rm-suave" data-plazo="QUINTO" id="rmAQuinto" hidden></button>
								<input type="date" class="form-control w-auto" id="rmAFechaI" aria-describedby="rmAFechaN"></div><p class="mt-2 mb-0" id="rmAFechaN"></p>
						</div>
						<div id="rmASede" class="mt-3" hidden><label for="rmASedeI">¿En qué sucursal dice que pagó?</label><select class="form-control" id="rmASedeI"><option value="">Elija la sucursal</option>@foreach ($sedes as $s)<option value="{{ (int) $s->id }}">{{ $s->sede }}</option>@endforeach</select></div>
												<div class="rm-observa" role="status" aria-live="polite"><strong>Quedará escrito:</strong><br><span id="rmATexto">Elija el motivo y el texto se escribe solo.</span></div>
						<label for="rmAObs" id="rmAObsT">Agregar algo más (opcional)</label><textarea class="form-control" id="rmAObs" rows="2" maxlength="300"></textarea>
						<div id="rmARevision" class="mt-3" role="status" aria-live="polite"></div>
						<p class="mt-3 mb-0"><strong id="rmAQuien"></strong> Aplazar no cambia el capital, los intereses, el vencimiento ni la caja.</p>
					</div>
					<footer><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cancelar</button><button type="submit" class="btn btn-warning rm-boton" id="rmAGuardar">Guardar aplazamiento</button></footer>
				</form>
			</dialog>
			<dialog class="rm-ventana" id="rmVIncluir" aria-labelledby="rmVIncluirT">
				<form method="dialog" id="rmFIncluir">
					<header><h2 id="rmVIncluirT"></h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header>
					<div class="rm-cuerpo"><p id="rmIPorque"></p><label for="rmINota" id="rmINotaT"></label><textarea class="form-control" id="rmINota" rows="3" maxlength="300" minlength="5" required></textarea><p class="mt-3 mb-0">El contrato se vuelve a evaluar. Nada se remata hasta que la gerencia confirme.</p></div>
					<footer><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cancelar</button><button type="submit" class="btn btn-primary rm-boton" id="rmIGuardar"></button></footer>
				</form>
			</dialog>
			<dialog class="rm-ventana rm-lado" id="rmVComparar" aria-labelledby="rmVCompararT"><div><header><h2 id="rmVCompararT"></h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header><div class="rm-cuerpo" id="rmCComparar" tabindex="0"></div></div></dialog>
			<dialog class="rm-ventana" id="rmVResumen" aria-labelledby="rmVResumenT">
				<form method="dialog" id="rmFResumen">
					<header><h2 id="rmVResumenT">Resumen del remate</h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header>
					<div class="rm-cuerpo"><div id="rmRCuerpo"></div>
						<div id="rmRConfirma" hidden><label for="rmRNota" id="rmRNotaT"></label><input type="text" class="form-control" id="rmRNota" maxlength="300" autocomplete="off">
							<label class="d-flex align-items-center mt-3 mb-0"><input type="checkbox" class="rm-caja mr-2" id="rmRSeguro"> Revisé el resumen y autorizo este remate</label></div></div>
					<footer><button type="button" class="btn rm-boton rm-suave" data-formato="pdf">PDF</button><button type="button" class="btn rm-boton rm-suave" data-formato="excel">Excel</button>
						<button type="button" class="btn rm-boton rm-suave" id="rmRCancelarLote">Cancelar la preparación</button><button type="submit" class="btn btn-success rm-boton" id="rmRConfirmar" disabled>Confirmar remate</button></footer>
				</form>
			</dialog>
		</div>
	</div>
</section>
@endsection

@section('scripts')
<script type="application/json" id="rmDatos" nonce="{!! csp_nonce() !!}">{!! json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
<script type="application/json" id="rmFijos" nonce="{!! csp_nonce() !!}">{!! json_encode(['plantillas' => array_column($plantillas, null, 'codigo'), 'casos' => App\Services\Remates\CentroRematesService::CASOS, 'varios' => $puedeVarios, 'filtro' => $filtro, 'enlaces' => array_map(fn ($ruta) => $ruta === null ? null : base_url($ruta), $enlaces)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@include('remates.centro_script')
@endsection
