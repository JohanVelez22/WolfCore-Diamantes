{{-- Rango de fechas de Pagadas por banco y del reporte. $ver, $desde, $hasta y, en el reporte, $elegida. --}}
<form method="get" action="{{ base_url('cuentas_sedes') }}" class="ds-campos">
	<input type="hidden" name="ver" value="{{ $ver }}">
	@if ($elegida ?? null)<input type="hidden" name="sucursal" value="{{ (int) $elegida->id }}">@endif
	<div><label for="rDesde">Desde</label><input type="date" class="form-control" id="rDesde" name="desde" value="{{ $desde }}" required></div>
	<div><label for="rHasta">Hasta</label><input type="date" class="form-control" id="rHasta" name="hasta" value="{{ $hasta }}" required></div>
	<div class="d-flex align-items-end"><button type="submit" class="btn btn-primary ds-boton">Consultar</button></div>
</form>
