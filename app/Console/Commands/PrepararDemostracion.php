<?php

namespace App\Console\Commands;

use App\Services\Compras\AbonoCapitalService;
use App\Services\Compras\ComprasService;
use App\Services\Compras\LiquidacionRenovacionService;
use App\Services\Compras\RenovacionesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * php artisan wolfcore:demostracion [--usuario=prueba.admin]
 *
 * Contratos ficticios para mostrar Contratos y Renovaciones (WCD-DEMO-001): uno por cada caso (un mes por pagar,
 * varios meses, día 31 listo para abonar, abonado, mayores y vehículo). Usa los mismos servicios y funciones dipei.fn_*
 * que las pantallas. Solo corre en una base cuyo nombre termine en _prueba. Se puede repetir: crea contratos nuevos.
 * Los números empiezan en 10.000.001 porque el consecutivo de las pantallas ignora los de 10.000.000 en adelante.
 */
class PrepararDemostracion extends Command
{
    private const PRIMER_NUMERO = 10000001;

    private const CLIENTES = [
        ['99000001', 'ANA', 'DEMOSTRACION'],
        ['99000002', 'CARLOS', 'DEMOSTRACION'],
    ];

    protected $signature = 'wolfcore:demostracion {--usuario=prueba.admin : Usuario de prueba; los contratos quedan en su sucursal}';

    protected $description = 'Crea contratos ficticios para la demostración de Contratos y Renovaciones (solo bases _prueba)';

    public function handle(ComprasService $compras, RenovacionesService $renovaciones, LiquidacionRenovacionService $liquidacion, AbonoCapitalService $abonos): int
    {
        $base = (string) DB::connection()->getDatabaseName();
        if (! str_ends_with($base, '_prueba')) {
            $this->error("La demostración solo corre en una base de prueba. Esta es «{$base}» y su nombre no termina en _prueba.");

            return self::FAILURE;
        }
        $usuario = DB::selectOne('SELECT usuario_id AS id, fk_negocio_id AS negocio FROM dipei.usuario WHERE usuario_usuario = ?', [(string) $this->option('usuario')]);
        if (! $usuario?->negocio) {
            $this->error('No existe ese usuario de prueba o no tiene sucursal.');

            return self::FAILURE;
        }

        $filas = DB::transaction(function () use ($compras, $renovaciones, $liquidacion, $abonos, $usuario): array {
            [$negocio, $cajero] = [(int) $usuario->negocio, (int) $usuario->id];
            $clientes = array_map(fn (array $c): int => $this->cliente($compras, ...$c), self::CLIENTES);
            $avaluador = $this->avaluador($negocio);
            $hoy = today();
            $dia31 = $this->ultimoDia31();

            $crear = function (int $cliente, int $tipo, string $fecha, int $valor) use ($compras, $negocio, $cajero, $avaluador): array {
                $numero = (int) DB::selectOne('SELECT greatest(coalesce(max(compra_compra) + 1, 0), ?) AS n FROM dipei.compra WHERE fk_negocio = ? AND fk_tipo_compra = ? AND compra_compra BETWEEN ? AND ?',
                    [self::PRIMER_NUMERO, $negocio, $tipo, self::PRIMER_NUMERO, self::PRIMER_NUMERO + 99999])->n;
                $articulos = $tipo === 4 ? $this->vehiculo($negocio) : [$this->joya($valor)];
                $id = $compras->guardarCompra([(string) $cliente, (string) $negocio, (string) $cajero, (string) $avaluador, (string) $numero, (string) $tipo, $fecha, '4',
                    (string) $valor, '10', 'CONTRATO DE DEMOSTRACION', $tipo === 4 ? 'MOTO DEMO' : '47', '1', null, 'false', '0'], $articulos, $tipo);

                return [(int) $id, $numero];
            };
            $pagarTodo = function (int $id, int $numero) use ($renovaciones, $liquidacion, $negocio, $cajero, $hoy): void {
                $contrato = $liquidacion->liquidar($numero, $negocio, 1, $hoy->toDateString())['contrato'];
                $renovaciones->nueva($negocio, $cajero, $id, $hoy->toDateString(), $contrato['debe'], $contrato['meses_debe'], null, null);
            };

            $filas = [];
            [, $numero] = $crear($clientes[0], 1, $hoy->copy()->subMonthsNoOverflow(1)->subDay()->toDateString(), 1000000);
            $filas[] = [$numero, 'Normal', 'Debe 2 meses', 'Renovar desde la consulta; pagar en otra sucursal'];
            [, $numero] = $crear($clientes[0], 1, $hoy->copy()->subMonthsNoOverflow(3)->subDay()->toDateString(), 600000);
            $filas[] = [$numero, 'Normal', 'Debe 4 meses, del mismo cliente', 'Elegir los meses; renovar varios contratos juntos'];
            [$id, $numero] = $crear($clientes[1], 1, $dia31, 3500000);
            $pagarTodo($id, $numero);
            $filas[] = [$numero, 'Normal', 'Del día 31, al día', 'Abonar a capital: conserva el día 31'];
            [$id, $numero] = $crear($clientes[1], 1, $dia31, 2000000);
            $pagarTodo($id, $numero);
            $abonos->nuevo($id, $negocio, $cajero, $hoy->toDateString(), 500000);
            $filas[] = [$numero, 'Normal', 'Del día 31, con un abono', 'Ver el historial y el capital que queda'];
            [, $numero] = $crear($clientes[1], 3, $hoy->copy()->subMonthsNoOverflow(1)->toDateString(), 8000000);
            $filas[] = [$numero, 'Mayores', 'Debe 1 mes', 'Consultar y renovar en mayores'];
            [, $numero] = $crear($clientes[1], 4, $hoy->copy()->subMonthsNoOverflow(1)->toDateString(), 5000000);
            $filas[] = [$numero, 'Vehículo', 'Debe 1 mes', 'Consultar y renovar en vehículos'];

            return $filas;
        });

        $this->info("Contratos ficticios creados en «{$base}», en la sucursal de {$this->option('usuario')}:");
        $this->table(['Contrato', 'Tipo', 'Cómo está', 'Para mostrar'], $filas);
        $this->line('Clientes: ANA DEMOSTRACION (99000001) y CARLOS DEMOSTRACION (99000002).');

        return self::SUCCESS;
    }

    private function cliente(ComprasService $compras, string $cedula, string $nombre, string $apellido): int
    {
        return (int) ($compras->idCliente($cedula) ?? $compras->crearCliente(['persona_cedula' => $cedula, 'persona_nombre' => $nombre, 'persona_apellido' => $apellido, 'fk_ciudad' => 66001,
            'persona_direccion' => 'CALLE 1 # 2-3', 'persona_telefono' => '3000000000', 'persona_email' => 'demostracion@prueba.local', 'documento_tipo' => '1']));
    }

    private function avaluador(int $negocio): int
    {
        $existente = DB::selectOne("SELECT avaluador_id AS id FROM dipei.avaluador WHERE fk_negocio = ? AND avaluador_nombre = 'AVALUADOR DEMOSTRACION'", [$negocio]);

        return (int) ($existente->id ?? DB::table('dipei.avaluador')->insertGetId(['fk_negocio' => $negocio, 'avaluador_nombre' => 'AVALUADOR DEMOSTRACION',
            'avaluador_direccion' => 'CALLE 1 # 2-3', 'avaluador_telefono' => '3000000000', 'avaluador_estado' => true, 'avaluador_fecha_creacion' => today()->toDateString()], 'avaluador_id'));
    }

    /** El último día 31 que ya pasó hace al menos un mes, para que el contrato tenga algo pagado. */
    private function ultimoDia31(): string
    {
        $mes = today()->startOfMonth()->subMonth();
        while ($mes->daysInMonth !== 31) {
            $mes->subMonth();
        }

        return $mes->day(31)->toDateString();
    }

    /** @return array<string, mixed> */
    private function joya(int $valor): array
    {
        return ['deco_conse' => 1, 'fk_subgrupo' => 47, 'deco_descrip' => 'CADENA DE DEMOSTRACION', 'deco_peso' => 12.5, 'deco_peso_oro' => 12.5, 'deco_valor' => $valor, 'deco_valminven' => ''];
    }

    /** @return array<string, mixed> */
    private function vehiculo(int $negocio): array
    {
        return ['fk_compra' => 0, 'fk_negocio' => $negocio, 'vehiculo_placa' => 'DEM01A', 'vehiculo_modelo' => '2022', 'vehiculo_clase' => 'MOTOCICLETA', 'vehiculo_color' => 'NEGRO', 'vehiculo_servicio' => 'PARTICULAR',
            'vehiculo_marca' => 'DEMO', 'vehiculo_chasis' => 'CHASISDEMO', 'vehiculo_motor' => 'MOTORDEMO', 'vehiculo_cilindraje' => '150', 'vehiculo_kilometraje' => '18000', 'vehiculo_observacion' => '', 'vehiculo_linea' => 'DEMO', 'vehiculo_importado' => true];
    }
}
