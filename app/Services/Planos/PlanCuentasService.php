<?php

namespace App\Services\Planos;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Planos\Planos;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * archivos_planos/M_PlanCuentas de Proyectodiamantes 3.9.0, con el mismo SQL: plan de cuentas contables (PUC) de
 * los archivos planos (Opciones › Plan de Cuentas, permiso 90). Tablas: dipei.cuenta_contable (catálogo) y
 * dipei.caja_parametros (parámetros que usan cada cuenta por fk_cuenta_contable).
 *
 * Reglas (las mismas del original):
 *  - Código PUC: solo dígitos, empieza en 1-9; la longitud es el nivel (1 clase, 2 grupo, 4 cuenta, 6 subcuenta,
 *    8 auxiliar). Único.
 *  - Naturaleza D o C; se sugiere por la clase y se avisa si no coincide (cuentas correctoras).
 *  - Una cuenta en uso por parámetros no se elimina (se inactiva) ni cambia de código; las fijas del generador
 *    (planos_cuentas_fijas()) tampoco.
 */
class PlanCuentasService
{
    /** @var array<int, string> Nombre de cada nivel según la longitud del código. */
    public static array $niveles = [1 => 'Clase', 2 => 'Grupo', 4 => 'Cuenta', 6 => 'Subcuenta', 8 => 'Auxiliar'];

    /** @var array<string, array{0: string, 1: string}> Clases del PUC (Decreto 2650 de 1993) con su naturaleza. */
    public static array $clases = [
        '1' => ['ACTIVO', 'D'], '2' => ['PASIVO', 'C'], '3' => ['PATRIMONIO', 'C'],
        '4' => ['INGRESOS', 'C'], '5' => ['GASTOS', 'D'], '6' => ['COSTOS DE VENTAS', 'D'],
        '7' => ['COSTOS DE PRODUCCIÓN O DE OPERACIÓN', 'D'], '8' => ['CUENTAS DE ORDEN DEUDORAS', 'D'],
        '9' => ['CUENTAS DE ORDEN ACREEDORAS', 'C'],
    ];

    /** @var array<string, string> Grupos y cuentas de referencia (solo para mostrar la jerarquía de cada código). */
    public static array $referencia = [
        '11' => 'DISPONIBLE', '12' => 'INVERSIONES', '13' => 'DEUDORES', '14' => 'INVENTARIOS',
        '15' => 'PROPIEDADES, PLANTA Y EQUIPO', '16' => 'INTANGIBLES', '17' => 'DIFERIDOS', '18' => 'OTROS ACTIVOS',
        '19' => 'VALORIZACIONES', '21' => 'OBLIGACIONES FINANCIERAS', '22' => 'PROVEEDORES', '23' => 'CUENTAS POR PAGAR',
        '24' => 'IMPUESTOS, GRAVÁMENES Y TASAS', '25' => 'OBLIGACIONES LABORALES', '26' => 'PASIVOS ESTIMADOS Y PROVISIONES',
        '27' => 'DIFERIDOS', '28' => 'OTROS PASIVOS', '31' => 'CAPITAL SOCIAL', '33' => 'RESERVAS',
        '36' => 'RESULTADOS DEL EJERCICIO', '37' => 'RESULTADOS DE EJERCICIOS ANTERIORES', '41' => 'OPERACIONALES',
        '42' => 'NO OPERACIONALES', '51' => 'OPERACIONALES DE ADMINISTRACIÓN', '52' => 'OPERACIONALES DE VENTAS',
        '53' => 'NO OPERACIONALES', '54' => 'IMPUESTO DE RENTA Y COMPLEMENTARIOS',
        '61' => 'COSTO DE VENTAS Y DE PRESTACIÓN DE SERVICIOS', '62' => 'COMPRAS',
        '1105' => 'CAJA', '1110' => 'BANCOS', '1305' => 'CLIENTES', '1345' => 'INGRESOS POR COBRAR',
        '1355' => 'ANTICIPO DE IMPUESTOS Y CONTRIBUCIONES O SALDOS A FAVOR', '1435' => 'MERCANCÍAS NO FABRICADAS POR LA EMPRESA',
        '1465' => 'INVENTARIOS EN TRÁNSITO', '2365' => 'RETENCIÓN EN LA FUENTE', '2408' => 'IMPUESTO SOBRE LAS VENTAS POR PAGAR',
        '4135' => 'COMERCIO AL POR MAYOR Y AL POR MENOR', '4150' => 'ACTIVIDADES FINANCIERAS',
        '6135' => 'COMERCIO AL POR MAYOR Y AL POR MENOR', '110505' => 'CAJA GENERAL', '130505' => 'NACIONALES',
    ];

    /** @var array<int, string> Archivos planos según caja_parametros.cuenta_tipo. */
    public static array $archivos = [1 => 'Menores', 2 => 'Mayores', 3 => 'NIIF'];

    /** @var array<int, string> Columnas de caja según caja_parametros.campo_caja. */
    public static array $camposCaja = [0 => 'Egreso', 1 => 'Ingreso', 2 => 'Sobrecosto', 3 => 'Valor inicial'];

    public function __construct(private SesionCi $sesion, private PlanosService $planos) {}

    /**
     * Todas las cuentas del catálogo con la cantidad de parámetros que las usan.
     *
     * @return list<stdClass>
     */
    public function listar(): array
    {
        return ConsultaCi::filas('SELECT cc.*, (SELECT count(*) FROM dipei.caja_parametros cp
				WHERE cp.fk_cuenta_contable = cc.cuenta_contable_id) AS usos
			FROM dipei.cuenta_contable cc ORDER BY cc.cuenta_codigo');
    }

    /**
     * Cuentas de movimiento (6 u 8 dígitos) para elegir en Parámetros Planos.
     *
     * @return list<stdClass>
     */
    public function cuentasMovimiento(): array
    {
        return ConsultaCi::filas('SELECT cuenta_contable_id, cuenta_codigo, cuenta_nombre, cuenta_naturaleza, cuenta_estado
			FROM dipei.cuenta_contable WHERE length(cuenta_codigo) >= 6 ORDER BY cuenta_codigo');
    }

    /** Una cuenta por id (o null). */
    public function obtener(mixed $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT * FROM dipei.cuenta_contable WHERE cuenta_contable_id = ?', [(int) $id]);
    }

    /** Una cuenta por código (o null). */
    public function porCodigo(mixed $codigo): ?stdClass
    {
        return ConsultaCi::fila('SELECT * FROM dipei.cuenta_contable WHERE cuenta_codigo = ?', [(string) $codigo]);
    }

    /**
     * Parámetros de los planos que usan la cuenta $id (con el nombre de la operación).
     *
     * @return list<stdClass>
     */
    public function usos(mixed $id): array
    {
        return ConsultaCi::filas("SELECT p.caja_parametros_id, p.descripcion, p.cuenta_tipo, p.caja_operacion, p.debito,
				p.campo_caja, n.negocio_globus,
				(SELECT string_agg(ct.caja_tipo, ', ' ORDER BY ct.caja_tipo) FROM dipei.caja_tipo ct
				  WHERE ct.caja_operacion = p.caja_operacion) AS operacion_nombre
			FROM dipei.caja_parametros p LEFT JOIN dipei.negocio n ON n.negocio_id = p.fk_negocio
			WHERE p.fk_cuenta_contable = ? ORDER BY p.cuenta_tipo, p.caja_operacion", [(int) $id]);
    }

    /** Naturaleza sugerida ('D'/'C') según la clase (primer dígito) del código. */
    public static function naturalezaClase(mixed $codigo): string
    {
        $c = substr((string) $codigo, 0, 1);

        return isset(self::$clases[$c]) ? self::$clases[$c][1] : 'D';
    }

    /**
     * Jerarquía del código desde la clase hasta el nivel anterior: [código, nivel, nombre] con el nombre del
     * catálogo, de la referencia o de la clase.
     *
     * @param  array<string, string>  $catalogo  código => nombre de las cuentas existentes
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function jerarquia(mixed $codigo, array $catalogo = []): array
    {
        $codigo = (string) $codigo;
        $ruta = [];
        foreach ([1, 2, 4, 6] as $largo) {
            if (strlen($codigo) <= $largo) {
                break;
            }
            $p = substr($codigo, 0, $largo);
            $nombre = isset($catalogo[$p]) ? $catalogo[$p] : (isset(self::$referencia[$p]) ? self::$referencia[$p]
                : ($largo == 1 && isset(self::$clases[$p]) ? self::$clases[$p][0] : ''));
            $ruta[] = [$p, self::$niveles[$largo], $nombre];
        }

        return $ruta;
    }

    /**
     * Valida los datos de una cuenta antes de guardar ($actual: fila al modificar o null al crear).
     *
     * @param  array{cuenta_codigo: string, cuenta_nombre: string, cuenta_naturaleza: string, cuenta_observacion: ?string}  $datos
     * @return array{errores: list<string>, avisos: list<string>}
     */
    public function validar(array $datos, ?stdClass $actual = null): array
    {
        Planos::cargar();
        $errores = [];
        $avisos = [];
        $codigo = $datos['cuenta_codigo'];
        if (! preg_match('/^[1-9][0-9]*$/', $codigo)) {
            $errores[] = 'El código PUC solo lleva dígitos y no empieza en 0.';
        } elseif (! isset(self::$niveles[strlen($codigo)])) {
            $errores[] = 'El código PUC debe tener 1 (clase), 2 (grupo), 4 (cuenta), 6 (subcuenta) u 8 (auxiliar) dígitos; tiene '.strlen($codigo).'.';
        }
        if ($datos['cuenta_nombre'] === '') {
            $errores[] = 'Escriba el nombre de la cuenta.';
        } elseif (mb_strlen($datos['cuenta_nombre']) > 120) {
            $errores[] = 'El nombre admite hasta 120 caracteres.';
        }
        if (! in_array($datos['cuenta_naturaleza'], ['D', 'C'], true)) {
            $errores[] = 'Indique si la cuenta es de naturaleza débito o crédito.';
        }
        if (mb_strlen((string) $datos['cuenta_observacion']) > 250) {
            $errores[] = 'La observación admite hasta 250 caracteres.';
        }
        if ($errores) {
            return ['errores' => $errores, 'avisos' => $avisos];
        }
        $otra = $this->porCodigo($codigo);
        if ($otra && (! $actual || $otra->cuenta_contable_id != $actual->cuenta_contable_id)) {
            $errores[] = 'Ya existe la cuenta '.$codigo.' ('.$otra->cuenta_nombre.').';
        }
        if ($actual && $actual->cuenta_codigo !== $codigo) {
            $usos = count($this->usos($actual->cuenta_contable_id));
            if ($usos > 0) {
                $errores[] = 'La cuenta '.$actual->cuenta_codigo.' está en uso en '.$usos.' parámetro(s): no se puede cambiar su código. Cree la cuenta nueva y cámbiela en Parámetros Planos.';
            }
            if (isset(planos_cuentas_fijas()[$actual->cuenta_codigo])) {
                $errores[] = 'La cuenta '.$actual->cuenta_codigo.' la usa el generador de planos por su código: no se puede cambiar.';
            }
        }
        $sugerida = self::naturalezaClase($codigo);
        if ($datos['cuenta_naturaleza'] !== $sugerida) {
            $clase = self::$clases[substr($codigo, 0, 1)][0];
            $avisos[] = 'La clase '.substr($codigo, 0, 1).' ('.$clase.') es de naturaleza '.($sugerida == 'D' ? 'débito' : 'crédito')
                .' y la cuenta quedó '.($datos['cuenta_naturaleza'] == 'D' ? 'débito' : 'crédito').': verifique que sea una cuenta correctora.';
        }

        return ['errores' => $errores, 'avisos' => $avisos];
    }

    /**
     * Inserta una cuenta (con el usuario de la sesión); devuelve el id.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): int
    {
        $datos['fk_usuario'] = $this->sesion->get('usuarioId') ? (int) $this->sesion->get('usuarioId') : null;
        $fila = DB::selectOne('INSERT INTO dipei.cuenta_contable ('.implode(', ', array_keys($datos)).') VALUES ('
            .implode(', ', array_fill(0, count($datos), '?')).') RETURNING cuenta_contable_id', array_map([self::class, 'valor'], array_values($datos)));

        return (int) $fila->cuenta_contable_id;
    }

    /**
     * Modifica una cuenta por id.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(mixed $id, array $datos): void
    {
        $sets = implode(', ', array_map(fn (string $c): string => "$c = ?", array_keys($datos)));
        DB::update("UPDATE dipei.cuenta_contable SET $sets WHERE cuenta_contable_id = ?", [...array_map([self::class, 'valor'], array_values($datos)), (int) $id]);
    }

    /** Elimina una cuenta por id (el controlador ya verificó que no esté en uso ni sea fija). */
    public function eliminar(mixed $id): void
    {
        DB::delete('DELETE FROM dipei.cuenta_contable WHERE cuenta_contable_id = ?', [(int) $id]);
    }

    /**
     * Revisión contable de los parámetros del negocio (sin escribir nada): cuenta inexistente, inactiva o de
     * título, duplicados, operaciones sin contrapartida (salvo la que agrega el generador), parámetros que Menores
     * no escribe y operaciones con caja reciente sin parámetros.
     *
     * @return list<array{nivel: string, archivo: string, texto: string}>
     */
    public function revisar(mixed $negocio): array
    {
        $h = [];
        $params = ConsultaCi::filas('SELECT p.*, cc.cuenta_codigo, cc.cuenta_estado, cc.cuenta_nombre
			FROM dipei.caja_parametros p LEFT JOIN dipei.cuenta_contable cc ON cc.cuenta_contable_id = p.fk_cuenta_contable
			WHERE p.fk_negocio IS NULL OR p.fk_negocio = ? ORDER BY p.cuenta_tipo, p.caja_operacion, p.caja_parametros_id',
            [(int) $negocio]);
        $ops = $this->planos->operaciones();
        $nombreOp = fn ($op): string => 'op. '.$op.(isset($ops[$op]) ? ' ('.$ops[$op].')' : ' (sin tipo de caja)');
        $archivo = fn ($t): string => isset(self::$archivos[$t]) ? self::$archivos[$t] : 'Tipo '.$t.' (no lo lee ningún plano)';
        $grupos = [];
        $firmas = [];
        foreach ($params as $p) {
            $id = '#'.$p->caja_parametros_id.' '.$p->descripcion;
            if ($p->cuenta === null) {
                $h[] = ['nivel' => 'aviso', 'archivo' => $archivo($p->cuenta_tipo), 'texto' => "Parámetro $id sin cuenta: los planos lo ignoran."];

                continue;
            }
            if ($p->cuenta_codigo === null) {
                $h[] = ['nivel' => 'error', 'archivo' => $archivo($p->cuenta_tipo), 'texto' => "Parámetro $id: la cuenta {$p->cuenta} no existe en el plan de cuentas."];
            } else {
                if ($p->cuenta_estado !== 't') {
                    $h[] = ['nivel' => 'aviso', 'archivo' => $archivo($p->cuenta_tipo), 'texto' => "Parámetro $id usa la cuenta inactiva {$p->cuenta_codigo} {$p->cuenta_nombre} (los planos la siguen usando)."];
                }
                if (strlen($p->cuenta_codigo) < 6) {
                    $h[] = ['nivel' => 'aviso', 'archivo' => $archivo($p->cuenta_tipo), 'texto' => "Parámetro $id usa la cuenta de título {$p->cuenta_codigo}: los asientos van en subcuentas o auxiliares."];
                }
            }
            if (! isset(self::$archivos[$p->cuenta_tipo])) {
                $h[] = ['nivel' => 'aviso', 'archivo' => $archivo($p->cuenta_tipo), 'texto' => "Parámetro $id no pertenece a ningún archivo plano."];
            }
            if (! isset($ops[(int) $p->caja_operacion])) {
                $h[] = ['nivel' => 'aviso', 'archivo' => $archivo($p->cuenta_tipo), 'texto' => "Parámetro $id: la operación {$p->caja_operacion} no corresponde a ningún tipo de caja."];
            }
            $firma = implode('|', [$p->cuenta_tipo, $p->caja_operacion, $p->cuenta, $p->debito, $p->campo_caja, (int) $p->fk_negocio]);
            if (isset($firmas[$firma])) {
                $h[] = ['nivel' => 'aviso', 'archivo' => $archivo($p->cuenta_tipo), 'texto' => "Parámetro $id duplica al #{$firmas[$firma]} (misma operación, cuenta, lado y columna): el valor saldría dos veces."];
            } else {
                $firmas[$firma] = $p->caja_parametros_id;
            }
            $grupos[$p->cuenta_tipo][(int) $p->caja_operacion][] = $p;
        }

        foreach ($grupos as $tipo => $porOp) {
            foreach ($porOp as $op => $filas) {
                $deb = 0;
                $cre = 0;
                foreach ($filas as $f) {
                    $f->debito === 't' ? $deb++ : $cre++;
                }
                if ($tipo == 1) {
                    // Menores: el generador solo escribe inventario 1435 y costo de venta 61359501
                    $omitidos = [];
                    foreach ($filas as $f) {
                        $c = (string) $f->cuenta;
                        if (! ((str_starts_with($c, '1435') || $c == '61359501') && $f->tipo != 'CD1' && ! (str_starts_with($c, '14') && trim($f->descripcion) == 'COMPRAS VENCIDAS'))) {
                            $omitidos[] = '#'.$f->caja_parametros_id.' '.$f->descripcion;
                        }
                    }
                    if ($omitidos) {
                        $h[] = ['nivel' => 'info', 'archivo' => 'Menores', 'texto' => $nombreOp($op).': el plano de Menores no escribe '.implode(', ', $omitidos)
                            .' (solo lleva inventario 1435 y costo de venta; omite tipo CD1 y COMPRAS VENCIDAS en cuentas 14).'];
                    }

                    continue;
                }
                if ($deb > 0 && $cre > 0) {
                    continue;
                }
                $auto = $this->contrapartidaAutomatica($tipo, $op, $filas);
                if ($auto) {
                    $h[] = ['nivel' => 'info', 'archivo' => self::$archivos[$tipo], 'texto' => $nombreOp($op).': solo '.($deb ? 'débitos' : 'créditos').' en parámetros; '.$auto];
                } else {
                    $h[] = ['nivel' => 'aviso', 'archivo' => self::$archivos[$tipo], 'texto' => $nombreOp($op).': solo tiene parámetros al '.($deb ? 'débito' : 'crédito')
                        .' y el generador no agrega contrapartida: el comprobante queda descuadrado.'];
                }
            }
        }

        $recientes = ConsultaCi::filas('SELECT DISTINCT ct.caja_operacion FROM dipei.caja c
			JOIN dipei.caja_tipo ct ON ct.caja_tipo_id = c.fk_caja_tipo
			WHERE c.caja_activa AND c.fk_negocio = ? AND c.caja_fecha >= current_date - 90 AND ct.caja_operacion IS NOT NULL
			ORDER BY 1', [(int) $negocio]);
        foreach ([2, 3] as $tipo) {
            $sin = [];
            foreach ($recientes as $r) {
                if (! isset($grupos[$tipo][(int) $r->caja_operacion])) {
                    $sin[] = $nombreOp((int) $r->caja_operacion);
                }
            }
            if ($sin) {
                $h[] = ['nivel' => 'info', 'archivo' => self::$archivos[$tipo], 'texto' => 'Operaciones con movimientos en los últimos 90 días que no van a este plano (sin parámetros): '.implode('; ', $sin).'.'];
            }
        }

        return $h;
    }

    /**
     * Texto de la contrapartida que agrega el generador para la operación, o '' si no agrega ninguna (mismas
     * condiciones que mekNiif y mekMayores).
     *
     * @param  list<stdClass>  $filas
     */
    private function contrapartidaAutomatica(mixed $tipo, int $op, array $filas): string
    {
        foreach ($filas as $f) {
            $c = (string) $f->cuenta;
            $d = trim($f->descripcion);
            if ($tipo == 3) {
                if (($c == '13050501' && in_array($op, [0, 1, 21])) || ($c == '42355501' && in_array($op, [0, 3]))) {
                    return 'el generador agrega el cierre en caja 11050505 por día.';
                }
            } elseif ($tipo == 2) {
                if (in_array($c, ['14659501', '14659502', '14659511']) && $d == 'CONTRATOS RECIBIDOS') {
                    return 'el generador agrega la caja 11050501 (EGRESO CONTRATOS RECIBIDOS).';
                }
                if ($c == '41509501' && in_array($d, ['SOBRECOSTOS', 'RENOVACIONES', 'SOBRECOSTOS VENCIDOS'])) {
                    return 'el generador agrega la caja 11050501.';
                }
            }
        }

        return '';
    }

    /**
     * Cuadre de partida doble de los planos del rango: genera cada archivo en un temporal (sin tocar
     * public/planos) y suma débitos y créditos por comprobante (fecha).
     *
     * @return list<array{archivo: string, lineas: int, comprobantes: int, descuadrados: int, debito: float|int, credito: float|int, detalle: list<array{0: string, 1: float|int, 2: float|int, 3: float|int}>}>
     */
    public function cuadre(string $fechaInicial, string $fechaFinal, int $negocio): array
    {
        $resultado = [];
        foreach ([1 => 'Menores', 2 => 'Mayores', 3 => 'NIIF'] as $tipo => $nombre) {
            $tmp = tempnam(sys_get_temp_dir(), 'plano');
            $filas = $this->planos->generar($tipo, $fechaInicial, $fechaFinal, $negocio, 'REVISION', '', $tmp);
            $porFecha = [];
            $lineas = 0;
            $totD = 0;
            $totC = 0;
            if ($filas > 0) {
                foreach (explode("\n", (string) file_get_contents($tmp)) as $linea) {
                    $c = explode(',', $linea);
                    if (count($c) < 10) {
                        continue;
                    }
                    $lineas++;
                    $clave = $c[3];
                    if (! isset($porFecha[$clave])) {
                        $porFecha[$clave] = [0, 0];
                    }
                    $porFecha[$clave][0] += (float) $c[8];
                    $porFecha[$clave][1] += (float) $c[9];
                    $totD += (float) $c[8];
                    $totC += (float) $c[9];
                }
            }
            @unlink($tmp);
            $detalle = [];
            foreach ($porFecha as $fecha => $v) {
                if (abs($v[0] - $v[1]) >= 1) {
                    $detalle[] = [$fecha, $v[0], $v[1], $v[0] - $v[1]];
                }
            }
            $resultado[] = ['archivo' => $nombre, 'lineas' => $lineas, 'comprobantes' => count($porFecha),
                'descuadrados' => count($detalle), 'debito' => $totD, 'credito' => $totC, 'detalle' => array_slice($detalle, 0, 15)];
        }

        return $resultado;
    }

    /** Booleanos como los escribe el Query Builder de CodeIgniter. */
    private static function valor(mixed $valor): mixed
    {
        return is_bool($valor) ? ($valor ? 't' : 'f') : $valor;
    }
}
