<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnvioUnico;
use App\Http\Middleware\FechaOperacion;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Services\Compras\ContratoAltoService;
use App\Services\Compras\DescuentoRetiroService;
use App\Services\Imagenes\ImagenesService;
use App\Services\Peticiones\PeticionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\ErrorOperacion;
use App\Support\Interfaz;
use App\Support\Permisos;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\TipoPeticion;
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

    public function __construct(
        private ComprasService $compras,
        private ClientesService $clientes,
        private SesionCi $sesion,
        private ContratoAltoService $altos,
        private PeticionesService $peticiones,
        private Configuracion $configuracion,
    ) {}

    /** GET de las siete pantallas de compra (el permiso lo revisa la ruta). */
    public function pantalla(string $ruta, DescuentoRetiroService $descuentos): Response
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
            if (Interfaz::nueva()) {
                $datos += ['listaGuiada' => true, 'diasPrecontrato' => $this->configuracion->entero('precontrato_dias_visible', 8),
                    'contratoDesde' => $this->altos->desde(), 'sugeridos' => $this->altos->sugeridos($tipoCompra, (int) $this->sesion->get('negocioId')),
                    'esAdministrador' => $descuentos->esAdministrador((int) $this->sesion->get('usuarioId'))];
            }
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
            $pesos = $this->pesosPrecontrato($texto);
            $valor += $pesos;
            $completos += $pesos > 0 && $this->pesosPrecontrato($articulos[$i]['valor'] ?? '') === $pesos ? 1 : 0;
        }
        // No se guarda un precontrato con menos artículos o con otro total del que se veía (WCD-UX-015)
        if ((int) $post->get('tipoCompra') !== 4 && ($completos !== count($articulos) || $completos !== count($valores) || $completos !== (int) $post->get('totalFilas'))) {
            return response('Encontramos una diferencia en el precontrato: los artículos que llegaron no coinciden con los de la pantalla o falta algún valor. Revise los artículos antes de continuar. Su información se ha conservado.', 409);
        }
        $detalle = ['Articulos' => $request->post('articulos')];
        if ((int) $post->get('tipoCompra') === 4) {
            $vehiculo = $request->post('artVehiculo');
            $valor = $this->pesosPrecontrato($post->get('valor'));
            if (! is_array($vehiculo) || empty($vehiculo[0]) || $valor <= 0) {
                return response('Faltan los datos o el valor del vehículo. Revíselos antes de continuar. Su información se ha conservado.', 409);
            }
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

    /**
     * Pesos de un artículo del precontrato, con coma o punto de miles. Lo que no es una cifra completa vale 0 y no se guarda:
     * antes 1.200.000 quedaba en 1 (WCD-FIX-028).
     */
    private function pesosPrecontrato(mixed $texto): int
    {
        $texto = trim(is_scalar($texto) ? (string) $texto : '');

        return preg_match('/^(?:[0-9]+|[0-9]{1,3}([., ])[0-9]{3}(?:\1[0-9]{3})*)$/D', $texto) ? ComprasService::valorPesos($texto) : 0;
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
            'idCliente' => $fila?->fk_persona ?? '',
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

    /** GET precontratos_lista?tipo= (AJAX): la lista del diseño nuevo, con lo que respondió el administrador (WCD-CON-002). No existe en CodeIgniter. */
    public function listaPrecontratos(Request $request): Response
    {
        $tipo = (int) $request->query('tipo');
        $negocio = (int) $this->sesion->get('negocioId');
        $filas = $this->compras->listaPrecontratos($tipo, $negocio, $this->configuracion->entero('precontrato_dias_visible', 8));
        $pedidas = $this->peticiones->ultimasDeContratoAlto(array_column($filas, 'persona'), $tipo, $negocio);
        $aprobados = $pedidas === [] ? [] : $this->altos->aprobados($negocio, $tipo);
        foreach ($filas as &$fila) {
            $pedida = $pedidas[$fila['persona']] ?? null;
            // Por debajo del valor alto solo cuenta la petición de ese mismo valor (R-015)
            if ($pedida !== null && ! $this->altos->exigeAprobacion($tipo, $fila['valor']) && (int) (json_decode((string) $pedida->peticion_datos, true)['valor'] ?? 0) !== $fila['valor']) {
                $pedida = null;
            }
            $fila['aprobacion'] = $pedida === null ? '' : (($aprobados[$fila['persona']] ?? 0.0) >= $fila['valor'] ? 'aprobado'
                : ($pedida->peticion_estado === PeticionesService::APROBADA ? '' : $pedida->peticion_estado));
            unset($fila['persona']);
        }

        return Respuestas::json(['ok' => true, 'precontratos' => $filas]);
    }

    /** GET contrato_alto?tipo=&cedula= (AJAX): qué hay aprobado o pedido para ese cliente (WCD-FIN-015). No existe en CodeIgniter. */
    public function estadoAprobacion(Request $request): Response
    {
        $tipo = (int) $request->query('tipo');
        $negocio = (int) $this->sesion->get('negocioId');
        $cedula = is_scalar($request->query('cedula')) ? trim((string) $request->query('cedula')) : '';
        $persona = $cedula === '' ? 0 : (int) $this->compras->idCliente($cedula);
        $ultima = $persona > 0 ? $this->peticiones->ultimaDeContratoAlto($persona, $tipo, $negocio) : null;

        return Respuestas::json([
            'ok' => true,
            'aprobado' => $persona > 0 ? $this->altos->aprobado($persona, $negocio, $tipo) : 0,
            'peticion' => $ultima === null ? null : ['id' => (int) $ultima->peticion_id, 'estado' => $ultima->peticion_estado,
                'valor' => (int) (json_decode((string) $ultima->peticion_datos, true)['valor'] ?? 0), 'respuesta' => $ultima->peticion_respuesta],
        ]);
    }

    /**
     * POST contrato_alto_pedir (AJAX): el formulario del contrato y su motivo. Crea la petición y deja lo escrito como
     * precontrato, todo o nada. No guarda ningún contrato ni toma número (WCD-FIN-015).
     */
    public function pedirAprobacion(Request $request, Permisos $permisos): Response
    {
        $post = $request->request->all();
        $tipo = (int) ($post['tipo_compra'] ?? 0);
        if (array_filter(self::PERMISOS_CREAR[$tipo] ?? [], fn (int $permiso): bool => $permisos->tiene($permiso)) === []) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Su usuario no puede hacer ese tipo de contrato.']);
        }
        try {
            $id = DB::transaction(function () use ($post, $tipo): int {
                [$error, $articulos, $valor] = $this->revisar($post, $tipo);
                if ($error !== '') {
                    throw new PeticionInvalida($error);
                }
                $persona = (int) $this->cliente($post);
                $id = $this->peticiones->crear(TipoPeticion::ContratoAlto, [
                    'persona' => $persona, 'cedula' => $post['Cedula_Cliente'] ?? '', 'tipo_compra' => $tipo, 'valor' => $valor,
                    'detalle' => $tipo === 4 ? [] : $articulos, 'plazo' => $post['Meses_Plazo'] ?? '', 'porcentaje' => $post['Porcentaje_Compra'] ?? '',
                    'articulos' => $tipo === 4 ? 'Vehículo '.$articulos['vehiculo_marca'].' '.$articulos['vehiculo_placa']
                        : count($articulos).(count($articulos) === 1 ? ' artículo: ' : ' artículos: ').implode(', ', array_column($articulos, 'deco_descrip')),
                ], is_string($post['motivo'] ?? null) ? $post['motivo'] : '', (int) $this->sesion->get('usuarioId'), (string) $this->sesion->get('usuario'),
                    (int) $this->sesion->get('negocioId'), 'contratos');
                if ((int) ($post['PreContratoId'] ?? 0) > 0) {
                    $this->compras->eliminarPrecontrato((int) $post['PreContratoId'], $tipo);
                }
                $this->compras->guardarPrecontrato($this->compras->precontratoDelFormulario($post, $tipo, $persona, $valor));

                return $id;
            });
        } catch (PeticionInvalida $error) {
            return Respuestas::json(['ok' => false, 'mensaje' => $error->getMessage()]);
        } catch (QueryException $error) {
            report($error);

            return Respuestas::json(['ok' => false, 'mensaje' => ErrorOperacion::mensaje($error, 'No se pudo enviar la petición. Lo escrito sigue en la pantalla; intente de nuevo.')]);
        }
        $this->sesion->flash('ok', "Petición N.º {$id} enviada al administrador. El contrato quedó guardado en Precontratos: cuando esté aprobado, ábralo, ponga las fotos y pulse Revisar y crear contrato.");

        return Respuestas::json(['ok' => true, 'id' => $id]);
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
        // La cédula acompaña al id para no cambiar los datos de otra persona (WCD-SEC-016)
        if ($this->compras->cedulaCliente($post->get('idCliente')) !== trim((string) $post->get('cedula'))) {
            return Respuestas::json(['error' => 'El cliente no corresponde a la cédula. Vuelva a consultarlo.'], 422);
        }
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
            [$error, $articulos, $valorTotal] = $this->revisar($post->all(), $tipoCompra);
            $resultado = $error === '' ? $this->compras->guardarCompra($this->cabecera($post->all(), $tipoCompra, $valorTotal), $articulos, $tipoCompra) : 'Error';
            if ($resultado === 'Error') {
                DB::rollBack();
                EnvioUnico::liberar($request);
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
            EnvioUnico::liberar($request);
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar la compra. No se registró ningún cambio; intente de nuevo.'));
            $this->devolverCompra($post->all());

            return Respuestas::redirigir($url);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        // El contrato ya existe: un error de disco o de permisos no puede mostrarse como si no se hubiera guardado (WCD-FIX-037)
        try {
            $this->guardarFotos($request, $imagenes, $resultado);
        } catch (\Throwable $e) {
            report($e);
            $this->sesion->flash('alerta', 'swal("Falta guardar las fotos", "La compra sí quedó guardada; no la repita. No se pudieron guardar sus fotos: súbalas después desde Imágenes y avise a sistemas.", "warning")');
        }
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
        $origen = $request->request->get('compraVencida') != '' ? $request->request->get('Compra_Origen') : null;
        if (is_scalar($origen) && ctype_digit((string) $origen)) {
            $contrato = $imagenes->contratoDeOrigen((int) $idNegocio, (int) $origen, (int) $request->request->get('tipo_compra'));
            $imagenes->heredarFotos((int) $idNegocio, $contrato, (int) $idCompra);
        }
    }

    /**
     * Revisa todo el formulario antes de guardar: mensaje de error (vacío si está bien), artículos o vehículo y valor total.
     *
     * @param  array<string, mixed>  $post
     * @return array{0: string, 1: array<int|string, mixed>|null, 2: int}
     */
    private function revisar(array $post, mixed $tipoCompra): array
    {
        $error = $this->validar($post, $tipoCompra);
        $articulos = $error === '' ? $this->compras->detalle($post, $tipoCompra) : null;
        $valorTotal = $tipoCompra == 4 ? ComprasService::valorPesos($post['Valor_Articulo1'] ?? null) : 0;
        if ($tipoCompra != 4 && is_array($articulos)) {
            foreach ($articulos as $articulo) {
                $valorTotal += (int) $articulo['deco_valor'];
            }
        }
        if ($error === '' && $valorTotal <= 0) {
            $error = 'La compra debe tener al menos un artículo con valor mayor que cero.';
        }
        if ($error === '' && $tipoCompra != 4) {
            $error = ComprasService::articuloSinValor($post, $articulos);
        }
        if ($error === '' && $tipoCompra != 4) {
            $error = ComprasService::conteoDistinto($post, $valorTotal);
        }

        return [$error, $articulos, $valorTotal];
    }

    /**
     * C_GuardarCompras::validarCompra(): tipo 1–5, fecha dentro del rango, compra vencida solo directa y con su permiso, valores
     * enteros no negativos, porcentaje 0–100 y plazo 0–120.
     *
     * @param  array<string, mixed>  $post
     */
    private function validar(array $post, mixed $tipoCompra): string
    {
        if (! in_array((int) $tipoCompra, [1, 2, 3, 4, 5], true)) {
            return 'Tipo de compra no válido.';
        }
        if (($post['compraVencida'] ?? null) != '' && ! $this->puedeVencida((int) $tipoCompra)) {
            return 'Su usuario no puede registrar compras vencidas de este tipo.';
        }
        if (FechaOperacion::validar($post['Fecha_Compra'] ?? '', $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax')) === null) {
            return FechaOperacion::aviso($this->sesion);
        }
        foreach (ComprasService::filasArticulos($post) as $i) {
            if (ComprasService::valorPesos($post['Valor_Articulo'.$i] ?? null) < 0 || ComprasService::valorPesos($post['ValorMinimo_Articulo'.$i] ?? null) < 0) {
                return 'El valor del artículo '.$i.' no es válido: use solo pesos enteros, sin valores negativos.';
            }
        }
        if (! in_array((int) $tipoCompra, [2, 5], true)) {
            $porcentaje = str_replace(',', '.', (string) ($post['Porcentaje_Compra'] ?? ''));
            $plazo = (string) ($post['Meses_Plazo'] ?? '');
            if (($noPermitido = $this->compras->porcentajeNoPermitido($porcentaje)) !== '') {
                return $noPermitido;
            }
            if (! ctype_digit($plazo) || (int) $plazo > 120) {
                return 'El plazo debe ser un número de meses entre 0 y 120.';
            }
        }

        return '';
    }

    /** Compras vencidas: solo compra directa (2 y 5) y con el permiso de su pantalla (35 y 36). */
    private function puedeVencida(int $tipoCompra): bool
    {
        $permiso = [2 => 35, 5 => 36][$tipoCompra] ?? null;

        return $permiso !== null && app(Permisos::class)->tiene($permiso);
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
        // Solo las vencidas traen contrato de origen; el número automático lo pone el sistema y no el formulario (WCD-SEC-016)
        $compraOrigen = $vencida === 'true' && $campo('Compra_Origen') != '' ? $campo('Compra_Origen') : 'NULL';
        $numeroCompra = $this->sesion->get('manual') == 'f'
            ? $this->compras->numeroContrato((int) $tipoCompra, $this->sesion->get('negocioId')) : $campo('Numero_Compra');
        if (in_array($tipoCompra, [2, 5], false)) {
            $idPersona = $this->sesion->get('negocioPer');
            $plazo = 0;
            $porcentaje = 0;
            $estado = 3;
        } else {
            $idPersona = $this->cliente($post);
            $plazo = $campo('Meses_Plazo');
            $porcentaje = str_replace(',', '.', (string) $campo('Porcentaje_Compra'));
            $estado = 1;
        }

        return [
            ComprasService::numero($idPersona), ComprasService::numero($this->sesion->get('negocioId')),
            ComprasService::numero($this->sesion->get('usuarioId')), ComprasService::numero($campo('Avaluador_Articulo')),
            ComprasService::numero($numeroCompra), ComprasService::numero($campo('tipo_compra')),
            ComprasService::fecha($campo('Fecha_Compra')), ComprasService::numero($plazo),
            ComprasService::numero($valorTotal, false), ComprasService::numero($porcentaje, false),
            $observacion, $descripcionCaja, ComprasService::numero($estado), ComprasService::numero($compraOrigen),
            $vencida, ComprasService::numero($valorVenta, false),
        ];
    }

    /**
     * Crea el cliente del contrato o actualiza sus datos con lo escrito en el formulario; devuelve su id.
     *
     * @param  array<string, mixed>  $post
     */
    private function cliente(array $post): mixed
    {
        $campo = fn (string $nombre): mixed => $post[$nombre] ?? null;
        $cedula = $campo('Cedula_Cliente');

        return $this->compras->guardarClienteContrato($campo('idCliente'), [
            'persona_cedula' => $cedula,
            'persona_nombre' => strtoupper((string) $campo('Nombres_Cliente')),
            'persona_apellido' => strtoupper((string) $campo('Apellidos_Cliente')),
            'fk_ciudad' => $campo('Municipio_Cliente'),
            'persona_direccion' => strtoupper(empty($campo('Direccion_Cliente')) ? '' : (string) $campo('Direccion_Cliente')),
            'persona_telefono' => empty($campo('Telefono_Cliente')) ? '' : $campo('Telefono_Cliente'),
            'persona_email' => empty($campo('Email_Cliente')) ? '' : $campo('Email_Cliente'),
            'documento_tipo' => strpos((string) $cedula, '-') ? '2' : '1',
        ]);
    }
}
