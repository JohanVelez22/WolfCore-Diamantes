<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\AcumuladoUsuarioService;
use App\Services\Informes\CajaDiarioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Informes › Caja (Operaciones Diarias, permiso 58; lo exigen los middleware de la ruta).
 *
 * Migrado de C_Informes::informeCajaDiario (formulario, ruta operaciones_diarias) y
 * C_InformesCaja::informeCaja (resultado, ruta informe_caja) de Proyectodiamantes 3.9.0.
 */
class CajaDiarioController extends Controller
{
    /**
     * Informes con saldo inicial y final (POST cajaDiaria): título, columna de la vista (cajaDiario),
     * saldo final a fechaHasta (finalHasta) o a fechaDesde, y fecha del reporte en rango o sola.
     *
     * @var array<string, array{titulo: string, cajaDiario: int, finalHasta: bool, rango: bool}>
     */
    private const INFORMES_CON_SALDO = [
        'detallada' => ['titulo' => 'Caja Diario Detallado', 'cajaDiario' => 1, 'finalHasta' => false, 'rango' => false],
        'acumulado' => ['titulo' => 'Caja Diario Acumulado', 'cajaDiario' => 2, 'finalHasta' => true, 'rango' => true],
        'acumuladoFechas' => ['titulo' => 'Caja Diario Acumulado por Fechas', 'cajaDiario' => 3, 'finalHasta' => true, 'rango' => true],
        'detalladoGramo' => ['titulo' => 'Detallado por Gramo', 'cajaDiario' => 4, 'finalHasta' => false, 'rango' => true],
    ];

    /**
     * Informes por operación (POST operacionTipo): sufijo del título y hoja de impresión.
     *
     * @var array<int, array{titulo: string, hoja: string, orientacion: string}>
     */
    private const INFORMES_POR_OPERACION = [
        1 => ['titulo' => 'Renovaciones', 'hoja' => 'letter', 'orientacion' => 'portrait'],
        2 => ['titulo' => 'Retroventas', 'hoja' => 'legal', 'orientacion' => 'portrait'],
        3 => ['titulo' => 'Ventas', 'hoja' => 'letter', 'orientacion' => 'portrait'],
        4 => ['titulo' => 'Recibidos', 'hoja' => 'letter', 'orientacion' => 'landscape'],
        5 => ['titulo' => 'Ingresos', 'hoja' => 'legal', 'orientacion' => 'landscape'],
        6 => ['titulo' => 'Egresos', 'hoja' => 'legal', 'orientacion' => 'landscape'],
    ];

    public function __construct(private CajaDiarioService $caja, private SesionCi $sesion, private Permisos $permisos) {}

    public function formulario(): Response
    {
        return response()->view('informes.caja.formulario', [
            'tittle' => 'Caja Diario',
            'linkActivo' => 58,
            'sinMasScripts' => false,
        ]);
    }

    public function informe(Request $request): Response
    {
        $cajaDiaria = $request->request->get('cajaDiaria');
        $fechaDesde = $request->request->get('fechaDesde');
        // form_validation: cajaDiaria y fechaDesde obligatorios (sin datos POST también vuelve)
        if (! $this->presente($cajaDiaria) || ! $this->presente($fechaDesde)) {
            return Respuestas::refrescar(base_url('operaciones_diarias'));
        }
        // El tipo Mayor (5) solo con el permiso 5; si no, Menor (1)
        $informeTipo = ($request->request->get('tipoInforme') === '5' && $this->permisos->tiene(5)) ? '5' : '1';
        $negocioId = (int) $this->sesion->get('negocioId');
        $operacionTipo = $this->postOpcional($request, 'operacionTipo');
        $fechaHasta = $this->postOpcional($request, 'fechaHasta');

        $informe = $this->buscarOpcion(self::INFORMES_CON_SALDO, $cajaDiaria);
        $operacion = $cajaDiaria == 'cajaOperaciones' ? $this->buscarOpcion(self::INFORMES_POR_OPERACION, $operacionTipo) : null;
        $valido = $informe !== null || $operacion !== null;
        if (! $valido || ! $this->fechasValidas($fechaDesde, $fechaHasta)) {
            $this->sesion->flash('error', $valido ? 'Las fechas del informe no son válidas.' : 'Elija un tipo de informe válido.');

            return Respuestas::refrescar(base_url('operaciones_diarias'));
        }

        if ($informe !== null) {
            $vista = 'informes.caja.diario';
            [$datosCaja, $datosReporte] = $this->informeConSaldos($cajaDiaria, $informe, $negocioId, $informeTipo, $fechaDesde, $fechaHasta);
            $titulo = $informe['titulo'];
        } else {
            $vista = 'informes.caja.operaciones';
            $datosCaja = $this->datosPorOperacion($operacionTipo, $negocioId, $informeTipo, $fechaDesde, $fechaHasta);
            $titulo = 'Caja Diario por Operaciones - '.$operacion['titulo'];
            $datosReporte = [
                'fechaReporte' => $fechaDesde.' al '.$fechaHasta,
                'operacionTipo' => $operacionTipo,
                'tamañoHoja' => $operacion['hoja'],
                'orientacionHoja' => $operacion['orientacion'],
            ];
        }

        return response()->view($vista, [
            'tittle' => $titulo.($informeTipo === '5' ? ' Mayor' : ''),
            'conDatatables' => true,
            'datosCaja' => $datosCaja,
            'informeTipo' => $informeTipo,
            'datosReporte' => $datosReporte,
            'linkActivo' => 58,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * Movimientos y datos del reporte de un informe con saldos.
     *
     * @param  array{titulo: string, cajaDiario: int, finalHasta: bool, rango: bool}  $informe
     * @return array{0: list<\stdClass>, 1: array<string, mixed>}
     */
    private function informeConSaldos(string $cajaDiaria, array $informe, int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $saldoInicial = $this->caja->saldoInicial($negocioId, $desde);
        $saldoFinal = $this->caja->saldoFinal($negocioId, $informe['finalHasta'] ? $hasta : $desde);
        $datosCaja = match ($cajaDiaria) {
            'detallada' => $this->caja->cajaDetallado($negocioId, $informeTipo, $desde),
            'acumulado' => $this->caja->cajaAcumulado($negocioId, $informeTipo, $desde, $hasta),
            'acumuladoFechas' => $this->caja->cajaAcumuladoFechas($negocioId, $informeTipo, $desde, $hasta),
            default => $this->caja->detalladoGramo($negocioId, $informeTipo, $desde, $hasta),
        };

        return [$datosCaja, [
            'fechaReporte' => $informe['rango'] ? $desde.' al '.$hasta : $desde,
            'saldoInicial' => $saldoInicial,
            'saldoFinal' => $saldoFinal,
            'cajaDiario' => $informe['cajaDiario'],
            'tamañoHoja' => 'letter',
            'orientacionHoja' => 'portrait',
        ]];
    }

    /**
     * Filas del informe por operación: 1 renovaciones, 2 retroventas, 3 ventas, 4 recibidos, 5 ingresos, 6 egresos.
     *
     * @return list<\stdClass>
     */
    private function datosPorOperacion(mixed $operacionTipo, int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        return match (true) {
            $operacionTipo == 1 => $this->caja->renovaciones($negocioId, $informeTipo, $desde, $hasta),
            $operacionTipo == 2 => $this->caja->retroventas($negocioId, $informeTipo, $desde, $hasta),
            $operacionTipo == 3 => $this->caja->ventas($negocioId, $informeTipo, $desde, $hasta),
            $operacionTipo == 4 => $this->caja->recibidos($negocioId, $informeTipo, $desde, $hasta),
            default => $this->caja->movimientos($negocioId, $informeTipo, $operacionTipo == 5 ? 1 : -1, $desde, $hasta),
        };
    }

    /**
     * Valor POST del campo o '' si no viene o está vacío (empty() de PHP, como CodeIgniter).
     */
    private function postOpcional(Request $request, string $campo): mixed
    {
        $valor = $request->request->all()[$campo] ?? null;

        return ! empty($valor) ? $valor : '';
    }

    /**
     * Configuración de la opción cuyo código es igual (==) al valor recibido, o null.
     *
     * @template T of array
     *
     * @param  array<int|string, T>  $opciones
     * @return T|null
     */
    private function buscarOpcion(array $opciones, mixed $valor): ?array
    {
        if (is_array($valor)) {
            return null;
        }
        foreach ($opciones as $codigo => $opcion) {
            if ($valor == $codigo) {
                return $opcion;
            }
        }

        return null;
    }

    /**
     * Regla "required" de form_validation: un texto no vacío tras recortar.
     */
    private function presente(mixed $valor): bool
    {
        return is_string($valor) && trim($valor) !== '';
    }

    /**
     * fechas_validas() de CodeIgniter: cada fecha vacía o aceptada por fecha_sql().
     */
    private function fechasValidas(mixed ...$fechas): bool
    {
        foreach ($fechas as $fecha) {
            if ($fecha === null || trim((string) $fecha) === '') {
                continue;
            }
            try {
                AcumuladoUsuarioService::fechaSql((string) $fecha);
            } catch (InvalidArgumentException) {
                return false;
            }
        }

        return true;
    }
}
