<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\InventarioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Informes › Inventario: formularios (C_Informes::informeInventario*, permisos 60–64) y resultados
 * detallado y acumulado (C_InformeInventario, cualquiera de 60–64 más el del tipo pedido), de
 * Proyectodiamantes 3.9.0. Inventario con la app móvil (permiso 87):
 * C_Informes::informeInventariosAppMovil y C_InformeInventario::getInventarioAppMovil.
 */
class InventarioController extends Controller
{
    /**
     * Formularios por tipo de compra: título, vista y si muestra el desplegable de grupos.
     *
     * @var array<int, array{tittle: string, vista: string, grupos: bool, linkActivo: int}>
     */
    private const FORMULARIOS = [
        1 => ['tittle' => 'Inventario Compras Vigentes', 'vista' => 'vigente', 'grupos' => true, 'linkActivo' => 60],
        3 => ['tittle' => 'Inventario Compras Vigentes Mayores', 'vista' => 'vigente', 'grupos' => true, 'linkActivo' => 61],
        4 => ['tittle' => 'Inventario Compras Vigentes Vehículos', 'vista' => 'vigente', 'grupos' => false, 'linkActivo' => 62],
        2 => ['tittle' => 'Inventario Compras Almacén', 'vista' => 'almacen', 'grupos' => true, 'linkActivo' => 63],
        5 => ['tittle' => 'Inventario Compras Almacén Mayores', 'vista' => 'almacen', 'grupos' => true, 'linkActivo' => 64],
    ];

    /** Tipo de compra → permiso de su pantalla de inventario. */
    private const PERMISO_TIPO = [1 => 60, 2 => 63, 3 => 61, 4 => 62, 5 => 64];

    /**
     * Pantalla de origen por tipo: menú activo, título (local, global) y ruta.
     *
     * @var array<int, array{0: int, 1: string, 2: string, 3: string}>
     */
    private const PANTALLAS = [
        1 => [60, 'Inventario Compras Vigentes', 'Inventario Compras Vigentes Global', 'inventario_con_restriccion'],
        2 => [63, 'Inventario Compras Almacén', 'Inventario Compras Almacén Global', 'inventario_directa'],
        3 => [61, 'Inventario Compras Vigentes Mayores', 'Inventario Compras Vigentes Mayores Global', 'inventario_con_restriccion_mayor'],
        4 => [62, 'Inventario Compras Vigentes Vehículos', 'Inventario Compras Vigentes Vehículos Global', 'inventario_con_restriccion_vehiculos'],
        5 => [64, 'Inventario Compras Almacén', 'Inventario Compras Almacén Global', 'inventario_directa_mayor'],
    ];

    /**
     * Categorías del detallado (POST opcionInventario): subtítulos, subgrupos ('post' = el elegido; null = todos),
     * si filtra por gramos y si es la consulta de vehículos (siempre del negocio de la sesión).
     *
     * @var array<string, array{0: string, 1: string, 2: list<int>|string|null, 3: bool, 4: bool}>
     */
    private const CATEGORIAS = [
        'oro' => ['Informe Inventario Detallado - Oro', 'Informe Inventario Detallado Global - Oro', [5, 6, 46, 47, 48, 49, 50, 51, 52], true, false],
        'joye' => ['Informe Inventario Detallado - Relojeria y Plateria', 'Informe Inventario Detallado Global - Relojeria y Plateria', [64, 38, 30], true, false],
        'tecno' => ['Informe Inventario Detallado - Tecnologia', 'Informe Inventario Detallado Global - Tecnologia', [2, 3, 4, 7, 8, 9, 10, 11, 12, 14, 20, 32, 33, 36, 37, 42, 45, 54, 56, 57, 58, 65], false, false],
        'electro' => ['Informe Inventario Detallado - Electrodomésticos', 'Informe Inventario Detallado Global - Electrodomésticos', [15, 16, 17, 18, 19, 22, 23, 25, 27, 28, 31, 34, 35, 53], false, false],
        'tools' => ['Informe Inventario Detallado - Herramientas', 'Informe Inventario Detallado Global- Herramientas', [26, 39, 40, 59, 60, 63], false, false],
        'bici' => ['Informe Inventario Detallado - Bicicletas y Motocicletas', 'Informe Inventario Detallado Global - Bicicletas y Motocicletas', [13, 43, 62], false, false],
        'otros' => ['Informe Inventario Detallado - Instrumentos Musicales y Otros', 'Informe Inventario Detallado Global - Instrumentos Musicales y Otros', [61, 55, 21, 41, 29], false, false],
        'vehiculos' => ['Informe Inventario Detallado - Vehículos ', 'Informe Inventario Detallado Global- Vehículos ', null, false, true],
        'todo' => ['Informe Inventario Detallado', 'Informe Inventario Detallado Global', null, false, false],
        'grupo' => ['Informe Inventario Detallado - Grupos', 'Informe Inventario Detallado Global - Grupos', 'post', false, false],
    ];

    private const HOJA = ['tamañoHoja' => 'letter', 'orientacionHoja' => 'portrait'];

    public function __construct(private InventarioService $inventario, private SesionCi $sesion, private Permisos $permisos) {}

    public function vigentes(): Response
    {
        return $this->formulario(1);
    }

    public function mayores(): Response
    {
        return $this->formulario(3);
    }

    public function vehiculos(): Response
    {
        return $this->formulario(4);
    }

    public function almacen(): Response
    {
        return $this->formulario(2);
    }

    public function almacenMayores(): Response
    {
        return $this->formulario(5);
    }

    /** inventario_detallado (C_InformeInventario::getInventarioDetallado). */
    public function detallado(Request $request): Response
    {
        $post = $request->request->all();
        if (! $this->presente($post['tipoInventario'] ?? null) || ! $this->presente($post['tipoCompras'] ?? null) || ! $this->presente($post['opcionInventario'] ?? null)) {
            return Respuestas::refrescar(base_url('operaciones_diarias'));
        }
        $tipoInventario = $post['tipoInventario'];
        $tipoCompras = $this->tipoPermitido($request, $post['tipoCompras']);
        if ($tipoCompras instanceof Response) {
            return $tipoCompras;
        }
        $global = ($post['informeGlobal'] ?? null) == '3';
        [$linkActivo, $titulo, $tituloGlobal, $linkRuta] = self::PANTALLAS[$tipoCompras];

        $filtros = $this->filtros($post);
        $inventarioTipo = $filtros['inventarioTipo'];
        if ($rango = $this->validarRangos($filtros)) {
            return $rango;
        }
        if (! InventarioService::fechasValidas($filtros['fechaLimite'], $filtros['fechaDesde'], $filtros['fechaHasta'])) {
            return $this->fechasInvalidas();
        }

        $subtitulo = null;
        $datos = null;
        $hoja = null;
        $categoria = $this->categoria($post['opcionInventario']);
        if ($categoria !== null) {
            [$local, $deTodos, $subgrupos, $gramos, $esVehiculos] = $categoria;
            $subtitulo = $global ? $deTodos : $local;
            $p = $this->parametrosConsulta($subgrupos, $gramos, $esVehiculos, $filtros, $tipoCompras, $global, $post);
            if ($esVehiculos) {
                if ($filtros['opcionDescripcion'] == 1) {
                    $inventarioTipo = 3;
                } elseif ($filtros['opcionDescripcion'] == 2) {
                    $inventarioTipo = 4;
                }
                $datos = $this->inventario->vehiculos($p);
            } else {
                $datos = $this->inventario->detallado($p, $tipoInventario);
            }
            $hoja = self::HOJA;
        }

        return $this->resultado([
            'tittle' => $global ? $tituloGlobal : $titulo,
            'subtittle' => $subtitulo.($tipoCompras == 3 ? ' Mayor' : ($tipoCompras == 5 ? ' Mayor Almacén' : ($tipoCompras == 2 ? ' Almacén' : ''))),
            'tipoCompras' => $tipoCompras,
            'datosInventario' => $datos,
            'inventarioTipo' => $inventarioTipo,
            'datosReporte' => $hoja,
            'linkActivo' => $linkActivo,
            'linkRuta' => $linkRuta,
            'global' => $global,
            'prMayor' => $filtros['prMayor'],
            'prMenor' => $filtros['prMenor'],
            'prMayor1' => $filtros['prMayor1'],
            'prMenor1' => $filtros['prMenor1'],
        ]);
    }

    /** inventarios_app_movil (C_Informes::informeInventariosAppMovil): elegir un inventario cerrado. */
    public function appMovil(): Response
    {
        return response()->view('informes.inventario.app_movil', [
            'tittle' => 'Inventarios realizados desde la App Móvil',
            'inventarios' => $this->inventario->inventariosCerrados($this->sesion->get('negocioId')),
            'linkActivo' => 87,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * informe_inventarios_app (C_InformeInventario::getInventarioAppMovil): contratos inventariados y
     * faltantes. Sin inventario elegido responde vacío, como CodeIgniter.
     */
    public function appMovilInforme(Request $request): Response
    {
        $inventarioId = $request->input('inventariosCerrados');
        if (! is_scalar($inventarioId) || (string) $inventarioId === '') {
            return response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        return $this->resultado([
            'tittle' => 'Inventario Con App Móvil',
            'subtittle' => 'Contratos inventariados y faltantes',
            'inventarioTipo' => 7,
            'datosInventario' => $this->inventario->contratosInventario((string) $inventarioId, $this->sesion->get('negocioId')),
            'datosReporte' => ['tamañoHoja' => 'letter', 'orientacionHoja' => 'portrait'],
            'linkActivo' => 87,
            'linkRuta' => 'inventarios_app_movil',
            'global' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** inventario_acumulado (C_InformeInventario::getInventarioAcumulado): el detallado sumado por subgrupo. */
    public function acumulado(Request $request): Response
    {
        $post = $request->request->all();
        if (! $this->presente($post['tipoInventario'] ?? null) || ! $this->presente($post['tipoAcumulado'] ?? null)) {
            return Respuestas::refrescar(base_url('inventario_con_restriccion'));
        }
        $fechaLimite = ! empty($post['fechaAcumulado']) ? $post['fechaAcumulado'] : date('Y-m-d');
        if (! InventarioService::fechasValidas($fechaLimite)) {
            return $this->fechasInvalidas();
        }
        $tipoCompras = $this->tipoPermitido($request, $post['tipoAcumulado']);
        if ($tipoCompras instanceof Response) {
            return $tipoCompras;
        }
        $global = ! empty($post['informeGlobal']) && $post['informeGlobal'] == '3';
        $filas = $this->inventario->detallado([
            'negocioID' => $global ? '' : $this->sesion->get('negocioId'),
            'tipoCompras' => $tipoCompras,
            'fechaLimite' => $fechaLimite,
            'opcionDescripcion' => 3,
            'valorPlazo' => 0,
            'sobrecosto' => false,
            'informeGlobal' => $global,
        ], $post['tipoInventario']);
        [$linkActivo, $titulo, $tituloGlobal, $linkRuta] = self::PANTALLAS[$tipoCompras];
        $tittle = str_replace('Inventario ', 'Inventario Acumulado ', $global ? $tituloGlobal : $titulo);

        return $this->resultado([
            'tittle' => $tittle,
            'subtittle' => $tittle,
            'inventarioTipo' => 5,
            'tipoCompras' => $tipoCompras,
            'datosInventario' => $this->acumularPorSubgrupo($filas),
            'datosReporte' => self::HOJA,
            'linkActivo' => $linkActivo,
            'linkRuta' => $linkRuta,
            'global' => $global,
        ]);
    }

    private function formulario(int $tipoCompras): Response
    {
        $pantalla = self::FORMULARIOS[$tipoCompras];
        $datos = ['tittle' => $pantalla['tittle'], 'linkActivo' => $pantalla['linkActivo'], 'tipoCompras' => $tipoCompras, 'sinMasScripts' => false];
        if ($pantalla['grupos']) {
            $datos['grupos'] = $this->inventario->grupos();
        }

        return response()->view('informes.inventario.formulario_'.$pantalla['vista'], $datos);
    }

    /** @param  array<string, mixed>  $datos */
    private function resultado(array $datos): Response
    {
        return response()->view('informes.inventario.resultado', $datos + [
            'conDatatables' => true,
            'sinMasScripts' => false,
            'negociosGlobal' => $datos['global'] ? $this->inventario->negociosInformeGlobal() : [],
        ]);
    }

    /**
     * tipoComprasPermitido(): 1–5 con el permiso de su pantalla; si no es un tipo, aviso y al tablero.
     */
    private function tipoPermitido(Request $request, mixed $tipo): int|Response
    {
        $tipo = is_scalar($tipo) ? (string) $tipo : '';
        if (! ctype_digit($tipo) || ! isset(self::PERMISO_TIPO[(int) $tipo])) {
            $this->sesion->flash('error', 'Elija un tipo de inventario válido.');

            return Respuestas::refrescar(base_url('dashboard'));
        }
        if (! $this->permisos->tiene(self::PERMISO_TIPO[(int) $tipo])) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return (int) $tipo;
    }

    private function fechasInvalidas(): Response
    {
        $this->sesion->flash('error', 'Las fechas del informe no son válidas.');

        return Respuestas::refrescar(base_url('dashboard'));
    }

    /**
     * filtrosInventario(): descripción, fechas, plazo, estado, sobrecosto y rangos (vacíos en null).
     *
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    private function filtros(array $post): array
    {
        $f = ['opcionDescripcion' => ! empty($post['opcionDescripcion']) ? $post['opcionDescripcion'] : 2,
            'fechaDesde' => null, 'fechaHasta' => null, 'fechaLimite' => null];
        if (! empty($post['opcionFechas'])) {
            if ($post['opcionFechas'] == 1) {
                $f['fechaDesde'] = $post['fechaDesde'] ?? null;
                $f['fechaHasta'] = $post['fechaHasta'] ?? null;
            } elseif ($post['opcionFechas'] == 2) {
                $f['fechaLimite'] = $post['fechaLimite'] ?? null;
            }
        } else {
            $f['fechaLimite'] = date('Y-m-d');
        }
        $f['valorPlazo'] = ! empty($post['opcionPlazo']) ? ($post['Plazo'] ?? null) : 0;
        $f['estadoArticulos'] = ! empty($post['estadoArticulos']) ? $post['estadoArticulos'] : null;
        $f['inventarioTipo'] = $f['opcionDescripcion'] == 1 ? 1 : ($f['opcionDescripcion'] == 2 ? 2 : null);
        $f['sobrecosto'] = array_key_exists('sobrecosto', $post) && $post['sobrecosto'] !== null;
        foreach (['prMayor', 'prMenor', 'prMayor1', 'prMenor1', 'grMayor', 'grMenor'] as $campo) {
            $f[$campo] = ! empty($post[$campo]) ? $post[$campo] : null;
        }

        return $f;
    }

    /**
     * validarRangosInventario(): con los dos extremos de un rango deja el aviso (aunque sea válido, como el
     * original) y, si está invertido, vuelve a inventario_directa.
     *
     * @param  array<string, mixed>  $f
     */
    private function validarRangos(array $f): ?Response
    {
        if ($this->sesion->has('error')) {
            $this->sesion->forget('error');
        }
        foreach ([['prMayor', 'prMenor', 'El precio menor no es válido.'], ['prMayor1', 'prMenor1', 'El precio menor no es válido.'],
            ['grMayor', 'grMenor', 'El gramaje menor no es válido.']] as [$mayor, $menor, $mensaje]) {
            if (! empty($f[$mayor]) && ! empty($f[$menor])) {
                $this->sesion->flash('error', $mensaje);
                if ($f[$menor] > $f[$mayor]) {
                    return Respuestas::refrescar(base_url('inventario_directa'));
                }
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string, 2: list<int>|string|null, 3: bool, 4: bool}|null */
    private function categoria(mixed $opcion): ?array
    {
        foreach (self::CATEGORIAS as $codigo => $categoria) {
            if ($opcion == $codigo) {
                return $categoria;
            }
        }

        return null;
    }

    /**
     * @param  list<int>|string|null  $subgrupos
     * @param  array<string, mixed>  $f
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    private function parametrosConsulta(array|string|null $subgrupos, bool $gramos, bool $esVehiculos, array $f, int $tipoCompras, bool $global, array $post): array
    {
        $p = [
            'negocioID' => (! $global || $esVehiculos) ? $this->sesion->get('negocioId') : '',
            'tipoCompras' => $tipoCompras,
            'estadoArticulos' => $f['estadoArticulos'],
            'fechaDesde' => $f['fechaDesde'],
            'fechaHasta' => $f['fechaHasta'],
            'fechaLimite' => $f['fechaLimite'],
            'opcionDescripcion' => $f['opcionDescripcion'],
        ];
        if ($subgrupos === 'post') {
            $p['subgrupoCompras'] = [$post['Subgrupo_Articulo'] ?? null];
        } elseif ($subgrupos !== null) {
            $p['subgrupoCompras'] = $subgrupos;
        }
        $p += ['valorPlazo' => $f['valorPlazo'], 'sobrecosto' => $f['sobrecosto'], 'informeGlobal' => $global,
            'prMayor' => $f['prMayor'], 'prMenor' => $f['prMenor'], 'prMayor1' => $f['prMayor1'], 'prMenor1' => $f['prMenor1']];
        if ($gramos) {
            $p['grMayor'] = $f['grMayor'];
            $p['grMenor'] = $f['grMenor'];
        }

        return $p;
    }

    /**
     * Suma el detallado por subgrupo, en el orden en que aparece cada uno (por cobrar negativo cuenta 0).
     *
     * @param  list<\stdClass>  $filas
     * @return list<\stdClass>
     */
    private function acumularPorSubgrupo(array $filas): array
    {
        $acumulado = [];
        foreach ($filas as $fila) {
            if ($fila->tcobrar < 0) {
                $fila->tcobrar = 0;
            }
            $clave = (string) $fila->subgrupo_id;
            if (! isset($acumulado[$clave])) {
                $acumulado[$clave] = $fila;

                continue;
            }
            $acumulado[$clave]->valor += $fila->valor;
            $acumulado[$clave]->articulos += $fila->articulos;
            $acumulado[$clave]->tcobrar += $fila->tcobrar;
            $acumulado[$clave]->pagado += $fila->pagado;
        }

        return array_values($acumulado);
    }

    /** Regla "required" de form_validation. */
    private function presente(mixed $valor): bool
    {
        return is_string($valor) && trim($valor) !== '';
    }
}
