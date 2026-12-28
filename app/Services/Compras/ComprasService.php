<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * Datos de los formularios de compra: compras/M_IngresoCompras, compras/M_GuardarCompras (guardar contrato o
 * compra directa) y las funciones de misc/M_GlobalMisc que usan (grupos, avaluadores, precontratos y cliente),
 * de Proyectodiamantes 3.9.0. El contrato se crea con dipei.fn_compra_nueva (ADR-002: consecutivo, caja y
 * estado los pone la base).
 */
class ComprasService
{
    /**
     * Números que no cuentan para el siguiente consecutivo, por negocio y tipo de compra (copiados tal cual de
     * M_IngresoCompras::getNumeroContrato: contratos importados o digitados a mano en otro rango).
     *
     * @var array<int, array<int, list<string>>>
     */
    private const EXCLUSIONES = [
        13 => [5 => ['compra_compra NOT IN(34831, 14324)', '(compra_compra < 8585 OR compra_compra > 8910)']],
        14 => [
            2 => ['compra_compra NOT IN(502290, 502185, 502011, 501730, 400007, 400006, 6972)'],
            5 => ['compra_compra NOT IN(502024, 6429, 4763, 4762, 4715, 4661, 4658, 4622, 4247, 4246, 4245, 4244, 4242, 4239, 4234, 4229, 4227, 4226, 4225, 4194, 4169, 4125, 4123, 4095, 4084, 4081, 4074, 3460, 2870)',
                '(compra_compra < 400000 OR compra_compra > 400013)'],
        ],
        15 => [
            2 => ['compra_compra NOT IN(502923, 35739)'],
            5 => ['compra_compra NOT IN(502562, 502561, 502560, 502559, 502439, 502438, 502437, 502122, 500912, 500657, 21523, 19999, 14490, 9096, 6414, 6413, 5045, 4797, 4791, 4765, 4398, 4193, 4024, 3905, 3904, 3900, 3601, 3530, 3463, 3227)'],
        ],
        17 => [5 => ['compra_compra NOT IN(6654, 6653, 6652, 6651, 6648, 6646, 6641, 6640, 6638, 6637, 6636, 6626, 6623, 6620, 6616, 6615, 6604, 6601, 6560, 6466, 6316, 6301, 6297, 6158, 5922, 5875, 5755, 5631)']],
        18 => [2 => ['compra_compra NOT IN(602599, 602598, 602597, 602596, 602595, 602594, 602593, 602592, 602591, 602590, 602589, 602581, 602578, 602577, 602576, 602575, 602552, 602545, 602540, 602539, 602538, 602530, 602529, 602528, 602527, 602468, 602467, 602458, 602450, 602445, 602443, 602440, 602439, 602385, 602381, 602376, 602374, 602372, 602370, 602367, 602364, 602345, 602343, 602335, 602334, 602321, 602296, 602291, 602285, 602281, 602274, 602241, 602029, 602028, 602027, 602004, 601986, 601910, 601909, 601905, 601887, 601876, 601865, 601862, 601665, 601662, 601661, 601650, 601619, 601618, 601573, 601509, 601505, 601504, 601503, 601495, 601490, 601489, 601428, 601425, 601424, 601383, 601239, 601226, 601111, 601093, 601049, 601046, 600977, 600899, 600839, 600801, 600790, 600723, 600717, 600639, 600636, 600628, 600624, 600586, 600453, 600247, 600106, 600076, 5157)']],
        20 => [
            2 => ['compra_compra NOT IN(508898, 508897, 508896, 508611, 508194, 507844, 507837, 507188, 506714, 506629, 505905)'],
            4 => ['compra_compra NOT IN(4000116, 4000115, 4000114, 4000113, 4000112)'],
        ],
        21 => [2 => ['compra_compra NOT IN(55377, 64088, 600625, 600696, 600716, 600733, 600743, 600749, 600750, 600753)', '(compra_compra < 503434 OR compra_compra > 508382)']],
        22 => [5 => ['compra_compra NOT IN(506925, 506924, 506923, 506266, 10443, 10438, 10436, 10429, 10428, 10425, 10415, 10412, 10368, 10367, 10350, 10316, 10308, 10257, 10248, 10239, 9531, 9410, 9382, 9264, 8816, 8770, 8768, 8760)']],
    ];

    public function __construct(private SesionCi $sesion) {}

    /**
     * M_IngresoCompras::getNumeroContrato(): mayor compra_compra (< 10.000.000) del negocio y tipo, más uno. Las
     * exclusiones se eligen por el negocio de la sesión, igual que en CodeIgniter.
     */
    public function numeroContrato(int $tipoCompra, mixed $negocio): int
    {
        $condiciones = ['compra_compra<10000000 AND fk_negocio='.(int) $negocio.' AND fk_tipo_compra='.$tipoCompra];
        foreach (self::EXCLUSIONES[(int) $this->sesion->get('negocioId')][$tipoCompra] ?? [] as $condicion) {
            $condiciones[] = $condicion;
        }
        $maximo = ConsultaCi::fila('SELECT MAX(compra_compra) AS compra_compra FROM dipei.compra WHERE '.implode(' AND ', $condiciones));

        return (int) $maximo?->compra_compra + 1;
    }

    /**
     * M_GlobalMisc::getGrupos(): "Seleccione el Grupo" y los grupos.
     *
     * @return array<int|string, string>
     */
    public function grupos(): array
    {
        $lista = ['' => 'Seleccione el Grupo'];
        foreach (ConsultaCi::filas('SELECT grupo_id, grupo_nombre FROM dipei.grupo') as $fila) {
            $lista[$fila->grupo_id] = $fila->grupo_nombre;
        }

        return $lista;
    }

    /**
     * M_GlobalMisc::getAvaluadores(): avaluadores activos del negocio de la sesión.
     *
     * @return array<int|string, string>
     */
    public function avaluadores(): array
    {
        $lista = ['' => 'Seleccione el Avaluador'];
        foreach (ConsultaCi::filas("SELECT A.avaluador_id AS id, A.avaluador_nombre AS nombre FROM dipei.avaluador A
            WHERE A.avaluador_estado = 'true' AND A.fk_negocio = ?", [$this->sesion->get('negocioId')]) as $fila) {
            $lista[$fila->id] = $fila->nombre;
        }

        return $lista;
    }

    /**
     * M_GlobalMisc::getPrecontratosTmp(): precontratos del tipo en el negocio de la sesión.
     *
     * @return list<stdClass>
     */
    public function precontratos(mixed $tipoCompra): array
    {
        return ConsultaCi::filas('SELECT ct.compra_tmp_id,ct.compra_fechaco,ct.fk_avaluador,ct.compra_plazo,ct.compra_sobre_tmp,ct.compra_obser, ct.deco_tmp,p.persona_cedula, p.persona_nombre, p.persona_apellido
            FROM dipei.compra_tmp ct JOIN dipei.persona p ON p.persona_id = ct.fk_persona
            WHERE '.self::igual('ct.fk_tipo_compra', $tipoCompra).' AND ct.fk_negocio = ?', array_merge(self::valores($tipoCompra), [$this->sesion->get('negocioId')]));
    }

    /**
     * M_GlobalMisc::getDatosPrecontratosTmp(): el precontrato con los datos del cliente.
     *
     * @return list<stdClass>
     */
    public function datosPrecontrato(mixed $tipoCompra, mixed $idTemporal): array
    {
        return ConsultaCi::filas('SELECT ct.compra_tmp_id,ct.fk_persona,ct.compra_fechaco,ct.fk_avaluador,ct.compra_plazo,ct.compra_sobre_tmp,ct.compra_obser, ct.deco_tmp, ct.compra_valactual,p.persona_cedula, p.persona_telefono,p.persona_nombre, p.persona_apellido, p.persona_direccion, p.persona_email, p.fk_ciudad, c.fk_estado
            FROM dipei.compra_tmp ct JOIN dipei.persona p ON p.persona_id = ct.fk_persona JOIN dipei.ciudad c ON c.ciudad_id = p.fk_ciudad
            WHERE '.self::igual('ct.fk_tipo_compra', $tipoCompra).' AND '.self::igual('ct.compra_tmp_id', $idTemporal).' AND ct.fk_negocio = ?',
            array_merge(self::valores($tipoCompra), self::valores($idTemporal), [$this->sesion->get('negocioId')]));
    }

    /**
     * M_GlobalMisc::guardarPreContrato().
     *
     * @param  array<string, mixed>  $datos
     */
    public function guardarPrecontrato(array $datos): void
    {
        DB::table('dipei.compra_tmp')->insert($datos);
    }

    /**
     * Precontratos de la sede para la lista del diseño nuevo, los más recientes primero (WCD-CON-002). "anterior" es el que ya
     * pasó los días de precontrato_dias_visible: se oculta, pero no se borra. Un precontrato no tiene número de contrato: el
     * consecutivo se toma al guardar el contrato.
     *
     * @return list<array<string, mixed>>
     */
    public function listaPrecontratos(int $tipoCompra, int $negocio, int $diasVisible): array
    {
        $filas = ConsultaCi::filas("SELECT ct.compra_tmp_id AS id, to_char(ct.fecha_creacion_compra AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY') AS fecha,
            (now() AT TIME ZONE 'America/Bogota')::date - (ct.fecha_creacion_compra AT TIME ZONE 'America/Bogota')::date AS dias,
            round(ct.compra_valactual) AS valor, ct.deco_tmp, ct.fk_persona, u.usuario_usuario AS usuario, p.persona_cedula AS cedula,
            btrim(regexp_replace(concat_ws(' ', p.persona_nombre, p.persona_apellido), '\s+', ' ', 'g')) AS cliente
            FROM dipei.compra_tmp ct JOIN dipei.persona p ON p.persona_id = ct.fk_persona LEFT JOIN dipei.usuario u ON u.usuario_id = ct.fk_usuario
            WHERE ct.fk_negocio = ? AND ct.fk_tipo_compra = ? ORDER BY ct.fecha_creacion_compra DESC, ct.compra_tmp_id DESC", [$negocio, $tipoCompra]);

        return array_map(function (stdClass $fila) use ($diasVisible): array {
            $detalle = json_decode((string) $fila->deco_tmp, true) ?: [];
            $articulos = isset($detalle['Vehiculo'])
                ? [trim(($detalle['Vehiculo'][0]['marca'] ?? '').' '.($detalle['Vehiculo'][0]['placa'] ?? ''))]
                : array_column($detalle['Articulos'] ?? [], 'detalle');

            return ['id' => (int) $fila->id, 'fecha' => $fila->fecha, 'dias' => (int) $fila->dias, 'cliente' => $fila->cliente, 'cedula' => $fila->cedula, 'persona' => (int) $fila->fk_persona,
                'articulos' => array_map(strval(...), $articulos), 'valor' => (int) $fila->valor, 'usuario' => (string) $fila->usuario, 'anterior' => $diasVisible > 0 && (int) $fila->dias >= $diasVisible];
        }, $filas);
    }

    /**
     * Datos de dipei.compra_tmp con lo que se escribió en el formulario del contrato, con la misma forma que arma la pantalla
     * al pulsar Guardar (compraTemporal).
     *
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    public function precontratoDelFormulario(array $post, int $tipoCompra, int $persona, int $valor): array
    {
        if ($tipoCompra === 4) {
            $vehiculo = ['item' => 1];
            foreach (['placa', 'clase', 'marca', 'servicio', 'modelo', 'color', 'linea', 'ciudad', 'cilindraje', 'motor', 'chasis', 'kilometraje'] as $campo) {
                $vehiculo[$campo] = mb_strtoupper((string) ($post[ucfirst($campo).'_Vehiculo'] ?? ''));
            }
            $detalle = ['Vehiculo' => [$vehiculo]];
        } else {
            $oVacio = fn (mixed $peso): string => (string) $peso === '' ? 'n/a' : (string) $peso;
            $detalle = ['Articulos' => array_map(fn (int $i, int $orden): array => [
                'item' => $orden + 1, 'grupo' => $post['Grupo_Articulo'.$i] ?? '', 'subgrupo' => $post['Subgrupo_Articulo'.$i] ?? '', 'detalle' => $post['Detalle_Articulo'.$i] ?? '',
                'precioso' => $oVacio($post['Precioso_Oro'.$i] ?? ''), 'peso' => $oVacio($post['Peso_Articulo'.$i] ?? ''), 'valor' => $post['Valor_Articulo'.$i] ?? '',
            ], $filas = self::filasArticulos($post), array_keys($filas))];
        }

        return [
            'fk_negocio' => $this->sesion->get('negocioId'), 'fk_usuario' => $this->sesion->get('usuarioId'), 'fk_avaluador' => $post['Avaluador_Articulo'] ?? null,
            'fk_persona' => $persona, 'compra_fechaco' => self::fecha($post['Fecha_Compra'] ?? ''), 'compra_plazo' => $post['Meses_Plazo'] ?? null, 'compra_valactual' => $valor,
            'compra_obser' => $post['Observacion_Compra'] ?? null, 'fk_tipo_compra' => $tipoCompra, 'deco_tmp' => json_encode($detalle),
            'compra_sobre_tmp' => str_replace(',', '.', (string) ($post['Porcentaje_Compra'] ?? '')),
        ];
    }

    /** M_GlobalMisc::eliminarPreContrato(): solo del negocio de la sesión. */
    public function eliminarPrecontrato(mixed $idTemporal, mixed $tipoCompra): void
    {
        DB::delete('DELETE FROM dipei.compra_tmp WHERE '.self::igual('compra_tmp_id', $idTemporal).' AND '.self::igual('fk_tipo_compra', $tipoCompra).' AND fk_negocio = ?',
            array_merge(self::valores($idTemporal), self::valores($tipoCompra), [$this->sesion->get('negocioId')]));
    }

    /** M_GlobalMisc::consultarIdCliente(). */
    public function idCliente(mixed $cedula): ?string
    {
        return ConsultaCi::fila('SELECT persona_id FROM dipei.persona WHERE '.self::igual('persona_cedula', $cedula), self::valores($cedula))?->persona_id;
    }

    /**
     * M_GlobalMisc::guardarCliente(): crea el cliente y devuelve su persona_id.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crearCliente(array $datos): int
    {
        return (int) DB::table('dipei.persona')->insertGetId($datos, 'persona_id');
    }

    /**
     * Cliente de un contrato: actualiza el de idCliente solo si su cédula es la del formulario; si no, lo busca o lo crea por
     * la cédula. Así un idCliente equivocado no cambia los datos de otra persona (WCD-SEC-016).
     *
     * @param  array<string, mixed>  $datos
     */
    public function guardarClienteContrato(mixed $idCliente, array $datos): mixed
    {
        $cedula = $datos['persona_cedula'];
        $idPersona = ! empty($idCliente) && $idCliente > 0 && $this->cedulaCliente($idCliente) === trim((string) $cedula) ? $idCliente : $this->idCliente($cedula);
        if ($idPersona == null) {
            return $this->crearCliente($datos);
        }
        $this->actualizarCliente($idPersona, $datos);

        return $idPersona;
    }

    /** Cédula guardada del cliente; null si no existe. */
    public function cedulaCliente(mixed $idPersona): ?string
    {
        $cedula = ctype_digit((string) $idPersona) ? ConsultaCi::fila('SELECT persona_cedula FROM dipei.persona WHERE persona_id = ?', [$idPersona])?->persona_cedula : null;

        return $cedula === null ? null : trim((string) $cedula);
    }

    /**
     * M_GlobalMisc::actualizarCliente().
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizarCliente(mixed $idPersona, array $datos): void
    {
        $columnas = implode(', ', array_map(fn (string $columna): string => $columna.' = ?', array_keys($datos)));
        DB::update('UPDATE dipei.persona SET '.$columnas.' WHERE '.self::igual('persona_id', $idPersona), array_merge(array_values($datos), self::valores($idPersona)));
    }

    /**
     * M_GuardarCompras::guardarCompra(): dipei.fn_compra_nueva y luego los artículos (dipei.deco) o el vehículo.
     * Corre dentro de la transacción del controlador; los errores de la base suben como QueryException.
     *
     * @param  list<?string>  $parametros  los 16 (o 18) parámetros de fn_compra_nueva en su orden
     * @param  array<int|string, mixed>|null  $articulos
     */
    public function guardarCompra(array $parametros, ?array $articulos, mixed $tipoCompra): int|string
    {
        if (empty($articulos)) {
            return 'Error';
        }
        // 16 parámetros (contrato nuevo) o 18 con sufijo y fecha real (contrato que nace de un abono a capital)
        $extra = count($parametros) === 18 ? ', ?::integer, ?::date' : '';
        $id = (int) DB::selectOne('SELECT dipei.fn_compra_nueva(?::integer, ?::integer, ?::integer, ?::integer, ?::integer, ?::integer, ?::date, ?::integer,
            ?::numeric, ?::numeric, ?::varchar, ?::varchar, ?::integer, ?::integer, ?::boolean, ?::numeric'.$extra.') AS id', $parametros)?->id;
        if ($id <= 0) {
            return 'Error';
        }
        if ($tipoCompra == 4) {
            $articulos['fk_compra'] = $id;
            DB::table('dipei.vehiculo')->insert($articulos);
        } else {
            $filas = [];
            foreach ($articulos as $articulo) {
                $minimo = empty($articulo['deco_valminven']) ? $articulo['deco_valor'] : $articulo['deco_valminven'];
                $filas[] = [
                    'deco_conse' => $articulo['deco_conse'],
                    'fk_compra' => $id,
                    'fk_subgrupo' => $articulo['fk_subgrupo'],
                    'deco_descrip' => $articulo['deco_descrip'],
                    'deco_peso' => $articulo['deco_peso'],
                    'deco_peso_oro' => $articulo['deco_peso_oro'],
                    'deco_valor' => $articulo['deco_valor'],
                    'deco_valminven' => $minimo,
                    'deco_estado' => true,
                    'deco_valor_min_admin' => $minimo,
                ];
            }
            DB::table('dipei.deco')->insert($filas);
            // Antes de confirmar se lee lo que quedó escrito: artículos, su suma y el valor que sale de caja (WCD-FIX-016)
            $guardado = DB::selectOne('SELECT c.compra_valorico::bigint AS valor, coalesce(sum(d.deco_valor), 0)::bigint AS suma, count(d.deco_id) AS articulos
                FROM dipei.compra c LEFT JOIN dipei.deco d ON d.fk_compra = c.compra_id AND d.deco_estado WHERE c.compra_id = ? GROUP BY c.compra_id', [$id]);
            if (! $guardado || (int) $guardado->articulos !== count($filas) || (int) $guardado->valor !== (int) $guardado->suma) {
                return 'Error';
            }
        }

        return $id;
    }

    /**
     * C_GuardarCompras::detalleCompra(): artículos con valor > 0 o el vehículo.
     *
     * @param  array<string, mixed>  $post
     * @return array<int|string, mixed>|null
     */
    public function detalle(array $post, mixed $tipoCompra): ?array
    {
        $texto = fn (string $campo): string => strtoupper((string) ($post[$campo] ?? ''));
        if ($tipoCompra == 4) {
            return [
                'fk_compra' => 0,
                'fk_negocio' => $this->sesion->get('negocioId'),
                'vehiculo_placa' => $texto('Placa_Vehiculo'),
                'vehiculo_modelo' => $texto('Modelo_Vehiculo'),
                'vehiculo_clase' => $texto('Clase_Vehiculo'),
                'vehiculo_color' => $texto('Color_Vehiculo'),
                'vehiculo_servicio' => $texto('Servicio_Vehiculo'),
                'vehiculo_marca' => $texto('Marca_Vehiculo'),
                'vehiculo_chasis' => $texto('Chasis_Vehiculo'),
                'vehiculo_motor' => $texto('Motor_Vehiculo'),
                'vehiculo_cilindraje' => $post['Cilindraje_Vehiculo'] ?? null,
                'vehiculo_kilometraje' => $post['Kilometraje_Vehiculo'] ?? null,
                'vehiculo_observacion' => $texto('observacion'),
                'vehiculo_linea' => $post['Linea_Vehiculo'] ?? null,
                'vehiculo_importado' => true,
            ];
        }
        $articulos = [];
        foreach (self::filasArticulos($post, 'Valor') as $i) {
            $valor = self::valorPesos($post['Valor_Articulo'.$i] ?? null);
            if ($valor > 0) {
                $minimo = max(0, self::valorPesos($post['ValorMinimo_Articulo'.$i] ?? null));
                $articulos[] = [
                    'deco_conse' => $i,
                    'fk_subgrupo' => $post['Subgrupo_Articulo'.$i] ?? null,
                    'deco_descrip' => $texto('Detalle_Articulo'.$i),
                    'deco_peso' => $post['Peso_Articulo'.$i] ?? null,
                    'deco_peso_oro' => $post['Precioso_Oro'.$i] ?? null,
                    'deco_valor' => $valor,
                    'deco_valminven' => $minimo > 0 ? $minimo : '',
                ];
            }
        }

        return $articulos === [] ? null : $articulos;
    }

    /**
     * Números de las filas de artículos que llegaron (Valor_ArticuloN, Detalle_ArticuloN...). No se confía en
     * TotalFilas: con un hueco en la numeración el último artículo quedaba por fuera (WCD-FIX-015).
     *
     * @param  array<string, mixed>  $post
     * @return list<int>
     */
    public static function filasArticulos(array $post, string $campos = 'Valor|Detalle|Subgrupo'): array
    {
        $filas = [];
        foreach (array_keys($post) as $campo) {
            if (preg_match('/^(?:'.$campos.')_Articulo([1-9][0-9]{0,3})$/D', (string) $campo, $partes)) {
                $filas[(int) $partes[1]] = (int) $partes[1];
            }
        }
        sort($filas);

        return $filas;
    }

    /**
     * Mensaje si llegó un artículo que no se guardaría porque no tiene valor (antes salía del contrato sin avisar).
     *
     * @param  array<string, mixed>  $post
     * @param  array<int|string, mixed>|null  $articulos  artículos con valor (detalle())
     */
    public static function articuloSinValor(array $post, ?array $articulos): string
    {
        $faltan = array_diff(self::filasArticulos($post), array_column($articulos ?? [], 'deco_conse'));

        return $faltan === [] ? '' : 'El artículo '.reset($faltan).' no tiene valor: escriba su valor o quite el artículo. No se guardó la compra. Su información se ha conservado.';
    }

    /**
     * Mensaje si los artículos que llegaron no son los que se veían en la pantalla: TotalFilas (filas de la tabla) y,
     * con las pantallas nuevas, el conteo y el total del pie (WCD-UX-015).
     *
     * @param  array<string, mixed>  $post
     */
    public static function conteoDistinto(array $post, int $total): string
    {
        $llegaron = count(self::filasArticulos($post));
        $esperados = isset($post['TotalFilas']) ? max(1, (int) $post['TotalFilas']) : $llegaron;
        if ($esperados === $llegaron && isset($post['Conteo_Articulos'])) {
            $esperados = (int) $post['Conteo_Articulos'];
        }
        $totalVisto = isset($post['Conteo_Total']) ? (int) $post['Conteo_Total'] : null;
        if ($esperados === $llegaron && ($totalVisto === null || $totalVisto === $total)) {
            return '';
        }

        return 'Encontramos una diferencia en el contrato: llegaron '.$llegaron.' artículos por $ '.pesos($total).' y en la pantalla había '
            .$esperados.($totalVisto === null ? '' : ' por $ '.pesos($totalVisto)).'. No se guardó la compra. Revise los artículos antes de continuar. Su información se ha conservado.';
    }

    /** C_GuardarCompras::valorPesos(): pesos enteros ("1.250.000", "1,250,000" o "1250000"); -1 si no es entero. */
    public static function valorPesos(mixed $texto): int
    {
        $texto = str_replace(['.', ',', ' '], '', trim(is_scalar($texto) ? (string) $texto : ''));
        if ($texto === '') {
            return 0;
        }

        return ctype_digit($texto) ? (int) $texto : -1;
    }

    /**
     * sql_numero() de CodeIgniter para un parámetro enlazado: vacío o "null" es NULL; lo que no es número corta
     * la operación (InvalidArgumentException, como en CodeIgniter).
     */
    public static function numero(mixed $valor, bool $permiteNulo = true): ?string
    {
        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }
        $texto = trim((string) (is_scalar($valor) || $valor === null ? $valor : ''));
        if ($permiteNulo && ($valor === null || $texto === '' || strtolower($texto) === 'null')) {
            return null;
        }
        if (! is_numeric($texto) || preg_match('/[^0-9eE.+\-]/', $texto)) {
            throw new InvalidArgumentException('Valor numérico no válido para la consulta.');
        }

        return $texto;
    }

    /**
     * M_GuardarCompras::porcentajeNoPermitido(): aviso si el porcentaje no es un entero del 4 al 10, la regla del dueño
     * para contratos (WCD-FIX-022, BUSINESS-RULES Q-08). Vacío si se permite. Al modificar se acepta el que el contrato
     * ya tenía, para que uno antiguo con otro porcentaje se pueda seguir corrigiendo.
     */
    public function porcentajeNoPermitido(string $porcentaje, mixed $idCompra = null): string
    {
        if (preg_match('/^(0?[4-9]|10)(\.0+)?$/', trim($porcentaje))) {
            return '';
        }
        if ($idCompra !== null && is_numeric($porcentaje)) {
            $actual = $this->porcentajeGuardado((int) $idCompra);
            if ($actual !== null && abs($actual - (float) $porcentaje) < 0.001) {
                return '';
            }
        }

        return 'El porcentaje debe ser un número entero del 4 al 10, sin decimales. No se guardó nada.';
    }

    /** Porcentaje que hoy tiene el contrato (compra_sobre es la fracción: 0.08 es 8 %). */
    protected function porcentajeGuardado(int $idCompra): ?float
    {
        $actual = ConsultaCi::fila('SELECT compra_sobre * 100 AS porcentaje FROM dipei.compra WHERE compra_id = ?', [$idCompra])?->porcentaje;

        return $actual === null ? null : (float) $actual;
    }

    /** fecha_sql() de CodeIgniter. */
    public static function fecha(mixed $valor): string
    {
        $texto = trim((string) (is_scalar($valor) ? $valor : ''));
        if (! preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $texto, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
            throw new InvalidArgumentException('Fecha no válida para la consulta.');
        }

        return $texto;
    }

    /** where($columna, $valor) del Query Builder de CodeIgniter: con NULL es "IS NULL". */
    private static function igual(string $columna, mixed $valor): string
    {
        return $valor === null ? $columna.' IS NULL' : $columna.' = ?';
    }

    /** @return list<mixed> */
    private static function valores(mixed $valor): array
    {
        return $valor === null ? [] : [$valor];
    }
}
