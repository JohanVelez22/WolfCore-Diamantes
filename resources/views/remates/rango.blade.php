{{-- WCD-REQ-011 · Rango de fechas de las consultas de Remates. $ruta, $desde y $hasta; $sedes opcional: null si la persona no puede ver todas. --}}
<form method="get" action="{{ base_url($ruta) }}" class="rm-mas align-items-end">
	<div><label for="rmDesde">Desde</label><input type="date" class="form-control" id="rmDesde" name="desde" value="{{ $desde }}" required></div>
	<div><label for="rmHasta">Hasta</label><input type="date" class="form-control" id="rmHasta" name="hasta" value="{{ $hasta }}" required></div>
	@isset($sedes)
		<div><label for="rmSedes">Sucursal</label><select class="form-control" id="rmSedes" name="sedes"><option value="">Esta sucursal</option><option value="todas" @selected($sedes)>Comparar todas</option></select></div>
	@endisset
	<div><button class="btn btn-primary rm-boton w-100"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Ver</button></div>
</form>
