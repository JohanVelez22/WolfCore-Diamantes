{{-- V_Header de CodeIgniter. Variables: $tittle, $conDatatables. La marca sale de config/marca.php. --}}
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset = "utf-8"/>
	<meta http-equiv = "x-ua-compatible" content="ie=edge"/>
	<meta name ="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
	<meta name ="description" content="{{ config('marca.descripcion') }}">
	<meta name ="keywords" content="app, compraventas, jquery, bootstrap">
	<meta name="csrf-name" content="{!! csrf_nombre() !!}">
	<meta name="csrf-token" content="{!! csrf_hash() !!}">
	<title>{{ isset($tittle) && $tittle !== '' ? $tittle.' · '.config('marca.producto') : config('marca.producto') }}</title>
	<!-- Favicon de la Aplicacion-->
	<link rel ="shortcut icon" type="image/png" sizes="32x32" href="{!! base_url() !!}assets/img/favicon.png"/>
	<!--=============== VENDOR STYLES ===============-->
	<!-- FONT AWESOME-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/brands.css">
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/regular.css">
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/solid.css">
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/@fortawesome/fontawesome-free/css/fontawesome.css">
	<!-- SIMPLE LINE ICONS-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/simple-line-icons/css/simple-line-icons.css">
	@if (isset($conDatatables) && $conDatatables == true)
		<!-- Datatables 1.13 (versiones y ajustes de aspecto: docs/DISENO.md "Librerías")-->
		<link rel ="stylesheet" href="{!! base_url() !!}vendor/datatables.net-bs4/css/dataTables.bootstrap4.css?v=1.13.11">
		<link rel ="stylesheet" href="{!! base_url() !!}vendor/datatables.net-buttons-bs4/css/buttons.bootstrap4.css?v=2.4.3">
		<link rel ="stylesheet" href="{!! base_url() !!}vendor/datatables.net-keytable-bs4/css/keyTable.bootstrap4.css?v=2.12.1">
		<link rel ="stylesheet" href="{!! base_url() !!}vendor/datatables.net-responsive-bs4/css/responsive.bootstrap4.css?v=2.5.1">
		<link rel ="stylesheet" href="{!! base_url() !!}vendor/datatables.net-select-bs4/css/select.bootstrap4.css?v=1.7.1"/>
	@endif
	<!-- ANIMATE.CSS-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/animate.css/animate.css">
	<!--=============== PAGE VENDOR STYLES ===============-->
	<!-- DATETIMEPICKER-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/bootstrap-datepicker/dist/css/bootstrap-datepicker.css">
	<!-- DATE RANGE PICKER-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/bootstrap-daterangepicker/dist/daterangepicker.css">
	<!-- SELECT2 (estructura; el aspecto es el tema "dl" de la skin, assets/css/skin/_controles.css)-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/select2/dist/css/select2.css">
	<!-- WYSIWYG-->
	<link rel ="stylesheet" href="{!! base_url() !!}vendor/bootstrap-wysiwyg/css/style.css">
	<!--=============== BOOTSTRAP STYLES ===============-->
	<link rel ="stylesheet" href="{!! base_url() !!}assets/css/bootstrap.css" id="bscss">
	<!--=============== APP STYLES ===============-->
	<link rel ="stylesheet" href="{!! base_url() !!}assets/css/app.css?v=20261104" id="maincss">
	<link id="autoloaded-stylesheet" rel="stylesheet" href="{!! base_url() !!}assets/css/theme-e.css">
	<!-- SKIN de la marca: solo apariencia (config/marca.php 'skin') -->
	<link rel ="stylesheet" href="{!! base_url() !!}assets/css/{{ config('marca.skin') }}.css?v={{ config('marca.skin_version_css') }}" id="skincss">
	<script src="{!! base_url() !!}assets/js/{{ config('marca.skin') }}.js?v={{ config('marca.skin_version_js') }}"></script>
	<!-- JQUERY-->
	<script src="{!! base_url() !!}vendor/jquery/dist/jquery.js"></script>
	<script src="{!! base_url() !!}assets/js/seguridad.js?v=20261211"></script>
</head>
<script nonce="{{ csp_nonce() }}">
	//Función variables de sesión de PHP a JS.
	const base_url = (link = '') => '{!! base_url() !!}'+link;
</script>
