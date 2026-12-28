<?php

namespace App\Services\Peticiones;

use App\Services\Anular\AnularService;
use App\Services\Avisos\AvisosService;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\BajaService;
use App\Services\Compras\ComprasService;
use App\Services\Compras\ContratoAltoService;
use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\DescuentoRetiroService;
use App\Services\Compras\ModificarComprasService;
use App\Services\Imprimibles\DuplicadosService;
use App\Services\Movimientos\CierreCajaService;
use App\Support\ErrorOperacion;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\TipoPeticion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use stdClass;

/**
 * Bandeja de peticiones (WCD-REQ-001): un usuario pide un cambio que su rol no le deja hacer y un administrador lo
 * aprueba o lo rechaza. Al aprobar, el cambio se aplica solo, en nombre del administrador, con la misma función de la
 * pantalla de origen (anular: dipei.fn_movimiento_inactivar; valor mínimo y clientes: la actualización y el evento de
 * Modificar compras y Actualizar clientes). El evento dice quién pidió y quién aprobó. La petición guarda la fecha y
 * hora en que se pidió y en que se resolvió, y quién la resolvió. Nada se aplica si los datos cambiaron desde que se
 * pidió (otra persona ya lo hizo, el movimiento ya no está activo...): la petición queda "fallida" con el motivo.
 */
class PeticionesService
{
    public const PENDIENTE = 'pendiente';

    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    public const FALLIDA = 'fallida';

    /** Clases de movimiento de Anular: tipo => [nombre, movimiento_tipo, fk_tipo_compra]. */
    public const MOVIMIENTOS = [
        1 => ['INGRESO', 1, 1], 2 => ['EGRESO', -1, 1], 3 => ['EGRESO MAYOR', 1, 3], 4 => ['INGRESO MAYOR', -1, 3],
    ];

    /** Tipos de compra de Modificar compras (los que tienen artículos con valor mínimo). */
    public const TIPOS_COMPRA = [1 => 'Contrato', 2 => 'Compra directa', 3 => 'Contrato mayor', 5 => 'Compra directa mayor'];

    /** Tipos de contrato (con porcentaje) de Modificar compras. */
    public const TIPOS_CONTRATO = [1 => 'Contrato', 3 => 'Contrato mayor', 4 => 'Contrato de vehículo'];

    /** Campos del cliente que se pueden pedir cambiar => columna de dipei.persona. */
    public const CAMPOS_CLIENTE = [
        'telefono' => 'persona_telefono', 'direccion' => 'persona_direccion', 'email' => 'persona_email',
        'nombre' => 'persona_nombre', 'apellido' => 'persona_apellido', 'ciudad' => 'ciudad_id',
    ];

    private const LARGO = 300;

    public function __construct(
        private ModificarComprasService $compras,
        private DuplicadosService $consultas,
        private ClientesService $clientes,
        private AnularService $anular,
        private AvisosService $avisos,
        private ComprasService $contratos,
        private DescuentoRetiroService $descuentos,
        private ContratoAltoService $altos,
        private BajaService $bajas,
        private CierreCajaService $cierres,
        private DescuentoGraciaService $gracia,
    ) {}

    private function tabla(): string
    {
        return (string) config('wolfcore.peticiones.tabla', 'dipei.peticion');
    }

    /**
     * Revisa lo pedido contra la base y arma los datos que se guardan y el resumen que lee el administrador.
     *
     * @param  array<string, mixed>  $entrada
     * @return array{datos: array<string, mixed>, resumen: string}
     *
     * @throws PeticionInvalida
     */
    public function preparar(TipoPeticion $tipo, array $entrada, int $negocio): array
    {
        return match ($tipo) {
            TipoPeticion::ValorMinimo => $this->prepararValorMinimo($entrada, $negocio),
            TipoPeticion::PorcentajeContrato => $this->prepararPorcentaje($entrada, $negocio),
            TipoPeticion::AnularMovimiento => $this->prepararMovimiento($entrada, $negocio),
            TipoPeticion::AnularOperacion => $this->prepararOperacion($entrada),
            TipoPeticion::ActualizarCliente => $this->prepararCliente($entrada),
            TipoPeticion::DescuentoRetiro => $this->prepararDescuento($entrada, $negocio),
            TipoPeticion::DescuentoGracia => $this->prepararGracia($entrada, $negocio),
            TipoPeticion::ContratoAlto => $this->prepararContratoAlto($entrada, $negocio),
            // Las crea la base: el disparador del cierre de caja y dipei.fn_baja_solicitar
            TipoPeticion::DiferenciaCaja, TipoPeticion::BajaArticulo => throw new PeticionInvalida('Esa solicitud se hace desde su pantalla.'),
        };
    }

    /**
     * Guarda una petición pendiente y avisa a gerencia (si los avisos están prendidos). Devuelve su número.
     *
     * @param  array<string, mixed>  $entrada
     *
     * @throws PeticionInvalida
     */
    public function crear(TipoPeticion $tipo, array $entrada, string $motivo, int $usuario, string $nombreUsuario, int $negocio, ?string $origen = null): int
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 10) {
            throw new PeticionInvalida('Escriba el motivo de la petición (mínimo 10 caracteres).');
        }
        $preparada = $this->preparar($tipo, $entrada, $negocio);
        $id = (int) DB::table($this->tabla())->insertGetId([
            'fk_negocio' => $negocio,
            'fk_usuario_solicita' => $usuario,
            'peticion_tipo' => $tipo->value,
            'peticion_datos' => json_encode($preparada['datos'], JSON_UNESCAPED_UNICODE),
            'peticion_resumen' => mb_substr($preparada['resumen'], 0, self::LARGO),
            'peticion_motivo' => mb_substr($motivo, 0, self::LARGO),
            'peticion_estado' => self::PENDIENTE,
            'peticion_fecha' => self::ahora(),
        ] + ($origen !== null ? ['peticion_origen' => mb_substr($origen, 0, 60)] : []), 'peticion_id');
        $this->avisar("📝 Nueva petición N.º {$id}\n{$tipo->titulo()}\nPide: {$nombreUsuario}\n{$preparada['resumen']}\nRevísela en WolfCore › Peticiones.");

        return $id;
    }

    /**
     * Peticiones del negocio (las pendientes primero, luego las más recientes), con el nombre de quien pidió y de quien resolvió.
     *
     * @return list<stdClass>
     */
    public function delNegocio(int $negocio, int $limite = 100): array
    {
        return $this->consulta()->where('p.fk_negocio', $negocio)
            ->orderByRaw("CASE WHEN p.peticion_estado = 'pendiente' THEN 0 ELSE 1 END")
            ->orderByDesc('p.peticion_id')->limit($limite)->get()->all();
    }

    /**
     * Peticiones que hizo el usuario, las más recientes primero.
     *
     * @return list<stdClass>
     */
    public function delUsuario(int $usuario, int $limite = 50): array
    {
        return $this->consulta()->where('p.fk_usuario_solicita', $usuario)->orderByDesc('p.peticion_id')->limit($limite)->get()->all();
    }

    /**
     * Peticiones del usuario ya resueltas que todavía no ha visto (para la campana de notificaciones).
     *
     * @return list<stdClass>
     */
    public function resueltasSinVer(int $usuario, int $limite = 5): array
    {
        return $this->consulta()->where('p.fk_usuario_solicita', $usuario)->where('p.peticion_estado', '<>', self::PENDIENTE)
            ->where('p.peticion_visto', false)->orderByDesc('p.peticion_id')->limit($limite)->get()->all();
    }

    /** @return list<stdClass> */
    public function pendientesDelNegocio(int $negocio, int $limite = 5): array
    {
        return $this->consulta()->where('p.fk_negocio', $negocio)->where('p.peticion_estado', self::PENDIENTE)
            ->orderBy('p.peticion_id')->limit($limite)->get()->all();
    }

    /** La última petición de descuento de un contrato, en cualquier estado (WCD-FIN-014); null si nunca se pidió. */
    public function ultimaDeDescuento(int $compra, int $negocio): ?stdClass
    {
        return DB::table($this->tabla())->where('fk_negocio', $negocio)->where('peticion_tipo', TipoPeticion::DescuentoRetiro->value)
            ->where('peticion_datos', 'like', '{"compra_id":'.$compra.',%')->orderByDesc('peticion_id')->first();
    }

    /** La última petición de descuento por días de gracia de un contrato (WCD-FIN-019); null si nunca se pidió. */
    public function ultimaDeGracia(int $compra, int $negocio): ?stdClass
    {
        return DB::table($this->tabla())->where('fk_negocio', $negocio)->where('peticion_tipo', TipoPeticion::DescuentoGracia->value)
            ->where('peticion_datos', 'like', '{"compra_id":'.$compra.',%')->orderByDesc('peticion_id')->first();
    }

    /** La última petición de contrato de valor alto de un cliente, en cualquier estado (WCD-FIN-015); null si nunca se pidió. */
    public function ultimaDeContratoAlto(int $persona, int $tipoCompra, int $negocio): ?stdClass
    {
        return DB::table($this->tabla())->where('fk_negocio', $negocio)->where('peticion_tipo', TipoPeticion::ContratoAlto->value)
            ->where('peticion_datos', 'like', '{"persona_id":'.$persona.',"tipo_compra":'.$tipoCompra.',%')->orderByDesc('peticion_id')->first();
    }

    /**
     * La última petición de contrato de valor alto de cada cliente, en una sola consulta (lista de precontratos).
     *
     * @param  list<int>  $personas
     * @return array<int, stdClass> por persona_id
     */
    public function ultimasDeContratoAlto(array $personas, int $tipoCompra, int $negocio): array
    {
        if ($personas === []) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($personas), '?'));

        return DB::table($this->tabla())->where('fk_negocio', $negocio)->where('peticion_tipo', TipoPeticion::ContratoAlto->value)
            ->whereRaw("peticion_datos::jsonb ->> 'tipo_compra' = ? AND (peticion_datos::jsonb ->> 'persona_id')::integer IN ($marcas)", [(string) $tipoCompra, ...$personas])
            ->orderBy('peticion_id')->selectRaw("*, (peticion_datos::jsonb ->> 'persona_id')::integer AS persona_id")->get()->keyBy('persona_id')->all();
    }

    /**
     * Diferencias de caja por aprobar en otras sedes del administrador (R-006: también se decide desde la oficina).
     *
     * @param  list<int>  $sedes
     * @return list<stdClass>
     */
    public function diferenciasDeOtrasSedes(array $sedes, int $negocio): array
    {
        $sedes = array_values(array_diff($sedes, [$negocio]));
        if ($sedes === []) {
            return [];
        }
        $negocios = str_contains($this->tabla(), '.') ? 'dipei.negocio' : 'negocio';

        return $this->consulta()->leftJoin($negocios.' as n', 'n.negocio_id', '=', 'p.fk_negocio')->addSelect('n.negocio_globus as sede')
            ->where('p.peticion_tipo', TipoPeticion::DiferenciaCaja->value)->where('p.peticion_estado', self::PENDIENTE)->whereIn('p.fk_negocio', $sedes)
            ->orderBy('p.peticion_id')->get()->all();
    }

    public function enRevision(int $usuario): int
    {
        return DB::table($this->tabla())->where('fk_usuario_solicita', $usuario)->where('peticion_estado', self::PENDIENTE)->count();
    }

    /** El usuario abrió sus peticiones: las resueltas dejan de salir en la campana. */
    public function marcarVistas(int $usuario): void
    {
        DB::table($this->tabla())->where('fk_usuario_solicita', $usuario)->where('peticion_estado', '<>', self::PENDIENTE)
            ->where('peticion_visto', false)->update(['peticion_visto' => true]);
    }

    public function pendientes(int $negocio): int
    {
        return DB::table($this->tabla())->where('fk_negocio', $negocio)->where('peticion_estado', self::PENDIENTE)->count();
    }

    /**
     * Aprueba la petición y aplica el cambio en nombre del administrador. Devuelve el estado final y el mensaje.
     *
     * @param  array{id: int, usuario: string, negocio: int, fechaMin: string, fechaMax: string, sedes?: list<int>}  $admin
     * @param  string  $dias  días de gracia que da el administrador, solo en los descuentos con ese motivo
     * @return array{estado: string, mensaje: string}
     *
     * @throws PeticionInvalida si falta un dato del administrador: la petición sigue pendiente
     */
    public function aprobar(int $id, array $admin, string $nota = '', string $dias = ''): array
    {
        $peticion = $this->buscar($id, $admin);
        $admin['negocio'] = (int) $peticion->fk_negocio;
        $tipo = TipoPeticion::from((string) $peticion->peticion_tipo);
        if ((int) $peticion->fk_usuario_solicita === $admin['id']) {
            if (! $tipo->admitePropia()) {
                throw new PeticionInvalida('No puede aprobar una petición suya: debe hacerlo otro administrador.');
            }
            if (mb_strlen(trim($nota)) < 10) {
                throw new PeticionInvalida('Escriba por qué aprueba su propia petición (mínimo 10 caracteres).');
            }
        }
        $datos = (json_decode((string) $peticion->peticion_datos, true) ?: []) + ['dias' => $dias];
        $observacion = mb_substr("Petición N.º {$id} de {$peticion->solicita_usuario}, aprobada por {$admin['usuario']}: {$peticion->peticion_motivo}", 0, 250);
        try {
            $resultado = DB::transaction(function () use ($id, $tipo, $datos, $admin, $observacion, $nota): array {
                $this->bloquearPendiente($id);
                $resultado = $this->aplicar($tipo, $datos, $admin, $observacion, $id);
                if ($resultado['ok']) {
                    $this->resolver($id, self::APROBADA, $admin['id'], $nota, $resultado['mensaje']);
                }

                return $resultado;
            });
        } catch (QueryException $error) {
            report($error);
            $resultado = ['ok' => false, 'mensaje' => ErrorOperacion::mensaje($error, 'La base no aceptó el cambio. No se registró nada.')];
        }
        if (! $resultado['ok']) {
            $this->resolver($id, self::FALLIDA, $admin['id'], $nota, $resultado['mensaje']);
        }
        $estado = $resultado['ok'] ? self::APROBADA : self::FALLIDA;
        Log::channel('avisos')->info('peticion', ['id' => $id, 'estado' => $estado, 'admin' => $admin['id']]);
        // Lo aplicado ya llega a gerencia por su evento (con la observación de la petición); aquí solo se avisa la falla
        if (! $resultado['ok']) {
            $this->avisar("⚠️ Petición N.º {$id} aprobada pero no aplicada\n{$tipo->titulo()}\nPidió: {$peticion->solicita_usuario} · Aprobó: {$admin['usuario']}\n{$resultado['mensaje']}");
        }

        return ['estado' => $estado, 'mensaje' => $resultado['mensaje']];
    }

    /**
     * Rechaza la petición con su motivo; no cambia nada más. La excepción es la diferencia de caja (R-006): el cierre se
     * reabre con ese motivo para volver a contar.
     *
     * @param  array{id: int, usuario: string, negocio: int, sedes?: list<int>}  $admin
     */
    public function rechazar(int $id, array $admin, string $respuesta): string
    {
        $respuesta = trim($respuesta);
        if (mb_strlen($respuesta) < 5) {
            throw new PeticionInvalida('Escriba por qué rechaza la petición.');
        }
        $peticion = $this->buscar($id, $admin);
        $esDiferencia = $peticion->peticion_tipo === TipoPeticion::DiferenciaCaja->value;
        $resultado = $esDiferencia ? 'El cierre se reabrió para volver a contar.' : 'Sin cambios.';
        DB::transaction(function () use ($id, $admin, $respuesta, $peticion, $esDiferencia, $resultado): void {
            $this->bloquearPendiente($id);
            $this->resolver($id, self::RECHAZADA, $admin['id'], $respuesta, $resultado);
            if ($esDiferencia) {
                $datos = json_decode((string) $peticion->peticion_datos, true) ?: [];
                $reapertura = $this->cierres->reabrir((int) $peticion->fk_negocio, (int) ($datos['cierre_id'] ?? 0), $admin['id'],
                    mb_substr(mb_strtoupper("Petición N.º {$id} rechazada: {$respuesta}"), 0, self::LARGO));
                if (! $reapertura['ok']) {
                    throw new PeticionInvalida($reapertura['mensaje']);
                }
            }
        });
        $this->avisar("❌ Petición N.º {$id} rechazada\nPidió: {$peticion->solicita_usuario} · Rechazó: {$admin['usuario']}\nMotivo: ".mb_substr($respuesta, 0, 120));

        return $resultado;
    }

    /** Fecha y hora guardada (UTC o con zona) en hora de Colombia: "23/12/2026 7:41 p. m.". */
    public static function fechaLegible(?string $fecha): string
    {
        if ($fecha === null || $fecha === '') {
            return '';
        }
        $f = CarbonImmutable::parse($fecha)->setTimezone('America/Bogota');

        return $f->format('d/m/Y g:i').' '.($f->format('A') === 'AM' ? 'a. m.' : 'p. m.');
    }

    private static function ahora(): string
    {
        return CarbonImmutable::now('America/Bogota')->format('Y-m-d H:i:sP');
    }

    /** @param  array<string, mixed>  $entrada */
    private function prepararValorMinimo(array $entrada, int $negocio): array
    {
        $numero = trim((string) ($entrada['numero'] ?? ''));
        $tipoCompra = (int) ($entrada['tipo_compra'] ?? 0);
        $valor = (int) preg_replace('/\D/', '', (string) ($entrada['valor'] ?? ''));
        if (! ctype_digit($numero) || ! isset(self::TIPOS_COMPRA[$tipoCompra])) {
            throw new PeticionInvalida('Escriba el número y el tipo de la compra.');
        }
        if ($valor <= 0) {
            throw new PeticionInvalida('Escriba el valor mínimo de venta nuevo.');
        }
        $compra = $this->compras->compra($numero, $negocio, $tipoCompra);
        $actual = $compra ? $this->compras->valorMinimoAdmin($compra->compra_id) : null;
        if (! $compra || ! $actual) {
            throw new PeticionInvalida('No hay una compra con ese número y tipo en esta sede, o no tiene artículos.');
        }
        if ($valor === (int) $actual->valor_admin) {
            throw new PeticionInvalida('El valor mínimo de venta ya es ese.');
        }

        return [
            'datos' => ['compra_id' => (int) $compra->compra_id, 'numero' => (int) $numero, 'tipo_compra' => $tipoCompra,
                'valor_antiguo' => (int) $actual->valor_admin, 'valor_nuevo' => $valor],
            'resumen' => self::TIPOS_COMPRA[$tipoCompra]." N.º {$numero}: valor mínimo de venta de $ ".self::pesos((int) $actual->valor_admin).' a $ '.self::pesos($valor),
        ];
    }

    /** @param  array<string, mixed>  $entrada */
    private function prepararPorcentaje(array $entrada, int $negocio): array
    {
        $numero = trim((string) ($entrada['numero'] ?? ''));
        $tipoCompra = (int) ($entrada['tipo_compra'] ?? 0);
        $porcentaje = str_replace(',', '.', trim((string) ($entrada['porcentaje'] ?? '')));
        if (! ctype_digit($numero) || ! isset(self::TIPOS_CONTRATO[$tipoCompra])) {
            throw new PeticionInvalida('Escriba el número y el tipo del contrato.');
        }
        if (($noPermitido = $this->contratos->porcentajeNoPermitido($porcentaje)) !== '') {
            throw new PeticionInvalida($noPermitido);
        }
        $compra = $this->compras->compra($numero, $negocio, $tipoCompra);
        if (! $compra) {
            throw new PeticionInvalida('No hay un contrato con ese número y tipo en esta sede.');
        }
        $this->revisarContratoModificable($compra);
        $actual = round((float) $compra->compra_sobre * 100, 2);
        if (abs($actual - (float) $porcentaje) < 0.001) {
            throw new PeticionInvalida('El contrato ya tiene ese porcentaje.');
        }

        return [
            'datos' => ['compra_id' => (int) $compra->compra_id, 'numero' => (int) $numero, 'tipo_compra' => $tipoCompra,
                'porcentaje_antiguo' => $actual, 'porcentaje_nuevo' => (float) $porcentaje],
            'resumen' => self::TIPOS_CONTRATO[$tipoCompra]." N.º {$numero}: porcentaje de ".self::porcentaje($actual).' a '.self::porcentaje((float) $porcentaje),
        ];
    }

    /**
     * Las mismas reglas de dipei.fn_compra_modificar, para avisar al pedir: vigente o para venta, sin renovaciones ni abonos.
     *
     * @throws PeticionInvalida
     */
    private function revisarContratoModificable(stdClass $compra): void
    {
        if (! in_array((int) $compra->estado_compra_id, [1, 3], true)) {
            throw new PeticionInvalida('El contrato no está vigente: su porcentaje ya no se modifica.');
        }
        if ((float) $compra->compra_valpro != 0.0) {
            throw new PeticionInvalida('El contrato tiene renovaciones: su porcentaje ya no se modifica.');
        }
        if ((float) $compra->compra_valabon != 0.0) {
            throw new PeticionInvalida('El contrato tiene abonos: su porcentaje ya no se modifica.');
        }
    }

    /**
     * Anulación que nace en la pantalla Anular (modo revisión): la operación ya la validó consultar_operacion en la
     * misma sesión (negocio, estado, rango de fechas); aquí se guarda lo necesario para anularla al aprobar.
     *
     * @param  array<string, mixed>  $entrada  anulacion, id, operacion, clase, codigo, fecha, valor
     */
    private function prepararOperacion(array $entrada): array
    {
        $anulacion = (string) ($entrada['anulacion'] ?? '');
        if (! isset(AnularService::FUNCIONES[$anulacion]) || ! is_numeric($entrada['id'] ?? null)) {
            throw new PeticionInvalida('Consulte de nuevo la operación antes de enviarla a revisión.');
        }
        $datos = ['anulacion' => $anulacion, 'id' => (string) $entrada['id'], 'operacion' => (string) ($entrada['operacion'] ?? ''),
            'clase' => (string) ($entrada['clase'] ?? ''), 'codigo' => (string) ($entrada['codigo'] ?? ''),
            'fecha' => (string) ($entrada['fecha'] ?? ''), 'valor' => (float) ($entrada['valor'] ?? 0)];

        return [
            'datos' => $datos,
            'resumen' => 'Anular '.$datos['clase'].($datos['codigo'] !== '' ? ' N.º '.$datos['codigo'] : '')
                .($datos['fecha'] !== '' ? ' del '.$datos['fecha'] : '').' por $ '.self::pesos($datos['valor']),
        ];
    }

    /** @param  array<string, mixed>  $entrada */
    private function prepararMovimiento(array $entrada, int $negocio): array
    {
        $numero = trim((string) ($entrada['numero'] ?? ''));
        $clase = (int) ($entrada['clase'] ?? 0);
        if (! ctype_digit($numero) || ! isset(self::MOVIMIENTOS[$clase])) {
            throw new PeticionInvalida('Escriba el número y la clase del movimiento.');
        }
        [$nombre, $tipoMovimiento, $tipoCompra] = self::MOVIMIENTOS[$clase];
        $movimiento = $this->consultas->movimiento($numero, $negocio, $tipoMovimiento, $tipoCompra);
        if (! $movimiento) {
            throw new PeticionInvalida('No hay un movimiento con ese número y clase en esta sede.');
        }
        if (in_array($movimiento->estado, ['false', 'f', false], true)) {
            throw new PeticionInvalida('Ese movimiento ya está anulado.');
        }

        return [
            'datos' => ['movimiento_id' => (int) $movimiento->id, 'numero' => (int) $numero, 'clase' => $clase,
                'valor' => (float) $movimiento->valor, 'fecha' => (string) $movimiento->fecha],
            'resumen' => "Anular {$nombre} N.º {$numero} del {$movimiento->fecha} por $ ".self::pesos((float) $movimiento->valor),
        ];
    }

    /** @param  array<string, mixed>  $entrada */
    private function prepararCliente(array $entrada): array
    {
        $cedula = trim((string) ($entrada['cedula'] ?? ''));
        if ($cedula === '') {
            throw new PeticionInvalida('Escriba el documento del cliente.');
        }
        $filas = $this->clientes->porCedula($cedula);
        if ($filas === []) {
            throw new PeticionInvalida('No existe un cliente con ese documento.');
        }
        $anterior = end($filas);
        $cambios = [];
        foreach (self::CAMPOS_CLIENTE as $campo => $columna) {
            $nuevo = trim((string) ($entrada[$campo] ?? ''));
            if ($campo === 'nombre' || $campo === 'apellido') {
                $nuevo = mb_strtoupper($nuevo);
            }
            if ($nuevo !== '' && $nuevo !== (string) $anterior->{$columna}) {
                $cambios[$campo] = mb_substr($nuevo, 0, 100);
            }
        }
        if (isset($cambios['ciudad']) && ! ctype_digit($cambios['ciudad'])) {
            throw new PeticionInvalida('Elija un municipio válido.');
        }
        if (isset($cambios['email']) && ! filter_var($cambios['email'], FILTER_VALIDATE_EMAIL)) {
            throw new PeticionInvalida('El correo nuevo no es válido.');
        }
        if ($cambios === []) {
            throw new PeticionInvalida('Escriba al menos un dato nuevo, distinto del actual.');
        }

        // El resumen nombra los campos, no los valores: la bandeja no repite datos personales del cliente
        return [
            'datos' => ['cedula' => $cedula, 'persona_id' => (int) $anterior->persona_id, 'cambios' => $cambios],
            'resumen' => 'Cliente con documento terminado en '.substr($cedula, -3).': cambiar '.implode(', ', array_keys($cambios)),
        ];
    }

    /** @param  array<string, mixed>  $entrada  compra (id), valor y fecha del retiro */
    private function prepararDescuento(array $entrada, int $negocio): array
    {
        $compra = ctype_digit((string) ($entrada['compra'] ?? '')) && strlen((string) $entrada['compra']) < 10 ? (int) $entrada['compra'] : 0;
        $valor = (int) preg_replace('/\D/', '', (string) ($entrada['valor'] ?? ''));
        $contrato = $this->descuentos->exigeAprobacion() ? $this->descuentos->contrato($compra, $negocio, (string) ($entrada['fecha'] ?? '')) : null;
        if ($contrato === null) {
            throw new PeticionInvalida('Consulte de nuevo el contrato antes de pedir el descuento.');
        }
        if ($valor <= 0 || $valor > (float) $contrato->debe) {
            throw new PeticionInvalida('El descuento debe ser mayor que cero y no pasar del sobrecosto ($ '.self::pesos((float) $contrato->debe).').');
        }
        if ($this->ultimaDeDescuento($compra, $negocio)?->peticion_estado === self::PENDIENTE) {
            throw new PeticionInvalida('Ese contrato ya tiene un descuento en revisión.');
        }
        // Con el motivo «días de gracia» el administrador dice cuántos da y la aprobación vence (R-019)
        $gracia = ($entrada['gracia'] ?? '') === '1' ? $this->gracia->contrato($compra, $negocio, (string) $entrada['fecha']) : null;
        if (($entrada['gracia'] ?? '') === '1' && $gracia === null) {
            throw new PeticionInvalida('Ese contrato no se ha pasado de un corte: no tiene días de gracia. Pida el descuento con otro motivo.');
        }

        return [
            // compra_id va primero: ultimaDeDescuento() busca por él
            'datos' => ['compra_id' => $compra, 'numero' => (int) $contrato->numero, 'valor' => $valor, 'sobrecosto' => (float) $contrato->debe, 'fecha' => (string) $entrada['fecha']]
                + ($gracia === null ? [] : ['corte' => $gracia->corte, 'lleva' => (int) $gracia->dias]),
            'resumen' => "Contrato N.º {$contrato->numero}: descuento de $ ".self::pesos($valor).' en el retiro. Debe $ '.self::pesos((float) $contrato->debe).' de sobrecosto; pagaría $ '.self::pesos((float) $contrato->debe - $valor)
                .($gracia === null ? '' : '. '.self::pasados((string) $gracia->corte, (int) $gracia->dias)),
        ];
    }

    /** @param  array<string, mixed>  $entrada  compra (id), valor y fecha de pago */
    private function prepararGracia(array $entrada, int $negocio): array
    {
        $compra = ctype_digit((string) ($entrada['compra'] ?? '')) && strlen((string) $entrada['compra']) < 10 ? (int) $entrada['compra'] : 0;
        $valor = (int) preg_replace('/\D/', '', (string) ($entrada['valor'] ?? ''));
        $contrato = $this->gracia->contrato($compra, $negocio, (string) ($entrada['fecha'] ?? ''));
        if ($contrato === null) {
            throw new PeticionInvalida('Ese contrato no tiene días de gracia que descontar. Consúltelo de nuevo.');
        }
        if ($valor <= 0 || $valor > (float) $contrato->debe) {
            throw new PeticionInvalida('El descuento debe ser mayor que cero y no pasar de lo que debe ($ '.self::pesos((float) $contrato->debe).').');
        }
        if ($this->ultimaDeGracia($compra, $negocio)?->peticion_estado === self::PENDIENTE) {
            throw new PeticionInvalida('Ese contrato ya tiene un descuento por días de gracia en revisión.');
        }

        return [
            // compra_id va primero: ultimaDeGracia() busca por él
            'datos' => ['compra_id' => $compra, 'numero' => (int) $contrato->numero, 'valor' => $valor, 'debe' => (float) $contrato->debe, 'fecha' => (string) $entrada['fecha'],
                'corte' => $contrato->corte, 'lleva' => (int) $contrato->dias],
            'resumen' => "Contrato N.º {$contrato->numero}: descuento de $ ".self::pesos($valor).' en la renovación. Debe $ '.self::pesos((float) $contrato->debe).'; pagaría $ '
                .self::pesos((float) $contrato->debe - $valor).'. '.self::pasados((string) $contrato->corte, (int) $contrato->dias),
        ];
    }

    private static function pasados(string $corte, int $dias): string
    {
        return 'El corte fue el '.date('d/m/Y', (int) strtotime($corte)).': lleva '.$dias.($dias === 1 ? ' día.' : ' días.');
    }

    /** @param  array<string, mixed>  $entrada  persona (id), cedula, tipo_compra, valor, articulos (texto), detalle (artículos), plazo y porcentaje */
    private function prepararContratoAlto(array $entrada, int $negocio): array
    {
        $persona = (int) ($entrada['persona'] ?? 0);
        $tipo = (int) ($entrada['tipo_compra'] ?? 0);
        $valor = (int) ($entrada['valor'] ?? 0);
        $bajos = $this->altos->hastaElSugerido($tipo, $negocio, $entrada['detalle'] ?? []);
        if ($persona <= 0 || ($bajos === [] && ! $this->altos->exigeAprobacion($tipo, $valor))) {
            throw new PeticionInvalida('Este contrato no necesita aprobación: guárdelo directamente.');
        }
        if ($this->ultimaDeContratoAlto($persona, $tipo, $negocio)?->peticion_estado === self::PENDIENTE) {
            throw new PeticionInvalida('Este cliente ya tiene un contrato en revisión. Espere la respuesta del administrador.');
        }

        return [
            // persona_id y tipo_compra van primero: ultimaDeContratoAlto() busca por ellos
            'datos' => ['persona_id' => $persona, 'tipo_compra' => $tipo, 'valor' => $valor],
            // El documento no va completo: la bandeja no repite datos personales del cliente
            'resumen' => ContratoAltoService::TIPOS[$tipo].' de $ '.self::pesos($valor).' al '.($entrada['porcentaje'] ?? '').' %, '.($entrada['plazo'] ?? '').' meses, para el cliente con documento terminado en '
                .substr((string) ($entrada['cedula'] ?? ''), -3).'. '
                .implode('', array_map(fn (array $b): string => mb_strimwidth($b['articulo'], 0, 30, '…').' por $ '.self::pesos($b['valor']).' (sugerido $ '.self::pesos($b['sugerido']).'). ', $bajos))
                .($entrada['articulos'] ?? ''),
        ];
    }

    /**
     * Aplica el cambio aprobado. Cada tipo vuelve a revisar la base: si algo cambió desde que se pidió, no aplica.
     *
     * @param  array<string, mixed>  $datos
     * @param  array{id: int, usuario: string, negocio: int, fechaMin: string, fechaMax: string}  $admin
     * @return array{ok: bool, mensaje: string}
     */
    private function aplicar(TipoPeticion $tipo, array $datos, array $admin, string $observacion, int $id): array
    {
        return match ($tipo) {
            TipoPeticion::ValorMinimo => $this->aplicarValorMinimo($datos, $admin, $observacion),
            TipoPeticion::PorcentajeContrato => $this->aplicarPorcentaje($datos, $admin, $observacion),
            TipoPeticion::AnularMovimiento => $this->aplicarMovimiento($datos, $admin, $observacion),
            TipoPeticion::AnularOperacion => $this->aplicarOperacion($datos, $admin, $observacion),
            TipoPeticion::ActualizarCliente => $this->aplicarCliente($datos, $admin, $observacion),
            TipoPeticion::DescuentoRetiro => $this->aplicarDescuento($datos, $admin, $id),
            TipoPeticion::DescuentoGracia => $this->aplicarGracia($datos, $admin, $id),
            TipoPeticion::ContratoAlto => $this->aplicarContratoAlto($datos, $admin, $id),
            TipoPeticion::DiferenciaCaja => $this->aplicarDiferencia($datos, $admin),
            TipoPeticion::BajaArticulo => $this->aplicarBaja($datos, $admin, $observacion),
        };
    }

    /** @param  array<string, mixed>  $datos */
    private function aplicarValorMinimo(array $datos, array $admin, string $observacion): array
    {
        $actual = $this->compras->valorMinimoAdmin($datos['compra_id']);
        if (! $actual) {
            return ['ok' => false, 'mensaje' => 'La compra ya no tiene artículos. No se cambió nada.'];
        }
        if ((int) $actual->valor_admin !== (int) $datos['valor_antiguo']) {
            return ['ok' => false, 'mensaje' => 'El valor mínimo cambió desde que se pidió ($ '.self::pesos((int) $actual->valor_admin).'). No se cambió nada.'];
        }
        // Mismo evento que Modificar compras (ModificarComprasController), con el administrador como usuario
        $this->compras->cambiarValorMinimoAdmin($datos['compra_id'], (int) $datos['valor_nuevo'], [
            'fk_usuario' => $admin['id'],
            'fk_negocio' => $admin['negocio'],
            'evento_tabla' => 'deco',
            'evento_key' => $actual->deco_id,
            'evento_descripcion' => json_encode(['Actualiza deco_valor_min_admin' => [[
                'Observacion' => $observacion,
                'deco_id' => $actual->deco_id,
                'compra_id' => $datos['compra_id'],
                'tipo_compra' => $datos['tipo_compra'],
                'valor_antiguo' => (int) $actual->valor_admin > 0 ? $actual->valor_admin : '0',
                'valor_nuevo' => (int) $datos['valor_nuevo'],
            ]]]),
        ]);

        return ['ok' => true, 'mensaje' => 'Valor mínimo de venta actualizado a $ '.self::pesos((int) $datos['valor_nuevo']).'.'];
    }

    /**
     * Cambia solo el porcentaje con dipei.fn_compra_modificar (la función de Modificar compras), enviando los demás datos
     * como están: misma fecha, plazo, avaluador y cliente, y valor 0 para que la función conserve el valor del contrato.
     * La función guarda el histórico y su evento "MODIFICA COMPRA" a nombre del administrador.
     *
     * @param  array<string, mixed>  $datos
     */
    private function aplicarPorcentaje(array $datos, array $admin, string $observacion): array
    {
        $compra = $this->compras->compra($datos['numero'], $admin['negocio'], $datos['tipo_compra']);
        if (! $compra || (int) $compra->compra_id !== (int) $datos['compra_id']) {
            return ['ok' => false, 'mensaje' => 'El contrato ya no está en esta sede. No se cambió nada.'];
        }
        try {
            $this->revisarContratoModificable($compra);
        } catch (PeticionInvalida $error) {
            return ['ok' => false, 'mensaje' => $error->getMessage().' No se cambió nada.'];
        }
        $actual = round((float) $compra->compra_sobre * 100, 2);
        if (abs($actual - (float) $datos['porcentaje_antiguo']) > 0.001) {
            return ['ok' => false, 'mensaje' => 'El porcentaje cambió desde que se pidió ('.self::porcentaje($actual).'). No se cambió nada.'];
        }
        if (($noPermitido = $this->contratos->porcentajeNoPermitido((string) (float) $datos['porcentaje_nuevo'])) !== '') {
            return ['ok' => false, 'mensaje' => $noPermitido];
        }
        $resultado = $this->compras->modificar([
            (int) $compra->compra_id, $admin['negocio'], $admin['id'], (int) $compra->avaluador_id, substr((string) $compra->compra_fechaco, 0, 10),
            (int) $compra->compra_plazo, 0, (float) $datos['porcentaje_nuevo'], mb_substr($observacion, 0, 200), null, (int) $compra->persona_id, '',
        ], null, $datos['tipo_compra'], (int) $compra->compra_id);
        if ($resultado === 'Error' || (int) $resultado <= 0) {
            return ['ok' => false, 'mensaje' => 'La base no modificó el contrato. No se registró ningún cambio.'];
        }

        return ['ok' => true, 'mensaje' => 'Porcentaje del contrato actualizado a '.self::porcentaje((float) $datos['porcentaje_nuevo']).'.'];
    }

    /** @param  array<string, mixed>  $datos */
    private function aplicarMovimiento(array $datos, array $admin, string $observacion): array
    {
        [, $tipoMovimiento, $tipoCompra] = self::MOVIMIENTOS[(int) $datos['clase']];
        $movimiento = $this->consultas->movimiento($datos['numero'], $admin['negocio'], $tipoMovimiento, $tipoCompra);
        if (! $movimiento || (int) $movimiento->id !== (int) $datos['movimiento_id']) {
            return ['ok' => false, 'mensaje' => 'El movimiento ya no está en esta sede. No se anuló nada.'];
        }
        if (in_array($movimiento->estado, ['false', 'f', false], true)) {
            return ['ok' => false, 'mensaje' => 'El movimiento ya estaba anulado. No se hizo ningún cambio.'];
        }
        // Misma regla de Anular: la fecha debe estar en el rango de fechas permitido de quien anula
        if ($movimiento->fecha < $admin['fechaMin'] || $movimiento->fecha > $admin['fechaMax']) {
            return ['ok' => false, 'mensaje' => 'La fecha del movimiento está fuera del rango de fechas que usted puede anular. No se anuló nada.'];
        }
        $respuesta = $this->anular->inactivar('movimiento', $movimiento->id, $admin['id'], $admin['negocio'], $observacion);
        if ($respuesta === null || (string) $respuesta === '-998' || (int) $respuesta < 0) {
            return ['ok' => false, 'mensaje' => (string) $respuesta === '-998' ? 'El movimiento ya estaba anulado. No se hizo ningún cambio.'
                : 'La base no anuló el movimiento. No se registró ningún cambio.'];
        }

        return ['ok' => true, 'mensaje' => 'Movimiento N.º '.$datos['numero'].' anulado.'];
    }

    /**
     * Misma anulación de la pantalla Anular (AnularService::inactivar), en nombre del administrador: rango de fechas del
     * administrador, regla A-1 para separados con abonos y los mismos códigos de respuesta de dipei.fn_*_inactivar.
     *
     * @param  array<string, mixed>  $datos
     */
    private function aplicarOperacion(array $datos, array $admin, string $observacion): array
    {
        if ($datos['fecha'] !== '' && ($datos['fecha'] < $admin['fechaMin'] || $datos['fecha'] > $admin['fechaMax'])) {
            return ['ok' => false, 'mensaje' => 'La fecha de la operación está fuera del rango de fechas que usted puede anular. No se anuló nada.'];
        }
        if ($datos['anulacion'] === 'separado' && $this->anular->abonosActivosSeparado($datos['id']) > 0) {
            return ['ok' => false, 'mensaje' => AnularService::AVISO_SEPARADO_CON_ABONOS];
        }
        // La factura puede ser de la otra operación (renovación o retroventa, WCD-FIX-019)
        $distinta = $this->anular->operacionDistinta((string) $datos['anulacion'], $datos['id']);
        if ($distinta !== null) {
            return ['ok' => false, 'mensaje' => $distinta];
        }
        $respuesta = $this->anular->inactivar($datos['anulacion'], $datos['id'], $admin['id'], $admin['negocio'], $observacion);
        if ($respuesta === null || (string) $respuesta === '-998' || (int) $respuesta < 0) {
            return ['ok' => false, 'mensaje' => (string) $respuesta === '-998' ? 'La operación ya estaba anulada. No se hizo ningún cambio.'
                : 'La base no anuló la operación. No se registró ningún cambio.'];
        }

        return ['ok' => true, 'mensaje' => 'Operación anulada ('.$datos['clase'].($datos['codigo'] !== '' ? ' N.º '.$datos['codigo'] : '').').'];
    }

    /**
     * Aprobar no mueve dinero: deja el descuento autorizado para que el cajero registre el retiro (una sola vez).
     *
     * @param  array<string, mixed>  $datos
     */
    private function aplicarDescuento(array $datos, array $admin, int $id): array
    {
        $contrato = $this->descuentos->contrato((int) $datos['compra_id'], $admin['negocio'], (string) $datos['fecha']);
        if ($contrato === null) {
            return ['ok' => false, 'mensaje' => 'El contrato ya no está vigente en esta sede. No se aprobó ningún descuento.'];
        }
        if (abs((float) $contrato->debe - (float) $datos['sobrecosto']) > 1) {
            return ['ok' => false, 'mensaje' => 'El sobrecosto del contrato cambió desde que se pidió ($ '.self::pesos((float) $contrato->debe).'). No se aprobó ningún descuento.'];
        }
        $dias = isset($datos['corte']) ? DescuentoGraciaService::dias($datos['dias'], DescuentoGraciaService::lleva((string) $datos['corte'], (int) $datos['lleva'])) : null;
        $vence = $dias === null ? null : DescuentoGraciaService::vence((string) $datos['corte'], $dias);
        $this->descuentos->autorizar((int) $datos['compra_id'], (int) $datos['valor'], (float) $datos['sobrecosto'], $admin['id'], $id, $dias, $vence);

        return ['ok' => true, 'mensaje' => 'Descuento de $ '.self::pesos((int) $datos['valor']).' autorizado para el retiro del contrato N.º '.$datos['numero']
            .($vence === null ? '.' : ', hasta el '.date('d/m/Y', (int) strtotime($vence)).'.')];
    }

    /**
     * Aprobar no mueve dinero: deja el descuento listo para que el cajero renueve, hasta el día que resulte de los días de
     * gracia que dio el administrador (WCD-FIN-019).
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws PeticionInvalida
     */
    private function aplicarGracia(array $datos, array $admin, int $id): array
    {
        $contrato = $this->gracia->contrato((int) $datos['compra_id'], $admin['negocio'], (string) $datos['fecha']);
        if ($contrato === null || abs((float) $contrato->debe - (float) $datos['debe']) > 1) {
            return ['ok' => false, 'mensaje' => 'Lo que debe el contrato cambió desde que se pidió. No se aprobó ningún descuento.'];
        }
        $vence = $this->gracia->autorizar($contrato, (int) $datos['valor'], DescuentoGraciaService::dias($datos['dias'], DescuentoGraciaService::lleva((string) $contrato->corte, (int) $contrato->dias)), $admin['id'], $id);

        return ['ok' => true, 'mensaje' => 'Descuento de $ '.self::pesos((int) $datos['valor']).' autorizado para renovar el contrato N.º '.$datos['numero'].' hasta el '.date('d/m/Y', (int) strtotime($vence)).'.'];
    }

    /**
     * Aprobar no crea el contrato: deja que el cajero lo guarde, una sola vez y sin pasar de ese valor (WCD-FIN-015).
     *
     * @param  array<string, mixed>  $datos
     */
    private function aplicarContratoAlto(array $datos, array $admin, int $id): array
    {
        $this->altos->autorizar((int) $datos['persona_id'], $admin['negocio'], (int) $datos['tipo_compra'], (int) $datos['valor'], $admin['id'], $id);

        return ['ok' => true, 'mensaje' => 'Contrato autorizado por $ '.self::pesos((int) $datos['valor']).'. El cajero ya lo puede guardar desde Precontratos.'];
    }

    /**
     * Aprobar la diferencia no mueve dinero: deja el cierre en firme, con quién lo aprobó (R-006).
     *
     * @param  array<string, mixed>  $datos
     */
    private function aplicarDiferencia(array $datos, array $admin): array
    {
        $cierre = $this->cierres->obtener($admin['negocio'], (int) $datos['cierre_id']);
        if (! $cierre || ! in_array($cierre->cierre_activo, ['t', true], true)) {
            return ['ok' => false, 'mensaje' => 'El cierre ya no está vigente: se reabrió.'];
        }

        return ['ok' => true, 'mensaje' => 'El cierre del '.$datos['fecha'].' queda aprobado con su diferencia de $ '.self::pesos((float) $cierre->cierre_diferencia).'.'];
    }

    /**
     * Da de baja el artículo con dipei.fn_compra_baja, que vuelve a revisar que siga para la venta (R-009).
     *
     * @param  array<string, mixed>  $datos
     */
    private function aplicarBaja(array $datos, array $admin, string $observacion): array
    {
        $respuesta = $this->bajas->darBaja($datos['compra_id'], $admin['negocio'], $admin['id'], mb_substr(mb_strtoupper($observacion), 0, 200));
        if ($respuesta <= 0) {
            return ['ok' => false, 'mensaje' => (BajaService::CODIGOS[$respuesta] ?? 'La base no dio de baja la compra').'. No se cambió nada.'];
        }

        return ['ok' => true, 'mensaje' => 'La compra '.$datos['numero'].' fue dada de baja.'];
    }

    /** @param  array<string, mixed>  $datos */
    private function aplicarCliente(array $datos, array $admin, string $observacion): array
    {
        $filas = $this->clientes->porCedula($datos['cedula']);
        if ($filas === []) {
            return ['ok' => false, 'mensaje' => 'El cliente ya no tiene ese documento. No se cambió nada.'];
        }
        $anterior = end($filas);
        $nuevo = [];
        foreach (self::CAMPOS_CLIENTE as $campo => $columna) {
            $nuevo[$campo] = $datos['cambios'][$campo] ?? $anterior->{$columna};
        }
        // Mismas columnas y mismo evento que Actualizar clientes (ClientesController::guardar)
        $this->clientes->actualizarPorCedula($datos['cedula'], [
            'persona_cedula' => $datos['cedula'],
            'persona_telefono' => $nuevo['telefono'],
            'persona_nombre' => $nuevo['nombre'],
            'persona_apellido' => $nuevo['apellido'],
            'persona_direccion' => $nuevo['direccion'],
            'persona_email' => $nuevo['email'],
            'fk_ciudad' => $nuevo['ciudad'],
        ]);
        $this->clientes->guardarEvento([
            'fk_usuario' => $admin['id'],
            'fk_negocio' => $admin['negocio'],
            'evento_tabla' => 'persona',
            'evento_key' => $anterior->persona_id,
            'evento_descripcion' => json_encode(['Modificacion de Cliente' => [[
                'Observacion' => $observacion,
                'ClienteId' => $anterior->persona_id,
                'Cedula Anteriror' => $anterior->persona_cedula,
                'Cedula Nueva' => $datos['cedula'],
                'Telefono Anterior' => $anterior->persona_telefono,
                'Telefono Nuevo' => $nuevo['telefono'],
                'Nombre Anteriro' => $anterior->persona_nombre,
                'Nombre Nuevo' => $nuevo['nombre'],
                'Apellido Anterior' => $anterior->persona_apellido,
                'Apellido Nuevo' => $nuevo['apellido'],
                'Direccion Anterior' => $anterior->persona_direccion,
                'Direccion Nuevo' => $nuevo['direccion'],
                'Email Anterior' => $anterior->persona_email,
                'Email Nuevo' => $nuevo['email'],
                'Ciudad Anterior' => $anterior->ciudad_id,
                'Ciudad Nueva' => $nuevo['ciudad'],
            ]]]),
        ]);

        return ['ok' => true, 'mensaje' => 'Datos del cliente actualizados ('.implode(', ', array_keys($datos['cambios'])).').'];
    }

    /**
     * Petición pendiente de la sede con el usuario que la pidió. Una diferencia de caja también se resuelve desde la
     * oficina (R-006): vale cualquiera de las sedes del administrador.
     *
     * @param  array{negocio: int, sedes?: list<int>}  $admin
     */
    private function buscar(int $id, array $admin): stdClass
    {
        $peticion = $this->consulta()->where('p.peticion_id', $id)
            ->where(fn (Builder $q) => $q->where('p.fk_negocio', $admin['negocio'])
                ->orWhere(fn (Builder $o) => $o->where('p.peticion_tipo', TipoPeticion::DiferenciaCaja->value)->whereIn('p.fk_negocio', $admin['sedes'] ?? [])))
            ->first();
        if (! $peticion) {
            throw new PeticionInvalida('No existe esa petición en esta sede.');
        }
        if ($peticion->peticion_estado !== self::PENDIENTE) {
            throw new PeticionInvalida('Esa petición ya fue resuelta.');
        }

        return $peticion;
    }

    /** Bloquea la fila mientras se resuelve: dos administradores no pueden aprobar la misma petición a la vez. */
    private function bloquearPendiente(int $id): void
    {
        $fila = DB::table($this->tabla())->where('peticion_id', $id)->lockForUpdate()->first(['peticion_estado']);
        if (! $fila || $fila->peticion_estado !== self::PENDIENTE) {
            throw new PeticionInvalida('Esa petición ya fue resuelta.');
        }
    }

    private function resolver(int $id, string $estado, int $admin, string $respuesta, string $resultado): void
    {
        DB::table($this->tabla())->where('peticion_id', $id)->where('peticion_estado', self::PENDIENTE)->update([
            'peticion_estado' => $estado,
            'fk_usuario_resuelve' => $admin,
            'peticion_fecha_resuelve' => self::ahora(),
            'peticion_respuesta' => trim($respuesta) === '' ? null : mb_substr(trim($respuesta), 0, self::LARGO),
            'peticion_resultado' => mb_substr($resultado, 0, self::LARGO),
        ]);
    }

    private function consulta(): Builder
    {
        $usuarios = str_contains($this->tabla(), '.') ? 'dipei.usuario' : 'usuario';

        return DB::table($this->tabla().' as p')
            ->leftJoin($usuarios.' as s', 's.usuario_id', '=', 'p.fk_usuario_solicita')
            ->leftJoin($usuarios.' as r', 'r.usuario_id', '=', 'p.fk_usuario_resuelve')
            ->select('p.*', 's.usuario_usuario as solicita_usuario', 'r.usuario_usuario as resuelve_usuario');
    }

    private function avisar(string $texto): void
    {
        if (config('wolfcore.avisos.activo')) {
            $this->avisos->avisarTexto($texto);
        }
    }

    private static function porcentaje(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, ',', ''), '0'), ',').' %';
    }

    private static function pesos(float|int $valor): string
    {
        return number_format((float) $valor, 0, ',', '.');
    }
}
