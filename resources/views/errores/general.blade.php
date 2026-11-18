{{-- show_error() de CodeIgniter (views/errors/html/error_general.php): mismo encabezado y mensaje, que las pruebas buscan por su texto --}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $titulo }} · {{ config('marca.producto') }}</title>
@include('errores._estilo_'.(config('wolfcore.instancia') === 'dollar' ? 'dollar' : 'diamantes'))
</head>
<body>
	<div id="container">
		<h1>{{ $titulo }}</h1>
		<p>{{ $mensaje }}</p>
		<p class="dl-pie">{{ config('marca.producto') }} · {{ config('marca.nombre') }}</p>
	</div>
</body>
</html>
