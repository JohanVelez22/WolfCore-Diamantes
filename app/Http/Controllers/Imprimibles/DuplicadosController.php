<?php

namespace App\Http\Controllers\Imprimibles;

use App\Http\Controllers\Controller;
use App\Services\Imprimibles\DuplicadosService;
use App\Support\CodeIgniter\SesionCi;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Duplicados (permiso 48, lo exige el middleware): migrado de imprimibles/C_Duplicados (Proyectodiamantes 3.9.0).
 * La pantalla y sus dos consultas AJAX son solo lectura; los comprobantes y facturas POS que abren siguen en
 * CodeIgniter. Las respuestas AJAX salen como en el original (JSON con Content-Type text/html, por die()).
 */
class DuplicadosController extends Controller
{
    public function __construct(private SesionCi $sesion, private DuplicadosService $duplicados) {}

    /** GET duplicados: pantalla con las resoluciones del negocio. */
    public function index(): Response
    {
        return response()->view('imprimibles.duplicados', [
            'tittle' => 'Duplicados',
            'linkActivo' => 48,
            'sinMasScripts' => false,
            'resoluciones' => $this->duplicados->resoluciones($this->negocio()),
        ]);
    }

    /**
     * POST generar_duplicado: id de lo que hay que imprimir según operacionTipo (1–3 contratos, 4–5 comprobantes
     * de ingreso/egreso, 6 factura de venta, 7 factura de sobrecosto) y duplicadoNumero. Sin POST, respuesta vacía.
     */
    public function generar(Request $request): Response
    {
        if ($request->post() === []) {
            return response('');
        }
        $numero = $request->post('duplicadoNumero');
        $resolucion = $request->post('resolucion');
        $negocio = $this->negocio();
        $respuesta = [];
        $tipo = '2';
        switch ($request->post('operacionTipo')) {
            case '1':
                $tipo = '1';
                // sin break: el contrato normal usa el mismo código que el de mayores, con tipo 1
            case '2':
                $compra = $this->duplicados->idCompra($numero, $tipo, $negocio);
                $respuesta = ! empty($compra) ? ['tipo' => 'contrato', 'idCompra' => $compra] : ['tipo' => 'error'];
                break;
            case '3':
                $compra = $this->duplicados->idCompra($numero, '4', $negocio);
                $respuesta = ! empty($compra) ? ['tipo' => 'contrato_vehiculo', 'idCompra' => $compra] : ['tipo' => 'error'];
                break;
            case '4':
            case '5':
                $movimiento = $this->duplicados->idMovimiento($numero, $request->post('operacionTipo') == '4' ? '1' : '-1', $negocio);
                $respuesta = ! empty($movimiento) ? ['tipo' => 'movimiento', 'idMovimiento' => $movimiento] : ['tipo' => 'error'];
                break;
            case '6':
                $factura = $this->duplicados->idFactura($numero, '2', $negocio, $resolucion);
                $respuesta = ! empty($factura) ? ['tipo' => 'VENTA', 'idFactura' => $factura] : ['tipo' => 'error'];
                break;
            case '7':
                $factura = $this->duplicados->idFactura($numero, '1', $negocio, $resolucion);
                $respuesta = ! empty($factura) ? ['tipo' => 'PRORROGA', 'idFactura' => $factura] : ['tipo' => 'error'];
                break;
        }

        return response((string) json_encode($respuesta));
    }

    /**
     * POST consultar_operacion_duplicado: datos de la operación (codigo, tipo, clase, resolucion) para confirmar
     * antes de imprimir; si falta algo o no existe, un script con la alerta.
     */
    public function consultar(Request $request): Response
    {
        $respuesta = ['error' => csp_script(' error_datos();')];
        $codigo = $request->post('codigo');
        $tipo = $request->post('tipo');
        if (! empty($codigo) && ! empty($tipo)) {
            $clase = $request->post('clase');
            $negocio = $this->negocio();
            $resolucion = $request->post('resolucion');
            $datos = match (true) {
                $clase == 'compra' => $this->compra($codigo, $negocio, $tipo),
                $clase == 'retroventa' || $clase == 'venta' => $this->retiro($codigo, $negocio, $tipo, $clase, $resolucion),
                $clase == 'renovacion' => $this->renovacion($codigo, $negocio, $tipo, $clase, $resolucion),
                $clase == 'separado' => $this->operacion($this->duplicados->separado($codigo, $negocio, $tipo),
                    self::etiqueta([2 => 'SEPARADO COMPRA DIRECTA', 5 => 'SEPARADO COMPRA DIRECTA MAYOR'], $tipo, $clase)),
                $clase == 'abono' => $this->operacion($this->duplicados->abono($codigo, $negocio, $tipo),
                    self::etiqueta([2 => 'ABONO COMPRA DIRECTA', 5 => 'ABONO COMPRA DIRECTA MAYOR'], $tipo, $clase)),
                $clase == 'movimiento' => $this->movimiento($codigo, $negocio, $tipo, $clase),
                default => null,
            };
            $respuesta = $datos ?? ['error' => csp_script(' no_existe_operacion();')];
        }

        return response((string) json_encode($respuesta));
    }

    /**
     * duplicadoCompra: la última fila encontrada, con el valor actual con separador de miles.
     *
     * @return array<string, mixed>|null
     */
    private function compra(mixed $codigo, int $negocio, mixed $tipo): ?array
    {
        $datos = null;
        foreach ($this->duplicados->compras($codigo, $negocio, $tipo) as $fila) {
            $datos = [
                'operacionFecha' => $fila->compra_fechaco,
                'operacionID' => $fila->compra_id,
                'operacionValor' => number_format((float) $fila->compra_valactual),
                'operacionClase' => $fila->descripcion_compra,
                'operacionEstado' => $fila->estado_compra_id,
            ];
        }

        return $datos;
    }

    /**
     * duplicadoRetiro: tipos 1 y 2 por la factura (con resolución); los demás por el retiro (negativo = vencida).
     *
     * @return array<string, mixed>|null
     */
    private function retiro(mixed $codigo, int $negocio, mixed $tipo, mixed $clase, mixed $resolucion): ?array
    {
        $retiro = null;
        if (in_array($tipo, [1, 2])) {
            $facturaId = $this->duplicados->idFactura($codigo, $tipo, $negocio, $resolucion);
            if ($facturaId !== null) {
                $retiro = $this->duplicados->factura($facturaId);
            }
        } else {
            $retiro = $this->duplicados->retiro($codigo, $negocio, $tipo < 0 ? $tipo * -1 : $tipo);
        }

        return $this->operacion($retiro, self::etiqueta([
            1 => 'RETROVENTA', 2 => 'VENTA', 3 => 'RETROVENTA MAYOR', 4 => 'RETROVENTA VEHICULO', 5 => 'VENTA MAYOR',
            -1 => 'RETROVENTA VENCIDA', -3 => 'RETROVENTA MAYOR VENCIDA', -4 => 'RETROVENTA VEHICULO VENCIDA',
        ], $tipo, $clase));
    }

    /**
     * duplicadoRenovacion: tipo 1 por la factura (con resolución); 3 y 4 por la prórroga. Agrega key.
     *
     * @return array<string, mixed>|null
     */
    private function renovacion(mixed $codigo, int $negocio, mixed $tipo, mixed $clase, mixed $resolucion): ?array
    {
        $prorroga = null;
        if ($tipo == 1) {
            $facturaId = $this->duplicados->idFactura($codigo, $tipo, $negocio, $resolucion);
            if ($facturaId !== null) {
                $prorroga = $this->duplicados->facturaProrroga($facturaId);
            }
        } else {
            $prorroga = $this->duplicados->prorroga($codigo, $negocio, $tipo);
        }
        $datos = $this->operacion($prorroga, self::etiqueta([1 => 'PRORROGA', 3 => 'PRORROGA MAYOR', 4 => 'PRORROGA VEHICULO'], $tipo, $clase));
        if ($datos !== null) {
            $datos['key'] = $prorroga->prorroga_key ?? '';
        }

        return $datos;
    }

    /**
     * duplicadoMovimiento: 1 ingreso, 2 egreso, 3 ingreso mayor, 4 egreso mayor (5: mayor de compra directa).
     *
     * @return array<string, mixed>|null
     */
    private function movimiento(mixed $codigo, int $negocio, mixed $tipo, mixed $clase): ?array
    {
        $tipoCompra = $tipo == 5 ? $tipo : ($tipo == 1 || $tipo == 2 ? 1 : 3);
        $tipoMovimiento = $tipo == 1 || $tipo == 3 ? 1 : -1;

        return $this->operacion($this->duplicados->movimiento($codigo, $negocio, $tipoMovimiento, $tipoCompra),
            self::etiqueta([1 => 'INGRESO', 2 => 'EGRESO', 3 => 'INGRESO MAYOR', 4 => 'EGRESO MAYOR'], $tipo, $clase));
    }

    /**
     * operacionDuplicado: respuesta común a partir de una fila {fecha, id, valor, estado}; null si no existe.
     *
     * @return array{operacionFecha: mixed, operacionID: mixed, operacionValor: mixed, operacionClase: mixed, operacionEstado: mixed}|null
     */
    private function operacion(?stdClass $fila, mixed $clase): ?array
    {
        if (empty($fila)) {
            return null;
        }

        return [
            'operacionFecha' => $fila->fecha,
            'operacionID' => $fila->id,
            'operacionValor' => $fila->valor,
            'operacionClase' => $clase,
            'operacionEstado' => $fila->estado,
        ];
    }

    /**
     * Nombre de la operación según el tipo (comparado con == como el original); si no tiene, la clase recibida.
     *
     * @param  array<int, string>  $nombres
     */
    private static function etiqueta(array $nombres, mixed $tipo, mixed $defecto): mixed
    {
        foreach ($nombres as $numero => $nombre) {
            if ($tipo == $numero) {
                return $nombre;
            }
        }

        return $defecto;
    }

    private function negocio(): int
    {
        return (int) $this->sesion->get('negocioId');
    }
}
