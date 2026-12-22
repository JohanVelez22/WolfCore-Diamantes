{{-- C_Index::index: index/V_Header_Index + V_Index + V_Script_Index (referencia). Sin sesión. --}}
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
	@php $interfazNueva = \App\Support\Interfaz::nueva(); @endphp
	@if ($interfazNueva)
		@include('inicio.interfaz_nueva')
	@endif
</head><body class="dl-login{{ $interfazNueva ? ' wc-nueva wc-login' : '' }}">
	<!-- SKIN EL DIAMANTE: tema claro/oscuro (visible solo con skin-diamante.css) -->
	<button type="button" class="dl-tema-btn" hidden data-dl-tema title="Cambiar tema claro/oscuro" aria-label="Cambiar tema claro/oscuro"><i class="fa fa-moon dl-tema-luna"></i><i class="fa fa-sun dl-tema-sol"></i></button>
	{{-- Bloqueo temporal por intentos fallidos: $bloqueoSegundos y $bloqueoMensaje los lee InicioController del flashdata --}}
	<div class="wrapper">
		@if ($interfazNueva)
		{{-- WCD-UI-004: panel de marca del diseño nuevo (vista previa) --}}
		<aside class="wc-login-marca" aria-label="WolfCore Diamantes">
			<div class="wc-login-marca-cuerpo">
				<p class="wc-login-producto"><i class="fas fa-gem" aria-hidden="true"></i> WolfCore Diamantes</p>
				<h2 class="wc-login-lema">Compraventa y joyería, al día y en orden.</h2>
				<ul class="wc-login-puntos">
					<li><i class="fas fa-file-signature" aria-hidden="true"></i> Contratos, renovaciones y retroventas en pocos pasos</li>
					<li><i class="fas fa-cash-register" aria-hidden="true"></i> Caja del día y cierre con el mismo cálculo de siempre</li>
					<li><i class="fas fa-mobile-screen" aria-hidden="true"></i> Funciona en computador, tableta y celular</li>
					<li><i class="fas fa-shield-halved" aria-hidden="true"></i> Cada usuario ve solo lo que su perfil permite</li>
				</ul>
			</div>
			<p class="wc-login-marca-pie">El Diamante · Joyería y Compraventa</p>
		</aside>
		@endif
		<main class="block-center mt-4 wd-xl dl-login-escena">
			<!-- Marca -->
			<div class="dl-login-marca">
				<img class="block-center" height="100" src="{!! base_url() !!}assets/img/logo_diamante_inicio.png" alt="El Diamante - Joyería y Compraventa">
			</div>
			<!-- START card-->
			<div class="card card-flat dl-login-tarjeta">
				<div class="card-body">
					<div class="dl-login-titulo">
						<span class="dl-login-insignia" aria-hidden="true"><i class="fas fa-gem"></i></span>
						<div>
							<h1>Iniciar sesión</h1>
							<p>Ingrese su usuario y contraseña para continuar</p>
						</div>
					</div>
					<div class="dl-login-aviso" id="dl-bloqueo" role="status" aria-live="polite" data-segundos="{!! html_escape($bloqueoSegundos) !!}" hidden>
						<i class="fas fa-lock" aria-hidden="true"></i>
						<span><span id="dl-bloqueo-mensaje">{!! html_escape($bloqueoMensaje) !!}</span> <strong id="dl-bloqueo-tiempo"></strong></span>
					</div>
					<form method="post" action="{!! base_url('iniciar_sesion') !!}" class="mb-3" id="loginForm" novalidate>
						<div class="form-group">
							<label for="usuario">Usuario</label>
							<div class="input-group with-focus">
								<div class="input-group-prepend">
									<span class="input-group-text"><i class="fas fa-user-check" aria-hidden="true"></i></span>
								</div>
								<input class="form-control" name="usuario" id="usuario" type="text" placeholder="Ingrese el usuario" autocomplete="off" required>
							</div>
						</div>
						<div class="form-group">
							<label for="password">Contraseña</label>
							<div class="input-group with-focus">
								<div class="input-group-prepend">
									<span class="input-group-text"><i class="fas fa-user-lock" aria-hidden="true"></i></span>
								</div>
								<input class="form-control" name="password" id="password" type="password" placeholder="Ingrese la contraseña" required>
								<div class="input-group-append">
									<button type="button" class="btn dl-login-ojo" id="dl-ver-clave" aria-controls="password" aria-pressed="false" aria-label="Mostrar contraseña" title="Mostrar contraseña"><i class="fas fa-eye" aria-hidden="true"></i></button>
								</div>
							</div>
							<div class="dl-login-mayus" id="dl-mayus" role="alert" hidden>
								<i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Bloq Mayús está activado
							</div>
						</div>
						<button class="btn btn-block btn-primary mt-3 dl-login-boton" type="submit" id="dl-login-boton">
							<span id="dl-login-boton-texto">Iniciar sesión</span> <i class="fas fa-arrow-right" aria-hidden="true"></i>
						</button>
					</form>
				</div>
			</div>
			<!-- END card-->
			<div class="p-3 text-center dl-login-pie">
				<p class="dl-login-producto"><i class="fas fa-gem" aria-hidden="true"></i> WolfCore Diamantes</p>
				<p class="dl-login-derechos">El Diamante &copy; {!! date('Y') !!}</p>
			</div>
		</main>
	</div>
	<!-- =============== VENDOR SCRIPTS ===============-->
	<!-- JQUERY-->
	<script src="{!! base_url() !!}vendor/jquery/dist/jquery.js"></script>
	<script src="{!! asset_v('assets/js/seguridad.js') !!}"></script>
	<!-- BOOTSTRAP 4.6.2 (bundle con Popper)-->
	<script src="{!! base_url() !!}vendor/bootstrap/dist/js/bootstrap.bundle.js?v=4.6.2"></script>
	<!-- STORAGE API-->
	<script src="{!! base_url() !!}vendor/js-storage/js.storage.js"></script>
	<!-- PARSLEY-->
	<script src="{!! base_url() !!}vendor/parsleyjs/dist/parsley.js"></script>
	<!-- =============== APP SCRIPTS ===============-->
	<script src="{!! asset_v('assets/js/app.js') !!}"></script>
	<script src="{!! base_url() !!}vendor/sweetalert/dist/sweetalert.min.js"></script>
	<script nonce="{!! csp_nonce() !!}">		
		function sesion_terminada() {
			swal({
				title: "¡Hasta la próxima!",
				text: "Cerró la sesión correctamente.",
				icon:"{!! base_url() !!}assets/img/logout.png",
				buttons : {
					confirm: {
						text       : "Aceptar",
						className  : "btn-success",
						closeModal : true
					},
				},
			});
		}
		//Cierre automático por inactividad (Centro de Configuración > Sesión; Verificar::controlarInactividad e inactividad.js)
		function sesion_inactividad() {
			swal({
				title: "Sesión cerrada por inactividad",
				text: "Por seguridad, la sesión se cerró después de un tiempo sin uso. Ingrese de nuevo para continuar.",
				icon: "info",
				buttons : {
					confirm: {
						text       : "Aceptar",
						className  : "btn-success",
						closeModal : true
					},
				},
			});
		}
		function error_usuario() {
			swal({
				title: "Datos incorrectos",
				text: "El usuario o la contraseña no son correctos. Revíselos (y Bloq Mayús) e intente de nuevo.",
				icon:"{!! base_url() !!}assets/img/user-incorrect.png",
				buttons : {
					confirm: {
						text       : "Aceptar",
						className  : "btn-success",
						closeModal : true
					},
				},
			});
		}
		function error_datos() {
			swal({
				title: "No se pudo ingresar",
				text: "No se pudieron cargar los datos de su usuario. Comuníquese con el administrador del sistema.",
				icon:"{!! base_url() !!}assets/img/user-incorrect.png",
				buttons : {
					confirm: {
						text       : "Aceptar",
						className  : "btn-success",
						closeModal : true
					},
				},
			});
		}
		function error_password() {
			swal({
				title: "Contraseña incorrecta",
				text: "La contraseña no es correcta. Revise Bloq Mayús e intente de nuevo.",
				icon:"{!! base_url() !!}assets/img/user_password.png",
				buttons : {
					confirm: {
						text       : "Aceptar",
						className  : "btn-success",
						closeModal : true
					},
				},
			});
		}
	{{-- Aviso que deja C_Login / Verificar: solo se ejecuta una de las llamadas fijas (InicioController::ALERTAS) --}}
	@if ($alerta !== '')
		@if (in_array($alerta, \App\Http\Controllers\Acceso\InicioController::ALERTAS, true))
			{!! html_escape($alerta) !!};
		@endif
	@endif
	</script>
</body>
</html>