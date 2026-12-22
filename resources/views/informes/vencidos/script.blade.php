{{-- informes/vencidos/V_Script_Vencidos de CodeIgniter (referencia) --}}
	<script nonce="{!! csp_nonce() !!}">
		//Decisión de remate (pantalla Retirar Vencidos): SÍ / NO / APLAZAR y selección de lo que se retira
		var REMATE = {
			activo : {!! (isset($remateDecisiones) && $remateDecisiones) ? 'true' : 'false' !!},
			lote   : null,
			datos  : {}, //compra_id -> fila con la decisión vigente
			sel    : {}  //compra_id -> true si está seleccionado para retirar
		};
		//Disparar evento para pasar compras a estado de remate.
		$("#btnComprasRemate").click(function(){
			var fecha = $('#fechaVencidos').val();
			var tipos = $('#tiposVencidos').val();
			var consulta = $.ajax({
				type:'POST',
				url: base_url()+'rematar',
				data:{fechaVencidos:fecha, tiposVencidos:tipos},
				dataType: 'JSON'
			})
			consulta.done(function(data){
				$('#sweet_alert').html(data.error);
				return true;
			})
			consulta.fail(function(data){
				$('#sweet_alert').html(data.error);
				return false;
			})
		});
		//Disparar evento para cancelar remate.
		$("#btnCancelarRemate").click(function(){
			var ruta = "{!! isset($ruta) ? js_texto($ruta) : '' !!}";
			var consulta = $.ajax({
				type: 'POST', //El servidor responde 405 a GET; seguridad.js agrega el token CSRF
				url: base_url()+'cancelar_remate',
				dataType: 'JSON'
			})
			consulta.done(function(data){
				$('#sweet_alert').html(data.error);
				return true;
			})
			consulta.fail(function(data){
				$('#sweet_alert').html(data.error);
				return false;
			})
		});
		$("#btnRetirarVencidos").click(function(){
			if (REMATE.activo) {
				remateRetirar(); //Retira solo lo seleccionado (preseleccionados los marcados SÍ)
				return;
			}
			var ruta = "{!! isset($ruta) ? js_texto($ruta) : '' !!}";
			var fecha = $('#fechaRetiros').val();
			var tipos = $('#tipoRetiros').val();
			var consulta = $.ajax({
				type:'POST',
				url: base_url()+'retirar_vencidas',
				data:{fechaRetiros:fecha, tiposRetiros:tipos, rutaRetiros:ruta},
				dataType: 'JSON'
			})
			consulta.done(function(data){
				$('#sweet_alert').html(data.error);
				setTimeout(function(){ window.location.reload ( ); }, 2000);
				return true;
			})
			consulta.fail(function(data){
				$('#sweet_alert').html(data.error);
				return false;
			})
		});
		//Disparar evento para pasar compras a estado de remate.
		$("#btnConsultarRetirosVencidos").click(function(){
			var fecha = $('#fechaVencidos').val();
			var tipos = $('#tipoVencidos').val();
			var consulta = $.ajax({
				type : 'POST',
				url  : base_url()+'compras/C_ComprasVencidas/consultarRetirosVencidos',
				data : {fechaVencidos:fecha, tipoVencidos:tipos}
			})
			consulta.done(function(response){
				var data = JSON.parse(response);
				if (data.length>0) {
					swal('¡Hecho!', 'Se han encontrado '+data.length+' compras vencidas.', 'info');
					$('#tblImpresionVencidos').DataTable().clear();
					$('#tblImpresionVencidos').DataTable().rows.add(data);
					$('#tblImpresionVencidos').DataTable().draw();
				} else {
					swal('Sin resultados', 'No hay compras vencidas con esos parámetros. Cambie la fecha o el grupo.', 'warning');
					$('#tblImpresionVencidos').DataTable().clear();
					$('#tblImpresionVencidos').DataTable().draw();
				}
			})
			consulta.fail(function(e){
				console.error('Error AJAX:', e.status, e.statusText); // el aviso al usuario lo da interfaz.js
			})
		});
	</script>
	@if (isset($conDatatables) && $conDatatables==true)
		<script nonce="{!! csp_nonce() !!}">
			var titulo = "{!! js_texto($tittle) !!}";
			$(document).ready(function() {
				//Solo en la pantalla que tiene la tabla de impresión y carga DataTables
				if (!$('#tblImpresionVencidos').length || !$.fn.DataTable) {
					return;
				}
				var table = $('#tblImpresionVencidos').DataTable( {
					paging   : false,
					language : {
						"url": "{!! base_url() !!}assets/js/spanish.json",
					},
					columns :[
						{'data':'imprimir'},
						{'data':'compra'},
						{'data':'descripcion'},
						{'data':'valor'},
						{'data':'sobrecosto'},
						{'data':'total'}
					],
					buttons: [
						{
							titleAttr     : 'Exportar a Excel',
							text          : '<i class="fas fa-file-excel"></i>',
							extend        : 'excelHtml5',
							title         : ''+titulo+'',
							className     : 'btn btn-success',
							filename      : 'Listado '+titulo+'',
							exportOptions : {
								header  : true,
								columns : ':visible'
							}
						},{
							titleAttr     : 'Exportar a PDF',
							text          : '<i class="fas fa-file-pdf"></i>',
							extend        : 'pdfHtml5',
							title         : ''+titulo+'',
							margin        : [ 0, 0, 0, 0 ],
							filename      : 'Listado '+titulo+'',
							className     : 'btn btn-danger',
							messageBottom : 'PDF creado por WolfCore Diamantes'
						},{
							titleAttr  : 'Imprimir',
							text       : '<i class="fa fa-lg fa-print"></i>',
							title      : ''+titulo+'',
							extend     : 'print',
							className  : 'btn btn-warning'
						}
					]
				})
			})
		</script>
	@endif

	@if (request()->query('respuesta')=='0')
		<script nonce="{!! csp_nonce() !!}">
			swal('Sin registros', 'No hay registros que mostrar para esa fecha.', 'warning');
		</script>
			@endif

	<script nonce="{!! csp_nonce() !!}">
		const darGavela = window.darGavela = (compra_compra, sumaValor, sumaPro, sumaCobrar, sumaVencidos, sumaPagado) => {
			let checkbox = $("#check_" + compra_compra);
			let isChecked = checkbox.is(":checked");

			if (isChecked) {
				swal({
					title: `¿Desea dar prórroga al contrato ${compra_compra}?`,
					content: {
						element: "textarea",
						attributes: {
							placeholder: "Ingrese una descripción de la prórroga",
							id: "descripcionProrroga"
						},
					},
					buttons: {
						guardar: {
							text: 'Aceptar',
							className: 'btn-success',
							id: 'btnGavela',
							value: 'guardar',
							closeModal: true
						},
						cancelar: {
							text: 'Cancelar',
							className: 'btn-danger',
							value: 'cancelar',
							closeModal: true
						},
					},
					closeOnClickOutside: false,
					closeOnEsc: false,
				}).then((btnValue) => {
					if (btnValue === 'cancelar') {
						// Acción de cancelación
						$('input[id^="check_"]').prop('checked', false)
					} else if (btnValue === 'guardar') {
						// Acción de guardar
						const observacion = document.getElementById('descripcionProrroga').value;
						// Llamada AJAX para actualizar el estado de la compra en la base de datos
						$.ajax({
							url: '{!! base_url("informes/C_RetirarComprasVencidas/actualizarEstadoCompra/") !!}' + compra_compra,
							method: 'POST',
							data: { observacion: observacion },
							success: function(response) {
								if (response === 'true' || response) {
									getComprasVencidas();
								} else {
									swal('Error', 'No se pudo actualizar el estado de la compra', 'error');
								}
							}
						});
					}
				});
			}
		};


		const getComprasVencidas = () => {
			try {
				$.ajax({
					url: REMATE.activo ? '{!! base_url("remate_contratos") !!}' : '{!! base_url("informes/C_RetirarComprasVencidas/getComprasVencidas") !!}',
					method: 'POST',
					data: { tipoRetiros: $('#tipoRetiros').val() },
					dataType: 'json',
					success: function(response) {
						if (REMATE.activo) {
							if (!response || !response.ok) {
								swal('Error', 'No se pudieron cargar los contratos en remate', 'error');
								return;
							}
							REMATE.lote = response.lote;
							response = response.contratos;
							remateCargar(response);
						}
						if (!Array.isArray(response)) {
							console.error("Error: La respuesta no es un array válido.");
							return;
						}

						let table = $("#tblVencidos").DataTable();
						table.clear(); // Limpia la tabla antes de insertar nuevos datos

						let totalActual = 0, totalProrroga = 0, totalPagar = 0, totalCobrar = 0, totalPagado = 0;

						let dataInsert = response.map(row => {
							let compra_valpagar = Number((row.compra_valactual + (row.compra_valcobrar * row.compra_valsobre))).toFixed(2);

							// Sumar valores para el footer
							totalActual += Number(row.compra_valactual);
							totalProrroga += Number(row.compra_valpro);
							totalPagar += Number(compra_valpagar);
							totalCobrar += Number(row.compra_valcobrar);
							totalPagado += Number(row.compra_pagado);

							let fila = [
								`<a href="{!! html_escape(isset($ruta) ? $ruta : '') !!}?numero=${encodeURIComponent(row.compra_compra)}">${escaparHtml(row.compra_compra)}</a>`,
								`<div class="form-check">
									<input class="form-check-input" type="checkbox" 
									data-dl-change="darGavela(${row.compra_compra}, ${row.compra_valactual}, ${row.compra_valpro}, ${compra_valpagar}, ${row.compra_valcobrar}, ${row.compra_pagado})" 
									id="check_${row.compra_compra}">
									<label class="form-check-label" for="check_${row.compra_compra}">Dar prorroga</label>
								</div>`,
								escaparHtml(row.deco_descrip == null ? '' : row.deco_descrip),
								row.compra_fechaco,
								Dl.pesos(row.compra_valactual),
								Dl.pesos(row.compra_valpro),
								row.compra_ultprorroga,
								Dl.pesos(compra_valpagar),
								row.compra_fecvenci,
								row.compra_valcobrar,
								Dl.pesos(Number(row.compra_pagado).toFixed(2))
							];
							if (REMATE.activo) {
								fila[1] += `<button type="button" class="btn btn-sm btn-outline-info mt-1" title="Historial del contrato" data-dl-click="remateHistorial(${row.compra_id})"><i class="fas fa-history"></i> Historial</button>`;
								fila.unshift(`<input type="checkbox" class="remate-sel" data-compra="${row.compra_id}" ${REMATE.sel[row.compra_id] ? 'checked' : ''} title="Seleccionado para retirar">`);
								fila.push(remateDecisionHtml(row));
							}
							return fila;
						});

						table.rows.add(dataInsert).draw(); // Agrega los datos y re dibuja la tabla
						remateResumen();
					},
					error: function(xhr, status, error) {
						console.error("Error en la petición AJAX:", error);
					}
				});
			} catch (error) {
				console.error("Error en getComprasVencidas:", error);
			}
		};

		// Pesos en formato colombiano (1.234.567), igual que el resto de la aplicación (Dl.pesos en seguridad.js)
		const number_format = (num) => Dl.pesos(num);

		// Inicializa DataTable cuando el documento está listo
		$(document).ready(function () {
			//Solo la pantalla Retirar Vencidos tiene esta tabla; este script también se carga en
			//Compras Vencidas e Imprimir Retiro Clientes (antes: error de DataTable y consulta negada)
			if (!$("#tblVencidos").length) {
				return;
			}
			//Con la decisión de remate se agregan las columnas de selección (al inicio) y decisión (al final)
			const off = REMATE.activo ? 1 : 0;
			let columnas = [
					{ title: "Compra" },
					{ title: "Acciones" },
					{ title: "Descripción" },
					{ title: "Fecha" },
					{ title: "Valor" },
					{ title: "Renovaciones" },
					{ title: "Último Pago" },
					{ title: "Total" },
					{ title: "Vence" },
					{ title: "Meses" },
					{ title: "Pagos" }
				];
			if (REMATE.activo) {
				columnas.unshift({ title: "Retirar", orderable: false });
				columnas.push({ title: "Decisión" });
			}
			$("#tblVencidos").DataTable({
				dom: '<"row"<"col-md-6 d-flex align-items-center"l><"col-md-6"f>B>' + // Length menu + Botones juntos y el buscador al otro lado
			'rtip', // Tabla, información de paginación
				buttons: [
					{
						titleAttr: 'Exportar a Excel',
						text: '<i class="fas fa-file-excel"></i>',
						extend: 'excelHtml5',
						className: 'btn btn-success',
						exportOptions: {
							header: true,
							columns: ':visible'
						}
					},{
						titleAttr: 'Exportar a PDF',
						text: '<i class="fas fa-file-pdf"></i>',
						extend: 'pdfHtml5',
						orientation: 'landscape',
						margin: [0, 0, 0, 0],
						className: 'btn btn-danger',
						messageBottom: 'PDF creado por WolfCore Diamantes'
					},{
						titleAttr: 'Imprimir',
						text: '<i class="fa fa-lg fa-print"></i>',
						extend: 'print',
						className: 'btn btn-warning'
					}
				],
				language: {
					"url": "{!! base_url() !!}assets/js/spanish.json",
				},
				pagingType: "full_numbers",
				lengthMenu: [
					[200, 500, 1000, -1],
					[200, 500, 1000, 'Todos']
				],
				columns: columnas,
				order: [[off, 'asc']],
				info: true,
				scrollX: true,
				scrollY: '50vh',
				scrollCollapse: true,
				destroy: true, // Permite reiniciar DataTable sin errores
				responsive: true,
				footerCallback: function (row, data, start, end, display) {
					let api = this.api();

					let intVal = function (i) {
						return typeof i === 'string' ? i.replace(/[\$,]/g, '') * 1 : typeof i === 'number' ? i : 0;
					};

					let totalActual = api.column(off + 4, { page: 'current' }).data().reduce((a, b) => intVal(a) + intVal(b), 0);
					let totalProrroga = api.column(off + 5, { page: 'current' }).data().reduce((a, b) => intVal(a) + intVal(b), 0);
					let totalPagar = api.column(off + 7, { page: 'current' }).data().reduce((a, b) => intVal(a) + intVal(b), 0);
					let totalCobrar = api.column(off + 9, { page: 'current' }).data().reduce((a, b) => intVal(a) + intVal(b), 0);
					let totalPagado = api.column(off + 10, { page: 'current' }).data().reduce((a, b) => intVal(a) + intVal(b), 0);

					$(api.column(off + 4).footer()).html(Dl.pesos(totalActual));
					$(api.column(off + 5).footer()).html(Dl.pesos(totalProrroga));
					$(api.column(off + 7).footer()).html(Dl.pesos(totalPagar));
					$(api.column(off + 9).footer()).html(Dl.pesos(totalCobrar));
					$(api.column(off + 10).footer()).html(Dl.pesos(totalPagado));
				}
			});

			getComprasVencidas(); // Cargar datos al iniciar
		});

		/* ---- Decisión de remate (SÍ / NO / APLAZAR), historial y retiro de lo seleccionado ---- */
		const remateEsc = (texto) => $('<div>').text(texto == null ? '' : String(texto)).html();

		const remateCargar = (filas) => {
			//Preselección: los marcados SÍ y los que aún no tienen decisión; NO y APLAZAR quedan sin seleccionar
			REMATE.datos = {};
			REMATE.sel   = {};
			filas.forEach(row => {
				REMATE.datos[row.compra_id] = row;
				REMATE.sel[row.compra_id]   = (row.decision === null || row.decision === 'SI');
			});
		};

		const remateDecisionHtml = (row) => {
			let html;
			if (row.decision === 'SI') {
				html = '<span class="badge badge-success">SÍ</span>';
			} else if (row.decision === 'NO') {
				html = '<span class="badge badge-danger">NO</span>';
			} else if (row.decision === 'APLAZAR') {
				html = '<span class="badge badge-warning">APLAZADO' + (row.decision_aplazada ? ' hasta ' + remateEsc(row.decision_aplazada) : '') + '</span>';
			} else {
				html = '<span class="badge badge-secondary">Pendiente</span>';
			}
			if (row.decision_motivo) {
				html += '<br><small>' + remateEsc(row.decision_motivo) + '</small>';
			}
			if (row.decision_usuario) {
				html += '<br><small class="text-muted">' + remateEsc(row.decision_usuario) + ' ' + remateEsc(row.decision_fecha) + '</small>';
			}
			if (row.aplazado_antes) {
				html += '<br><small class="text-info">Aplazado en remate anterior (' + remateEsc(row.aplazado_antes) + ')'
					+ (row.aplazado_hasta ? ' hasta ' + remateEsc(row.aplazado_hasta) : '') + ': ' + remateEsc(row.aplazado_motivo) + '</small>';
			}
			return html;
		};

		const remateSeleccionados = () => Object.keys(REMATE.sel).filter(id => REMATE.sel[id]);

		const remateConteo = () => {
			let c = { SI: 0, NO: 0, APLAZAR: 0, PENDIENTE: 0, sel: 0, selPendiente: 0, selExcluido: 0, noSel: 0 };
			Object.keys(REMATE.datos).forEach(id => {
				let d = REMATE.datos[id].decision || 'PENDIENTE';
				c[d]++;
				if (REMATE.sel[id]) {
					c.sel++;
					if (d === 'PENDIENTE') c.selPendiente++;
					if (d === 'NO' || d === 'APLAZAR') c.selExcluido++;
				} else {
					c.noSel++;
				}
			});
			return c;
		};

		const remateResumen = () => {
			if (!REMATE.activo) return;
			let c = remateConteo();
			$('#remateResumen').html(
				'<span class="badge badge-success">SÍ: ' + c.SI + '</span> '
				+ '<span class="badge badge-danger">NO: ' + c.NO + '</span> '
				+ '<span class="badge badge-warning">Aplazados: ' + c.APLAZAR + '</span> '
				+ '<span class="badge badge-secondary">Pendientes: ' + c.PENDIENTE + '</span> '
				+ '&nbsp; <strong>Seleccionados para retirar: ' + c.sel + '</strong> de ' + Object.keys(REMATE.datos).length
				+ (REMATE.lote ? ' &nbsp; <span class="text-muted">(Lote ' + REMATE.lote + ')</span>' : '')
			);
		};

		const remateRefrescarChecks = () => {
			$($("#tblVencidos").DataTable().rows().nodes()).find('.remate-sel').each(function () {
				this.checked = !!REMATE.sel[$(this).data('compra')];
			});
			remateResumen();
		};

		//Un contrato puede ocupar varias filas (una por artículo): se sincronizan
		$(document).on('change', '.remate-sel', function () {
			REMATE.sel[$(this).data('compra')] = this.checked;
			remateRefrescarChecks();
		});

		$('.btnRemateSeleccion').click(function () {
			let modo = $(this).data('seleccion');
			if (modo === 'todos' || modo === 'ninguno') {
				//Respeta el filtro del buscador de la tabla
				$($("#tblVencidos").DataTable().rows({ search: 'applied' }).nodes()).find('.remate-sel').each(function () {
					REMATE.sel[$(this).data('compra')] = (modo === 'todos');
				});
			} else {
				Object.keys(REMATE.datos).forEach(id => {
					REMATE.sel[id] = ((REMATE.datos[id].decision || 'PENDIENTE') === modo);
				});
			}
			remateRefrescarChecks();
		});

		$('.btnRemateDecidir').click(function () {
			let decision = $(this).data('decision');
			let compras  = remateSeleccionados();
			if (!compras.length) {
				swal('Ningún contrato elegido', 'Seleccione al menos un contrato en la tabla.', 'warning');
				return;
			}
			let titulos = { SI: 'SÍ se rematan', NO: 'NO se rematan', APLAZAR: 'Aplazar remate' };
			//Conceptos del catálogo (Centro de Configuración); sin catálogo queda solo el texto libre
			$.ajax({ url: base_url() + 'remate_conceptos', dataType: 'json' }).always(function (rc) {
				let conceptos = (rc && rc.ok && rc.conceptos) || [];
				remateDialogoDecision(decision, compras, titulos, conceptos);
			});
		});

		function remateDialogoDecision(decision, compras, titulos, conceptos) {
			let contenido = document.createElement('div');
			contenido.innerHTML = (conceptos.length ? '<label class="small mb-0" for="remateConcepto">Concepto</label><select id="remateConcepto" class="form-control mb-2" data-dl-nativo>'
				+ '<option value="">— Elija el concepto —</option>'
				+ conceptos.map(c => '<option value="' + Number(c.id) + '">' + remateEsc(c.nombre) + '</option>').join('') + '</select>'
				+ '<label class="small mb-0" for="remateMotivo">Detalle</label>' : '')
				+ '<textarea id="remateMotivo" class="form-control mb-2" rows="3" maxlength="300" placeholder="'
				+ (decision === 'APLAZAR' ? 'Motivo (obligatorio), p. ej.: cliente llamó, paga el viernes' : 'Motivo (opcional)') + '"></textarea>'
				+ (decision === 'APLAZAR' ? '<label class="small mb-0" for="remateFecha">Nueva fecha (si aplica)</label><input type="date" id="remateFecha" class="form-control">' : '');
			swal({
				title: titulos[decision] + ': ' + compras.length + ' contrato(s)',
				content: contenido,
				buttons: {
					cancelar: { text: 'Cancelar', value: false, visible: true, className: 'btn-danger' },
					guardar: { text: 'Guardar', value: true, className: 'btn-success' }
				},
				closeOnClickOutside: false
			}).then((guardar) => {
				if (!guardar) return;
				let motivo   = ($('#remateMotivo').val() || '').trim();
				let concepto = $('#remateConcepto').val() || '';
				let fecha    = $('#remateFecha').val() || '';
				if (decision === 'APLAZAR' && motivo.length < 3 && !concepto) {
					swal('Falta el motivo', 'Para aplazar el remate elija el concepto o escriba el motivo', 'warning');
					return;
				}
				$.ajax({
					url: base_url() + 'remate_decidir',
					method: 'POST',
					dataType: 'json',
					data: { lote: REMATE.lote, compras: compras.join(','), decision: decision, concepto: concepto, motivo: motivo, fechaAplazamiento: fecha }
				}).done(function (r) {
					if (r.ok) {
						swal('¡Hecho!', r.mensaje, 'success');
						getComprasVencidas();
					} else {
						swal('Atención', r.mensaje, 'warning');
					}
				}).fail(function () {
					swal('Error', 'No se pudo guardar la decisión', 'error');
				});
			});
		}

		const remateHistorial = window.remateHistorial = (compraId) => {
			$.ajax({
				url: base_url() + 'remate_historial',
				method: 'POST',
				dataType: 'json',
				data: { compra: compraId }
			}).done(function (r) {
				if (!r.ok) {
					swal('Atención', r.mensaje, 'warning');
					return;
				}
				let filas = r.historial.map(h => {
					let detalle;
					if (h.tipo === 'DECISION') {
						detalle = '<strong>' + remateEsc(h.valor === 'SI' ? 'SÍ' : h.valor) + '</strong>'
							+ (h.fecha_aplazamiento ? ' hasta ' + remateEsc(h.fecha_aplazamiento) : '')
							+ (h.motivo ? ': ' + remateEsc(h.motivo) : '')
							+ (h.origen !== 'MANUAL' ? ' <em>(' + (h.origen === 'PRORROGA' ? 'dar prórroga' : 'al retirar') + ')</em>' : '')
							+ (h.activo === 't' ? '' : ' <span class="text-muted">(reemplazada)</span>')
							+ ' <span class="text-muted">Lote ' + remateEsc(h.lote) + '</span>';
					} else {
						detalle = 'Estado: ' + remateEsc(h.valor);
					}
					return '<tr><td class="text-nowrap">' + remateEsc(h.fecha) + '</td><td>' + detalle + '</td><td>' + remateEsc(h.usuario || '') + '</td></tr>';
				});
				let contenido = document.createElement('div');
				contenido.style.maxHeight = '50vh';
				contenido.style.overflowY = 'auto';
				contenido.innerHTML = filas.length
					? '<table class="table table-sm table-bordered text-left small"><thead><tr><th>Fecha</th><th>Detalle</th><th>Usuario</th></tr></thead><tbody>' + filas.join('') + '</tbody></table>'
					: '<p>Sin historial de remate</p>';
				swal({ title: 'Historial contrato ' + r.compra, content: contenido });
			}).fail(function () {
				swal('Error', 'No se pudo consultar el historial', 'error');
			});
		};

		/*Segunda confirmación del retiro (irreversible): lista cada contrato con su artículo, valor y decisión,
		explica la consecuencia y exige escribir RETIRAR. Un clic accidental ya no retira. El servidor sigue
		siendo la barrera final (fn_remate_retirar bloquea el lote y rechaza un lote cerrado).*/
		function remateConfirmarRetiro(compras) {
			const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
			let total = 0;
			const filas = compras.map(id => {
				const r = REMATE.datos[id] || {};
				total += Number(r.compra_valactual || 0);
				const decision = r.decision === null || r.decision === undefined ? 'Sin decisión (se toma como SÍ)' : (r.decision === 'SI' ? 'SÍ se remata' : r.decision === 'NO' ? 'NO se remata' : 'Aplazado');
				return `<tr><td>${esc(r.compra_compra || id)}</td><td>${esc(r.deco_descrip || '')}</td><td class="text-right">$ ${esc(Dl.pesos(r.compra_valactual || 0))}</td><td>${esc(decision)}</td></tr>`;
			}).join('');
			const caja = document.createElement('div');
			caja.className = 'text-left';
			caja.innerHTML = `<p class="mb-2"><b>Operación:</b> retiro final de remate (lote ${esc(REMATE.lote)}). Estado actual: <b>en proceso de remate</b>.</p>
				<p class="mb-2"><b>Consecuencia:</b> los ${compras.length} contrato(s) pasan a <b>retirados</b> y sus artículos salen del contrato; no se puede deshacer desde esta pantalla. Los no seleccionados vuelven a vigentes.</p>
				<div class="mb-2 dl-desplazable-40vh"><table class="table table-sm mb-0"><thead><tr><th>Contrato</th><th>Artículo</th><th class="text-right">Valor</th><th>Decisión</th></tr></thead>
				<tbody>${filas}</tbody><tfoot><tr><th colspan="2">Total</th><th class="text-right">$ ${esc(Dl.pesos(total))}</th><th></th></tr></tfoot></table></div>
				<label for="remateConfirmarTexto" class="mb-1">Para confirmar escriba <b>RETIRAR</b></label>
				<input type="text" id="remateConfirmarTexto" class="form-control" autocomplete="off" data-dl-nativo>`;
			const promesa = swal({
				title: 'Confirme el retiro',
				content: caja,
				icon: 'warning',
				buttons: ['Volver', { text: 'Retirar definitivamente', closeModal: true }],
				dangerMode: true
			}).then(ok => ok ? $('#remateConfirmarTexto').val().trim().toUpperCase() === 'RETIRAR' || (swal('No se retiró', 'Debe escribir RETIRAR para confirmar.', 'info'), false) : false);
			const boton = document.querySelector('.swal-button--confirm');
			if (boton) {
				boton.disabled = true;
				$('#remateConfirmarTexto').on('input', function () { boton.disabled = this.value.trim().toUpperCase() !== 'RETIRAR'; }).trigger('focus');
			}
			return promesa;
		}

		function remateRetirar() {
			let compras = remateSeleccionados();
			if (!compras.length) {
				swal('Ningún contrato elegido', 'Seleccione al menos un contrato para retirar. Para devolver todos a vigentes use Cancelar.', 'warning');
				return;
			}
			let c = remateConteo();
			let texto = 'Se retirarán ' + c.sel + ' contrato(s)'
				+ (c.selPendiente ? ' (' + c.selPendiente + ' sin decisión: quedarán como SÍ)' : '')
				+ (c.selExcluido ? ' (' + c.selExcluido + ' marcados NO/Aplazar que usted seleccionó)' : '')
				+ '.' + (c.noSel ? '\n' + c.noSel + ' contrato(s) no seleccionados volverán a vigentes.' : '');
			swal({
				title: '¿Retirar contratos?',
				text: texto,
				icon: 'warning',
				buttons: ['Cancelar', 'Retirar'],
				dangerMode: true
			}).then((retirar) => {
				if (!retirar) return;
				return remateConfirmarRetiro(compras);
			}).then((confirmado) => {
				if (!confirmado) return;
				$.ajax({
					url: base_url() + 'remate_retirar',
					method: 'POST',
					dataType: 'json',
					data: { lote: REMATE.lote, compras: compras.join(',') }
				}).done(function (r) {
					if (r.ok) {
						swal('Información', r.mensaje, 'info');
						setTimeout(function(){ window.location.reload(); }, 2000);
					} else {
						swal('Atención', r.mensaje, 'warning');
					}
				}).fail(function () {
					swal('Error', 'No se pudo retirar', 'error');
				});
			});
		}
	</script>
</body>
</html>