<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\CifrasTableroService;
use App\Services\Dashboard\PanelService;
use App\Services\Informes\FaltantesInventarioService;
use App\Services\Informes\TrasladoArticulosService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Interfaz;
use App\Support\Permisos;
use App\Support\Vista;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tablero (ruta "dashboard"): primera pantalla después de iniciar sesión. Migrado de
 * dashboard/C_Dashboard (CodeIgniter). Las dos rutas exigen sesión (middleware ci.sesion).
 *
 * - pagina(): tarjetas de facturación e información del punto, avisos y contenedores de las cifras.
 * - estadisticas(): GET dashboard/estadisticas (solo AJAX o Accept: application/json). Cifras del negocio
 *   de la sesión a la fecha de trabajo. Cada bloque se incluye solo si el usuario tiene el permiso de la
 *   pantalla de donde salen los datos: cartera (52/9/3, 53/10/4, 54/11/5), almacén (55/17/20, 56/18/21)
 *   y caja (58, Informe de Caja).
 */
class DashboardController extends Controller
{
    /** Tipos de compra con restricción => permisos (menú) que dejan ver su cartera */
    public const PERMISOS_CARTERA = [1 => [52, 9, 3], 3 => [53, 10, 4], 4 => [54, 11, 5]];

    /** Tipos de compra directa => permisos que dejan ver su almacén */
    public const PERMISOS_ALMACEN = [2 => [55, 17, 20], 5 => [56, 18, 21]];

    /** Informe de Caja (Operaciones Diarias) */
    public const PERMISO_CAJA = 58;

    /** Ventana de "por vencer" (días desde la fecha de trabajo, incluida) */
    public const DIAS_POR_VENCER = 7;

    /** Semanas del gráfico de vencimientos */
    public const SEMANAS_GRAFICO = 6;

    /** Nombre de cada tipo de compra para los gráficos */
    public const NOMBRE_TIPO = [1 => 'Normal', 3 => 'Mayores', 4 => 'Vehículos', 2 => 'Directa', 5 => 'Directa M'];

    public function __construct(
        private CifrasTableroService $cifras,
        private PanelService $panel,
        private SesionCi $sesion,
        private Permisos $permisos,
        private Configuracion $configuracion,
        private CuentasSedesService $cuentas,
        private TrasladoArticulosService $traslados,
        private FaltantesInventarioService $faltantes,
    ) {}

    public function pagina(): Response
    {
        $negocioId = (int) $this->sesion->get('negocioId');
        $negocio = $this->panel->datosNegocio($negocioId);
        $factura = $negocio && $negocio->factura == 't';
        $fechaTrabajo = $this->fechaTrabajo();

        $nueva = Interfaz::nueva();
        $sedes = $this->permisos->tiene(CuentasSedesService::PERMISO_VER) ? $this->cuentas->avisos($negocioId) : [];

        return response()->view($nueva ? 'dashboard.nuevo' : 'dashboard.panel', [
            'tittle' => 'Panel',
            'negocio' => $negocio,
            'ventasRes' => $factura ? $this->panel->datosResolucion($negocioId, 'V') : null,
            'sobreRes' => $factura ? $this->panel->datosResolucion($negocioId, 'S') : null,
            'verCaja' => $this->permisos->tiene(self::PERMISO_CAJA),
            'verCartera' => (bool) $this->tiposPermitidos(self::PERMISOS_CARTERA),
            'verAlmacen' => (bool) $this->tiposPermitidos(self::PERMISOS_ALMACEN),
            'fechaTrabajo' => $fechaTrabajo,
            'linkActivo' => 999,
            'sinMasScripts' => false,
            'avisos' => $this->avisos($negocioId, $fechaTrabajo, $sedes),
            'ventanaSedes' => $this->ventanaSedes($negocioId, $sedes),
            // Deudas entre negocios: solo si existen (con una sola sede la tabla queda vacía)
            'deudas' => $factura ? $this->panel->deudasPorGrupo($negocioId) : [],
            // WCD-UI-002: solo para el diseño nuevo (accesos según el menú del perfil)
            'accesos' => $nueva ? Interfaz::accesosFrecuentes($this->sesion) : [],
            'usuarioNombre' => (string) $this->sesion->get('usuario'),
            'verVencidos' => $nueva && Interfaz::puede($this->sesion, 'vencidos_compras'),
            'verPrevencimientos' => $nueva && Interfaz::puede($this->sesion, 'prevencimientos'),
        ]);
    }

    public function estadisticas(Request $request): Response
    {
        if (! Vista::esAjax($request) && stripos((string) $request->headers->get('Accept'), 'application/json') === false) {
            abort(404);
        }

        return response((string) json_encode($this->datosTablero()), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Cifras del tablero que el perfil puede ver (cartera, almacén y caja quedan en null sin su permiso).
     * La usan dashboard/estadisticas y Diamantes AI (solo lectura).
     *
     * @return array<string, mixed>
     */
    public function datosTablero(): array
    {
        $negocio = (int) $this->sesion->get('negocioId');
        $fecha = $this->fechaTrabajo();
        $res = ['ok' => true, 'fecha' => $fecha, 'cartera' => null, 'almacen' => null, 'caja' => null,
            'graficos' => ['vencimientos' => null, 'cartera_tipo' => null, 'caja_dia' => null, 'operaciones' => null]];

        $tipos = $this->tiposPermitidos(self::PERMISOS_CARTERA);
        if ($tipos) {
            [$res['cartera'], $res['graficos']['cartera_tipo'], $res['graficos']['vencimientos']] = $this->cartera($negocio, $tipos, $fecha);
        }

        $tipos = $this->tiposPermitidos(self::PERMISOS_ALMACEN);
        if ($tipos) {
            $a = $this->cifras->almacen($negocio, $tipos);
            $res['almacen'] = ['para_venta' => (int) $a->para_venta, 'para_venta_valor' => (float) $a->para_venta_valor,
                'separados' => (int) $a->separados, 'separados_saldo' => (float) $a->separados_saldo];
        }

        if ($this->permisos->tiene(self::PERMISO_CAJA)) {
            [$res['caja'], $res['graficos']['caja_dia'], $res['graficos']['operaciones']] = $this->caja($negocio, $fecha);
        }

        return $res;
    }

    /**
     * WCD-AI-003: caja del mes actual (del 1 a la fecha de trabajo) frente al mismo corte del mes anterior (del 1 al
     * mismo día, o al último si el mes es más corto), con las mismas consultas y reglas del tablero. Null sin permiso 58.
     *
     * @return array{actual: array<string, mixed>, anterior: array<string, mixed>}|null
     */
    public function comparacionMes(): ?array
    {
        if (! $this->permisos->tiene(self::PERMISO_CAJA)) {
            return null;
        }
        $negocio = (int) $this->sesion->get('negocioId');
        $fecha = $this->fechaTrabajo();
        $soloNormales = ! $this->permisos->tiene(5);
        $inicioAnterior = date('Y-m-01', (int) strtotime(substr($fecha, 0, 8).'01 -1 month'));
        $dia = min((int) substr($fecha, 8, 2), (int) date('t', (int) strtotime($inicioAnterior)));
        $finAnterior = substr($inicioAnterior, 0, 8).sprintf('%02d', $dia);

        return [
            'actual' => ['desde' => substr($fecha, 0, 8).'01', 'hasta' => $fecha] + $this->totalesCaja($this->cifras->cajaMes($negocio, substr($fecha, 0, 8).'01', $fecha, $soloNormales)),
            'anterior' => ['desde' => $inicioAnterior, 'hasta' => $finAnterior] + $this->totalesCaja($this->cifras->cajaMes($negocio, $inicioAnterior, $finAnterior, $soloNormales)),
        ];
    }

    /**
     * @param  list<stdClass>  $filas
     * @return array<string, mixed>
     */
    private function totalesCaja(array $filas): array
    {
        $t = ['ingresos' => 0.0, 'egresos' => 0.0, 'recibidos' => ['n' => 0, 'valor' => 0.0], 'renovaciones' => ['n' => 0, 'valor' => 0.0],
            'retroventas' => ['n' => 0, 'valor' => 0.0], 'ventas' => ['n' => 0, 'valor' => 0.0]];
        $grupos = [3 => ['renovaciones', 'ingresos'], 0 => ['retroventas', 'ingresos'], 1 => ['retroventas', 'ingresos'],
            4 => ['ventas', 'ingresos'], 33 => ['ventas', 'ingresos'], 21 => ['recibidos', 'egresos']];
        foreach ($filas as $fila) {
            $t['ingresos'] += (float) $fila->ingresos;
            $t['egresos'] += (float) $fila->egresos;
            if (isset($grupos[(int) $fila->operacion])) {
                [$g, $col] = $grupos[(int) $fila->operacion];
                $t[$g]['n'] += (int) $fila->cantidad;
                $t[$g]['valor'] += (float) $fila->$col;
            }
        }

        return $t;
    }

    /**
     * Totales de cartera, capital por tipo y vencimientos por semana (también las semanas sin vencimientos).
     *
     * @param  list<int>  $tipos
     * @return array{0: array<string, int|float>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function cartera(int $negocio, array $tipos, string $fecha): array
    {
        $hasta = date('Y-m-d', (int) strtotime($fecha.' +'.(self::DIAS_POR_VENCER - 1).' day'));
        $c = ['vigentes' => 0, 'capital' => 0, 'por_vencer' => 0, 'por_vencer_valor' => 0, 'vencidos' => 0, 'vencidos_valor' => 0, 'en_remate' => 0, 'dias' => self::DIAS_POR_VENCER];
        $porTipo = [];
        foreach ($this->cifras->cartera($negocio, $tipos, $fecha, $hasta) as $fila) {
            foreach (['vigentes', 'capital', 'por_vencer', 'por_vencer_valor', 'vencidos', 'vencidos_valor', 'en_remate'] as $k) {
                $c[$k] += (float) $fila->$k;
            }
            $porTipo[] = ['tipo' => self::NOMBRE_TIPO[(int) $fila->tipo], 'contratos' => (int) $fila->vigentes, 'capital' => (float) $fila->capital];
        }
        $semanas = [];
        for ($i = 0; $i < self::SEMANAS_GRAFICO; $i++) {
            $semanas[$i] = ['desde' => date('Y-m-d', (int) strtotime($fecha.' +'.($i * 7).' day')), 'cantidad' => 0, 'valor' => 0];
        }
        foreach ($this->cifras->vencimientosPorSemana($negocio, $tipos, $fecha, self::SEMANAS_GRAFICO) as $fila) {
            if (isset($semanas[(int) $fila->semana])) {
                $semanas[(int) $fila->semana]['cantidad'] = (int) $fila->cantidad;
                $semanas[(int) $fila->semana]['valor'] = (float) $fila->valor;
            }
        }

        return [$c, $porTipo, array_values($semanas)];
    }

    /**
     * Caja del día y del mes, saldo, caja por día y valor de las operaciones del mes.
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function caja(int $negocio, string $fecha): array
    {
        $desde = substr($fecha, 0, 8).'01';
        // Igual que el Informe de Caja: sin el permiso 5 solo se suman los tipos de compra de menores
        $soloNormales = ! $this->permisos->tiene(5);
        $caja = ['ingresos_hoy' => 0, 'egresos_hoy' => 0, 'ingresos_mes' => 0, 'egresos_mes' => 0, 'saldo' => 0,
            'renovaciones' => ['n' => 0, 'valor' => 0], 'retroventas' => ['n' => 0, 'valor' => 0],
            'ventas' => ['n' => 0, 'valor' => 0], 'recibidos' => ['n' => 0, 'valor' => 0],
            'abonos' => ['n' => 0, 'valor' => 0], 'compras' => ['n' => 0, 'valor' => 0]];
        // Operación de caja => [grupo del tablero, columna que suma]
        $grupos = [3 => ['renovaciones', 'ingresos'], 0 => ['retroventas', 'ingresos'], 1 => ['retroventas', 'ingresos'],
            4 => ['ventas', 'ingresos'], 33 => ['ventas', 'ingresos'], 21 => ['recibidos', 'egresos'],
            6 => ['abonos', 'ingresos'], 20 => ['compras', 'egresos']];
        foreach ($this->cifras->cajaMes($negocio, $desde, $fecha, $soloNormales) as $fila) {
            $caja['ingresos_mes'] += (float) $fila->ingresos;
            $caja['egresos_mes'] += (float) $fila->egresos;
            if ($fila->hoy === 't') {
                $caja['ingresos_hoy'] += (float) $fila->ingresos;
                $caja['egresos_hoy'] += (float) $fila->egresos;
            }
            if (isset($grupos[(int) $fila->operacion])) {
                [$g, $col] = $grupos[(int) $fila->operacion];
                $caja[$g]['n'] += (int) $fila->cantidad;
                $caja[$g]['valor'] += (float) $fila->$col;
            }
        }
        $caja['saldo'] = $this->cifras->saldoCaja($negocio, $fecha);
        $dias = [];
        for ($d = (int) strtotime($desde); $d <= (int) strtotime($fecha); $d = (int) strtotime('+1 day', $d)) {
            $dias[date('Y-m-d', $d)] = ['fecha' => date('Y-m-d', $d), 'ingresos' => 0, 'egresos' => 0];
        }
        foreach ($this->cifras->cajaPorDia($negocio, $desde, $fecha, $soloNormales) as $fila) {
            if (isset($dias[$fila->fecha])) {
                $dias[$fila->fecha]['ingresos'] = (float) $fila->ingresos;
                $dias[$fila->fecha]['egresos'] = (float) $fila->egresos;
            }
        }
        $operaciones = [
            ['nombre' => 'Contratos nuevos', 'valor' => $caja['recibidos']['valor'], 'n' => $caja['recibidos']['n']],
            ['nombre' => 'Renovaciones', 'valor' => $caja['renovaciones']['valor'], 'n' => $caja['renovaciones']['n']],
            ['nombre' => 'Retroventas', 'valor' => $caja['retroventas']['valor'], 'n' => $caja['retroventas']['n']],
            ['nombre' => 'Ventas', 'valor' => $caja['ventas']['valor'], 'n' => $caja['ventas']['n']],
            ['nombre' => 'Abonos a separado', 'valor' => $caja['abonos']['valor'], 'n' => $caja['abonos']['n']],
        ];

        return [$caja, array_values($dias), $operaciones];
    }

    /**
     * Avisos destacados: lote de remate con contratos sin decidir (permisos 29 o 38) y pendientes de
     * Mekano (permiso 131), y la plata de prórrogas entre sedes (150, WCD-FIN-008). Cada aviso: texto, detalle, url, urgente, icono.
     *
     * @param  list<array<string, mixed>>  $sedes  CuentasSedesService::avisos()
     * @return list<array<string, mixed>>
     */
    private function avisos(int $negocio, string $fecha, array $sedes): array
    {
        $avisos = [];
        if ($this->permisos->tiene(29) || $this->permisos->tiene(38)) {
            $cantidad = $this->panel->rematesSinDecision($negocio);
            if ($cantidad > 0) {
                $avisos[] = ['texto' => $cantidad.' contrato(s) en proceso de remate sin decisión',
                    'detalle' => 'Decida SÍ, NO o Aplazar en el lote de remate antes de retirar.', 'url' => base_url('retirar_vencidos'), 'urgente' => true, 'icono' => 'fa-gavel'];
            }
        }
        array_push($avisos, ...$sedes, ...($this->permisos->tiene(TrasladoArticulosService::PERMISO) ? $this->traslados->avisos($negocio) : []),
            ...($this->permisos->tiene(FaltantesInventarioService::PERMISO) ? $this->faltantes->avisos($negocio) : []));
        if ($this->permisos->tiene(131) && $this->panel->mekanoDisponible()) {
            foreach ($this->panel->recordatoriosMekano($negocio, $fecha, $this->configuracion->entero('recordatorio_mekano_dia', 25)) as $a) {
                $avisos[] = $a + ['url' => base_url('pendientes_mekano'), 'icono' => 'fa-list-check'];
            }
        }

        return $avisos;
    }

    /**
     * WCD-NOT-002: ventana al entrar si una sede le debe a otra. Con el permiso 150 ve lo de su sede; con el 152, además lo
     * de las otras. Sale una vez por sede en cada sesión; null si no hay nada que hacer (lo que solo va en camino a otra
     * sede no la abre) o si ya se mostró.
     *
     * @param  list<array<string, mixed>>  $propios  CuentasSedesService::avisos()
     * @return array{propios: list<array<string, mixed>>, otras: list<string>, opera: bool}|null
     */
    private function ventanaSedes(int $negocio, array $propios): ?array
    {
        $vistas = array_filter(explode(',', (string) $this->sesion->get('avisoSedes', '')));
        if (! $this->permisos->tiene(CuentasSedesService::PERMISO_VER) || in_array((string) $negocio, $vistas, true)) {
            return null;
        }
        $otras = [];
        if ($this->permisos->tiene(CuentasSedesService::PERMISO_REPORTE)) {
            $estados = ['PENDIENTE' => 'le debe $%s a %s', 'TRANSITO' => 'envió $%s a %s, falta confirmar', 'DIFERENCIA' => 'entregó $%s de menos a %s'];
            foreach ($this->cuentas->deudas() as $d) {
                if (! in_array($negocio, [(int) $d->debe_id, (int) $d->recibe_id], true)) {
                    $otras[] = $d->debe.' '.sprintf($estados[$d->estado], pesos((float) $d->total), $d->recibe).' (desde el '.implode('/', array_reverse(explode('-', $d->desde))).')';
                }
            }
        }
        if ($otras === [] && array_filter(array_column($propios, 'urgente')) === []) {
            return null;
        }
        $this->sesion->put('avisoSedes', implode(',', [...$vistas, $negocio]));

        return ['propios' => $propios, 'otras' => $otras, 'opera' => $this->permisos->tiene(CuentasSedesService::PERMISO_CONFIRMAR)];
    }

    /**
     * Tipos de compra (claves de $mapa) para los que el usuario tiene alguno de los permisos.
     *
     * @param  array<int, list<int>>  $mapa
     * @return list<int>
     */
    private function tiposPermitidos(array $mapa): array
    {
        $tipos = [];
        foreach ($mapa as $tipo => $permisos) {
            foreach ($permisos as $permiso) {
                if ($this->permisos->tiene($permiso)) {
                    $tipos[] = $tipo;
                    break;
                }
            }
        }

        return $tipos;
    }

    /**
     * Fecha de trabajo de la sesión (la que eligió la cajera en el calendario); si no es válida, hoy.
     */
    private function fechaTrabajo(): string
    {
        $fecha = (string) $this->sesion->get('fechaUsuario');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) && strtotime($fecha) ? $fecha : date('Y-m-d');
    }
}
