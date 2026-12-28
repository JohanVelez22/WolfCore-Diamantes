<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Services\Compras\ModificacionRechazada;
use App\Services\Compras\ModificarComprasService;
use App\Services\Peticiones\PeticionesService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Permisos;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\Revision;
use App\Support\Peticiones\TipoPeticion;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Operaciones › Modificar: pantallas (43–47), consulta AJAX de la compra, guardar la modificación (actualizar_compras,
 * dipei.fn_compra_modificar) y Corregir datos sin valores (modificar_compras_datos, corregir_datos_compra). Migrado de
 * compras/C_ModificarCompras y compras/C_GuardarCompras::modificarCompras (Proyectodiamantes 3.9.0).
 */
class ModificarComprasController extends Controller
{
    /**
     * Pantallas: ruta => [título, tipo, color, permiso, vista, con grupos, con consultas de clientes].
     *
     * @var array<string, array{0: string, 1: int, 2: string, 3: int, 4: string, 5: bool, 6: bool}>
     */
    private const PANTALLAS = [
        'modificar_compras' => ['Modificar Compras', 1, 'primary', 43, 'compras.modificar.vigentes', true, true],
        'modificar_compras_mayores' => ['Modificar Compras Mayores', 3, 'info', 44, 'compras.modificar.vigentes', true, true],
        'modificar_compras_vehiculos' => ['Modificar Compras Vehículo', 4, 'primary-dark', 45, 'compras.modificar.vigentes', false, true],
        'modificar_compras_almacen' => ['Modificar Compras Almacén', 2, 'primary', 46, 'compras.modificar.almacen', true, false],
        'modificar_compras_almacen_mayores' => ['Modificar Compras Almacén Mayores', 5, 'info', 47, 'compras.modificar.almacen', true, false],
    ];

    /** Permiso de Modificar de cada tipo de compra (Corregir datos). */
    private const PERMISO_TIPO = [1 => 43, 3 => 44, 4 => 45, 2 => 46, 5 => 47];

    /** Pantalla a la que vuelve la modificación según el tipo. */
    private const RUTA_TIPO = [1 => 'modificar_compras', 2 => 'modificar_compras_almacen', 3 => 'modificar_compras_mayores', 4 => 'modificar_compras_vehiculos', 5 => 'modificar_compras_almacen_mayores'];

    public function __construct(private SesionCi $sesion, private ModificarComprasService $modificar, private ComprasService $compras) {}

    public function pantalla(string $ruta, ClientesService $clientes): Response
    {
        [$titulo, $tipoCompra, $color, $permiso, $vista, $conGrupos, $consultasClientes] = self::PANTALLAS[$ruta];
        $datos = ['tittle' => $titulo, 'estados' => $clientes->estados(), 'ciudades' => $clientes->ciudades()];
        if ($conGrupos) {
            $datos['grupos'] = $this->compras->grupos();
        }
        $datos['avaluador'] = $this->compras->avaluadores();
        $datos['modificarCompras'] = true;
        if ($consultasClientes) {
            $datos['consultasClientes'] = true;
        }

        return response()->view($vista, $datos + ['cardColor' => $color, 'tipo_compra' => $tipoCompra, 'linkActivo' => $permiso, 'sinMasScripts' => false]);
    }

    /** AJAX compras/C_ModificarCompras/consultarCompras (POST compra, tipo): datos de la compra a modificar o {error}. */
    public function consultar(Request $request): Response
    {
        $post = $request->request;
        if (empty($post->all()['compra'] ?? null) || empty($post->all()['tipo'] ?? null)) {
            $respuesta = ['error' => csp_script(' contrato_no_enviado();')];
        } elseif (! $this->puedeConsultar($post->get('tipo'))) {
            return Respuestas::denegar($request, 'dashboard');
        } else {
            $fila = $this->modificar->compra($post->get('compra'), $this->sesion->get('negocioId'), $post->get('tipo'));
            $respuesta = $fila ? [
                'avaluador_id' => $fila->avaluador_id,
                'id_persona' => $fila->persona_id,
                'cedula' => $fila->persona_cedula,
                'nombres' => $fila->persona_nombre,
                'apellidos' => $fila->persona_apellido,
                'telefono' => $fila->persona_telefono,
                'direccion' => $fila->persona_direccion,
                'email' => $fila->persona_email,
                'estado' => $fila->estado_id,
                'ciudad' => $fila->ciudad_id,
                'porcentaje' => $fila->compra_sobre * 100,
                'fecha' => $fila->compra_fechaco,
                'plazo' => intval($fila->compra_plazo),
                'valor' => $fila->compra_valactual,
                'venta' => $fila->compra_valsal,
                'valorMinVentaAdmin' => number_format((float) $fila->valor_min_venta_admin),
                'abonos' => number_format(intval($fila->compra_valabon)),
                'renovaciones' => number_format(intval($fila->compra_valpro)),
                'observaciones' => $fila->compra_obser,
                'tipo_compra_id' => $fila->tipo_compra_id,
                'estado_compra_id' => $fila->estado_compra_id,
                'compra_id' => $fila->compra_id,
            ] : ['error' => csp_script(' contrato_no_encontrado();')];
        }

        return response((string) json_encode($respuesta), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * POST actualizar_compras: cliente (contratos) y dipei.fn_compra_modificar con los artículos nuevos y los inactivados,
     * todo o nada (WCD-FIX-038: antes el cliente cambiaba aunque la modificación se rechazara), y el valor mínimo del administrador con su
     * evento. Contratos van a imprimir el contrato; compra directa vuelve con "Compra modificada.".
     */
    public function guardar(Request $request): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return response('');
        }
        if ($this->enRevision($request)) {
            return $this->enviarARevision($request);
        }
        $cantidadDetalles = $post->get('cantidadDetalles');
        $inactivar = $cantidadDetalles > 0 ? implode(',', self::articulosMarcados($post->all())) : '';
        $idCompra = $post->get('idCompra');
        $tipoCompra = $post->get('tipo_compra');
        // El permiso y las reglas son los del tipo guardado, no los del tipo que envía el formulario (WCD-SEC-016)
        if ($this->modificar->tipo($idCompra, $this->sesion->get('negocioId')) !== (int) $tipoCompra) {
            $this->sesion->flash('error', 'La compra no es del tipo de esta pantalla. No se registró ningún cambio.');

            return Respuestas::redirigir(self::RUTA_TIPO[(int) $tipoCompra] ?? 'dashboard');
        }
        $valorTotal = str_replace(['.', ','], '', (string) $post->get('Valor_Compra'));
        $articulos = $cantidadDetalles > 0 ? $this->compras->detalle($post->all(), $tipoCompra) : null;
        try {
            if (in_array((int) $tipoCompra, [1, 3, 4], true)
                && ($noPermitido = $this->compras->porcentajeNoPermitido(str_replace(',', '.', (string) $post->get('Porcentaje_Compra')), $idCompra)) !== '') {
                throw new ModificacionRechazada($noPermitido);
            }
            if ($cantidadDetalles > 0 && $tipoCompra != 4) {
                self::exigirValoresValidos($post->all());
            }
            $resultado = DB::transaction(fn (): int|string => $this->modificar->modificar(
                $this->cabecera($post->all(), $tipoCompra, $valorTotal, $inactivar), $articulos, $tipoCompra, $idCompra));
        } catch (ModificacionRechazada $error) {
            $resultado = 'Error';
            $rechazo = $error->getMessage();
        } catch (QueryException $error) {
            report($error);
            $resultado = 'Error';
            $motivo = $error;
        }
        $valorMinimo = intval(str_replace(',', '', (string) $post->get('valorMinimo')));
        $actual = $resultado !== 'Error' ? $this->modificar->valorMinimoAdmin($idCompra) : null;
        if ($actual && $valorMinimo != 0 && $valorMinimo != intval($actual->valor_admin)) {
            $this->modificar->cambiarValorMinimoAdmin($idCompra, $valorMinimo, [
                'fk_usuario' => $this->sesion->get('usuarioId'),
                'fk_negocio' => $this->sesion->get('negocioId'),
                'evento_tabla' => 'deco',
                'evento_key' => $actual->deco_id,
                'evento_descripcion' => json_encode(['Actualiza deco_valor_min_admin' => [[
                    'Observacion' => $post->get('Observacion_Modifiacion'),
                    'deco_id' => $actual->deco_id,
                    'compra_id' => $idCompra,
                    'tipo_compra' => $tipoCompra,
                    'valor_antiguo' => intval($actual->valor_admin) > 0 ? $actual->valor_admin : '0',
                    'valor_nuevo' => $valorMinimo,
                ]]]),
            ]);
        }
        $url = self::RUTA_TIPO[(int) $tipoCompra] ?? null;
        if ($resultado == 'Error') {
            $defecto = 'No se pudo modificar la compra. No se registró ningún cambio.';
            $this->sesion->flash('error', $rechazo ?? (isset($motivo) ? ErrorOperacion::mensaje($motivo, $defecto) : $defecto));
        } else {
            if ($tipoCompra == 4) {
                return Respuestas::redirigir('contrato_vehiculo?idCompra='.$resultado);
            } elseif ($tipoCompra != 2 && $tipoCompra != 5) {
                return Respuestas::redirigir('contrato?idCompra='.$resultado);
            }
            $this->sesion->flash('ok', 'Compra modificada.');
        }

        return Respuestas::redirigir((string) $url);
    }

    /**
     * Consecutivos de los artículos marcados. Se toman de los campos que llegaron y no de contar hasta cantidadDetalles:
     * si antes se quitó uno del medio (1, 3), el 3 no se leía y el valor cambiaba sin el artículo (WCD-FIX-015).
     *
     * @param  array<string, mixed>  $post
     * @return list<int>
     */
    private static function articulosMarcados(array $post): array
    {
        $marcados = [];
        foreach ($post as $campo => $detalle) {
            if (preg_match('/^inactivarDetalles[0-9]{1,4}$/D', (string) $campo) && is_string($detalle) && ctype_digit($detalle) && $detalle > 0) {
                $marcados[(int) $detalle] = (int) $detalle;
            }
        }
        sort($marcados);

        return $marcados;
    }

    /**
     * @param  array<string, mixed>  $post
     *
     * @throws ModificacionRechazada
     */
    private static function exigirValoresValidos(array $post): void
    {
        foreach (ComprasService::filasArticulos($post, 'Valor') as $i) {
            if (ComprasService::valorPesos($post['Valor_Articulo'.$i]) < 0) {
                throw new ModificacionRechazada('El valor del artículo '.$i.' no es válido: use solo pesos enteros, sin valores negativos. No se registró ningún cambio.');
            }
        }
    }

    /** POST modificar_compras_datos (AJAX): datos que se pueden corregir sin tocar valores. */
    public function datosCorreccion(Request $request, Permisos $permisos): Response
    {
        $tipo = (int) $request->request->get('tipo');
        $c = $this->corregible($request, $permisos, $tipo);
        if ($c instanceof Response) {
            return $c;
        }
        if (is_string($c)) {
            return Respuestas::json(['ok' => false, 'mensaje' => $c]);
        }
        $esContrato = in_array($tipo, [1, 3, 4], true);
        $avaluador = $this->modificar->avaluadorActual($c->fk_avaluador);

        return Respuestas::json([
            'ok' => true,
            'compra' => [
                'id' => (int) $c->compra_id, 'numero' => (int) $c->compra_compra, 'tipo' => $tipo, 'estado' => $c->estado,
                'avaluador' => (int) $c->fk_avaluador, 'observacion' => (string) $c->compra_obser,
                'avaluadorNombre' => $avaluador ? (string) $avaluador->nombre : '',
                'avaluadorActivo' => $avaluador ? ModificarComprasService::verdadero($avaluador->activo) : false,
                'tieneFacturas' => ModificarComprasService::verdadero($c->tiene_facturas),
            ],
            'cliente' => $esContrato ? [
                'cedula' => $c->persona_cedula, 'nombre' => trim($c->persona_nombre.' '.$c->persona_apellido), 'telefono' => $c->persona_telefono,
                'direccion' => $c->persona_direccion, 'email' => $c->persona_email, 'ciudad' => (int) $c->fk_ciudad, 'departamento' => (int) $c->fk_departamento,
            ] : null,
            'articulos' => $tipo === 4 ? [] : $this->modificar->articulos($c->compra_id),
            'vehiculo' => $tipo === 4 ? $this->modificar->vehiculo($c->compra_id) : null,
            'contrato' => $tipo === 4 ? Vista::url('contrato_vehiculo?idCompra='.(int) $c->compra_id)
                : ($esContrato ? Vista::url('contrato?idCompra='.(int) $c->compra_id) : null),
        ]);
    }

    /** POST corregir_datos_compra (AJAX): corrige avaluador, observación, contacto, artículos o vehículo con su motivo. */
    public function corregir(Request $request, Permisos $permisos): Response
    {
        $post = $request->request;
        $tipo = (int) $post->get('tipo');
        $c = $this->corregible($request, $permisos, $tipo);
        if ($c instanceof Response) {
            return $c;
        }
        if (is_string($c)) {
            return Respuestas::json(['ok' => false, 'mensaje' => $c]);
        }
        $todo = $post->all();
        $negocio = (int) $this->sesion->get('negocioId');
        $texto = fn (string $campo, int $largo): string => mb_substr(mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', self::cadena($todo[$campo] ?? null))), 'UTF-8'), 0, $largo);
        $motivo = $texto('motivo', 200);
        if (mb_strlen($motivo) < 10) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Escriba el motivo de la corrección (mínimo 10 caracteres).']);
        }
        $avaluador = (int) ($todo['avaluador'] ?? 0);
        if ($avaluador !== (int) $c->fk_avaluador && ! $this->modificar->avaluadorValido($avaluador, $negocio)) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Elija un avaluador activo del punto.']);
        }
        $cliente = null;
        if (in_array($tipo, [1, 3, 4], true)) {
            $telefono = (string) preg_replace('/[^0-9+ ]/', '', self::cadena($todo['telefono'] ?? null));
            $email = trim(self::cadena($todo['email'] ?? null));
            $ciudad = (int) ($todo['ciudad'] ?? 0);
            if (strlen(trim($telefono)) < 7) {
                return Respuestas::json(['ok' => false, 'mensaje' => 'El teléfono debe tener al menos 7 dígitos.']);
            }
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return Respuestas::json(['ok' => false, 'mensaje' => 'El email no es válido.']);
            }
            if ($ciudad !== (int) $c->fk_ciudad && ! $this->modificar->ciudadValida($ciudad)) {
                return Respuestas::json(['ok' => false, 'mensaje' => 'Elija la ciudad.']);
            }
            $cliente = ['persona_telefono' => mb_substr(trim($telefono), 0, 20), 'persona_direccion' => $texto('direccion', 80),
                'persona_email' => mb_substr($email, 0, 50), 'fk_ciudad' => $ciudad];
        }
        $articulos = [];
        foreach ((array) ($todo['descrip'] ?? []) as $id => $descripcion) {
            $peso = str_replace(',', '.', trim(self::cadena($todo['peso'][$id] ?? '')));
            $pesoOro = str_replace(',', '.', trim(self::cadena($todo['pesoOro'][$id] ?? '')));
            foreach ([$peso, $pesoOro] as $valor) {
                if ($valor !== '' && (! is_numeric($valor) || (float) $valor < 0 || (float) $valor > 100000)) {
                    return Respuestas::json(['ok' => false, 'mensaje' => 'Revise los pesos (número mayor o igual a cero).']);
                }
            }
            $descripcion = mb_substr(mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', self::cadena($descripcion))), 'UTF-8'), 0, 250);
            if ($descripcion === '') {
                return Respuestas::json(['ok' => false, 'mensaje' => 'La descripción del artículo no puede quedar vacía.']);
            }
            $articulos[(int) $id] = ['descrip' => $descripcion, 'subgrupo' => (int) ($todo['subgrupo'][$id] ?? 0),
                'peso' => $peso === '' ? null : $peso, 'peso_oro' => $pesoOro === '' ? null : $pesoOro];
        }
        $vehiculo = null;
        if ($tipo === 4) {
            $vehiculo = [];
            foreach (ModificarComprasService::CAMPOS_VEHICULO as $campo) {
                $vehiculo[$campo] = $texto($campo, $campo === 'vehiculo_observacion' ? 250 : 60);
            }
            if ($vehiculo['vehiculo_placa'] === '') {
                return Respuestas::json(['ok' => false, 'mensaje' => 'La placa no puede quedar vacía.']);
            }
        }

        return Respuestas::json($this->modificar->corregir($c, [
            'avaluador' => $avaluador, 'observacion' => $texto('observacion', 250), 'cliente' => $cliente, 'articulos' => $articulos,
            'vehiculo' => $vehiculo, 'motivo' => $motivo, 'usuario' => (int) $this->sesion->get('usuarioId'), 'negocio' => $negocio,
        ]));
    }

    /** Compra del tipo que el usuario puede modificar y en estado corregible, el motivo de por qué no, o la respuesta de acceso. */
    private function corregible(Request $request, Permisos $permisos, int $tipo): stdClass|string|Response
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
        if (! isset(self::PERMISO_TIPO[$tipo])) {
            return 'Tipo de compra no válido.';
        }
        if (! $permisos->tiene(self::PERMISO_TIPO[$tipo])) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $numero = $request->request->get('compra');
        if (! ctype_digit(self::cadena($numero))) {
            return 'Escriba el número de la compra.';
        }
        $c = $this->modificar->compraCorregible($this->sesion->get('negocioId'), $numero, $tipo);
        if (! $c) {
            return 'No existe una compra activa con ese número.';
        }
        if (! in_array((int) $c->fk_estado_compra, ModificarComprasService::ESTADOS_CORREGIBLES, true)) {
            return 'La compra está '.trim((string) $c->estado).': sus datos ya no se corrigen.';
        }

        return $c;
    }

    /**
     * C_GuardarCompras::cabeceraModificar(): crea o actualiza el cliente (contratos) y arma los 12 parámetros de
     * dipei.fn_compra_modificar. Compra directa: cliente = persona del negocio.
     *
     * @param  array<string, mixed>  $post
     * @return list<?string>
     */
    private function cabecera(array $post, mixed $tipoCompra, string $valorTotal, string $inactivar): array
    {
        $campo = fn (string $nombre): mixed => $post[$nombre] ?? null;
        $plazo = empty($campo('Meses_Plazo')) ? 0 : strtoupper((string) $campo('Meses_Plazo'));
        $porcentaje = empty($campo('Porcentaje_Compra')) ? 0 : str_replace(',', '.', strtoupper((string) $campo('Porcentaje_Compra')));
        if (in_array($tipoCompra, [2, 5], false)) {
            $idPersona = $this->sesion->get('negocioPer');
        } else {
            $cedula = $campo('Cedula_Cliente');
            $idPersona = $this->compras->guardarClienteContrato($campo('idCliente'), [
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

        return [
            ComprasService::numero($campo('idCompra')), ComprasService::numero($this->sesion->get('negocioId')),
            ComprasService::numero($this->sesion->get('usuarioId')), ComprasService::numero($campo('Avaluador_Articulo')),
            ComprasService::fecha($campo('Fecha_Compra')), ComprasService::numero($plazo),
            ComprasService::numero($valorTotal, false), ComprasService::numero($porcentaje, false),
            (string) $campo('Observacion_Modifiacion'), null, ComprasService::numero($idPersona, false), $inactivar,
        ];
    }

    /** El permiso de Modificar del tipo o, donde existe, el modo revisión: la respuesta trae los datos del cliente. */
    private function puedeConsultar(mixed $tipo): bool
    {
        $permiso = self::PERMISO_TIPO[(int) $tipo] ?? null;

        return $permiso !== null && (app(Permisos::class)->tiene($permiso) || (isset(Revision::PANTALLAS[$permiso]) && Revision::disponible()));
    }

    /**
     * Modo revisión (WCD-REQ-003): sin el permiso del tipo de compra, en el diseño nuevo y con la bandeja prendida. Se revisa
     * el permiso del tipo (no solo cualquiera de 43-47) para que nadie aplique directo lo que abrió en revisión.
     */
    private function enRevision(Request $request): bool
    {
        $permiso = self::PERMISO_TIPO[(int) $request->request->get('tipo_compra')] ?? null;

        return Revision::activa($request) || ($permiso !== null && Revision::disponible() && ! app(Permisos::class)->tiene($permiso));
    }

    /**
     * En revisión solo se pide lo que la bandeja sabe aplicar: el porcentaje de un contrato (tipo 1) o el valor mínimo de
     * venta de una compra de almacén (tipo 2). La pantalla bloquea los demás campos.
     */
    private function enviarARevision(Request $request): Response
    {
        $post = $request->request;
        $tipo = (int) $post->get('tipo_compra');
        $ruta = $tipo === 2 ? 'modificar_compras_almacen' : 'modificar_compras';
        $numero = ConsultaCi::fila('SELECT compra_compra FROM dipei.compra WHERE compra_id = ? AND fk_negocio = ?',
            [(int) $post->get('idCompra'), (int) $this->sesion->get('negocioId')])?->compra_compra;
        if ($numero === null || ! in_array($tipo, [1, 2], true)) {
            $this->sesion->flash('error', 'Esta modificación no se puede enviar a revisión.');

            return Respuestas::redirigir($ruta);
        }
        [$peticion, $entrada] = $tipo === 1
            ? [TipoPeticion::PorcentajeContrato, ['numero' => (string) $numero, 'tipo_compra' => 1, 'porcentaje' => (string) $post->get('Porcentaje_Compra')]]
            : [TipoPeticion::ValorMinimo, ['numero' => (string) $numero, 'tipo_compra' => 2, 'valor' => (string) $post->get('valorMinimo')]];
        try {
            $id = app(PeticionesService::class)->crear($peticion, $entrada, (string) $post->get('Observacion_Modifiacion'),
                (int) $this->sesion->get('usuarioId'), (string) $this->sesion->get('usuario'), (int) $this->sesion->get('negocioId'), $ruta);
        } catch (PeticionInvalida $error) {
            $this->sesion->flash('error', $error->getMessage());

            return Respuestas::redirigir($ruta);
        }
        $this->sesion->flash('ok', "Enviado a revisión (petición N.º {$id}). Un administrador la aprobará o la rechazará y le llegará el aviso en la campana.");

        return Respuestas::redirigir($ruta);
    }

    private static function cadena(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
