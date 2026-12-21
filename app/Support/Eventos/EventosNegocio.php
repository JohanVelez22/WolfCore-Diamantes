<?php

namespace App\Support\Eventos;

/*
 * Port literal de libraries/Eventos_negocio.php (Proyectodiamantes 3.9.0): mismas frases, catálogos y reglas,
 * para que la pantalla de Eventos de Laravel sea idéntica. Cualquier cambio de redacción va en los dos lados.
 *
 * Eventos en lenguaje de negocio (pantalla Administración › Eventos).
 *
 * dipei.evento guarda cada cambio de cada tabla (disparadores de sql/2026-11_auditoria.sql y
 * 2026-11_auditoria_completa.sql) y los eventos que escriben la aplicación y las funciones
 * dipei.fn_*. Una sola operación de la cajera deja varios eventos técnicos: una renovación toca
 * prorroga, caja, factura, factura_detalle, compra e historico. Esta librería:
 *
 *  - normalizar(): convierte una fila de dipei.evento (objeto de M_Admin) en un arreglo con los
 *    datos de antes, después y contexto ya decodificados;
 *  - describirEvento(): una frase de negocio por evento ("Renovación de 2 meses del contrato
 *    58110 por $120.000") o NULL si el evento es solo técnico (la caja de una renovación, el
 *    detalle de una factura...);
 *  - agrupar(): junta los eventos de una misma petición (evento_peticion) en UNA operación con su
 *    título, su descripción, la categoría (dinero, anulación, estado, configuración, seguridad,
 *    sistema), el efecto neto en caja y los contratos que tocó;
 *  - resumenTecnico() y detalle(): el "Campo: antes → después" de siempre para la vista técnica.
 *
 * No consulta la base: los nombres (estados, conceptos, negocios, usuarios, clientes, purezas)
 * llegan en fijarCatalogos() desde M_Admin::catalogosEventos(). No escribe nada.
 */
class EventosNegocio
{
    /* Catálogos id => nombre (ver fijarCatalogos) */
    protected $cat = [
        'estado_compra' => [], 'tipo_compra' => [], 'movimiento_tipo' => [],
        'negocio' => [], 'usuario' => [], 'persona' => [], 'pureza' => [], 'tipo_pago' => [],
    ];

    /* Peso de cada categoría al elegir el título de una operación (la más importante manda) */
    const PESO_PRINCIPAL = 50;

    /* Nombres legibles de las columnas más usadas (el resto se arma con el nombre de la columna) */
    protected $etiquetas = [
        'fk_usuario' => 'Usuario (id)', 'fk_negocio' => 'Negocio', 'fk_nego' => 'Negocio',
        'fk_persona' => 'Cliente (id)', 'fk_compra' => 'Contrato (id)', 'fk_caja' => 'Caja (id)',
        'fk_factura' => 'Factura (id)', 'fk_tipo_compra' => 'Tipo de compra', 'fk_estado_compra' => 'Estado del contrato',
        'fk_avaluador' => 'Avaluador (id)', 'fk_subgrupo' => 'Subgrupo', 'fk_resolucion' => 'Resolución (id)',
        'fk_caja_tipo' => 'Tipo de caja', 'fk_movimiento_tipo' => 'Concepto', 'fk_retiro' => 'Retiro (id)',
        'fk_separado' => 'Separado (id)', 'fk_deco' => 'Artículo (id)', 'fk_numero' => 'Operación relacionada (id)',
        'fk_negocio_contraparte' => 'Negocio contraparte', 'fk_pureza' => 'Pureza',
        'cod_numero' => 'Número de comprobante', 'cod_compra' => 'Número de contrato',
        'compra_compra' => 'Número de contrato', 'compra_sobre' => 'Porcentaje', 'compra_fechaco' => 'Fecha del contrato',
        'compra_plazo' => 'Plazo (meses)', 'compra_fecvenci' => 'Fecha de vencimiento', 'compra_feculpago' => 'Fecha del último pago',
        'compra_valorico' => 'Valor del contrato', 'compra_valactual' => 'Valor actual', 'compra_valpro' => 'Valor pagado en renovaciones',
        'compra_ultprorroga' => 'Última renovación', 'compra_valabon' => 'Valor abonado', 'compra_valsal' => 'Valor de venta',
        'compra_obser' => 'Observación', 'compra_estado' => 'Activo',
        'caja_activa' => 'Activa', 'caja_ingreso' => 'Ingreso', 'caja_egreso' => 'Egreso', 'caja_fecha' => 'Fecha',
        'caja_descripcion' => 'Descripción', 'caja_vinicial' => 'Valor inicial', 'caja_vsobre' => 'Sobrecosto',
        'prorroga_numero' => 'Número de renovación', 'prorroga_valor' => 'Valor', 'prorroga_meses' => 'Meses',
        'prorroga_fecha' => 'Fecha', 'prorroga_activa' => 'Activa', 'prorroga_key' => 'Llave de la operación',
        'retiro_retiro' => 'Número', 'retiro_tipo' => 'Tipo', 'retiro_estado' => 'Activo', 'retiro_valor_total' => 'Valor total',
        'retiro_valor_sobre' => 'Sobrecosto', 'factura_factura' => 'Número de factura', 'factura_total' => 'Total',
        'factura_estado' => 'Activa', 'movimiento_numero' => 'Número', 'movimiento_valor' => 'Valor',
        'movimiento_activo' => 'Activo', 'movimiento_descripcion' => 'Descripción',
        'persona_cedula' => 'Cédula', 'persona_nombre' => 'Nombres', 'persona_apellido' => 'Apellidos',
        'persona_telefono' => 'Teléfono', 'persona_direccion' => 'Dirección', 'persona_email' => 'Correo',
        'usuario_password' => 'Contraseña', 'usuario_fallos' => 'Intentos fallidos', 'usuario_estado' => 'Activo',
        'valor_contrato' => 'Valor por gramo (contrato)', 'valor_compra' => 'Valor por gramo (compra directa)',
        'meta_valor' => 'Meta', 'meta_mes' => 'Mes', 'meta_clave' => 'Indicador',
    ];

    /* Columnas que se muestran con nombre de catálogo en vez de id */
    protected $columnaCatalogo = [
        'fk_estado_compra' => 'estado_compra', 'fk_tipo_compra' => 'tipo_compra', 'fk_movimiento_tipo' => 'movimiento_tipo',
        'fk_negocio' => 'negocio', 'fk_nego' => 'negocio', 'fk_negocio_contraparte' => 'negocio', 'fk_pureza' => 'pureza', 'fk_tipo_pago' => 'tipo_pago',
    ];

    /* Tipos de retiro (dipei.retiro.retiro_tipo) */
    protected $tiposRetiro = [
        'C' => 'Retroventa', 'V' => 'Venta', 'R' => 'Retiro por vencimiento (remate)', 'D' => 'Retiro por vencimiento facturado',
        'M' => 'Retiro (migración)', 'B' => 'Retiro (baja)',
    ];

    /* Categorías: etiqueta para filtros y leyendas */
    public static $categorias = [
        'dinero' => 'Dinero', 'anulacion' => 'Anulación', 'estado' => 'Estado de contratos',
        'configuracion' => 'Configuración', 'seguridad' => 'Usuarios y seguridad', 'sistema' => 'Sistema',
    ];

    /**
     * @param  array  $catalogos  ver fijarCatalogos()
     */
    public function __construct($catalogos = [])
    {
        $this->fijarCatalogos($catalogos);
    }

    /**
     * Recibe los catálogos id => nombre: estado_compra, tipo_compra, movimiento_tipo, negocio,
     * usuario (login o nombre), persona (nombre del cliente) y pureza. Los que no lleguen quedan vacíos.
     *
     * @param  array  $catalogos
     * @return void
     */
    public function fijarCatalogos($catalogos)
    {
        foreach ((array) $catalogos as $clave => $lista) {
            $this->cat[$clave] = (array) $lista;
        }
    }

    // ------------------------------------------------------------------ normalización

    /**
     * Convierte una fila de dipei.evento (con usuario_usuario y compra_compra de M_Admin) en arreglo.
     *
     * @param  object  $row
     * @return array id, fecha, usuario, tabla, llave, operacion (NULL = evento de la aplicación),
     *               descripcion, observacion, ip, compra (id), contrato (número), peticion, origen,
     *               negocio, antes, despues, contexto (arreglos; vacíos si el evento no los trae)
     */
    public function normalizar($row)
    {
        $cambios = $row->evento_cambios ? json_decode($row->evento_cambios, true) : [];
        $cambios = is_array($cambios) ? $cambios : [];

        return [
            'id' => (string) $row->evento_id,
            'fecha' => (string) $row->evento_fecha,
            'usuario' => (string) $row->usuario_usuario,
            'usuario_id' => isset($row->fk_usuario) ? $row->fk_usuario : null,
            'tabla' => (string) $row->evento_tabla,
            'llave' => $row->evento_key,
            'operacion' => $row->evento_operacion ? (string) $row->evento_operacion : null,
            'descripcion' => (string) $row->evento_descripcion,
            'observacion' => (string) $row->evento_observacion,
            'ip' => (string) $row->evento_ip,
            'compra' => isset($row->evento_compra) ? $row->evento_compra : null,
            'contrato' => isset($row->compra_compra) ? $row->compra_compra : null,
            'peticion' => isset($row->evento_peticion) ? (string) $row->evento_peticion : '',
            'origen' => isset($row->evento_origen) ? (string) $row->evento_origen : '',
            'negocio' => isset($row->fk_negocio) ? $row->fk_negocio : null,
            'antes' => isset($cambios['antes']) && is_array($cambios['antes']) ? $cambios['antes'] : [],
            'despues' => isset($cambios['despues']) && is_array($cambios['despues']) ? $cambios['despues'] : [],
            'contexto' => isset($cambios['contexto']) && is_array($cambios['contexto']) ? $cambios['contexto'] : [],
            'extra' => array_diff_key($cambios, ['antes' => 1, 'despues' => 1, 'contexto' => 1]),
        ];
    }

    // ------------------------------------------------------------------ agrupación

    /**
     * Agrupa eventos normalizados por petición (los que no tienen petición quedan solos) y describe
     * cada grupo. Conserva el orden de llegada de los grupos (el de la consulta).
     *
     * @param  array  $eventos  eventos normalizados
     * @return array lista de operaciones: clave, fecha (la más reciente), fecha_inicio, usuario,
     *               ip, origen, titulo, descripcion, categoria, caja (efecto neto o NULL),
     *               contratos (números), hechos (frases), eventos (los normalizados, con 'resumen')
     */
    public function agrupar($eventos)
    {
        $grupos = [];
        foreach ($eventos as $ev) {
            $clave = $ev['peticion'] !== '' ? $ev['peticion'] : 'e'.$ev['id'];
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [];
            }
            $grupos[$clave][] = $ev;
        }
        $lista = [];
        foreach ($grupos as $clave => $evs) {
            $lista[] = $this->describirGrupo($clave, $evs);
        }

        return $lista;
    }

    /**
     * Describe una operación (los eventos de una misma petición).
     *
     * @param  string  $clave  petición o 'e<id>'
     * @param  array  $evs  eventos normalizados de la operación
     * @return array ver agrupar()
     */
    public function describirGrupo($clave, $evs)
    {
        // Orden cronológico dentro de la operación (los ids de auditoría crecen dentro de la transacción)
        usort($evs, function ($a, $b) {
            return strcmp($a['fecha'], $b['fecha']) ?: strcmp(str_pad($a['id'], 20, '0', STR_PAD_LEFT), str_pad($b['id'], 20, '0', STR_PAD_LEFT));
        });
        $hechos = [];
        $caja = null;
        $contratos = [];
        $motivos = [];
        $usuario = '';
        $ip = '';
        $origen = '';
        $tieneTriggers = false;
        foreach ($evs as $ev) {
            if ($this->esDisparador($ev)) {
                $tieneTriggers = true;
            }
        }
        foreach ($evs as $i => $ev) {
            $evs[$i]['resumen'] = $this->resumenTecnico($ev);
            $h = $this->describirEvento($ev, $tieneTriggers);
            $evs[$i]['negocio_texto'] = $h ? $h['texto'] : '';
            if ($h) {
                $hechos[] = $h;
            }
            $efecto = $this->efectoCaja($ev);
            if ($efecto !== null) {
                $caja = ($caja === null ? 0 : $caja) + $efecto;
            }
            $n = $this->numeroContrato($ev);
            if ($n !== null && $n !== '') {
                $contratos[(string) $n] = true;
            }
            if (! $this->esDisparador($ev) && trim($ev['observacion']) !== '') {
                $motivos[trim($ev['observacion'])] = true;
            }
            if ($usuario === '' || $usuario === 'SISTEMA') {
                $usuario = $ev['usuario'];
            }
            $ip = $ip !== '' ? $ip : $ev['ip'];
            $origen = $origen !== '' ? $origen : $ev['origen'];
        }
        // Principales primero; a igual peso, el orden en que ocurrieron
        $orden = array_keys($hechos);
        usort($orden, function ($a, $b) use ($hechos) {
            return ($hechos[$b]['peso'] - $hechos[$a]['peso']) ?: ($a - $b);
        });
        $principales = [];
        foreach ($orden as $k) {
            if ($hechos[$k]['peso'] >= self::PESO_PRINCIPAL || ! $principales) {
                $principales[$hechos[$k]['texto']] = $hechos[$k];
            }
        }
        $principales = array_values($principales);
        if (! $principales) {
            $principales[] = ['titulo' => 'Cambio en '.$this->nombreTabla($evs[0]['tabla']), 'texto' => $evs[0]['resumen'] !== '' ? $evs[0]['resumen'] : 'Cambio en '.$this->nombreTabla($evs[0]['tabla']),
                'cat' => 'configuracion', 'peso' => 0];
        }
        // Varias del mismo tipo (p. ej. 40 contratos a remate): se resumen
        $textos = [];
        foreach ($principales as $p) {
            $textos[] = $p['texto'];
        }
        if (count($textos) > 6) {
            $resto = count($textos) - 5;
            $textos = array_slice($textos, 0, 5);
            $textos[] = 'y '.$resto.' más';
        }
        $descripcion = implode('; ', $textos);
        if ($motivos) {
            $descripcion .= '. Motivo: '.implode(' / ', array_keys($motivos));
        }
        $descripcion .= ' — '.($usuario !== '' ? $usuario : 'SISTEMA');
        $ultimo = end($evs);

        return [
            'clave' => $clave,
            'fecha' => $ultimo['fecha'],
            'fecha_inicio' => $evs[0]['fecha'],
            'usuario' => $usuario !== '' ? $usuario : 'SISTEMA',
            'ip' => $ip,
            'origen' => $origen,
            'titulo' => $principales[0]['titulo'],
            'categoria' => $principales[0]['cat'],
            'descripcion' => $descripcion,
            'caja' => $caja,
            'contratos' => array_keys($contratos),
            'hechos' => $principales,
            'todos' => $hechos,
            'eventos' => $evs,
        ];
    }

    // ------------------------------------------------------------------ frases por evento

    /**
     * Frase de negocio de un evento.
     *
     * @param  array  $ev  evento normalizado
     * @param  bool  $hayDisparador  la operación tiene eventos de los disparadores (entonces los
     *                               eventos escritos por la aplicación son redundantes)
     * @return array|null titulo, texto, cat (categoría), peso; NULL si solo es técnico
     */
    public function describirEvento($ev, $hayDisparador = true)
    {
        if ($ev['operacion'] === null || ! $this->esDisparador($ev)) {
            $h = $this->describirAplicacion($ev, $hayDisparador);
            if ($h) {
                $h['tabla'] = $ev['tabla'];
                $h['op'] = 'EVENTO';
                $h['estado'] = false;
            }

            return $h;
        }
        $metodo = 'tabla_'.$ev['tabla'];
        $h = method_exists($this, $metodo) ? $this->$metodo($ev) : $this->generico($ev);
        if ($h) {
            // Para la línea de tiempo: de qué tabla y operación salió la frase
            $h['tabla'] = $ev['tabla'];
            $h['op'] = $ev['operacion'];
            $h['estado'] = array_key_exists('fk_estado_compra', $ev['despues']);
        }

        return $h;
    }

    /* Contrato (compra): creación, cambio de estado, anulación y correcciones */
    protected function tabla_compra($ev)
    {
        $n = $this->numeroContrato($ev);
        $tico = (int) $this->dato($ev, 'fk_tipo_compra');
        $directa = in_array($tico, [2, 5], true);
        if ($ev['operacion'] === 'CREACION') {
            $plazo = (int) $this->dato($ev, 'compra_plazo');
            $texto = ($directa ? 'Compra directa (almacén) ' : 'Compra con pacto de retroventa, contrato ').$n
                .' por '.$this->dinero($this->dato($ev, 'compra_valorico'))
                .(! $directa && $plazo > 0 ? ' a '.$plazo.' '.($plazo === 1 ? 'mes' : 'meses') : '')
                .$this->cliente($this->dato($ev, 'fk_persona'));

            return $this->hecho($directa ? 'Compra directa' : 'Compra (contrato)', $texto, 'dinero', 90);
        }
        if ($ev['operacion'] === 'ELIMINACION') {
            return $this->hecho('Contrato eliminado', 'Contrato '.$n.' eliminado', 'anulacion', 95);
        }
        $d = $ev['despues'];
        if (array_key_exists('compra_estado', $d) && $d['compra_estado'] === false) {
            return $this->hecho('Anulación de compra', 'Anulación de la compra (contrato '.$n.')', 'anulacion', 95);
        }
        if (array_key_exists('fk_estado_compra', $d)) {
            $de = (int) (isset($ev['antes']['fk_estado_compra']) ? $ev['antes']['fk_estado_compra'] : 0);
            $a = (int) $d['fk_estado_compra'];
            $transicion = $this->nombreEstado($de).' → '.$this->nombreEstado($a);
            if ($a === 8) {
                return $this->hecho('Proceso de remate', 'Contrato '.$n.' pasa a EN PROCESO DE REMATE', 'estado', 60);
            }
            if ($de === 8 && $a === 1) {
                return $this->hecho('Vuelve a vigente', 'Contrato '.$n.' sale del remate y vuelve a VIGENTE', 'estado', 60);
            }
            if ($a === 6) {
                return $this->hecho('Dar de baja', 'Contrato '.$n.' DADO DE BAJA', 'estado', 80);
            }

            // Retirado, vendido, separado, para venta: lo cuenta la operación de dinero del mismo grupo
            return $this->hecho('Cambio de estado', 'Contrato '.$n.': '.$transicion, 'estado', 30);
        }
        // Correcciones: las fechas y valores que mueven las renovaciones no son una corrección
        $propios = array_diff(array_keys($d), ['compra_feculpago', 'compra_fecvenci', 'compra_ultprorroga', 'compra_valpro',
            'compra_valabon', 'compra_valactual', 'fk_caja', 'compra_fecha_inventario']);
        if ($propios) {
            return $this->hecho('Corrección de contrato', 'Contrato '.$n.' corregido: '.$this->listaCambios($ev, $propios, 4), 'estado', 70);
        }

        return null;
    }

    /* Renovación (prórroga) */
    protected function tabla_prorroga($ev)
    {
        $n = $this->numeroContrato($ev);
        $meses = (int) $this->dato($ev, 'prorroga_meses');
        $texto = 'renovación'.($this->dato($ev, 'prorroga_numero') ? ' N° '.$this->dato($ev, 'prorroga_numero') : '')
            .' de '.$meses.' '.($meses === 1 ? 'mes' : 'meses').' del contrato '.$n.' por '.$this->dinero($this->dato($ev, 'prorroga_valor'));
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Renovación', ucfirst($texto), 'dinero', 90);
        }
        if ($ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'ELIMINACION') {
            return $this->hecho('Anulación de renovación', 'Anulación de la '.$texto, 'anulacion', 95);
        }

        return null;  // fk_caja / fk_factura que completa la propia renovación
    }

    /* Retroventa, venta, retiro a remate */
    protected function tabla_retiro($ev)
    {
        $n = $this->numeroContrato($ev);
        $tipo = (string) $this->dato($ev, 'retiro_tipo');
        $nombre = isset($this->tiposRetiro[$tipo]) ? $this->tiposRetiro[$tipo] : 'Retiro';
        $total = $this->dato($ev, 'retiro_valor_total');
        $sobre = $this->dato($ev, 'retiro_valor_sobre');
        if ($ev['operacion'] === 'CREACION') {
            if ($tipo === 'V') {
                $texto = 'Venta del contrato '.$n.' por '.$this->dinero($total);
            } elseif ($tipo === 'R') {
                $meses = (int) $this->dato($ev, 'retiro_meses_vencido');
                $texto = 'Retiro por remate del contrato '.$n.' ('.$meses.' '.($meses === 1 ? 'mes vencido' : 'meses vencidos').', '.$this->dinero($total).')';
            } else {
                $texto = $nombre.' del contrato '.$n.' por '.$this->dinero($total)
                    .((float) $sobre > 0 ? ' (intereses '.$this->dinero($sobre).')' : '');
            }

            return $this->hecho($tipo === 'R' ? 'Retiro (remate)' : $nombre, $texto, $tipo === 'R' ? 'estado' : 'dinero', $tipo === 'R' ? 75 : 90);
        }
        if ($ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'ELIMINACION') {
            return $this->hecho('Anulación de '.strtolower($nombre), 'Anulación de la '.strtolower($nombre).' del contrato '.$n
                .($total !== null ? ' ('.$this->dinero($total).')' : ''), 'anulacion', 95);
        }
        if (isset($ev['despues']['retiro_tipo']) && $ev['despues']['retiro_tipo'] === 'D') {
            return $this->hecho('Factura de vencido', 'Factura del retiro por vencimiento del contrato '.$n, 'dinero', 55);
        }
        if (array_key_exists('retiro_fecha', $ev['despues'])) {
            return $this->hecho('Cambio de fecha de retiro', 'Fecha del retiro del contrato '.$n.': '
                .$this->texto($ev['antes']['retiro_fecha']).' → '.$this->texto($ev['despues']['retiro_fecha']), 'estado', 60);
        }

        return null;
    }

    /* Ingresos y egresos de caja (incluye los pagos de renovaciones entre negocios 127-130) */
    protected function tabla_movimiento($ev)
    {
        $concepto = (int) $this->dato($ev, 'fk_movimiento_tipo');
        $nombre = $this->nombreCatalogo('movimiento_tipo', $concepto);
        $signo = (int) $this->dato($ev, 'movimiento_tipo');
        $clase = $signo === 1 ? 'Ingreso' : 'Egreso';
        $numero = $this->dato($ev, 'movimiento_numero');
        $valor = $this->dinero($this->dato($ev, 'movimiento_valor'));
        $entreNegocios = in_array($concepto, [127, 128, 129, 130], true);
        $contraparte = $this->dato($ev, 'fk_negocio_contraparte');
        $base = strtolower($clase).($numero ? ' N° '.$numero : '').' «'.$nombre.'» por '.$valor
            .($entreNegocios && $contraparte ? ' con '.$this->nombreCatalogo('negocio', $contraparte) : '');
        if ($ev['operacion'] === 'CREACION') {
            if ($entreNegocios) {
                return $this->hecho('Renovación entre negocios', 'Pago de renovación entre negocios: '.$base, 'dinero', 90);
            }
            if ($concepto === 68) {
                return $this->hecho('Descuento', 'Descuento en retroventa de '.$valor, 'dinero', 40);
            }
            if ($concepto === 126) {
                return $this->hecho('Cancelación de separado', 'Egreso por cancelación de separado de '.$valor, 'dinero', 40);
            }
            $desc = trim((string) $this->dato($ev, 'movimiento_descripcion'));

            return $this->hecho($clase.' de caja', ucfirst($base).($desc !== '' ? ' ('.$desc.')' : ''), 'dinero', 85);
        }
        if ($ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'ELIMINACION') {
            return $this->hecho('Anulación de '.strtolower($clase), 'Anulación del '.$base, 'anulacion', 90);
        }
        $propios = array_diff(array_keys($ev['despues']), ['fk_caja']);
        if ($propios) {
            return $this->hecho('Modificación de movimiento', 'Corrección del '.strtolower($clase).($numero ? ' N° '.$numero : '').': '
                .$this->listaCambios($ev, $propios, 4), 'dinero', 85);
        }

        return null;
    }

    /* Separados (apartados de almacén) */
    protected function tabla_separado($ev)
    {
        $n = $this->numeroContrato($ev);
        $numero = $this->dato($ev, 'separado_consecutivo');
        $base = 'separado'.($numero ? ' N° '.$numero : '').' del contrato '.$n;
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Separado', ucfirst($base).' por '.$this->dinero($this->dato($ev, 'separado_valor'))
                .$this->cliente($this->dato($ev, 'fk_persona')), 'dinero', 85);
        }
        $d = $ev['despues'];
        if (isset($d['cancelado_tipo']) && $d['cancelado_tipo'] !== null) {
            return $this->hecho('Cancelación de separado', 'Cancelación del '.$base.' ('.((int) $d['cancelado_tipo'] === 2 ? 'por el negocio' : 'por el cliente').')', 'anulacion', 85);
        }
        if ($ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'ELIMINACION') {
            return $this->hecho('Anulación de separado', 'Anulación del '.$base, 'anulacion', 90);
        }
        if (array_key_exists('separado_cancelado', $d) && $d['separado_cancelado']) {
            return $this->hecho('Separado pagado', ucfirst($base).' pagado por completo', 'dinero', 45);
        }

        return null;  // saldo y abonado: los cuenta el abono
    }

    /* Abonos a separados */
    protected function tabla_abono($ev)
    {
        $numero = $this->dato($ev, 'abono_numero');
        $base = 'abono'.($numero ? ' N° '.$numero : '').' de '.$this->dinero($this->dato($ev, 'abono_valor'))
            .' al separado'.($ev['contrato'] ? ' del contrato '.$ev['contrato'] : '');
        if ($ev['operacion'] === 'CREACION') {
            $saldo = $this->dato($ev, 'abono_saldo');

            return $this->hecho('Abono a separado', ucfirst($base).($saldo !== null ? ' (saldo '.$this->dinero($saldo).')' : ''), 'dinero', 80);
        }
        if ($ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'ELIMINACION') {
            return $this->hecho('Anulación de abono', 'Anulación del '.$base, 'anulacion', 88);
        }

        return null;
    }

    /* Abono a capital (renovación con abono) */
    protected function tabla_compra_rel_abono($ev)
    {
        if ($ev['operacion'] !== 'CREACION') {
            return $this->generico($ev);
        }

        return $this->hecho('Abono a capital', 'Abono a capital de '.$this->dinero($this->dato($ev, 'total_abono'))
            .' al contrato '.$this->numeroContrato($ev), 'dinero', 88);
    }

    /* Caja: técnico (lo cuenta la operación); solo una anulación suelta se nombra */
    protected function tabla_caja($ev)
    {
        return null;
    }

    /* Facturas: técnico salvo la anulación y el estado de la factura electrónica */
    protected function tabla_factura($ev)
    {
        $numero = $this->dato($ev, 'factura_factura');
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Factura', 'Factura N° '.$numero.' por '.$this->dinero($this->dato($ev, 'factura_total')), 'dinero', 20);
        }
        if ($ev['operacion'] === 'ANULACION') {
            return $this->hecho('Anulación de factura', 'Anulación de la factura N° '.$numero, 'anulacion', 35);
        }
        if (isset($ev['despues']['fe_estado'])) {
            return $this->hecho('Factura electrónica', 'Factura N° '.$numero.' en facturación electrónica: '
                .$this->texto(isset($ev['antes']['fe_estado']) ? $ev['antes']['fe_estado'] : '').' → '.$ev['despues']['fe_estado'], 'sistema', 50);
        }

        return null;
    }

    /* Intentos de envío a la facturación electrónica */
    protected function tabla_factura_envio($ev)
    {
        if ($ev['operacion'] !== 'CREACION') {
            return null;
        }

        return $this->hecho('Envío de factura electrónica', 'Envío de la factura (id '.$this->dato($ev, 'fk_factura').') a facturación electrónica: '
            .$this->dato($ev, 'envio_resultado').($this->dato($ev, 'envio_origen') ? ' ('.strtolower($this->dato($ev, 'envio_origen')).')' : ''), 'sistema', 55);
    }

    /* Remate: lote del proceso y decisiones SÍ / NO / APLAZAR */
    protected function tabla_remate_lote($ev)
    {
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Proceso de remate', 'Se abre el lote de remate N° '.$ev['llave'].' ('.(int) $this->dato($ev, 'lote_contratos').' contratos)', 'estado', 70);
        }
        $d = $ev['despues'];
        if (isset($d['lote_estado']) && $d['lote_estado'] === 'R') {
            return $this->hecho('Retiro de remate', 'Retiro del lote de remate N° '.$ev['llave'].': '.(int) $this->dato($ev, 'lote_retirados').' contratos retirados, '
                .(int) $this->dato($ev, 'lote_devueltos').' devueltos a vigente', 'estado', 92);
        }
        if (isset($d['lote_estado']) && $d['lote_estado'] === 'C') {
            return $this->hecho('Proceso de remate', 'Lote de remate N° '.$ev['llave'].' cerrado sin retirar (se abrió uno nuevo)', 'estado', 55);
        }
        if (array_key_exists('lote_fecha_vencidos', $d)) {
            return $this->hecho('Proceso de remate', 'Lote de remate N° '.$ev['llave'].': vencidos al '.$this->texto($d['lote_fecha_vencidos']), 'estado', 55);
        }

        return null;
    }

    protected function tabla_remate_decision($ev)
    {
        if ($ev['operacion'] !== 'CREACION') {
            return null;  // la decisión anterior queda inactiva: lo cuenta la nueva
        }
        $decisiones = ['SI' => 'rematar', 'NO' => 'no rematar (vuelve a vigente al retirar)', 'APLAZAR' => 'aplazar'];
        $dec = (string) $this->dato($ev, 'decision');
        $texto = 'Decisión de remate del contrato '.$this->numeroContrato($ev).': '.(isset($decisiones[$dec]) ? $decisiones[$dec] : $dec);
        if ($dec === 'APLAZAR' && $this->dato($ev, 'decision_fecha_aplazamiento')) {
            $texto .= ' hasta '.$this->dato($ev, 'decision_fecha_aplazamiento');
        }
        if ($this->dato($ev, 'decision_motivo')) {
            $texto .= ' ('.$this->dato($ev, 'decision_motivo').')';
        }

        return $this->hecho('Decisión de remate', $texto, 'estado', 65);
    }

    /* Cierre de caja y su reapertura */
    protected function tabla_caja_cierre($ev)
    {
        $fecha = $this->dato($ev, 'cierre_fecha');
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Cierre de caja', 'Cierre de caja del '.$fecha.': esperado '.$this->dinero($this->dato($ev, 'cierre_efectivo_esperado'))
                .', contado '.$this->dinero($this->dato($ev, 'cierre_efectivo_contado')).', diferencia '.$this->dinero($this->dato($ev, 'cierre_diferencia')), 'dinero', 80);
        }
        if ($ev['operacion'] === 'ANULACION') {
            return $this->hecho('Reapertura de caja', 'Reapertura del cierre de caja del '.$fecha
                .($this->dato($ev, 'cierre_motivo_reabre') ? ' ('.$this->dato($ev, 'cierre_motivo_reabre').')' : ''), 'anulacion', 85);
        }

        return $this->generico($ev);
    }

    /* Precios del oro por gramo y valor del dólar */
    protected function tabla_oro_precio($ev)
    {
        $pureza = $this->nombreCatalogo('pureza', $this->dato($ev, 'fk_pureza'));
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Precio del oro', 'Precio del oro '.$pureza.': contrato '.$this->dinero($this->dato($ev, 'valor_contrato'))
                .' y compra directa '.$this->dinero($this->dato($ev, 'valor_compra')).' por gramo', 'configuracion', 70);
        }
        $partes = [];
        foreach (['valor_contrato' => 'contrato', 'valor_compra' => 'compra directa'] as $campo => $nombre) {
            if (array_key_exists($campo, $ev['despues'])) {
                $partes[] = $nombre.' '.$this->dinero(isset($ev['antes'][$campo]) ? $ev['antes'][$campo] : null).' → '.$this->dinero($ev['despues'][$campo]);
            }
        }

        return $partes ? $this->hecho('Precio del oro', 'Precio del oro '.$pureza.' por gramo: '.implode('; ', $partes), 'configuracion', 70) : null;
    }

    protected function tabla_oro_dolar($ev)
    {
        return $this->hecho('Precio del dólar', 'Valor del dólar: '.$this->dinero(isset($ev['antes']['valor']) ? $ev['antes']['valor'] : null)
            .' → '.$this->dinero($this->dato($ev, 'valor')), 'configuracion', 65);
    }

    /* Ajuste masivo de precios de almacén y su reversa */
    protected function tabla_ajuste_precio($ev)
    {
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Precios de almacén', 'Ajuste de precios de almacén ('.$this->dato($ev, 'ajuste_modo').' '.$this->texto($this->dato($ev, 'ajuste_valor')).') en '
                .(int) $this->dato($ev, 'ajuste_articulos').' artículos: total '.$this->dinero($this->dato($ev, 'ajuste_total_antes')).' → '
                .$this->dinero($this->dato($ev, 'ajuste_total_despues')), 'configuracion', 75);
        }
        if (isset($ev['despues']['ajuste_estado'])) {
            return $this->hecho('Precios de almacén', 'Ajuste de precios N° '.$ev['llave'].': '.$this->texto($ev['despues']['ajuste_estado']), 'anulacion', 75);
        }

        return null;
    }

    /* Metas de gerencia */
    protected function tabla_gerencia_meta($ev)
    {
        $texto = 'Meta de '.str_replace('_', ' ', (string) $this->dato($ev, 'meta_clave')).' de '.substr((string) $this->dato($ev, 'meta_mes'), 0, 7).': ';
        $texto .= $ev['operacion'] === 'CREACION' ? $this->texto($this->dato($ev, 'meta_valor'))
            : $this->texto(isset($ev['antes']['meta_valor']) ? $ev['antes']['meta_valor'] : null).' → '.$this->texto($this->dato($ev, 'meta_valor'));

        return $this->hecho('Metas', $texto, 'configuracion', 60);
    }

    /* Plan de cuentas */
    protected function tabla_cuenta_contable($ev)
    {
        $cuenta = trim($this->dato($ev, 'cuenta_codigo').' '.$this->dato($ev, 'cuenta_nombre'));
        $verbo = ['CREACION' => 'creada', 'ANULACION' => 'inactivada', 'REACTIVACION' => 'reactivada', 'ELIMINACION' => 'eliminada'];

        return $this->hecho('Plan de cuentas', 'Cuenta contable '.$cuenta.' '.(isset($verbo[$ev['operacion']]) ? $verbo[$ev['operacion']]
            : 'modificada: '.$this->listaCambios($ev, array_keys($ev['despues']), 3)), 'configuracion', 65);
    }

    /* Clientes */
    protected function tabla_persona($ev)
    {
        $nombre = trim($this->dato($ev, 'persona_nombre').' '.$this->dato($ev, 'persona_apellido'));
        $cedula = $this->dato($ev, 'persona_cedula');
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Cliente nuevo', 'Cliente nuevo '.$nombre.($cedula ? ' (C.C. '.$cedula.')' : ''), 'configuracion', 45);
        }

        return $this->hecho('Datos del cliente', 'Datos del cliente '.$nombre.' actualizados: '.$this->listaCambios($ev, array_keys($ev['despues']), 3), 'configuracion', 45);
    }

    /* Usuarios del sistema (contraseñas siempre ocultas) */
    protected function tabla_usuario($ev)
    {
        $login = (string) $this->dato($ev, 'usuario_usuario');
        $d = $ev['despues'];
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Usuarios', 'Usuario '.$login.' creado', 'seguridad', 70);
        }
        if ($ev['operacion'] === 'ANULACION') {
            return $this->hecho('Usuarios', 'Usuario '.$login.' deshabilitado', 'seguridad', 75);
        }
        if ($ev['operacion'] === 'REACTIVACION') {
            return $this->hecho('Usuarios', 'Usuario '.$login.' habilitado', 'seguridad', 75);
        }
        $campos = array_keys($d);
        if ($campos === ['usuario_password'] || (in_array('usuario_password', $campos, true) && $ev['usuario_id'] === null && ! in_array('usuario_fallos', $campos, true))) {
            return $this->hecho('Usuarios', ($ev['usuario_id'] === null ? 'Clave del usuario '.$login.' actualizada al ingresar (cifrado nuevo)' : 'Cambio de clave del usuario '.$login), 'seguridad', 60);
        }
        if (array_key_exists('usuario_fallos', $d) && (int) $d['usuario_fallos'] > 0) {
            return $this->hecho('Ingreso fallido', 'Intento de ingreso fallido del usuario '.$login.' ('.(int) $d['usuario_fallos'].' seguidos'
                .(! empty($d['usuario_bloqueo_hasta']) ? ', bloqueado temporalmente' : '').')', 'seguridad', 50);
        }
        if (array_key_exists('usuario_fallos', $d)) {
            return $this->hecho('Ingreso', 'Ingreso correcto del usuario '.$login.' (se reinician los intentos fallidos)', 'seguridad', 20);
        }

        return $this->hecho('Usuarios', 'Usuario '.$login.' modificado: '.$this->listaCambios($ev, $campos, 4), 'seguridad', 65);
    }

    /* Copias de seguridad */
    protected function tabla_respaldo($ev)
    {
        $tipo = strtolower((string) $this->dato($ev, 'respaldo_tipo'));
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Respaldo', 'Respaldo '.$tipo.' N° '.$ev['llave'].' iniciado', 'sistema', 50);
        }
        $d = $ev['despues'];
        if (isset($d['respaldo_estado'])) {
            return $this->hecho('Respaldo', 'Respaldo '.$tipo.' N° '.$ev['llave'].': '.$d['respaldo_estado'], 'sistema', 55);
        }
        if (array_key_exists('verificado_ok', $d)) {
            return $this->hecho('Respaldo', 'Verificación del respaldo N° '.$ev['llave'].': '.($d['verificado_ok'] ? 'correcta' : 'con fallas'), 'sistema', 55);
        }
        if (array_key_exists('restaurado_ok', $d)) {
            return $this->hecho('Respaldo', 'Prueba de restauración del respaldo N° '.$ev['llave'].': '.($d['restaurado_ok'] ? 'correcta' : 'con fallas'), 'sistema', 55);
        }
        if (array_key_exists('descargas', $d)) {
            return $this->hecho('Respaldo', 'Descarga del respaldo N° '.$ev['llave'], 'seguridad', 60);
        }
        if (array_key_exists('respaldo_conservar', $d)) {
            return $this->hecho('Respaldo', 'Respaldo N° '.$ev['llave'].($d['respaldo_conservar'] ? ' marcado para conservar' : ' ya no se conserva'), 'sistema', 50);
        }

        return $this->generico($ev);
    }

    /* Ajustes del Centro de Configuración (dipei.configuracion, ronda 8): "Ajuste «nombre»: antes → después" */
    protected function tabla_configuracion($ev)
    {
        $nombre = (string) $this->dato($ev, 'nombre');
        if ($ev['operacion'] === 'CREACION') {
            return $this->hecho('Configuración', 'Ajuste «'.$nombre.'» creado con el valor '.$this->corto($this->texto($this->dato($ev, 'valor')), 60), 'configuracion', 40);
        }
        if (array_key_exists('valor', $ev['despues'])) {
            $antes = array_key_exists('valor', $ev['antes']) ? $ev['antes']['valor'] : null;

            return $this->hecho('Configuración', 'Ajuste «'.$nombre.'»: '.$this->corto($this->texto($antes), 60).' → '.$this->corto($this->texto($ev['despues']['valor']), 60), 'configuracion', 70);
        }

        return $this->generico($ev);
    }

    /* Parámetros de vencidos y remate (Centro de Configuración): qué contratos entran al Proceso de Remate */
    protected function tabla_parametros_vencidos($ev)
    {
        $tipos = [1 => 'Normal', 3 => 'Mayores', 4 => 'Vehículos'];
        $tipo = (int) $this->dato($ev, 'tipo_compra');
        $regla = 'Regla de vencidos N° '.$ev['llave'].' ('.(isset($tipos[$tipo]) ? $tipos[$tipo] : 'tipo '.$tipo).')';
        $describe = ': de '.$this->texto($this->dato($ev, 'parametro_desde')).' a '.$this->texto($this->dato($ev, 'parametro_hasta'))
            .' meses pagados, al remate desde '.$this->texto($this->dato($ev, 'parametro_meses')).' meses vencidos';
        $verbo = ['CREACION' => ' creada', 'ANULACION' => ' desactivada', 'REACTIVACION' => ' activada', 'ELIMINACION' => ' eliminada'];
        if (isset($verbo[$ev['operacion']])) {
            return $this->hecho('Vencidos y remate', $regla.$verbo[$ev['operacion']].$describe, 'configuracion', 70);
        }

        return $this->hecho('Vencidos y remate', $regla.' modificada: '.$this->listaCambios($ev, array_keys($ev['despues']), 4), 'configuracion', 70);
    }

    /* Archivos planos contables */
    protected function tabla_plano_exportacion($ev)
    {
        if ($ev['operacion'] !== 'CREACION') {
            return $this->generico($ev);
        }
        $tipos = [1 => 'Menor', 2 => 'Mayor', 3 => 'NIIF'];
        $tipo = (int) $this->dato($ev, 'exportacion_tipo');

        return $this->hecho('Archivo plano', 'Archivo plano '.(isset($tipos[$tipo]) ? $tipos[$tipo] : '').' del '.$this->dato($ev, 'exportacion_desde')
            .' al '.$this->dato($ev, 'exportacion_hasta').' generado', 'sistema', 50);
    }

    /* Oro en desuso (lotes para fundir) */
    protected function tabla_oro_desuso_lote($ev)
    {
        return $this->hecho('Oro en desuso', ($ev['operacion'] === 'CREACION' ? 'Lote de oro en desuso N° '.$ev['llave'].' creado' : 'Lote de oro en desuso N° '.$ev['llave'].': '
            .$this->listaCambios($ev, array_keys($ev['despues']), 3)), 'estado', 70);
    }

    protected function tabla_oro_desuso_detalle($ev)
    {
        return $ev['operacion'] === 'CREACION'
            ? $this->hecho('Oro en desuso', 'Contrato '.$this->numeroContrato($ev).' al lote de oro en desuso N° '.$this->dato($ev, 'fk_lote'), 'estado', 40)
            : null;
    }

    /* Artículos: técnicos dentro de una compra; corrección suelta sí se nombra */
    protected function tabla_deco($ev)
    {
        if ($ev['operacion'] === 'CREACION') {
            return null;
        }
        $campos = array_keys($ev['despues']);
        $texto = 'Artículo «'.$this->texto($this->dato($ev, 'deco_descrip')).'» del contrato '.$this->numeroContrato($ev);
        if ($ev['operacion'] === 'ANULACION') {
            return $this->hecho('Corrección de contrato', $texto.' retirado del contrato', 'estado', 55);
        }

        return $campos ? $this->hecho('Corrección de contrato', $texto.': '.$this->listaCambios($ev, $campos, 3), 'estado', 45) : null;
    }

    /* Copias e historial que acompañan a otra operación */
    protected function tabla_retiro_detalle($ev)
    {
        return null;
    }

    protected function tabla_factura_detalle($ev)
    {
        return null;
    }

    protected function tabla_facturas_medios_pago($ev)
    {
        return $ev['operacion'] === 'CREACION' ? $this->hecho('Medio de pago', 'Pago con '.$this->nombreCatalogo('tipo_pago', $this->dato($ev, 'fk_tipo_pago')).' por '
            .$this->dinero($this->dato($ev, 'valor')), 'dinero', 15) : null;
    }

    protected function tabla_causaciones($ev)
    {
        return null;
    }

    protected function tabla_historico($ev)
    {
        return null;
    }

    /* Cualquier otra tabla (configuración): "Configuración: tabla modificada (campos)" */
    protected function generico($ev)
    {
        $verbo = ['CREACION' => 'nuevo registro', 'ANULACION' => 'inactivado', 'REACTIVACION' => 'reactivado', 'ELIMINACION' => 'registro eliminado', 'MODIFICACION' => 'modificado'];
        $texto = ucfirst($this->nombreTabla($ev['tabla'])).': '.(isset($verbo[$ev['operacion']]) ? $verbo[$ev['operacion']] : 'cambio');
        if ($ev['operacion'] === 'MODIFICACION' || $ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'REACTIVACION') {
            $texto .= ' ('.$this->listaCambios($ev, array_keys($ev['despues']), 3).')';
        }

        return $this->hecho('Configuración', $texto, 'configuracion', 40);
    }

    /**
     * Eventos escritos por la aplicación o las funciones dipei.fn_* (evento_descripcion con un JSON
     * '{"desactiva prorroga":[...]}' o un texto). Cuando la operación tiene eventos de los disparadores
     * son redundantes (la anulación ya la cuenta el disparador) y solo aportan el motivo.
     */
    protected function describirAplicacion($ev, $hayDisparador)
    {
        $desc = trim($ev['descripcion']);
        $accion = $desc;
        $json = json_decode($desc, true);
        if (is_array($json) && $json) {
            $accion = (string) key($json);
        } elseif (preg_match('/^\{"([^"]{3,60})"/', $desc, $m)) {
            // JSON mal formado de funciones antiguas ('{"MODIFICA COMPRA":[{"negocio":18",...'): basta la acción
            $accion = $m[1];
        }
        $accion = strtolower(preg_replace('/\s+/', ' ', $accion));
        $mapa = [
            'desactiva prorroga' => ['Anulación de renovación', 'anulacion'], 'desactiva prorroga menor' => ['Anulación de renovación', 'anulacion'],
            'desactiva retiro' => ['Anulación de retiro', 'anulacion'], 'desactiva retiro menor' => ['Anulación de retroventa', 'anulacion'],
            'desactiva movimiento' => ['Anulación de movimiento', 'anulacion'], 'desactiva abono' => ['Anulación de abono', 'anulacion'],
            'desactiva separado' => ['Anulación de separado', 'anulacion'], 'desactiva compra' => ['Anulación de compra', 'anulacion'],
            'baja compra' => ['Dar de baja', 'estado'], 'modifica movimiento' => ['Modificación de movimiento', 'dinero'],
            'modifica fecha retiro' => ['Cambio de fecha de retiro', 'estado'],
            'corrige datos compra' => ['Corrección de contrato', 'estado'], 'modifica compra' => ['Modificación de compra', 'estado'],
            'actualiza deco_valor_min_admin' => ['Precio mínimo de venta', 'configuracion'],
            'modificacion de cliente' => ['Datos del cliente', 'configuracion'],
        ];
        if ($hayDisparador) {
            return null;
        }
        if (isset($mapa[$accion])) {
            [$titulo, $cat] = $mapa[$accion];
            $texto = $titulo.($ev['contrato'] ? ' del contrato '.$ev['contrato'] : ($ev['llave'] ? ' (id '.$ev['llave'].')' : ''));

            return $this->hecho($titulo, $texto, $cat, 70);
        }
        if ($ev['tabla'] === 'mensaje') {
            return $this->hecho('Mensajes', 'Envío de mensajes a clientes: '.$this->corto($this->textoAplicacion($desc), 120), 'sistema', 40);
        }
        if ($desc === '') {
            return null;
        }

        return $this->hecho(ucfirst($this->nombreTabla($ev['tabla'])), ucfirst($this->nombreTabla($ev['tabla'])).': '.$this->corto($this->textoAplicacion($desc), 140)
            .($ev['contrato'] ? ' (contrato '.$ev['contrato'].')' : ''), 'configuracion', 45);
    }

    // ------------------------------------------------------------------ línea de tiempo de un contrato

    /**
     * Todo lo que le pasó a un contrato, en orden cronológico.
     *
     * Mezcla dos fuentes sin repetir:
     *  - las tablas de operación (M_Admin::historiaContrato): compra, renovaciones, retiros,
     *    separados, abonos, abonos a capital, decisiones de remate y cambios de estado. Es la historia
     *    completa (también la anterior a la auditoría) con valores y usuario;
     *  - la auditoría (grupos de agrupar() con los eventos del contrato): aporta lo que las tablas
     *    no guardan: quién y cuándo anuló, correcciones, dar de baja, cambios de fecha, motivos, IP.
     *    Las creaciones que ya están en las tablas de operación no se repiten.
     *
     * @param  object  $compra  fila de M_Admin::contratosPorNumero
     * @param  array  $historia  filas de M_Admin::historiaContrato
     * @param  array  $grupos  operaciones de agrupar() con los eventos del contrato
     * @return array lista de: fecha, titulo, texto, cat, usuario, monto (efecto en caja o NULL),
     *               fuente ('operacion' o 'auditoria'), anulado (bool), detalle (motivo, IP), clave
     */
    public function lineaDeTiempo($compra, $historia, $grupos)
    {
        $items = [];
        $directa = in_array((int) $compra->fk_tipo_compra, [2, 5], true);
        $items[] = $this->item($compra->fecha_creacion_compra ?: $compra->compra_fechaco, $directa ? 'Compra directa' : 'Compra (contrato)',
            ($directa ? 'Compra directa (almacén) ' : 'Compra con pacto de retroventa, contrato ').$compra->compra_compra.' por '.$this->dinero($compra->compra_valorico)
            .(! $directa && (int) $compra->compra_plazo > 0 ? ' a '.(int) $compra->compra_plazo.' meses' : '')
            .($compra->cliente !== '' ? ' a '.$compra->cliente : ''), 'dinero', $compra->usuario_usuario, -(float) $compra->compra_valorico, 'operacion',
            ! $this->esVerdadero($compra->compra_estado));

        // Desde cuándo hay auditoría de este contrato: antes de eso, los cambios de estado salen del historial
        $inicioAuditoria = null;
        foreach ($grupos as $g) {
            if ($inicioAuditoria === null || strcmp($g['fecha_inicio'], $inicioAuditoria) < 0) {
                $inicioAuditoria = $g['fecha_inicio'];
            }
        }
        foreach ($historia as $h) {
            $activo = $this->esVerdadero($h->activo);
            $usuario = (string) $h->usuario;
            switch ($h->tipo) {
                case 'prorroga':
                    $m = (int) $h->meses;
                    $items[] = $this->item($h->fecha, 'Renovación', 'Renovación'.($h->numero ? ' N° '.$h->numero : '').' de '.$m.' '.($m === 1 ? 'mes' : 'meses')
                        .' por '.$this->dinero($h->valor).($h->extra ? ' (vence '.$h->extra.')' : ''), 'dinero', $usuario, (float) $h->valor, 'operacion', ! $activo);
                    break;
                case 'retiro':
                    $nombre = isset($this->tiposRetiro[$h->extra]) ? $this->tiposRetiro[$h->extra] : 'Retiro';
                    $items[] = $this->item($h->fecha, $nombre, $nombre.($h->numero ? ' N° '.$h->numero : '').' por '.$this->dinero($h->valor)
                        .((int) $h->meses > 0 ? ' ('.(int) $h->meses.' meses)' : ''), $h->extra === 'R' ? 'estado' : 'dinero', $usuario,
                        $h->extra === 'R' ? null : (float) $h->valor, 'operacion', ! $activo);
                    break;
                case 'separado':
                    $cancelado = (string) $h->extra !== '';
                    $items[] = $this->item($h->fecha, 'Separado', 'Separado'.($h->numero ? ' N° '.$h->numero : '').' por '.$this->dinero($h->valor)
                        .($cancelado ? ' ('.($h->extra === 'cancelado 2' ? 'cancelado por el negocio' : 'cancelado por el cliente').')' : ''),
                        'dinero', $usuario, null, 'operacion', ! $activo && ! $cancelado);
                    break;
                case 'abono':
                    $items[] = $this->item($h->fecha, 'Abono a separado', 'Abono'.($h->numero ? ' N° '.$h->numero : '').' de '.$this->dinero($h->valor)
                        .($h->extra !== null ? ' (saldo '.$this->dinero($h->extra).')' : ''), 'dinero', $usuario, (float) $h->valor, 'operacion', ! $activo);
                    break;
                case 'abono_capital':
                    $items[] = $this->item($h->fecha, 'Abono a capital', 'Abono a capital de '.$this->dinero($h->valor), 'dinero', $usuario, (float) $h->valor, 'operacion', false);
                    break;
                case 'remate':
                    $decisiones = ['SI' => 'rematar', 'NO' => 'no rematar', 'APLAZAR' => 'aplazar'];
                    $items[] = $this->item($h->fecha, 'Decisión de remate', 'Decisión de remate: '.(isset($decisiones[$h->numero]) ? $decisiones[$h->numero] : $h->numero)
                        .((string) $h->extra !== '' ? ' ('.$h->extra.')' : '').($activo ? '' : ' — reemplazada después'), 'estado', $usuario, null, 'operacion', false);
                    break;
                case 'estado':
                    if ($inicioAuditoria === null || strcmp((string) $h->fecha, substr($inicioAuditoria, 0, 19)) < 0) {
                        $items[] = $this->item($h->fecha, 'Cambio de estado', 'Estado: '.$this->nombreEstado((int) $h->numero).' → '.$this->nombreEstado((int) $h->extra),
                            'estado', '', null, 'operacion', false);
                    }
                    break;
            }
        }
        // Auditoría: lo que no está en las tablas de operación
        $creaciones = ['compra', 'prorroga', 'retiro', 'separado', 'abono', 'compra_rel_abono', 'remate_decision'];
        foreach ($grupos as $g) {
            $textos = [];
            $titulo = null;
            $cat = 'estado';
            $peso = -1;
            foreach ($g['todos'] as $h) {
                // Creaciones (ya en las tablas de operación), facturas y pasos automáticos de estado (retirado, vendido...)
                if (($h['op'] === 'CREACION' && in_array($h['tabla'], $creaciones, true)) || $h['peso'] <= 30) {
                    continue;
                }
                $textos[$h['texto']] = true;
                if ($h['peso'] > $peso) {
                    $titulo = $h['titulo'];
                    $cat = $h['cat'];
                    $peso = $h['peso'];
                }
            }
            if (! $textos) {
                continue;
            }
            $motivo = '';
            foreach ($g['eventos'] as $ev) {
                if (! $this->esDisparador($ev) && trim($ev['observacion']) !== '') {
                    $motivo = trim($ev['observacion']);
                }
            }
            $item = $this->item($g['fecha'], $titulo, implode('; ', array_keys($textos)), $cat, $g['usuario'], null, 'auditoria', false);
            $item['detalle'] = trim(($motivo !== '' ? 'Motivo: '.$motivo.'. ' : '').($g['ip'] !== '' ? 'IP '.$g['ip'] : ''));
            $item['clave'] = $g['clave'];
            $items[] = $item;
        }
        usort($items, function ($a, $b) {
            return strcmp($a['fecha'], $b['fecha']);
        });

        return $items;
    }

    /* Elemento de la línea de tiempo */
    protected function item($fecha, $titulo, $texto, $cat, $usuario, $monto, $fuente, $anulado)
    {
        return ['fecha' => substr((string) $fecha, 0, 19), 'titulo' => $titulo, 'texto' => $texto.($anulado ? ' (anulada)' : ''),
            'cat' => $anulado ? 'anulacion' : $cat, 'usuario' => (string) $usuario, 'monto' => $anulado ? null : $monto, 'fuente' => $fuente,
            'anulado' => (bool) $anulado, 'detalle' => '', 'clave' => ''];
    }

    /* Booleano de PostgreSQL ('t'/'f') o de PHP */
    protected function esVerdadero($valor)
    {
        return $valor === true || $valor === 't' || $valor === 1 || $valor === '1' || $valor === 'true';
    }

    // ------------------------------------------------------------------ detalle técnico

    /**
     * Resumen técnico de un evento para la vista "Detalle técnico": "Activa: Sí → No; Valor: ..."
     *
     * @param  array  $ev  evento normalizado
     * @return string
     */
    public function resumenTecnico($ev)
    {
        if ($ev['operacion'] === null) {
            return $this->corto($this->textoAplicacion($ev['descripcion']), 200);
        }
        if ($ev['operacion'] === 'CREACION') {
            return 'Registro nuevo ('.count($ev['despues']).' datos)';
        }
        if ($ev['operacion'] === 'ELIMINACION') {
            return 'Registro eliminado';
        }

        return $this->listaCambios($ev, array_keys($ev['despues']), 3);
    }

    /**
     * Filas Campo / Antes / Después para la ventana de detalle (valores largos recortados).
     *
     * @param  array  $ev  evento normalizado
     * @return array lista de [campo, antes, después]
     */
    public function detalle($ev)
    {
        $filas = [];
        foreach (array_unique(array_merge(array_keys($ev['antes']), array_keys($ev['despues']))) as $campo) {
            $filas[] = [
                $this->etiquetaCampo($campo, $ev['tabla']),
                array_key_exists($campo, $ev['antes']) ? $this->corto($this->valorLegible($ev['antes'][$campo], $campo), 300) : '',
                array_key_exists($campo, $ev['despues']) ? $this->corto($this->valorLegible($ev['despues'][$campo], $campo), 300) : '',
            ];
        }
        if (! $filas && $ev['descripcion'] !== '') {
            $filas[] = ['Descripción', '', $this->corto($this->textoAplicacion($ev['descripcion']), 300)];
        }
        if ($ev['observacion'] !== '') {
            $filas[] = ['Observación', '', $this->corto($ev['observacion'], 300)];
        }

        return $filas;
    }

    /**
     * Nombre legible de una columna: el de $etiquetas o el nombre sin el prefijo de la tabla ni 'fk_'.
     *
     * @param  string  $campo  columna
     * @param  string  $tabla  tabla del evento
     * @return string
     */
    public function etiquetaCampo($campo, $tabla)
    {
        if (isset($this->etiquetas[$campo])) {
            return $this->etiquetas[$campo];
        }
        $texto = $campo;
        if (strpos($texto, $tabla.'_') === 0) {
            $texto = substr($texto, strlen($tabla) + 1);
        }
        if (strpos($texto, 'fk_') === 0) {
            $texto = substr($texto, 3).' (id)';
        }

        return ucfirst(str_replace('_', ' ', $texto));
    }

    /**
     * Texto para mostrar un valor del JSON de cambios (catálogo, vacío, Sí/No o JSON).
     *
     * @param  mixed  $valor
     * @param  string  $campo  columna (para buscar en los catálogos)
     * @return string
     */
    public function valorLegible($valor, $campo = '')
    {
        if (is_scalar($valor) && isset($this->columnaCatalogo[$campo])) {
            $nombre = $this->nombreCatalogo($this->columnaCatalogo[$campo], $valor, false);
            if ($nombre !== null) {
                return $nombre;
            }
        }

        return $this->texto($valor);
    }

    // ------------------------------------------------------------------ apoyo

    /**
     * ¿Lo escribió un disparador de auditoría? Sus ids no usan la secuencia: transacción * 10^8 +
     * contador (sql/2026-11_auditoria.sql); los de la aplicación y las funciones son menores.
     *
     * @param  array  $ev
     * @return bool
     */
    public function esDisparador($ev)
    {
        return strlen($ev['id']) > 9 || (int) $ev['id'] >= 100000000;
    }

    /* Arma un hecho */
    protected function hecho($titulo, $texto, $cat, $peso)
    {
        return ['titulo' => $titulo, 'texto' => $texto, 'cat' => $cat, 'peso' => $peso];
    }

    /* Valor de una columna: después, contexto o antes (en ese orden) */
    protected function dato($ev, $campo)
    {
        foreach (['despues', 'contexto', 'antes'] as $parte) {
            if (array_key_exists($campo, $ev[$parte])) {
                return $ev[$parte][$campo];
            }
        }

        return null;
    }

    /* Número de contrato del evento (compra_compra), o el id si no se conoce */
    protected function numeroContrato($ev)
    {
        foreach (['compra_compra', 'retiro_compra', 'cod_compra'] as $campo) {
            $v = $this->dato($ev, $campo);
            if ($v !== null && $v !== '') {
                return $v;
            }
        }
        if ($ev['contrato'] !== null && $ev['contrato'] !== '') {
            return $ev['contrato'];
        }

        return $ev['compra'] !== null ? '(id '.$ev['compra'].')' : null;
    }

    /**
     * Efecto del evento en la caja (ingreso - egreso): positivo entra plata, negativo sale.
     * Solo los eventos de dipei.caja; una anulación devuelve el efecto contrario.
     *
     * @param  array  $ev
     * @return float|null
     */
    public function efectoCaja($ev)
    {
        if ($ev['tabla'] !== 'caja' || $ev['operacion'] === null) {
            return null;
        }
        $neto = function ($datos) {
            return (float) (isset($datos['caja_ingreso']) ? $datos['caja_ingreso'] : 0) - (float) (isset($datos['caja_egreso']) ? $datos['caja_egreso'] : 0);
        };
        if ($ev['operacion'] === 'CREACION') {
            return isset($ev['despues']['caja_activa']) && $ev['despues']['caja_activa'] === false ? 0.0 : $neto($ev['despues']);
        }
        $completo = array_merge($ev['contexto'], $ev['antes']);
        if ($ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'ELIMINACION') {
            return -$neto($ev['operacion'] === 'ELIMINACION' ? $ev['antes'] : $completo);
        }
        if ($ev['operacion'] === 'REACTIVACION') {
            return $neto(array_merge($ev['contexto'], $ev['despues']));
        }
        if (array_key_exists('caja_ingreso', $ev['despues']) || array_key_exists('caja_egreso', $ev['despues'])) {
            return $neto(array_merge($ev['contexto'], $ev['despues'])) - $neto($completo);
        }

        return null;
    }

    /* "Campo: antes → después" de las columnas indicadas (máximo $max) */
    protected function listaCambios($ev, $campos, $max)
    {
        $partes = [];
        foreach (array_slice(array_values($campos), 0, $max) as $c) {
            $antes = array_key_exists($c, $ev['antes']) ? $this->valorLegible($ev['antes'][$c], $c) : '';
            $despues = array_key_exists($c, $ev['despues']) ? $this->valorLegible($ev['despues'][$c], $c) : '';
            $partes[] = $this->etiquetaCampo($c, $ev['tabla']).': '.$this->corto($antes, 40).' → '.$this->corto($despues, 40);
        }

        return implode('; ', $partes).(count($campos) > $max ? ' (y '.(count($campos) - $max).' más)' : '');
    }

    /* Nombre de un catálogo; $conId: "(id n)" si no se encuentra (si FALSE devuelve NULL) */
    protected function nombreCatalogo($catalogo, $id, $conId = true)
    {
        if ($id !== null && isset($this->cat[$catalogo][$id])) {
            return trim((string) $this->cat[$catalogo][$id]);
        }

        return $conId ? ($id === null ? '' : '(id '.$id.')') : null;
    }

    protected function nombreEstado($id)
    {
        return $id ? $this->nombreCatalogo('estado_compra', $id) : '(sin estado)';
    }

    /* " a NOMBRE DEL CLIENTE" si se conoce */
    protected function cliente($personaId)
    {
        $nombre = $this->nombreCatalogo('persona', $personaId, false);

        return $nombre ? ' a '.$nombre : '';
    }

    /* Nombre legible de una tabla */
    public function nombreTabla($tabla)
    {
        $nombres = [
            'compra' => 'contrato', 'deco' => 'artículo', 'prorroga' => 'renovación', 'retiro' => 'retiro', 'caja' => 'caja',
            'movimiento' => 'movimiento de caja', 'separado' => 'separado', 'abono' => 'abono', 'persona' => 'cliente',
            'usuario' => 'usuario', 'perfil' => 'perfil de permisos', 'negocio' => 'negocio', 'resolucion' => 'resolución de facturación',
            'factura' => 'factura', 'caja_parametros' => 'parámetros planos', 'avaluador' => 'avaluador', 'menu' => 'menú',
            'mensaje' => 'mensajes', 'info_factura' => 'datos de facturación', 'facte' => 'facturación electrónica',
            'parametros_vencidos' => 'parámetros de vencidos', 'fecha_retiro' => 'fecha de retiro', 'subgrupo' => 'subgrupo',
            'oro_pureza' => 'purezas del oro', 'oro_pureza_subgrupo' => 'pureza por subgrupo',
            'configuracion' => 'ajustes del sistema',
        ];

        return isset($nombres[$tabla]) ? $nombres[$tabla] : str_replace('_', ' ', $tabla);
    }

    /* $1.234.567 (pesos colombianos, sin decimales salvo que los tenga) */
    public function dinero($valor)
    {
        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            return '$0';
        }
        $v = (float) $valor;
        $dec = abs($v - round($v)) >= 0.005 ? 2 : 0;

        return ($v < 0 ? '-' : '').'$'.number_format(abs($v), $dec, ',', '.');
    }

    /* Valor como texto (Sí/No, vacío, JSON) */
    protected function texto($valor)
    {
        if ($valor === null) {
            return '(vacío)';
        }
        if ($valor === true) {
            return 'Sí';
        }
        if ($valor === false) {
            return 'No';
        }
        if (is_array($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE);
        }

        return (string) $valor;
    }

    /**
     * Descripción de un evento de la aplicación en texto legible: los JSON de las funciones
     * ('{"desactiva prorroga":[{"prorroga":"674160","caja":"1254993"}]}') se aplanan a
     * "desactiva prorroga: prorroga 674160, caja 1254993" (con espacios: así no ensanchan la tabla).
     * Si no es JSON válido (algunas funciones antiguas lo arman mal) se separan comas y comillas.
     *
     * @param  string  $desc
     * @return string
     */
    public function textoAplicacion($desc)
    {
        $json = json_decode((string) $desc, true);
        if (! is_array($json)) {
            return trim(preg_replace('/\s+/', ' ', str_replace(['{', '}', '[', ']', '"', ',', ':'], ['', '', '', '', '', ', ', ': '], (string) $desc)));
        }
        $partes = [];
        $aplanar = function ($valor, $clave) use (&$aplanar, &$partes) {
            if (is_array($valor)) {
                $lista = array_keys($valor) === range(0, count($valor) - 1);
                if (! $lista && ! is_int($clave) && $clave !== '') {
                    $partes[] = $clave.':';
                }
                foreach ($valor as $k => $v) {
                    $aplanar($v, $lista ? $clave : $k);
                }

                return;
            }
            $partes[] = (is_int($clave) || $clave === '' ? '' : $clave.' ').($valor === null ? '(vacío)' : (is_bool($valor) ? ($valor ? 'Sí' : 'No') : (string) $valor)).',';
        };
        $aplanar($json, '');

        return rtrim(implode(' ', $partes), ', :');
    }

    /* Recorta un texto largo (los JSON de respaldos o denominaciones no deben ensanchar la tabla) */
    protected function corto($texto, $max)
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $texto));

        return mb_strlen($texto) > $max ? mb_substr($texto, 0, $max - 1).'…' : $texto;
    }
}
