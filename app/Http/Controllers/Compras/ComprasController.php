<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Services\Imagenes\ImagenesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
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
     * AJAX compraTemporal: guarda el precontrato. Como en CodeIgniter, la condición "tipo distinto de 4" siempre
     * se cumple, así que el valor es la suma de valorArticulos y deco_tmp guarda los artículos.
     */
    public function compraTemporal(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }
        $post = $request->request;
        $valores = $post->all('valorArticulos');
        $filas = $post->get('totalFilas');
        $valor = 0;
        for ($i = 0; $i < $filas; $i++) {
            $valor += intval(str_replace(',', '', (string) ($valores[$i] ?? '')));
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
            'deco_tmp' => json_encode(['Articulos' => $request->post('articulos')]),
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
            'porcentaje' => $fila ? number_format((float) $fila->compra_sobre_tmp) : '10',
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
    public function guardar(Request $request, ImagenesService $imagenes): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return response('');
        }
        $tipoCompra = $post->get('tipo_compra');
        $url = Vista::url().$post->get('rutaCompras');
        DB::beginTransaction();
        try {
            // Como en CodeIgniter, el precontrato usado se borra aunque luego la validación devuelva un aviso
            $precontrato = $post->get('PreContratoId');
            if (isset($precontrato) && ! empty($precontrato) && $precontrato != '0') {
                $this->compras->eliminarPrecontrato(intval($precontrato), $tipoCompra);
            }
            $error = $this->validar($post->all(), $tipoCompra);
            $articulos = $error === '' ? $this->detalle($post->all(), $tipoCompra) : null;
            $valorTotal = $tipoCompra == 4 ? self::valorPesos($post->get('Valor_Articulo1')) : 0;
            if ($tipoCompra != 4 && is_array($articulos)) {
                foreach ($articulos as $articulo) {
                    $valorTotal += (int) $articulo['deco_valor'];
                }
            }
            if ($error === '' && $valorTotal <= 0) {
                $error = 'La compra debe tener al menos un artículo con valor mayor que cero.';
            }
            if ($error !== '') {
                DB::commit();
                $this->sesion->flash('error', $error);

                return Respuestas::redirigir($url);
            }
            $resultado = $this->compras->guardarCompra($this->cabecera($post->all(), $tipoCompra, $valorTotal), $articulos, $tipoCompra);
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar la compra. No se registró ningún cambio; intente de nuevo.'));

            return Respuestas::redirigir($url);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $this->guardarFotos($request, $imagenes, $resultado);
        if ($resultado !== 'Error') {
            if ($tipoCompra == 4) {
                return Respuestas::redirigir($url.'?print=contrato_vehiculo&idCompra='.$resultado);
            } elseif ($tipoCompra != 2 && $tipoCompra != 5) {
                return Respuestas::redirigir($url.'?print=contrato&idCompra='.$resultado);
            }

            return Respuestas::redirigir($url.'?print=qr&idCompra='.$resultado);
        }

        return Respuestas::redirigir($url);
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
            $this->heredarFotos($imagenes, (int) $idNegocio, (int) $origen, (int) $idCompra);
        }
    }

    /** fotos_heredar() de subida_helper: copia las fotos del contrato de origen si la compra nueva no tiene. */
    private function heredarFotos(ImagenesService $imagenes, int $negocio, int $origen, int $nueva): int
    {
        if ($negocio < 1 || $origen < 1 || $nueva < 1 || $origen === $nueva) {
            return 0;
        }
        $destino = $imagenes->carpeta($negocio, $nueva);
        if (glob($destino.'/'.$nueva.'_*.jpg')) {
            return 0;
        }
        $copiadas = 0;
        foreach (glob($imagenes->carpeta($negocio, $origen).'/'.$origen.'_*.jpg') ?: [] as $archivo) {
            if (! preg_match('/_(\d*)\.jpg$/', $archivo, $m)) {
                continue;
            }
            if (! is_dir($destino) && ! @mkdir($destino, 0777, true)) {
                Log::error("fotos_heredar: no se pudo crear {$destino}");

                return $copiadas;
            }
            if (@copy($archivo, $destino.'/'.$nueva.'_'.$m[1].'.jpg')) {
                $copiadas++;
            }
        }

        return $copiadas;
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
        $filas = (int) ($post['TotalFilas'] ?? 0);
        for ($i = 1; $i <= max(1, $filas); $i++) {
            if (self::valorPesos($post['Valor_Articulo'.$i] ?? null) < 0 || self::valorPesos($post['ValorMinimo_Articulo'.$i] ?? null) < 0) {
                return 'El valor del artículo '.$i.' no es válido: use solo pesos enteros, sin valores negativos.';
            }
        }
        if (! in_array((int) $tipoCompra, [2, 5], true)) {
            $porcentaje = str_replace(',', '.', (string) ($post['Porcentaje_Compra'] ?? ''));
            $plazo = (string) ($post['Meses_Plazo'] ?? '');
            if (! is_numeric($porcentaje) || $porcentaje < 0 || $porcentaje > 100) {
                return 'El porcentaje debe estar entre 0 y 100.';
            }
            if (! ctype_digit($plazo) || (int) $plazo > 120) {
                return 'El plazo debe ser un número de meses entre 0 y 120.';
            }
        }

        return '';
    }

    /**
     * C_GuardarCompras::detalleCompra(): artículos con valor > 0 o el vehículo.
     *
     * @param  array<string, mixed>  $post
     * @return array<int|string, mixed>|null
     */
    private function detalle(array $post, mixed $tipoCompra): ?array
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
        $filas = ($post['TotalFilas'] ?? null) == 0 ? 1 : $post['TotalFilas'];
        for ($i = 1; $i <= $filas; $i++) {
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
            $porcentaje = $campo('Porcentaje_Compra');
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

    /** C_GuardarCompras::valorPesos(): pesos enteros ("1.250.000", "1,250,000" o "1250000"); -1 si no es entero. */
    private static function valorPesos(mixed $texto): int
    {
        $texto = str_replace(['.', ',', ' '], '', trim(is_scalar($texto) ? (string) $texto : ''));
        if ($texto === '') {
            return 0;
        }

        return ctype_digit($texto) ? (int) $texto : -1;
    }
}
