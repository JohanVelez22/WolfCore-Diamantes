{{-- V_Menu de CodeIgniter (diseño v10): barra superior y menú lateral armado desde menuNivel0..3 de la sesión.
     Variable: $linkActivo (menu_id de la pantalla actual). Mismos nombres, rutas y orden que CodeIgniter. --}}
@php
	$sesion     = app(\App\Support\CodeIgniter\SesionCi::class);
	$menuNivel0 = (array) $sesion->get('menuNivel0');
	$menuNivel1 = (array) $sesion->get('menuNivel1');
	$menuNivel2 = (array) $sesion->get('menuNivel2');
	$menuNivel3 = (array) $sesion->get('menuNivel3');
	$linkActivo = isset($linkActivo) ? $linkActivo : 0;
	$rutaImg    = 'assets/img/'.$sesion->get('negocioCodigo');
	$usuarioSesion = (string) $sesion->get('usuario');
	$negocioSesion = trim((string) $sesion->get('negocio'));
	$esAdmin       = $sesion->get('admin') == 't';
	$iniciales = strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $usuarioSesion), 0, 2));
	$control = (string) $sesion->get('control');
	$verSistemaDiseno = substr($control, 83, 1) === '1';
	$fechaUsuario = $sesion->get('fechaUsuario');
	$seccionDe = function ($menuId) {
		if (in_array((int) $menuId, array(1, 50, 57), true)) {
			return 'Trabajo diario';
		}
		return (int) $menuId === 110 ? 'Gerencia' : 'Administración';
	};
	$accesos = array(
		'Operaciones' => array(
			array('compras', 'Compra Vigente', 'fa fa-box-open', 'primary-dark', ''),
			array('compras_almacen', 'Compra Directa', 'fa fa-cart-arrow-down', 'success-light', ''),
			array('renovacion_compras', 'Renovación', 'fa fa-sync-alt', 'success', ''),
			array('retroventa_compras', 'Retroventa', 'fa fa-upload', 'success-dark', ''),
			array('venta_compras_almacen', 'Venta Directa', 'fa fa-shopping-cart', 'info-light', ''),
		),
		'Consultas' => array(
			array('#buscarDocumento', 'Buscar Documento', 'fa fa-id-card', 'info', 'F4'),
			array('consulta_clientes', 'Clientes', 'fa fa-user', 'info-dark', ''),
			array('consulta_compras', 'Consulta Compras Vigentes', 'fa fa-box-open', 'warning-light', 'F7'),
			array('consulta_compras_almacen', 'Consulta Compras Almacén', 'fa fa-shopping-cart', 'warning', 'F8'),
		),
		'Caja y control' => array(
			array('duplicados', 'Duplicados', 'fa fa-copy', 'warning-dark', ''),
			array('anular', 'Anular', 'fa fa-times-circle', 'danger-light', ''),
			array('operaciones_diarias', 'Caja Diario', 'fa fa-file-alt', 'danger', 'F9'),
			array('negocio', 'Información Punto', 'fa fa-book', 'danger-dark', 'F10'),
		),
	);
	$negocioCerrado = \App\Support\Vista::negocioSoloConsulta();
	// WCD-UI-002: diseño nuevo (vista previa por navegador). Sin la cookie el HTML es el de CodeIgniter.
	$interfazNueva = \App\Support\Interfaz::nueva();
	$fechaVisible = $interfazNueva && strtotime((string) $fechaUsuario) ? date('d/m/Y', strtotime((string) $fechaUsuario)) : $fechaUsuario;
	$frecuentes = $interfazNueva ? \App\Support\Interfaz::accesosFrecuentes($sesion) : array();
	// Migas de pan (solo instancias con funciones.migas: Dollar, diseño v9). Diamantes las quitó en v10.
	$conMigas = (bool) config('funciones.funciones.migas');
	$migas = array();
	if ($conMigas) {
		$nodos = array();
		foreach (array($menuNivel0, $menuNivel1, $menuNivel2, $menuNivel3) as $nivel) {
			foreach ($nivel as $nodo) {
				$nodos[$nodo->menu_id] = $nodo;
			}
		}
		for ($id = $linkActivo, $vueltas = 0; isset($nodos[$id]) && $vueltas < 6; $vueltas++) {
			array_unshift($migas, trim($nodos[$id]->menu_nombre));
			$id = $nodos[$id]->menu_id_padre;
		}
		if (! $migas && $linkActivo != 999 && ! empty($tittle)) {
			$migas[] = trim(strip_tags($tittle));
		}
	}
@endphp
<body class="offsidebar-open{{ $interfazNueva ? ' wc-nueva' : '' }}" id="bodyDiamond">
	@if ($interfazNueva)
		@include('ci.parciales.interfaz_nueva')
	@endif
	<a class="dl-saltar" href="#dl-contenido">Saltar al contenido</a>
	@if ($negocioCerrado)
		<div class="dl-cerrado" role="status"><i class="fa fa-lock" aria-hidden="true"></i>
			<span><b>{{ $negocioCerrado }}</b> es un negocio cerrado: solo consulta. Las operaciones nuevas y los cambios no se guardan.@if ($esAdmin && substr($control, 154, 1) === '1') <a href="{!! base_url('sedes_consulta') !!}">Habilitar para operar</a>@endif</span></div>
	@endif
	<div class="wrapper">
		<!-- top navbar-->
		<header class="topnavbar-wrapper">
			<nav class="navbar topnavbar" aria-label="Barra superior">
				<!-- Marca: en escritorio queda sobre el menú lateral -->
				<div class="navbar-header">
					<a class="navbar-brand" href="{!! base_url() !!}dashboard" title="Ir al panel">
						<div class="brand-logo">
							<img class="img-fluid" src="{!! base_url() !!}{{ $rutaImg }}/1.png" width="200" alt="{{ config('marca.nombre') }}">
						</div>
						<div class="brand-logo-collapsed">
							<img class="img-fluid" src="{!! base_url() !!}{{ $rutaImg }}/2.png" alt="{{ config('marca.nombre') }}">
						</div>
					</a>
				</div>
				<div class="dl-barra">
					<ul class="navbar-nav flex-row dl-barra-izq">
						<li class="nav-item">
							<!-- Contraer/expandir el menú lateral (tablet y escritorio; se recuerda en el navegador) -->
							<a class="nav-link d-none d-md-flex" href="#" data-trigger-resize="" data-toggle-state="aside-collapsed" role="button" title="Contraer o expandir el menú" aria-label="Contraer o expandir el menú">
								<em class="fa fa-bars" aria-hidden="true"></em>
							</a>
							<!-- Mostrar/ocultar el menú en el celular -->
							<a class="nav-link sidebar-toggle d-md-none" href="#" data-toggle-state="aside-toggled" data-no-persist="true" role="button" title="Menú" aria-label="Abrir el menú">
								<em class="fa fa-bars" aria-hidden="true"></em>
							</a>
						</li>
					</ul>
					@if ($conMigas)
					<!-- Migas de pan: dónde está el usuario dentro del menú -->
					<nav class="dl-migas" aria-label="Ruta de la página">
						<ol class="breadcrumb">
							<li class="breadcrumb-item"><a href="{!! base_url() !!}dashboard" title="Dashboard"><em class="fa fa-house" aria-hidden="true"></em><span class="sr-only">Dashboard</span></a></li>
							@if ($linkActivo == 999)
								<li class="breadcrumb-item active" aria-current="page">Dashboard</li>
							@endif
							@foreach ($migas as $i => $miga)
								<li class="breadcrumb-item{!! $i == count($migas) - 1 ? ' active" aria-current="page' : '' !!}">{{ $miga }}</li>
							@endforeach
						</ol>
					</nav>
					@endif
					<!-- Cinta de precios del oro (rama de gerencia): una línea discreta; en el celular baja a una franja desplazable -->
					<div class="dl-cinta">
						@include('ci.parciales.cinta_precios')
					</div>
					<ul class="navbar-nav flex-row dl-barra-der">
						<!-- Búsqueda global (contratos, clientes y pantallas): la abre assets/js/busquedaGlobal.js -->
						<li class="nav-item dl-buscar-item">
							<a class="nav-link dl-buscar" href="#" role="button" id="dl-busqueda-global" aria-haspopup="dialog" title="Buscar contratos, clientes o pantallas (Ctrl+K)" aria-label="{{ $interfazNueva ? 'Buscar cliente, contrato o pantalla…' : 'Buscar…' }} Ctrl K" aria-keyshortcuts="Control+K">
								<em class="fa fa-magnifying-glass" aria-hidden="true"></em>
								<span class="dl-buscar-texto">{{ $interfazNueva ? 'Buscar cliente, contrato o pantalla…' : 'Buscar…' }}</span>
								<kbd class="dl-kbd" aria-hidden="true">Ctrl K</kbd>
							</a>
						</li>
						@if ($interfazNueva)
							@include('ci.parciales.interruptor_mayores')
						@endif
						<!-- Accesos rápidos (antes la fila de botones de colores) -->
						<li class="nav-item dl-accesos-item">
							<a class="nav-link dl-accesos-boton" href="#" role="button" data-dl-hoja="dl-accesos" aria-haspopup="true" aria-expanded="false" aria-controls="dl-accesos" title="Accesos rápidos" aria-label="Accesos rápidos">
								<em class="fa fa-grip" aria-hidden="true"></em>
								<span class="dl-boton-texto">Accesos</span>
							</a>
							<div class="dl-hoja dl-accesos" id="dl-accesos" hidden>
								@foreach ($accesos as $grupo => $lista)
									<p class="dl-hoja-titulo">{{ $grupo }}</p>
									<div class="dl-accesos-rejilla">
										@foreach ($lista as $a)
											@php [$ruta, $nombre, $icono, $tono, $atajo] = $a; @endphp
											@if ($ruta[0] === '#')
												<a class="dl-acceso" href="#" data-toggle="modal" data-target="{{ $ruta }}" title="{{ $nombre }}" aria-label="{{ $nombre }}">
											@else
												<a class="dl-acceso" href="{!! base_url().$ruta !!}" title="{{ $nombre }}" aria-label="{{ $nombre }}">
											@endif
												<span class="dl-acceso-icono bg-{{ $tono }}"><em class="{{ $icono }}" aria-hidden="true"></em></span>
												<span class="dl-acceso-texto">{{ $nombre }}</span>
												@if ($atajo)<kbd class="dl-kbd">{{ $atajo }}</kbd>@endif
											</a>
										@endforeach
									</div>
								@endforeach
							</div>
						</li>
						<!-- Fecha de trabajo: chip que abre el calendario -->
						<li class="nav-item dl-fecha-item">
							<a class="nav-link dl-fecha" href="#" role="button" title="Cambiar la fecha de trabajo" aria-label="Fecha de trabajo {{ $fechaVisible }}: cambiar" id="datetimepicker">
								<em class="fas fa-calendar-check" aria-hidden="true"></em>
								<span class="dl-fecha-texto d-none d-sm-inline">{{ $fechaVisible }}</span>
								<input type="hidden" id="fechaUsuario">
							</a>
						</li>
						<!-- Negocio activo (los administradores lo cambian aquí o con F2) -->
						<li class="nav-item dl-negocio-item">
							@if ($esAdmin)
								<a class="nav-link dl-negocio" href="#" data-toggle="modal" data-target="#Modal_Nego" title="Seleccionar Negocio (F2)" aria-label="Negocio {{ $negocioSesion }}: seleccionar negocio">
									<em class="fa fa-store-alt" aria-hidden="true"></em>
									<span class="dl-negocio-texto">{{ $negocioSesion }}</span>
								</a>
							@else
								<span class="nav-link dl-negocio" title="Negocio">
									<em class="fa fa-store-alt" aria-hidden="true"></em>
									<span class="dl-negocio-texto">{{ $negocioSesion }}</span>
								</span>
							@endif
						</li>
						<!-- SKIN: notificaciones (la muestra el script de la skin solo si responde GET notificaciones) -->
						<li class="nav-item dl-notif" hidden><a class="nav-link" href="#" role="button" data-dl-notif aria-haspopup="dialog" aria-expanded="false" aria-controls="dl-notif-panel" title="Notificaciones" aria-label="Notificaciones"><em class="fa fa-bell"></em><span class="dl-notif-cuenta" hidden></span></a></li>
						@if ($interfazNueva)
						{{-- WCD-UX-005: preferencias de visualización (letra, contraste, colores, espacio, movimiento) --}}
						<li class="nav-item"><a class="nav-link wc-pref-boton" href="#" role="button" data-wc-pref-abrir aria-haspopup="dialog" aria-controls="wc-pref" title="Tamaño de letra, contraste y colores"><span class="wc-pref-aa" aria-hidden="true">Aa</span><span class="wc-pref-texto">Ver</span></a></li>
						@endif
						<!-- SKIN: tema claro/oscuro (visible solo con la skin) -->
						<li class="nav-item dl-tema" hidden><a class="nav-link" href="#" role="button" data-dl-tema title="Cambiar tema claro/oscuro" aria-label="Cambiar tema claro/oscuro"><em class="fa fa-moon dl-tema-luna"></em><em class="fa fa-sun dl-tema-sol"></em></a></li>
						<!-- Perfil: usuario, negocio, reloj y acciones de la sesión -->
						<li class="nav-item dl-perfil-item">
							<a class="nav-link dl-perfil" href="#" role="button" data-dl-hoja="dl-perfil-hoja" aria-haspopup="true" aria-expanded="false" aria-controls="dl-perfil-hoja" title="Perfil: {{ $usuarioSesion }}" aria-label="{{ $iniciales }}, perfil de {{ $usuarioSesion }}">
								<span class="dl-avatar" aria-hidden="true">{{ $iniciales }}</span>
							</a>
							<div class="dl-hoja dl-perfil-hoja" id="dl-perfil-hoja" hidden>
								<div class="dl-perfil-cabecera">
									<span class="dl-avatar dl-avatar-lg" aria-hidden="true">{{ $iniciales }}</span>
									<div>
										<strong>{{ $usuarioSesion }}</strong>
										<small>{{ $esAdmin ? 'Administrador' : 'Usuario' }}</small>
									</div>
								</div>
								<div class="dl-perfil-datos">
									<div><em class="fa fa-store" aria-hidden="true"></em> {{ $negocioSesion }}</div>
									<div><em class="fa fa-calendar-check" aria-hidden="true"></em> Trabajando el <strong>{{ $fechaVisible }}</strong></div>
									<div><em class="fa fa-clock" aria-hidden="true"></em> @if ($interfazNueva)<span data-wc-ahora></span>@else<span data-now="" data-format="dddd D [de] MMMM, h:mm a"></span>@endif</div>
								</div>
								<div class="dl-hoja-lista">
									@if ($esAdmin)
										<a class="dl-hoja-item" href="#" data-toggle="modal" data-target="#Modal_Nego"><em class="fa fa-store-alt" aria-hidden="true"></em> Seleccionar negocio <kbd class="dl-kbd">F2</kbd></a>
									@endif
									<a class="dl-hoja-item" href="#" data-toggle="modal" data-target="#buscarDocumento"><em class="fa fa-id-card" aria-hidden="true"></em> Buscar documento <kbd class="dl-kbd">F4</kbd></a>
									<a class="dl-hoja-item" href="#" data-dl-atajos><em class="fa fa-keyboard" aria-hidden="true"></em> Atajos de teclado <kbd class="dl-kbd">?</kbd></a>
									@if ($interfazNueva && ! \App\Support\Interfaz::inicial())
										<a class="dl-hoja-item" href="{!! base_url('interfaz_actual') !!}"><em class="fa fa-rotate-left" aria-hidden="true"></em> Volver al diseño anterior</a>
									@endif
									@if ($verSistemaDiseno)
										<a class="dl-hoja-item" href="{!! base_url() !!}sistema_diseno"><em class="fa fa-swatchbook" aria-hidden="true"></em> Sistema de diseño</a>
									@endif
									<a class="dl-hoja-item dl-hoja-peligro" href="{!! base_url('cerrar_sesion') !!}" data-dl-salir><em class="fa fa-right-from-bracket" aria-hidden="true"></em> Cerrar sesión</a>
								</div>
							</div>
						</li>
					</ul>
				</div>
			</nav>
		</header>
	<!-- sidebar-->
	<aside class="aside-container" aria-label="Menú principal">
		<!-- START Sidebar (left)-->
		<div class="aside-inner">
			<nav class="sidebar" data-sidebar-anyclick-close="">
				<div class="dl-menu-buscar" role="search">
					<em class="fa fa-magnifying-glass" aria-hidden="true"></em>
					<input id="dl-menu-buscar" class="dl-menu-buscar-campo" role="searchbox" inputmode="search" placeholder="Buscar en el menú" aria-label="Buscar en el menú" autocomplete="off" spellcheck="false">
					<kbd class="dl-kbd" aria-hidden="true">/</kbd>
					<button type="button" class="dl-menu-buscar-colapsado" data-dl-buscar title="Buscar (Ctrl+K)" aria-label="Buscar (Ctrl+K)"><em class="fa fa-magnifying-glass" aria-hidden="true"></em></button>
				</div>
				<p class="dl-menu-vacio" id="dl-menu-vacio" hidden>Ninguna opción coincide.</p>
				<!-- START sidebar nav-->
				<ul class ="sidebar-nav">
					@if ($interfazNueva && $frecuentes)
						<li class="nav-heading wc-frecuentes-titulo"><span>Frecuentes</span></li>
						@foreach (array_slice($frecuentes, 0, 5) as $f)
							<li class="wc-frecuente"><a href="{!! base_url($f['ruta']) !!}" title="{{ $f['nombre'] }}" data-dl-tip="{{ $f['nombre'] }}"><em class="{{ $f['icono'] }}" aria-hidden="true"></em><span>{{ $f['nombre'] }}</span></a></li>
						@endforeach
					@endif
					<li class="nav-heading"><span>Trabajo diario</span></li>
					<li class ="{{ 999 == $linkActivo ? 'active' : '' }}">
						<a href="{!! base_url() !!}dashboard" title="Panel" data-dl-tip="Panel">
							<em class="fa fa-tachometer-alt" aria-hidden="true"></em>
							<span>Panel</span>
						</a>
					</li>
					@if ($interfazNueva && config('wolfcore.peticiones.activo') && ! app(\App\Support\Permisos::class)->tiene(\App\Http\Controllers\Peticiones\PeticionesController::MENU))
						{{-- WCD-REQ-001/003: el administrador ve la bandeja; los demás, las pantallas que pueden usar en modo revisión --}}
						@php
							$peticionesAdmin = $sesion->get('admin') === 't';
							$permisosMenu = app(\App\Support\Permisos::class);
							$conRevision = $peticionesAdmin ? array() : array_filter(\App\Support\Peticiones\Revision::PANTALLAS, fn ($p) => ! $permisosMenu->tiene($p), ARRAY_FILTER_USE_KEY);
						@endphp
						@if ($peticionesAdmin)
					<li class ="{{ \App\Http\Controllers\Peticiones\PeticionesController::LINK_ACTIVO == $linkActivo ? 'active' : '' }}">
						<a href="{!! base_url('peticiones') !!}" title="Peticiones por aprobar" data-dl-tip="Peticiones">
							<em class="fa fa-inbox" aria-hidden="true"></em>
							<span>Peticiones</span>
						</a>
					</li>
						@elseif ($conRevision)
					<li class="nav-heading wc-frecuentes-titulo"><span>Con aprobación</span></li>
							@foreach ($conRevision as $pantalla)
					<li class="wc-frecuente"><a href="{!! base_url($pantalla[1]) !!}" title="{{ $pantalla[0] }}: un administrador lo aprueba" data-dl-tip="{{ $pantalla[0] }}"><em class="{{ $pantalla[2] }}" aria-hidden="true"></em><span>{{ $pantalla[0] }}</span></a></li>
							@endforeach
					<li class="wc-frecuente {{ \App\Http\Controllers\Peticiones\PeticionesController::LINK_ACTIVO == $linkActivo ? 'active' : '' }}"><a href="{!! base_url('peticiones') !!}" title="Mis solicitudes" data-dl-tip="Mis solicitudes"><em class="fa fa-inbox" aria-hidden="true"></em><span>Mis solicitudes</span></a></li>
						@endif
					@endif
					@if ($interfazNueva && $sesion->get('admin') === 't')
					{{-- WCD-AUT-001: Centro de Automatizaciones, solo administradores --}}
					<li class ="{{ \App\Http\Controllers\Automatizaciones\AutomatizacionesController::LINK_ACTIVO == $linkActivo ? 'active' : '' }}">
						<a href="{!! base_url('automatizaciones') !!}" title="Centro de Automatizaciones" data-dl-tip="Automatizaciones">
							<em class="fa fa-robot" aria-hidden="true"></em>
							<span>Automatizaciones</span>
						</a>
					</li>
					@endif
					<!--Menú dinámico a partir de aquí, Dashboard se deja por fuera ya que tiene un componente adicional-->
					@foreach (array('Trabajo diario', 'Gerencia', 'Administración') as $seccion)
						@php $conTitulo = $seccion === 'Trabajo diario'; @endphp
						@foreach ($menuNivel0 as $nivel0)
							@continue($seccionDe($nivel0->menu_id) !== $seccion)
							@if (! $conTitulo)
								@php $conTitulo = true; @endphp
								<li class="nav-heading"><span>{{ $seccion }}</span></li>
							@endif
							<!--Recorrer la variable menuNivel0, para construir el nivel más alto-->
							<li class="{{ $nivel0->menu_id == $linkActivo ? 'active' : '' }}">
								<a href="{{ $nivel0->menu_link == 'f' ? '#'.$nivel0->menu_referencia : $nivel0->menu_referencia }}" title="{{ $nivel0->menu_nombre_largo }}" data-dl-tip="{{ trim($nivel0->menu_nombre) }}" {!! $nivel0->menu_link == 'f' ? 'data-toggle="collapse"' : '' !!}>
									<em class="{{ $nivel0->menu_icono }}"></em>
									<span> {{ $nivel0->menu_nombre }} </span>
								</a>
								<!--Si este no tiene link, es un padre debemos construir el NIvel 1:-->
								@if ($nivel0->menu_link == 'f')
									<ul class="sidebar-nav sidebar-subnav collapse" id="{{ $nivel0->menu_referencia }}">
										<li class="sidebar-subnav-header"> {{ $nivel0->menu_nombre }} </li>
									@foreach ($menuNivel1 as $nivel1)
										@if ($nivel0->menu_id == $nivel1->menu_id_padre)
											<li class="{{ $nivel1->menu_id == $linkActivo ? 'active' : '' }}">
												<a href="{{ $nivel1->menu_link == 'f' ? '#'.$nivel1->menu_referencia : $nivel1->menu_referencia }}" title="{{ $nivel1->menu_nombre_largo }}" {!! $nivel1->menu_link == 'f' ? 'data-toggle="collapse"' : '' !!}>
													<em class="{{ $nivel1->menu_icono }}"></em>
													<span> {{ $nivel1->menu_nombre }} </span>
												</a>
												<!--Si este no tiene link, es un padre debemos construir el NIvel 1:-->
												@if ($nivel1->menu_link == 'f')
													<ul class="sidebar-nav sidebar-subnav collapse" id="{{ $nivel1->menu_referencia }}">
														<li class="sidebar-subnav-header"> {{ $nivel1->menu_nombre }} </li>
													@foreach ($menuNivel2 as $nivel2)
														@if ($nivel1->menu_id == $nivel2->menu_id_padre)
															<li class="{{ $nivel2->menu_id == $linkActivo ? 'active' : '' }}">
																<a href="{{ $nivel2->menu_link == 'f' ? '#'.$nivel2->menu_referencia : base_url($nivel2->menu_referencia) }}" title="{{ $nivel2->menu_nombre_largo }}" {!! $nivel2->menu_link == 'f' ? 'data-toggle="collapse"' : '' !!}>
																	<em class="{{ $nivel2->menu_icono }}"></em>
																	<span> {{ $nivel2->menu_nombre }} </span>
																</a>
																@if ($nivel2->menu_link == 'f')
																<ul class="sidebar-nav sidebar-subnav collapse" id="{{ $nivel2->menu_referencia }}">
																	<li class="sidebar-subnav-header"> {{ $nivel2->menu_nombre }} </li>
																	@foreach ($menuNivel3 as $nivel3)
																		@if ($nivel2->menu_id == $nivel3->menu_id_padre)
																	<li class="{{ $nivel3->menu_id == $linkActivo ? 'active' : '' }}">
																		<a href="{{ $nivel3->menu_link == 'f' ? '#'.$nivel3->menu_referencia : base_url($nivel3->menu_referencia) }}" title="{{ $nivel3->menu_nombre_largo }}">
																			<em class="{{ $nivel3->menu_icono }}"></em>
																			<span> {{ $nivel3->menu_nombre }} </span>
																		</a>
																	</li>
																		@endif
																	@endforeach
																</ul>
																@endif
															</li>
														@endif
													@endforeach
													</ul>
												@endif
											</li>
										@endif
									@endforeach
									</ul>
								@endif
							</li>
						@endforeach
					@endforeach
				</ul>
			<!-- END sidebar nav-->
			</nav>
			<!-- Pie del menú: usuario, cerrar sesión y contraer -->
			<div class="dl-menu-pie">
				<span class="dl-avatar" aria-hidden="true">{{ $iniciales }}</span>
				<span class="dl-menu-pie-texto">
					<strong>{{ $usuarioSesion }}</strong>
					<small>{{ $negocioSesion }}</small>
				</span>
				<a class="dl-menu-pie-boton" href="{!! base_url('cerrar_sesion') !!}" data-dl-salir title="Cerrar sesión" aria-label="Cerrar sesión">
					<em class="icon-logout" aria-hidden="true"></em>
				</a>
			</div>
		</div>
	</aside>
	@if ($interfazNueva && \App\Support\Peticiones\Revision::activa())
	@include('ci.parciales.modo_revision')
	@endif
	@if ($interfazNueva)
	<!-- WCD-UI-002: barra inferior en el celular (inicio, acción principal, búsqueda, caja y menú) -->
	@php
		$principal = $frecuentes[0] ?? null;
		$verCajaDia = \App\Support\Interfaz::puede($sesion, 'operaciones_diarias');
	@endphp
	<nav class="wc-barra-movil" aria-label="Navegación rápida">
		<a href="{!! base_url('dashboard') !!}" class="{{ $linkActivo == 999 ? 'wc-activo' : '' }}"{!! $linkActivo == 999 ? ' aria-current="page"' : '' !!}><em class="fa fa-house" aria-hidden="true"></em><span>Inicio</span></a>
		@if ($principal)
			<a href="{!! base_url($principal['ruta']) !!}"><em class="{{ $principal['icono'] }}" aria-hidden="true"></em><span>{{ $principal['ruta'] === 'compras' ? 'Nuevo' : $principal['nombre'] }}</span></a>
		@endif
		<a href="#" data-dl-buscar role="button"><em class="fa fa-magnifying-glass" aria-hidden="true"></em><span>Buscar</span></a>
		@if ($verCajaDia)
			<a href="{!! base_url('operaciones_diarias') !!}"><em class="fa fa-cash-register" aria-hidden="true"></em><span>Caja</span></a>
		@endif
		<a href="#" data-toggle-state="aside-toggled" data-no-persist="true" role="button" aria-label="Abrir el menú completo"><em class="fa fa-bars" aria-hidden="true"></em><span>Menú</span></a>
	</nav>
	@if (config('wolfcore.asistente.activo'))
		@include('ci.parciales.diamantes_ai')
	@endif
	@endif
	<!-- Atajos de teclado (tecla "?") -->
	<div class="dl-paleta dl-atajos" id="dl-atajos" role="dialog" aria-modal="true" aria-labelledby="dl-atajos-titulo" hidden>
		<div class="dl-paleta-hoja">
			<div class="dl-atajos-cabecera">
				<h2 id="dl-atajos-titulo"><em class="fa fa-keyboard" aria-hidden="true"></em> Atajos de teclado</h2>
				<button type="button" class="close" data-dl-cerrar aria-label="Cerrar"><span aria-hidden="true">×</span></button>
			</div>
			<dl class="dl-atajos-lista">
				<dt><kbd class="dl-kbd">Ctrl</kbd> <kbd class="dl-kbd">K</kbd></dt><dd>Buscar contratos, clientes o pantallas (con accesos directos)</dd>
				<dt><kbd class="dl-kbd">/</kbd></dt><dd>Buscar en el menú lateral</dd>
				<dt><kbd class="dl-kbd">F2</kbd></dt><dd>Seleccionar negocio (administradores)</dd>
				<dt><kbd class="dl-kbd">F4</kbd></dt><dd>Buscar documento</dd>
				<dt><kbd class="dl-kbd">F7</kbd></dt><dd>Consulta compras vigentes</dd>
				<dt><kbd class="dl-kbd">F8</kbd></dt><dd>Consulta compras almacén</dd>
				<dt><kbd class="dl-kbd">F9</kbd></dt><dd>Caja diario (operaciones diarias)</dd>
				<dt><kbd class="dl-kbd">F10</kbd></dt><dd>Información punto</dd>
				<dt><kbd class="dl-kbd">Enter</kbd></dt><dd>En formularios largos pasa al siguiente campo (el botón se pulsa con Enter cuando tiene el foco)</dd>
				<dt><kbd class="dl-kbd">Esc</kbd></dt><dd>Cierra hojas, la búsqueda y las ventanas</dd>
				<dt><kbd class="dl-kbd">?</kbd></dt><dd>Muestra esta ayuda</dd>
			</dl>
		</div>
	</div>
	<!-- Avisos no bloqueantes (window.dlAviso) -->
	<div class="dl-avisos" id="dl-avisos" role="status" aria-live="polite" aria-atomic="false"></div>
