<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Services\Imagenes\ImagenesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Contratos (WCD-FEAT-042): compras/C_Compras (formularios de contrato y compra directa, precontratos) y
 * compras/C_GuardarCompras::guardarCompras, crearPersonaPreContrato y actualizarDatosCliente de
 * Proyectodiamantes 3.9.0. Ficha: docs/modulos/4-contratos.md.
 */
class ComprasController extends Controller
{
    /**
     * Pantallas: ruta => [título, tipo de compra, color, permiso, vista, con precontratos].
     *
     * @var array<string, array{0: string, 1: int, 2: string, 3: int, 4: string, 5: bool}>
     */
    private const PANTALLAS = [
        'compras' => ['Compras Vigentes', 1, 'primary', 3, 'compras.ingresos.vigentes', true],
        'compras_mayores' => ['Compras Vigentes Mayores', 3, 'info', 4, 'compras.ingresos.vigentes', true],
        'compras_vehiculos' => ['Compras Vigentes Vehículos', 4, 'primary-dark', 5, 'compras.ingresos.vigentes', true],
        'compras_almacen' => ['Compras Almacén', 2, 'primary', 6, 'compras.ingresos.almacen', false],
        'compras_almacen_mayores' => ['Compras Almacén Mayores', 5, 'info', 7, 'compras.ingresos.almacen', false],
        'vencidas_compras_almacen' => ['Compras Vencidas Almacén', 2, 'primary', 35, 'compras.vencidos.vencidas_almacen', false],
        'vencidas_compras_almacen_mayores' => ['Compras Vencidas Almacén Mayores', 5, 'info', 36, 'compras.vencidos.vencidas_almacen', false],
    ];

    /** Permisos que dejan crear cada tipo de compra: el de su pantalla y, en compra directa, el de vencidas (WCD-SEC-011). */
    private const PERMISOS_CREAR = [1 => [3], 2 => [6, 35], 3 => [4], 4 => [5], 5 => [7, 36]];

    public function __construct(private ComprasService $compras, private ClientesService $clientes, private SesionCi $sesion) {}

    /** GET de las siete pantallas de compra (el permiso lo revisa la ruta). */
    public function pantalla(string $ruta): Response
    {
        [$titulo, $tipoCompra, $color, $permiso, $vista, $conPrecontratos] = self::PANTALLAS[$ruta];
        $numeroCompra = $this->sesion->get('manual') == 'f' ? $this->compras->numeroContrato($tipoCompra, $this->sesion->get('negocioId')) : null;
        $datos = [
            'tittle' => $titulo,
            'estados' => $this->clientes->estados(),
            'ciudades' => $this->clientes->ciudades(),
            'grupos' => $this->compras->grupos(),
            'avaluador' => $this->compras->avaluadores(),
        ];
        if ($conPrecontratos) {
            $datos['listaPreContratos'] = $this->compras->precontratos($tipoCompra);
        }

        return response()->view($vista, $datos + [
            'numeroCompra' => $numeroCompra,
            'tipo_compra' => $tipoCompra,
            'cardColor' => $color,
            'rutaCompras' => $ruta,
            'linkActivo' => $permiso,
            'consultasClientes' => true,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * AJAX compraTemporal: guarda el precontrato con la suma de valorArticulos y sus artículos o, si es un vehículo, con
     * su valor y sus datos (WCD-FIX-009: CodeIgniter los perdía porque su condición "tipo distinto de 4" siempre se cumple).
     */
    public function compraTemporal(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }
        $post = $request->request;
        $valores = $post->all('valorArticulos');
        $articulos = (array) $request->post('articulos');
        $valor = 0;
        $completos = 0;
        foreach ($valores as $i => $texto) {
            $pesos = intval(str_replace(',', '', (string) $texto));
            $valor += $pesos;
            $completos += $pesos > 0 && intval(str_replace(',', '', (string) ($articulos[$i]['valor'] ?? ''))) === $pesos ? 1 : 0;
        }
        // No se guarda un precontrato con menos artículos o con otro total del que se veía (WCD-UX-015)
        if ((int) $post->get('tipoCompra') !== 4 && ($completos !== count($articulos) || $completos !== count($valores) || $completos !== (int) $post->get('totalFilas'))) {
            return response('Encontramos una diferencia en el precontrato: los artículos que llegaron no coinciden con los de la pantalla o falta algún valor. Revise los artículos antes de continuar. Su información se ha conservado.', 409);
        }
        $detalle = ['Articulos' => $request->post('articulos')];
        $vehiculo = $request->post('artVehiculo');
        if ((int) $post->get('tipoCompra') === 4 && is_array($vehiculo)) {
            $valor = max(0, ComprasService::valorPesos($post->get('valor')));
            $detalle = ['Vehiculo' => $vehiculo];
        }
        $this->compras->guardarPrecontrato([
            'fk_negocio' => $this->sesion->get('negocioId'),
            'fk_usuario' => $this->sesion->get('usuarioId'),
            'fk_avaluador' => $post->get('avaluador'),
            'fk_persona' => $post->get('idCliente'),
            'compra_fechaco' => $post->get('fechaContrato'),
            'compra_plazo' => $post->get('plazo'),
            'compra_valactual' => $valor,
            'compra_obser' => $post->get('observacion'),
            'fk_tipo_compra' => $post->get('tipoCompra'),
            'deco_tmp' => json_encode($detalle),
            'compra_sobre_tmp' => $post->get('porcentaje'),
        ]);

        return response('');
    }

    /** AJAX listarPreContrato: datos del precontrato elegido (o los valores por defecto). */
    public function listarPrecontrato(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }
        $idTemporal = $request->post('compraTmpId') != '' ? $request->post('compraTmpId') : 0;
        $fila = null;
        foreach ($this->compras->datosPrecontrato($request->post('tipoCompra'), $idTemporal) as $fila) {
            // La última fila es la que vale, como en el foreach de CodeIgniter
        }

        return response((string) json_encode([
            'cedula' => $fila?->persona_cedula ?? '',
            'telefono' => $fila?->persona_telefono ?? '',
            'nombres' => $fila?->persona_nombre ?? '',
            'apellidos' => $fila?->persona_apellido ?? '',
            'direccion' => $fila?->persona_direccion ?? '',
            'email' => $fila?->persona_email ?? '',
            'ciudad' => $fila?->fk_ciudad ?? '',
            'estado' => $fila?->fk_estado ?? '',
            'articulos' => $fila?->deco_tmp ?? '',
            'plazo' => $fila?->compra_plazo ?? '4',
            'porcentaje' => $fila ? (string) round((float) $fila->compra_sobre_tmp, 2) : '10',
            'valor' => $fila ? number_format((float) $fila->compra_valactual) : '',
            'avaluador' => $fila?->fk_avaluador ?? '',
            'observacn' => $fila?->compra_obser ?? '',
        ]));
    }

    /** AJAX listadoPreContratos: precontratos del tipo en el negocio. */
    public function listadoPrecontratos(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }

        return response((string) json_encode($this->compras->precontratos($request->post('tipoCompra'))));
    }

    /** AJAX eliminarPreContrato: {resultado: 'true'} salvo con el id "0". */
    public function eliminarPrecontrato(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }
        $idTemporal = $request->post('preContratoEliminar');
        if ($idTemporal != '0' || $idTemporal != 0) {
            $this->compras->eliminarPrecontrato($idTemporal, $request->post('tipoCompra'));

            return response((string) json_encode(['resultado' => 'true']));
        }

        return response((string) json_encode(['resultado' => 'false']));
    }

    /** AJAX crearPersonaPreContrato: crea el cliente del precontrato y responde su id. */
    public function crearPersona(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }
        $post = $request->request;

        return response((string) $this->compras->crearCliente([
            'persona_cedula' => $post->get('cedula'),
            'persona_nombre' => strtoupper((string) $post->get('nombres')),
            'persona_apellido' => strtoupper((string) $post->get('apellidos')),
            'fk_ciudad' => $post->get('idCiudad'),
            'persona_direccion' => strtoupper((string) $post->get('direccion')),
            'persona_telefono' => $post->get('telefono'),
            'persona_email' => $post->get('email'),
            'documento_tipo' => '1',
        ]));
    }

    /** AJAX actualizarDatosCliente: {respuesta: 'ok'}. */
    public function actualizarCliente(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }
        $post = $request->request;
        $this->compras->actualizarCliente($post->get('idCliente'), [
            'fk_ciudad' => $post->get('idCiudad'),
            'persona_nombre' => $post->get('nombre'),
            'persona_apellido' => $post->get('apellido'),
            'persona_direccion' => $post->get('direccion'),
            'persona_telefono' => $post->get('telefono'),
            'persona_email' => $post->get('email'),
        ]);

        return response((string) json_encode(['respuesta' => 'ok']));
    }

    /**
     * POST guardar_compras: cliente, dipei.fn_compra_nueva, artículos o vehículo y fotos (foto_1..3), en una
     * transacción; las fotos se guardan después de confirmarla. Vuelve a la pantalla de origen (rutaCompras) con
     * ?print=contrato | contrato_vehiculo | qr&idCompra=.
     */
    public function guardar(Request $request, ImagenesService $imagenes, Permisos $permisos): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return response('');
        }
        $tipoCompra = $post->get('tipo_compra');
        $necesarios = self::PERMISOS_CREAR[(int) $tipoCompra] ?? null;
        if ($necesarios !== null && array_filter($necesarios, fn (int $permiso): bool => $permisos->tiene($permiso)) === []) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $url = Vista::url().$post->get('rutaCompras');
        DB::beginTransaction();
        try {
            $error = $this->validar($post->all(), $tipoCompra);
            $articulos = $error === '' ? $this->compras->detalle($post->all(), $tipoCompra) : null;
            $valorTotal = $tipoCompra == 4 ? ComprasService::valorPesos($post->get('Valor_Articulo1')) : 0;
            if ($tipoCompra != 4 && is_array($articulos)) {
                foreach ($articulos as $articulo) {
                    $valorTotal += (int) $articulo['deco_valor'];
                }
            }
            if ($error === '' && $valorTotal <= 0) {
                $error = 'La compra debe tener al menos un artículo con valor mayor que cero.';
            }
            if ($error === '' && $tipoCompra != 4) {
                $error = ComprasService::articuloSinValor($post->all(), $articulos);
            }
            if ($error === '' && $tipoCompra != 4) {
                $error = ComprasService::conteoDistinto($post->all(), $valorTotal);
            }
            $resultado = $error === '' ? $this->compras->guardarCompra($this->cabecera($post->all(), $tipoCompra, $valorTotal), $articulos, $tipoCompra) : 'Error';
            if ($resultado === 'Error') {
                DB::rollBack();
                $error = $error !== '' ? $error : 'Encontramos una diferencia en el contrato: la suma de los artículos no coincide con el valor total. No se guardó la compra. Revise los artículos antes de continuar. Su información se ha conservado.';
                Log::error('Compra no guardada. Usuario '.(int) $this->sesion->get('usuarioId').', negocio '.(int) $this->sesion->get('negocioId').', tipo '.(int) $tipoCompra.': '.$error);
                $this->sesion->flash('error', $error);
                $this->devolverCompra($post->all());

                return Respuestas::redirigir($url);
            }
            // El precontrato usado se borra solo si el contrato quedó guardado (WCD-FIX-009)
            $precontrato = $post->get('PreContratoId');
            if (! empty($precontrato)) {
                $this->compras->eliminarPrecontrato(intval($precontrato), $tipoCompra);
            }
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar la compra. No se registró ningún cambio; intente de nuevo.'));
            $this->devolverCompra($post->all());

            return Respuestas::redirigir($url);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $this->guardarFotos($request, $imagenes, $resultado);
        if ($tipoCompra == 4) {
            return Respuestas::redirigir($url.'?print=contrato_vehiculo&idCompra='.$resultado);
        } elseif ($tipoCompra != 2 && $tipoCompra != 5) {
            return Respuestas::redirigir($url.'?print=contrato&idCompra='.$resultado);
        }

        return Respuestas::redirigir($url.'?print=qr&idCompra='.$resultado);
    }

    /**
     * Deja lo escrito para que la pantalla lo vuelva a mostrar (restaurarCompraDevuelta en compras/script). Las fotos se
     * eligen otra vez (WCD-UX-015).
     *
     * @param  array<string, mixed>  $post
     */
    private function devolverCompra(array $post): void
    {
        $this->sesion->flash('compra_devuelta', array_filter($post, fn (mixed $valor, string $campo): bool => is_string($valor)
            && strlen($valor) <= 2000 && $campo !== csrf_nombre(), ARRAY_FILTER_USE_BOTH));
    }

    /** Fotos foto_1..3 de la compra ya confirmada y, si viene de otro contrato, las de ese contrato (fotos_heredar). */
    private function guardarFotos(Request $request, ImagenesService $imagenes, int|string $idCompra): void
    {
        $idNegocio = $this->sesion->get('negocioId');
        $carpeta = $imagenes->carpeta($idNegocio, $idCompra);
        if (! file_exists($carpeta)) {
            mkdir($carpeta, 0777, true);
            chmod($carpeta, 0777);
        }
        for ($i = 1; $i <= 3; $i++) {
            $archivo = $request->file("foto_{$i}");
            if (! $archivo instanceof UploadedFile || $archivo->getClientOriginalName() === '') {
                continue;
            }
            $nombre = ($i === 1) ? "{$idCompra}_.jpg" : "{$idCompra}_".($i - 1).'.jpg';
            $motivo = '';
            if (! ImagenesService::imagenValida($archivo->getPathname(), $archivo->getError(), $motivo, ! $archivo->isValid())) {
                Log::error("Foto_{$i} rechazada para la compra {$idCompra}: {$motivo}.");
                $this->sesion->flash('alerta', 'swal("¡Error!", "No se pudo subir una de las imágenes.", "info")');

                continue;
            }
            try {
                $archivo->move($carpeta, $nombre);
            } catch (FileException) {
                Log::error("Error al mover foto_{$i} con move_uploaded_file().");
                $this->sesion->flash('alerta', 'swal("¡Error!", "No se pudo subir una de las imágenes.", "info")');
            }
        }
        $origen = $request->request->get('Compra_Origen');
        if (is_scalar($origen) && ctype_digit((string) $origen)) {
            $imagenes->heredarFotos((int) $idNegocio, (int) $origen, (int) $idCompra);
        }
    }

    /**
     * C_GuardarCompras::validarCompra(): tipo 1–5, fecha dentro del rango (salvo contratos vencidos), valores
     * enteros no negativos, porcentaje 0–100 y plazo 0–120.
     *
     * @param  array<string, mixed>  $post
     */
    private function validar(array $post, mixed $tipoCompra): string
    {
        if (! in_array((int) $tipoCompra, [1, 2, 3, 4, 5], true)) {
            return 'Tipo de compra no válido.';
        }
        if (($post['compraVencida'] ?? null) == '' && FechaOperacion::validar($post['Fecha_Compra'] ?? '', $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax')) === null) {
            return 'La fecha de la operación no es válida o está fuera de su rango de trabajo ('
                .$this->sesion->get('fechaMin', '').' a '.$this->sesion->get('fechaMax', '').').';
        }
        foreach (ComprasService::filasArticulos($post) as $i) {
            if (ComprasService::valorPesos($post['Valor_Articulo'.$i] ?? null) < 0 || ComprasService::valorPesos($post['ValorMinimo_Articulo'.$i] ?? null) < 0) {
                return 'El valor del artículo '.$i.' no es válido: use solo pesos enteros, sin valores negativos.';
            }
        }
        if (! in_array((int) $tipoCompra, [2, 5], true)) {
            $porcentaje = str_replace(',', '.', (string) ($post['Porcentaje_Compra'] ?? ''));
            $plazo = (string) ($post['Meses_Plazo'] ?? '');
            if (! is_numeric($porcentaje) || $porcentaje < 0 || $porcentaje > 100) {
                return 'El porcentaje debe estar entre 0 y 100.';
            }
            if (($noCabe = $this->compras->porcentajeQueNoCabe($porcentaje)) !== '') {
                return $noCabe;
            }
            if (! ctype_digit($plazo) || (int) $plazo > 120) {
                return 'El plazo debe ser un número de meses entre 0 y 120.';
            }
        }

        return '';
    }

    /**
     * C_GuardarCompras::cabeceraCompra(): crea o actualiza el cliente (contratos) y arma los 16 parámetros de
     * dipei.fn_compra_nueva en su orden. Compra directa: cliente = persona del negocio, plazo y porcentaje 0,
     * estado 3 PARA VENTA; contrato: estado 1 VIGENTE.
     *
     * @param  array<string, mixed>  $post
     * @return list<?string>
     */
    private function cabecera(array $post, mixed $tipoCompra, int $valorTotal): array
    {
        $campo = fn (string $nombre): mixed => $post[$nombre] ?? null;
        $descripcionCaja = $campo('Linea_Vehiculo') != '' ? strtoupper((string) $campo('Linea_Vehiculo')) : strtoupper((string) $campo('Subgrupo_Articulo1'));
        $valorVenta = '0.00';
        if ($campo('Venta_Compra') != '') {
            $valorVenta = str_replace(['.', ','], '', (string) $campo('Venta_Compra'));
        }
        $observacion = empty($campo('Observacion_Compra')) ? null : strtoupper((string) $campo('Observacion_Compra'));
        $vencida = $campo('compraVencida') != '' ? 'true' : 'false';
        $compraOrigen = $campo('Compra_Origen') != '' ? $campo('Compra_Origen') : 'NULL';
        if (in_array($tipoCompra, [2, 5], false)) {
            $idPersona = $this->sesion->get('negocioPer');
            $plazo = 0;
            $porcentaje = 0;
            $estado = 3;
        } else {
            $idPersona = empty($campo('idCliente')) ? 0 : $campo('idCliente');
            $cedula = $campo('Cedula_Cliente');
            $datosPersona = [
                'persona_cedula' => $cedula,
                'persona_nombre' => strtoupper((string) $campo('Nombres_Cliente')),
                'persona_apellido' => strtoupper((string) $campo('Apellidos_Cliente')),
                'fk_ciudad' => $campo('Municipio_Cliente'),
                'persona_direccion' => strtoupper(empty($campo('Direccion_Cliente')) ? '' : (string) $campo('Direccion_Cliente')),
                'persona_telefono' => empty($campo('Telefono_Cliente')) ? '' : $campo('Telefono_Cliente'),
                'persona_email' => empty($campo('Email_Cliente')) ? '' : $campo('Email_Cliente'),
                'documento_tipo' => strpos((string) $cedula, '-') ? '2' : '1',
            ];
            if (isset($idPersona) && ! empty($idPersona) && $idPersona > 0) {
                $this->compras->actualizarCliente($idPersona, $datosPersona);
            } else {
                $idPersona = $this->compras->idCliente($cedula);
                if ($idPersona == null) {
                    $idPersona = $this->compras->crearCliente($datosPersona);
                } else {
                    $this->compras->actualizarCliente($idPersona, $datosPersona);
                }
            }
            $plazo = $campo('Meses_Plazo');
            $porcentaje = str_replace(',', '.', (string) $campo('Porcentaje_Compra'));
            $estado = 1;
        }

        return [
            ComprasService::numero($idPersona), ComprasService::numero($this->sesion->get('negocioId')),
            ComprasService::numero($this->sesion->get('usuarioId')), ComprasService::numero($campo('Avaluador_Articulo')),
            ComprasService::numero($campo('Numero_Compra')), ComprasService::numero($campo('tipo_compra')),
            ComprasService::fecha($campo('Fecha_Compra')), ComprasService::numero($plazo),
            ComprasService::numero($valorTotal, false), ComprasService::numero($porcentaje, false),
            $observacion, $descripcionCaja, ComprasService::numero($estado), ComprasService::numero($compraOrigen),
            $vencida, ComprasService::numero($valorVenta, false),
        ];
    }
}
