{{-- C_Error: index/V_Header_Index + errors/V_Error_Pagina (referencia). Sin sesión. --}}
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta http-equiv = "x-ua-compatible" content="ie=edge"/>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="description" content="WolfCore Diamantes — software de compraventa y joyería">
	<meta name="keywords" content="app, compraventas, jquery, bootstrap">
	<meta name="csrf-name" content="{!! csrf_nombre() !!}">
	<meta name="csrf-token" content="{!! csrf_hash() !!}">
	<title>{!! html_escape(isset($tittle) && $tittle !== '' ? $tittle.' · WolfCore Diamantes' : 'WolfCore Diamantes') !!}</title>
	<!-- Favicon de la Aplicacion-->
	<link rel="shortcut icon" type="image/png" sizes="32x32" href="{!! base_url() !!}assets/img/favicon.png"/>
	<!-- =============== VENDOR STYLES ===============-->
	<!-- FONT AWESOME-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/brands.css">
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/regular.css">
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/solid.css">
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/fontawesome.css">
	<!-- =============== BOOTSTRAP STYLES ===============-->
	<link rel="stylesheet" href="{!! asset_v('assets/css/bootstrap.css') !!}" id="bscss">
	<!-- =============== APP STYLES ===============-->
	<link rel="stylesheet" href="{!! asset_v('assets/css/app.css') !!}" id="maincss">
	<!-- SKIN EL DIAMANTE: solo apariencia. Quitar esta linea restaura el aspecto original (docs/DISENO.md) -->
	<link rel="stylesheet" href="{!! asset_v('assets/css/skin-diamante.css') !!}" id="skincss">
	<script src="{!! asset_v('assets/js/skin-diamante.js') !!}"></script>
</head>@php /*Página de error / mantenimiento de la aplicación (C_Error: error404, error500, mantenimiento).
  Misma escena que el inicio de sesión (skin: body.dl-login) para que se vea como parte del
  producto. Variables: $codigo (texto grande: 404, 500 o ícono), $titulo, $texto, $icono
  (clase Font Awesome) y $conEnlaces (muestra "Ir al panel" e "Iniciar sesión").
  La carga V_Header_Index (hoja de la skin y script del tema) antes de esta vista.*/; @endphp
<body class="dl-login dl-error">
	<!-- SKIN EL DIAMANTE: tema claro/oscuro (visible solo con skin-diamante.css) -->
	<button type="button" class="dl-tema-btn" hidden data-dl-tema title="Cambiar tema claro/oscuro" aria-label="Cambiar tema claro/oscuro"><i class="fa fa-moon dl-tema-luna"></i><i class="fa fa-sun dl-tema-sol"></i></button>
	<div class="wrapper">
		<main class="block-center wd-xl dl-login-escena">
			<div class="dl-login-marca">
				<img class="block-center" height="100" src="{!! base_url() !!}assets/img/logo_diamante_inicio.png" alt="El Diamante - Joyería y Compraventa">
			</div>
			<div class="card card-flat dl-login-tarjeta">
				<div class="card-body text-center">
					<span class="dl-error-icono" aria-hidden="true"><i class="{!! html_escape($icono) !!}"></i></span>
					@if ($codigo !== '')<p class="dl-error-codigo">{!! html_escape($codigo) !!}</p>@endif
					<h1 class="dl-error-titulo">{!! html_escape($titulo) !!}</h1>
					<p class="dl-error-texto">{!! html_escape($texto) !!}</p>
					@if ($conEnlaces)
					<div class="dl-error-acciones">
						<a class="btn btn-primary" href="{!! base_url('dashboard') !!}"><i class="fa fa-tachometer-alt" aria-hidden="true"></i> Ir al panel</a>
						<a class="btn btn-secondary" href="{!! base_url() !!}"><i class="fa fa-right-to-bracket" aria-hidden="true"></i> Iniciar sesión</a>
					</div>
					@endif
				</div>
			</div>
			<div class="p-3 text-center dl-login-pie">
				<p>&copy; {!! date('Y') !!} · <i class="fas fa-gem" aria-hidden="true"></i> WolfCore Diamantes</p>
			</div>
		</main>
	</div>
</body>
</html>
