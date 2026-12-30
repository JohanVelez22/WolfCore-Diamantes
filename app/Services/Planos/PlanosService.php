<?php

namespace App\Services\Planos;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Planos\Planos;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * archivos_planos/M_Planos de Proyectodiamantes 3.9.0, con el mismo SQL: archivos planos contables (Exportar a
 * Plano, permiso 73) y sus parámetros (Parámetros Planos, permiso 81). Cada fila de caja activa del rango se cruza
 * con los parámetros de su operación y del archivo (caja_parametros.cuenta_tipo: 1 Menores, 2 Mayores, 3 NIIF); el
 * parámetro dice la cuenta, el lado y la columna de caja (campo_caja: 0 egreso, 1 ingreso, 2 sobrecosto, 3 valor
 * inicial). Las líneas las escribe app/Support/Planos/funciones_planos.php (port literal del helper).
 */
class PlanosService
{
    public function __construct(private SesionCi $sesion) {}

    /** Prefijo contable del negocio (dipei.negocio.prefijo_contable) o null. */
    public function prefijoContable(mixed $negocioId): ?string
    {
        $fila = ConsultaCi::fila('SELECT prefijo_contable FROM dipei.negocio WHERE negocio_id = ?', [$negocioId]);

        return $fila?->prefijo_contable;
    }

    /**
     * Genera un archivo plano en $ruta. $tipo: 1 Menores, 2 Mayores, 3 NIIF, 4 NIIF todos (igual a 3).
     * $consecutivoInicial: número del primer comprobante; sube en 1 por cada fecha distinta.
     * Devuelve las filas de datos leídas (0 = sin registros, el archivo no se toca).
     */
    public function generar(mixed $tipo, mixed $fechaInicial, mixed $fechaFinal, mixed $negocioId, mixed $prefijo, mixed $consecutivoInicial, string $ruta): int
    {
        Planos::cargar();
        $negocioFactura = $this->negocioFactura($negocioId);
        if ($tipo == 4 || $tipo == 3) {
            $filas = $this->niif($fechaInicial, $fechaFinal, $negocioId, $prefijo, $consecutivoInicial);
        } elseif ($tipo == 2) {
            if ($consecutivoInicial == '') {
                $consecutivoInicial = $prefijo;
            }
            $filas = $this->mayores($fechaInicial, $fechaFinal, $negocioId, $prefijo, $consecutivoInicial);
        } else {
            // Así lo llamaba la versión original: el consecutivo llega en la posición del prefijo (columna 2 del
            // plano) y el número de la consulta queda en el día. Se conserva para que el archivo no cambie.
            $filas = $this->menores($fechaInicial, $fechaFinal, $negocioId, $consecutivoInicial);
        }
        if ($filas === []) {
            return 0;
        }
        // Un comprobante por fecha: consecutivo, consecutivo + 1, ...
        if ($consecutivoInicial) {
            $i = 0;
            $fechaOld = null;
            foreach ($filas as $row) {
                if ($fechaOld !== null && $row->fecha != $fechaOld) {
                    $i++;
                }
                $fechaOld = $row->fecha;
                $row->numero = ((int) $consecutivoInicial + $i);
            }
        }
        file_put_contents($ruta, '');
        $datosNegocio = $this->datosNegocio($negocioId);
        if ($tipo == 3 || $tipo == 4) {
            mekNiif($filas, $datosNegocio->negocio_nit, $datosNegocio->negocio_propietario, $negocioId, $ruta);
        } elseif ($tipo == 2) {
            mekMayores($filas, $datosNegocio->negocio_nit, $datosNegocio->negocio_propietario, $negocioId, $ruta);
        } else {
            mekMenores($filas, $datosNegocio->negocio_nit, $datosNegocio->negocio_propietario, $negocioId, $ruta, $negocioFactura);
        }

        return count($filas);
    }

    /**
     * Filas del plano NIIF: caja (cuenta_tipo 3, contratos y compra directa) por parámetro, con el tercero, más
     * las causaciones de intereses del rango (cuenta 'CXS'). Sin $numero el número es el día de la fecha.
     *
     * @return list<stdClass>
     */
    public function niif(mixed $fechaInicial, mixed $fechaFinal, mixed $negocio, mixed $prefijo, mixed $numero = null): array
    {
        $fechaInicial = self::fechaSql($fechaInicial);
        $fechaFinal = self::fechaSql($fechaFinal);
        $negocio = (int) $negocio;
        $prefijo = self::escapar($prefijo);
        $numero = $numero === null ? null : self::escapar($numero);
        $tipoCompra = '1, 2';
        $cuenta = '3';
        $cdnif = 'CDNIF';
        $selectNumero = $numero === null ? '(SELECT extract(DAY FROM c.caja_fecha))' : "'$numero'";
        $capitalCausado = $this->capitalCausado();

        return ConsultaCi::filas("SELECT '$cdnif' AS tipo,
			'$prefijo' AS prefijo,
			$selectNumero AS numero,
			to_char(caja_fecha, 'DD/MM/YYYY') AS fecha,
			cp.cuenta || CASE WHEN cp.cuenta IN('143595', '130505') THEN n.sufijo ELSE '' END AS cuenta,
			(p.persona_cedula)::text AS tercero,
			CASE WHEN cp.fk_negocio IS NULL THEN centro_costo ELSE '' END AS centro, descripcion AS detalle,
			(CASE WHEN cp.debito THEN (CASE WHEN cp.campo_caja = 0 THEN c.caja_egreso WHEN cp.campo_caja = 1 THEN c.caja_ingreso WHEN cp.campo_caja = 2 THEN c.caja_vsobre ELSE c.caja_vinicial END) ELSE '0.00' END) AS debito,
			(CASE WHEN cp.debito = false THEN (CASE WHEN cp.campo_caja = 0 THEN c.caja_egreso WHEN cp.campo_caja = 1 THEN c.caja_ingreso WHEN cp.campo_caja = 2 THEN c.caja_vsobre ELSE c.caja_vinicial END) ELSE 0 END) AS credito,
			'FERNAN' AS usuario,
			p.persona_nombre || ' ' || COALESCE(p.persona_apellido, '') AS nombretercero,
			cp.caja_operacion,
			cp.indice,
			cp.indice_padre,
			c.caja_id
		FROM dipei.caja c
		JOIN dipei.persona p ON c.fk_persona=p.persona_id
		JOIN dipei.negocio n ON c.fk_negocio=n.negocio_id
		JOIN dipei.caja_tipo ct ON ct.caja_tipo_id=c.fk_caja_tipo
		JOIN dipei.caja_parametros cp ON cp.caja_operacion=ct.caja_operacion
		WHERE c.caja_activa
			AND cp.cuenta_tipo = $cuenta
			AND c.fk_negocio = $negocio
			AND c.fk_tipo_compra IN($tipoCompra)
			AND cp.cuenta IS NOT NULL
			AND (cp.fk_negocio IS NULL OR cp.fk_negocio=$negocio)
			AND c.caja_fecha >= '$fechaInicial' and c.caja_fecha <= '$fechaFinal'

		UNION ALL(SELECT '$cdnif' AS tipo,
			'$prefijo' AS prefijo,
			$selectNumero AS numero,
			to_char(ca.fecha_ca, 'DD/MM/YYYY') AS fecha,
			'CXS' AS cuenta,
			(pe.persona_cedula)::text AS tercero,
			centro_costo AS centro,
			'CAUSACION' AS detalle,
			($capitalCausado * co.compra_sobre)::numeric AS debito,
			0::numeric AS credito,
			'FERNAN' AS usuario,
			pe.persona_nombre || ' ' || COALESCE(pe.persona_apellido, '') AS nombretercero,
			92 AS caja_operacion,
			4 AS indice,
			1 AS indice_padre,
			'0'::integer AS caja_id
			FROM dipei.compra co
			JOIN dipei.negocio n ON co.fk_negocio=n.negocio_id
			JOIN dipei.persona pe ON co.fk_persona = pe.persona_id
			JOIN dipei.causaciones ca ON co.compra_id=ca.fk_compra
			WHERE co.fk_negocio = '$negocio'
			AND co.fk_tipo_compra IN($tipoCompra)
			AND ca.fecha_ca BETWEEN '$fechaInicial' AND '$fechaFinal'
			AND ca.estado_ca)
		ORDER BY fecha, indice_padre, caja_id, indice");
    }

    /**
     * Capital sobre el que se causó un interés (WCD-FIX-045). El abono a capital baja compra_valorico en el mismo
     * contrato: sin sumar de nuevo los abonos posteriores, volver a exportar un mes ya entregado cambiaría su causación.
     */
    private function capitalCausado(): string
    {
        if (ConsultaCi::fila("SELECT to_regclass('dipei.abono_capital') IS NOT NULL AS hay")?->hay !== 't') {
            return 'co.compra_valorico';
        }

        return '(co.compra_valorico + COALESCE((SELECT SUM(ac.abono_valor) FROM dipei.abono_capital ac
				WHERE ac.fk_compra = co.compra_id AND ac.abono_activo AND ac.vigente_desde > ca.fecha_ca), 0))';
    }

    /**
     * Filas del plano de Mayores: caja (cuenta_tipo 2, todos los tipos de compra) sumada por fecha, operación y
     * cuenta. Sin $numero el número es el día de la fecha.
     *
     * @return list<stdClass>
     */
    public function mayores(mixed $fechaInicial, mixed $fechaFinal, mixed $negocio, mixed $prefijo, mixed $numero = null): array
    {
        $fechaInicial = self::fechaSql($fechaInicial);
        $fechaFinal = self::fechaSql($fechaFinal);
        $negocio = (int) $negocio;
        $prefijo = self::escapar($prefijo);
        $numero = $numero === null ? null : self::escapar($numero);
        $cuenta = '2';
        $cdnif = 'MAYOR';
        $tipoCompra = '1, 2, 3, 4, 5';
        $selectNumero = $numero === null ? '(SELECT extract(DAY FROM c.caja_fecha))' : "'$numero'";

        return ConsultaCi::filas("(SELECT COALESCE(max(tipo), '$cdnif') AS tipo, '$prefijo' AS prefijo, $selectNumero AS numero, to_char(MAX(caja_fecha), 'DD/MM/YYYY') AS fecha, cp.cuenta, '' AS tercero, CASE WHEN cp.fk_negocio IS NULL OR cp.fk_negocio NOT IN(16, 17, 18, 22, 23) THEN centro_costo ELSE '' END AS centro, descripcion AS detalle, SUM(CASE WHEN cp.debito THEN (CASE WHEN cp.campo_caja = 0 THEN c.caja_egreso WHEN cp.campo_caja = 1 THEN c.caja_ingreso WHEN cp.campo_caja = 2 THEN c.caja_vsobre ELSE c.caja_vinicial END) ELSE '0.00' END) AS debito, SUM(CASE WHEN cp.debito = false THEN (CASE WHEN cp.campo_caja = 0 THEN c.caja_egreso WHEN cp.campo_caja = 1 THEN c.caja_ingreso WHEN cp.campo_caja = 2 THEN c.caja_vsobre ELSE c.caja_vinicial END) ELSE 0 END) AS credito, 'YULI' AS usuario, '' AS nombretercero, cp.caja_operacion, cp.indice, cp.indice_padre, '' AS caja_id

			FROM dipei.caja c
			JOIN dipei.negocio n ON c.fk_negocio=n.negocio_id
			JOIN dipei.caja_tipo ct ON ct.caja_tipo_id=c.fk_caja_tipo
			JOIN dipei.caja_parametros cp ON cp.caja_operacion=ct.caja_operacion

			WHERE c.caja_activa = true AND CP.cuenta_tipo = $cuenta AND c.fk_negocio = $negocio AND c.fk_tipo_compra IN($tipoCompra) AND cp.cuenta IS NOT NULL AND (cp.fk_negocio IS NULL OR cp.fk_negocio=$negocio) AND c.caja_fecha >= '$fechaInicial' and c.caja_fecha <= '$fechaFinal'

			GROUP BY cp.fk_negocio, n.centro_costo, cp.caja_operacion, cp.indice, cp.indice_padre, cp.cuenta, c.caja_fecha, cp.descripcion

			ORDER BY caja_fecha, indice_padre, caja_id, indice)");
    }

    /**
     * Filas del plano de Menores: caja (cuenta_tipo 1) sumada por fecha, operación y cuenta, más las líneas de
     * cada factura de venta y el costo de cada venta (caja tipo 24). Sin factura en el negocio la caja va en dos
     * partes y no va la línea de IVA.
     *
     * @return list<stdClass>
     */
    public function menores(mixed $fechaInicial, mixed $fechaFinal, mixed $negocio, mixed $prefijo, mixed $numero = null, mixed $negocioFactura = 't'): array
    {
        $p = [
            'desde' => self::fechaSql($fechaInicial),
            'hasta' => self::fechaSql($fechaFinal),
            'negocio' => (int) $negocio,
            'prefijo' => self::escapar($prefijo),
            'tipos' => '1, 2',
        ];
        $numero = $numero === null ? null : self::escapar($numero);
        $p['numeroCaja'] = $numero === null ? '(SELECT extract(DAY FROM c.caja_fecha))' : "'$numero'";
        $p['numeroFactura'] = $numero === null ? '(SELECT extract(DAY FROM f.factura_fecha))' : "'$numero'";
        $conFactura = $negocioFactura == 't';
        $centro = "CASE WHEN cp.fk_negocio IS NULL THEN centro_costo ELSE '' END";

        if ($conFactura) {
            $query = '('.$this->menoresCaja($p, $centro, '0', '', '', 'caja_fecha, indice_padre, caja_id, indice').')';
        } else {
            $query = '('.$this->menoresCaja($p, $centro, '0', 'AND cp.cuenta NOT IN(11050505, 41359503)', '', 'caja_fecha, indice_padre, caja_id, indice').')'
                .' UNION ALL('.$this->menoresCaja($p, "CASE WHEN (cp.fk_negocio IS NULL OR cp.cuenta = '41359503') THEN centro_costo ELSE '' END", 'cod_compra',
                    'AND cp.cuenta IN(11050505, 41359503)', ', cod_compra', 'detalle ASC, indice_padre, indice, caja_fecha').')';
        }
        $query .= ' UNION ALL ('.$this->menoresFactura($p, '41359503', 'centro_costo', '0', 'factura_subtotal', 90, 1).')';
        if ($conFactura) {
            $query .= ' UNION ALL ('.$this->menoresFactura($p, '24080104', 'centro_costo', '0', 'factura_iva', 91, 2).')';
        }
        $query .= ' UNION ALL ('.$this->menoresFactura($p, '11050505', "''", 'factura_total', '0', 92, 3).')';
        $query .= ' UNION ALL ('.$this->menoresCostoVenta($p).')';
        $query .= $conFactura
            ? 'ORDER BY fecha, 1 DESC, indice_padre ASC, detalle ASC, indice ASC'
            : 'ORDER BY fecha, 1 DESC, cod_compra, indice_padre ASC, detalle ASC, indice ASC';

        return ConsultaCi::filas($query);
    }

    /**
     * Parte de caja del plano de Menores.
     *
     * @param  array<string, mixed>  $p
     */
    private function menoresCaja(array $p, string $centro, string $codCompra, string $filtro, string $grupo, string $orden): string
    {
        $valor = 'CASE WHEN cp.campo_caja = 0 THEN c.caja_egreso WHEN cp.campo_caja = 1 THEN c.caja_ingreso WHEN cp.campo_caja = 2 THEN c.caja_vsobre ELSE c.caja_vinicial END';

        return "SELECT COALESCE(max(tipo), 'MENOR') AS tipo, '{$p['prefijo']}' AS prefijo, {$p['numeroCaja']} AS numero, to_char(MAX(caja_fecha), 'DD/MM/YYYY') AS fecha, cp.cuenta, '' AS tercero, $centro AS centro, descripcion AS detalle, SUM(CASE WHEN cp.debito THEN ($valor) ELSE '0.00' END) AS debito, SUM(CASE WHEN cp.debito = false THEN ($valor) ELSE 0 END) AS credito, 'FERNAN' AS usuario, '' AS nombretercero, cp.caja_operacion, cp.indice, cp.indice_padre, '' AS caja_id, $codCompra AS cod_compra
			FROM dipei.caja c
			JOIN dipei.negocio n ON c.fk_negocio=n.negocio_id
			JOIN dipei.caja_tipo ct ON ct.caja_tipo_id=c.fk_caja_tipo
			JOIN dipei.caja_parametros cp ON cp.caja_operacion=ct.caja_operacion
			WHERE c.caja_activa = true AND CP.cuenta_tipo = 1 AND c.fk_negocio = {$p['negocio']} AND c.fk_tipo_compra IN({$p['tipos']}) AND cp.cuenta IS NOT NULL AND (cp.fk_negocio IS NULL OR cp.fk_negocio={$p['negocio']}) AND c.caja_fecha >= '{$p['desde']}' and c.caja_fecha <= '{$p['hasta']}'
				$filtro
			GROUP BY cp.fk_negocio, n.centro_costo, cp.caja_operacion, cp.indice, cp.indice_padre, cp.cuenta, c.caja_fecha, cp.descripcion$grupo
			ORDER BY $orden";
    }

    /**
     * Línea de cada factura de venta (resolución tipo V) del plano de Menores.
     *
     * @param  array<string, mixed>  $p
     */
    private function menoresFactura(array $p, string $cuenta, string $centro, string $debito, string $credito, int $operacion, int $indice): string
    {
        return "SELECT 'CD' AS tipo, '{$p['prefijo']}' AS prefijo, {$p['numeroFactura']} AS numero, to_char(factura_fecha, 'DD/MM/YYYY') AS fecha, '$cuenta' AS cuenta, '222222222' AS tercero, $centro AS centro, CASE WHEN factura_factura_fe IS NOT NULL THEN ('VENTA F.E. ' || f.factura_factura_fe || ' REEM. POS ' || f.factura_factura) else 'VENTA SEG FACTURA ' || f.factura_factura END AS detalle, $debito AS debito, $credito AS credito, 'FERNAN' AS usuario, 'CUANTIAS MENORES' AS nombretercero, $operacion AS caja_operacion, $indice AS indice, 1 AS indice_padre, '' AS caja_id, 0 AS cod_compra
			FROM dipei.factura f
			JOIN dipei.negocio n ON f.fk_negocio=n.negocio_id
			JOIN dipei.resolucion r ON f.fk_resolucion=r.resolucion_id
			WHERE f.factura_estado=true AND f.fk_negocio = {$p['negocio']} AND f.fk_tipo_compra IN({$p['tipos']}) AND f.factura_fecha >= '{$p['desde']}' and f.factura_fecha <= '{$p['hasta']}' AND r.resolucion_tipo = 'V'
			ORDER BY factura_fecha, factura_factura";
    }

    /**
     * Costo de cada venta (caja tipo 24, cuenta 61359501) del plano de Menores. En el negocio 23 el tercero es el
     * NIT y el propietario del negocio de la sesión.
     *
     * @param  array<string, mixed>  $p
     */
    private function menoresCostoVenta(array $p): string
    {
        $rolex = $p['negocio'] == '23';
        $tercero = $rolex ? $this->sesion->get('negocioNit') : '222222222';
        $nombre = $rolex ? $this->sesion->get('negocioPropietario') : 'CUANTIAS MENORES';

        return "SELECT 'CDNIF' AS tipo, '{$p['prefijo']}' AS prefijo, {$p['numeroCaja']} AS numero, to_char(caja_fecha, 'DD/MM/YYYY') AS fecha, '61359501' AS cuenta, '$tercero' AS tercero, centro_costo AS centro, 'VENTA SEG FACTURA ' || COALESCE(c.cod_numero, cod_compra) AS detalle, c.caja_vinicial AS debito, 0 AS credito, 'FERNAN' AS usuario, '$nombre' AS nombretercero, 4 AS caja_operacion, 4 AS indice, 1 AS indice_padre, caja_id::text AS caja_id, cod_compra
			FROM dipei.caja c
			JOIN dipei.negocio n ON C.fk_negocio=n.negocio_id
			WHERE c.caja_activa = true AND c.fk_caja_tipo=24 AND c.fk_tipo_compra IN({$p['tipos']}) AND c.caja_fecha >= '{$p['desde']}' and c.caja_fecha <= '{$p['hasta']}' AND c.fk_negocio={$p['negocio']}
			ORDER BY caja_fecha";
    }

    /**
     * Parámetros visibles para el negocio de la sesión (generales y del negocio), con la cuenta del catálogo y
     * los nombres de las operaciones de caja.
     *
     * @return list<stdClass>
     */
    public function parametros(): array
    {
        return ConsultaCi::filas("SELECT p.caja_parametros_id, p.descripcion, p.cuenta, p.cuenta_tipo, p.caja_operacion, p.debito,
				p.porcentaje, p.fk_negocio, n.negocio_globus, p.campo_caja, p.indice, p.indice_padre, p.tipo,
				p.fk_cuenta_contable, cc.cuenta_codigo, cc.cuenta_nombre, cc.cuenta_naturaleza, cc.cuenta_estado,
				(SELECT string_agg(ct.caja_tipo, ', ' ORDER BY ct.caja_tipo) FROM dipei.caja_tipo ct
				  WHERE ct.caja_operacion = p.caja_operacion) AS operacion_nombre
			FROM dipei.caja_parametros p
			LEFT JOIN dipei.negocio n ON p.fk_negocio = n.negocio_id
			LEFT JOIN dipei.cuenta_contable cc ON cc.cuenta_contable_id = p.fk_cuenta_contable
			WHERE p.fk_negocio IS NULL OR p.fk_negocio = ?
			ORDER BY p.cuenta_tipo, p.caja_operacion, p.indice_padre, p.indice, p.descripcion", [(int) $this->sesion->get('negocioId')]);
    }

    /** Un parámetro por id (o null). */
    public function parametro(mixed $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT * FROM dipei.caja_parametros WHERE caja_parametros_id = ?', [(int) $id]);
    }

    /**
     * Otro parámetro igual (mismo archivo, operación, cuenta, lado, columna y negocio): duplicaría el valor en el
     * plano. Devuelve su id o null.
     *
     * @param  array<string, mixed>  $data
     */
    public function parametroDuplicado(array $data, int $excluir = 0): ?string
    {
        $r = ConsultaCi::fila('SELECT caja_parametros_id FROM dipei.caja_parametros
			WHERE cuenta_tipo = ? AND caja_operacion = ? AND fk_cuenta_contable = ? AND debito = ? AND campo_caja = ?
			  AND COALESCE(fk_negocio, 0) = ? AND caja_parametros_id <> ? LIMIT 1', [(int) $data['cuenta_tipo'], (int) $data['caja_operacion'],
            (int) $data['fk_cuenta_contable'], $data['debito'] ? 't' : 'f', (int) $data['campo_caja'], (int) $data['fk_negocio'], $excluir]);

        return $r?->caja_parametros_id;
    }

    /** NIT y propietario del negocio (info_factura activa): tercero de las líneas de cierre. */
    public function datosNegocio(mixed $negocioId): ?stdClass
    {
        return ConsultaCi::fila('SELECT negocio_nit, negocio_propietario FROM dipei.info_factura WHERE fk_negocio = ? AND info_estado = TRUE', [$negocioId]);
    }

    /** negocio_factura ('t'/'f') del negocio. */
    public function negocioFactura(mixed $negocioId): ?string
    {
        return ConsultaCi::fila('SELECT negocio_factura FROM dipei.negocio WHERE negocio_id = ?', [$negocioId])?->negocio_factura;
    }

    /**
     * Operaciones de caja distintas: operación => 'NOMBRE 1, NOMBRE 2'.
     *
     * @return array<int, string>
     */
    public function operaciones(): array
    {
        $ops = [];
        foreach (ConsultaCi::filas("SELECT caja_operacion, string_agg(caja_tipo, ', ' ORDER BY caja_tipo) AS nombres
			FROM dipei.caja_tipo WHERE caja_operacion IS NOT NULL GROUP BY caja_operacion ORDER BY caja_operacion") as $f) {
            $ops[(int) $f->caja_operacion] = $f->nombres;
        }

        return $ops;
    }

    /**
     * Inserta un parámetro (el disparador copia el código en "cuenta").
     *
     * @param  array<string, mixed>  $data
     */
    public function crearParametro(array $data): void
    {
        DB::insert('INSERT INTO dipei.caja_parametros ('.implode(', ', array_keys($data)).') VALUES ('.implode(', ', array_fill(0, count($data), '?')).')',
            array_map([self::class, 'valor'], array_values($data)));
    }

    /**
     * Modifica un parámetro por id.
     *
     * @param  array<string, mixed>  $data
     */
    public function editarParametro(array $data, int $id): void
    {
        $sets = implode(', ', array_map(fn (string $c): string => "$c = ?", array_keys($data)));
        DB::update("UPDATE dipei.caja_parametros SET $sets WHERE caja_parametros_id = ?", [...array_map([self::class, 'valor'], array_values($data)), $id]);
    }

    /** Elimina un parámetro por id (queda en Eventos por la auditoría). */
    public function eliminarParametro(int $id): void
    {
        DB::delete('DELETE FROM dipei.caja_parametros WHERE caja_parametros_id = ?', [$id]);
    }

    /** Registra el periodo exportado (Modificar Movimientos advierte si una corrección cae en él). */
    public function registrarExportacion(int $negocioId, int $tipo, string $desde, string $hasta, int $usuarioId): void
    {
        if (ConsultaCi::fila("SELECT to_regclass('dipei.plano_exportacion') IS NOT NULL AS hay")?->hay !== 't') {
            return;
        }
        DB::insert('INSERT INTO dipei.plano_exportacion (fk_negocio, exportacion_tipo, exportacion_desde, exportacion_hasta, fk_usuario) VALUES (?, ?, ?, ?, ?)',
            [$negocioId, $tipo, $desde, $hasta, $usuarioId]);
    }

    /** fecha_sql() de CodeIgniter: AAAA-MM-DD (o con /) válida; si no, excepción. */
    public static function fechaSql(mixed $valor): string
    {
        $texto = trim((string) $valor);
        if (! preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $texto, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
            throw new InvalidArgumentException('Fecha no válida para la consulta.');
        }

        return $texto;
    }

    /** escape_str() del driver postgre (pg_escape_string con standard_conforming_strings): duplica las comillas. */
    private static function escapar(mixed $texto): string
    {
        return str_replace("'", "''", (string) $texto);
    }

    /** Booleanos como los escribe el Query Builder de CodeIgniter. */
    private static function valor(mixed $valor): mixed
    {
        return is_bool($valor) ? ($valor ? 't' : 'f') : $valor;
    }
}
