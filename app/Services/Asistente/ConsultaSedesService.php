<?php

namespace App\Services\Asistente;

use App\Http\Controllers\Dashboard\DashboardController;
use App\Services\Dashboard\CifrasTableroService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\Asistente\Consulta;
use App\Support\Asistente\ContextoConsulta;
use App\Support\Asistente\Periodo;
use App\Support\Permisos;
use stdClass;

/**
 * WCD-AI-004: cifras por sede y por periodo para Diamantes AI y sus archivos. Usa las mismas consultas del tablero, con los
 * permisos del usuario; aquí no se estima ni se redondea nada. Cada sección es una tabla con su total.
 *
 * Sección: {tema, titulo, columnas: list<{0: nombre, 1: texto|numero|pesos|fecha}>, filas: list<list<mixed>>, total: list<mixed>|null, nota: string}
 */
class ConsultaSedesService
{
    /** Clave => [nombre, operaciones de caja, columna que suma]: los mismos grupos de "Operaciones del mes" del tablero */
    public const OPERACIONES = [
        'contratos' => ['Contratos nuevos', [21], 'egresos'],
        'renovaciones' => ['Renovaciones', [3], 'ingresos'],
        'retroventas' => ['Retroventas', [0, 1], 'ingresos'],
        'ventas' => ['Ventas', [4, 33], 'ingresos'],
        'abonos' => ['Abonos a separado', [6], 'ingresos'],
        'compras' => ['Compras directas', [20], 'egresos'],
    ];

    /** Renglones de detalle por archivo */
    public const MAXIMO_DETALLE = 5000;

    public const ESTADOS_DEUDA = ['PENDIENTE' => 'Sin entregar', 'TRANSITO' => 'En camino', 'DIFERENCIA' => 'Llegó menos dinero'];

    public function __construct(private CifrasTableroService $cifras, private CuentasSedesService $cuentas, private Permisos $permisos) {}

    /**
     * @return array{secciones: list<array<string, mixed>>, negados: list<string>}
     */
    public function secciones(Consulta $consulta, ContextoConsulta $contexto, bool $conDetalle = false): array
    {
        $contexto->exigirPermitidas($consulta->sedes);
        $sedes = $consulta->sedes;
        $nota = '';
        if ($consulta->todas && $consulta->temas !== ['deudas']) {
            $activas = $this->cifras->conMovimientoReciente($sedes, $consulta->desde, $consulta->hasta);
            $quietas = array_values(array_diff($sedes, $activas));
            $sedes = array_values(array_intersect($sedes, $activas));
            $nota = $quietas ? 'Sin movimientos recientes, no se incluyen: '.implode(', ', array_map($contexto->codigo(...), $quietas)).'.' : '';
        }
        $secciones = [];
        $negados = [];
        foreach ($consulta->temas as $tema) {
            $nuevas = match ($tema) {
                'caja' => $this->caja($consulta, $contexto, $sedes, $conDetalle),
                'operaciones' => $this->operaciones($consulta, $contexto, $sedes, $conDetalle),
                'cartera' => $this->cartera($contexto, $sedes),
                'almacen' => $this->almacen($contexto, $sedes),
                'deudas' => $this->deudas($consulta, $contexto),
            };
            if ($nuevas === null) {
                $negados[] = ['caja' => 'la caja', 'operaciones' => 'las operaciones de caja', 'cartera' => 'los contratos vigentes', 'almacen' => 'el almacén', 'deudas' => 'el dinero entre sucursales'][$tema];

                continue;
            }
            if ($nota !== '' && $tema !== 'deudas') {
                $nuevas[0]['nota'] = trim($nuevas[0]['nota'].' '.$nota);
            }
            array_push($secciones, ...$nuevas);
        }

        return ['secciones' => $secciones, 'negados' => $negados];
    }

    /**
     * @param  list<int>  $sedes
     * @return list<array<string, mixed>>|null
     */
    private function caja(Consulta $q, ContextoConsulta $contexto, array $sedes, bool $conDetalle): ?array
    {
        if (! $this->permisos->tiene(DashboardController::PERMISO_CAJA)) {
            return null;
        }
        $filas = [];
        $dias = [];
        foreach ($sedes as $sede) {
            [$ingresos, $egresos] = [0.0, 0.0];
            foreach ($this->cifras->cajaMes($sede, $q->desde, $q->hasta, $this->soloNormales()) as $f) {
                $ingresos += (float) $f->ingresos;
                $egresos += (float) $f->egresos;
            }
            $filas[] = [$contexto->nombre($sede), $ingresos, $egresos, $this->cifras->saldoCaja($sede, $q->hasta)];
            if ($conDetalle && $q->desde !== $q->hasta) {
                foreach ($this->cifras->cajaPorDia($sede, $q->desde, $q->hasta, $this->soloNormales()) as $d) {
                    $dias[] = [$contexto->nombre($sede), $d->fecha, (float) $d->ingresos, (float) $d->egresos];
                }
            }
        }
        $secciones = [$this->seccion('caja', 'Caja '.Periodo::rango($q->desde, $q->hasta),
            [['Sucursal', 'texto'], ['Ingresos', 'pesos'], ['Egresos', 'pesos'], ['Saldo al cierre del '.Periodo::legible($q->hasta), 'pesos']], $filas,
            $this->notaMenores('Los ingresos y egresos son solo de compras de menores; el saldo es el total de la sucursal.'))];
        if ($dias) {
            $secciones[] = $this->seccion('caja_dias', 'Caja por día', [['Sucursal', 'texto'], ['Fecha', 'fecha'], ['Ingresos', 'pesos'], ['Egresos', 'pesos']], $dias);
        }

        return $secciones;
    }

    /**
     * @param  list<int>  $sedes
     * @return list<array<string, mixed>>|null
     */
    private function operaciones(Consulta $q, ContextoConsulta $contexto, array $sedes, bool $conDetalle): ?array
    {
        if (! $this->permisos->tiene(DashboardController::PERMISO_CAJA)) {
            return null;
        }
        $claves = $q->operaciones ?: array_keys(self::OPERACIONES);
        $columnas = [['Sucursal', 'texto']];
        $grupos = [];
        foreach ($claves as $clave) {
            [$nombre, $operaciones] = self::OPERACIONES[$clave];
            array_push($columnas, [$nombre, 'numero'], ['Valor '.mb_strtolower($nombre), 'pesos']);
            $grupos += array_fill_keys($operaciones, $clave);
        }
        $filas = [];
        $detalle = [];
        $recortado = false;
        foreach ($sedes as $sede) {
            $suma = array_fill_keys($claves, [0, 0.0]);
            foreach ($this->cifras->cajaMes($sede, $q->desde, $q->hasta, $this->soloNormales()) as $f) {
                if (isset($grupos[(int) $f->operacion])) {
                    $clave = $grupos[(int) $f->operacion];
                    $suma[$clave][0] += (int) $f->cantidad;
                    $suma[$clave][1] += (float) $f->{self::OPERACIONES[$clave][2]};
                }
            }
            $filas[] = [$contexto->nombre($sede), ...array_merge(...array_values($suma))];
            if ($conDetalle && ! $recortado) {
                $caben = self::MAXIMO_DETALLE - count($detalle);
                $registros = $this->cifras->detalleCaja($sede, $q->desde, $q->hasta, $this->soloNormales(), array_keys($grupos), $caben + 1);
                $recortado = count($registros) > $caben;
                foreach (array_slice($registros, 0, $caben) as $r) {
                    $detalle[] = [$contexto->codigo($sede), $r->fecha, $r->tipo, (string) $r->contrato, (string) $r->numero,
                        (float) ($r->{self::OPERACIONES[$grupos[(int) $r->operacion]][2] === 'ingresos' ? 'ingreso' : 'egreso'}), (string) $r->usuario];
                }
            }
        }
        $titulo = $q->operaciones ? implode(', ', array_map(fn (string $c): string => self::OPERACIONES[$c][0], $claves)) : 'Operaciones';
        $secciones = [$this->seccion('operaciones', $titulo.' '.Periodo::rango($q->desde, $q->hasta), $columnas, $filas,
            $this->notaMenores('Solo compras de menores: su perfil no ve las de mayores ni vehículos.'))];
        if ($detalle) {
            $secciones[] = $this->seccion('detalle', 'Detalle '.Periodo::rango($q->desde, $q->hasta),
                [['Sede', 'texto'], ['Fecha', 'fecha'], ['Operación', 'texto'], ['Contrato', 'texto'], ['Número', 'texto'], ['Valor', 'pesos'], ['Usuario', 'texto']], $detalle,
                $recortado ? 'Solo caben los primeros '.number_format(self::MAXIMO_DETALLE, 0, ',', '.').' registros: el total de esta tabla no es el del periodo. Pida un rango más corto para verlos todos.' : '');
        }

        return $secciones;
    }

    /**
     * @param  list<int>  $sedes
     * @return list<array<string, mixed>>|null
     */
    private function cartera(ContextoConsulta $contexto, array $sedes): ?array
    {
        $tipos = $this->tipos(DashboardController::PERMISOS_CARTERA);
        if ($tipos === []) {
            return null;
        }
        $hasta = date('Y-m-d', (int) strtotime($contexto->fecha.' +'.(DashboardController::DIAS_POR_VENCER - 1).' day'));
        $filas = [];
        foreach ($sedes as $sede) {
            $c = array_fill_keys(['vigentes', 'capital', 'por_vencer', 'por_vencer_valor', 'vencidos', 'vencidos_valor', 'en_remate'], 0);
            foreach ($this->cifras->cartera($sede, $tipos, $contexto->fecha, $hasta) as $f) {
                foreach ($c as $k => $v) {
                    $c[$k] = $v + (float) $f->$k;
                }
            }
            $filas[] = [$contexto->nombre($sede), ...array_values($c)];
        }

        return [$this->seccion('cartera', 'Contratos vigentes y por vencer', [['Sucursal', 'texto'], ['Vigentes', 'numero'], ['Capital', 'pesos'],
            ['Vencen en '.DashboardController::DIAS_POR_VENCER.' días', 'numero'], ['Valor por vencer', 'pesos'], ['Vencidos sin procesar', 'numero'], ['Valor vencido', 'pesos'], ['En remate', 'numero']], $filas,
            'Es el estado de este momento, contado desde la fecha de trabajo ('.Periodo::legible($contexto->fecha).').'.$this->notaTipos($tipos, DashboardController::PERMISOS_CARTERA))];
    }

    /**
     * @param  list<int>  $sedes
     * @return list<array<string, mixed>>|null
     */
    private function almacen(ContextoConsulta $contexto, array $sedes): ?array
    {
        $tipos = $this->tipos(DashboardController::PERMISOS_ALMACEN);
        if ($tipos === []) {
            return null;
        }
        $filas = [];
        foreach ($sedes as $sede) {
            $a = $this->cifras->almacen($sede, $tipos);
            $filas[] = [$contexto->nombre($sede), (int) $a->para_venta, (float) $a->para_venta_valor, (int) $a->separados, (float) $a->separados_saldo];
        }

        return [$this->seccion('almacen', 'Almacén', [['Sucursal', 'texto'], ['Para venta', 'numero'], ['Valor para venta', 'pesos'], ['Separados', 'numero'], ['Saldo de separados', 'pesos']], $filas,
            'Es el estado de este momento.'.$this->notaTipos($tipos, DashboardController::PERMISOS_ALMACEN))];
    }

    /** @return list<array<string, mixed>>|null */
    private function deudas(Consulta $q, ContextoConsulta $contexto): ?array
    {
        if (! $this->permisos->tiene(CuentasSedesService::PERMISO_VER)) {
            return null;
        }
        $deudas = $this->cuentas->deudas();
        if (! ($q->todas && $this->permisos->tiene(CuentasSedesService::PERMISO_REPORTE))) {
            $sedes = $q->todas ? [$contexto->actual] : $q->sedes;
            $deudas = array_filter($deudas, fn (stdClass $d): bool => in_array((int) $d->debe_id, $sedes, true) || in_array((int) $d->recibe_id, $sedes, true));
        }
        $filas = array_map(fn (stdClass $d): array => [$d->debe, $d->recibe, self::ESTADOS_DEUDA[$d->estado], (int) $d->cantidad, (float) $d->total, $d->desde], array_values($deudas));

        return [$this->seccion('deudas', 'Dinero entre sucursales sin cerrar', [['Debe', 'texto'], ['A', 'texto'], ['Estado', 'texto'], ['Cantidad', 'numero'], ['Valor', 'pesos'], ['Desde', 'fecha']], $filas,
            $this->cuentas->activo() ? 'Prórrogas cobradas en una sucursal distinta a la del contrato.' : 'El control de dinero entre sucursales está apagado en Configuración: no hay registros que mostrar.')];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $columnas
     * @param  list<list<mixed>>  $filas
     * @return array<string, mixed>
     */
    private function seccion(string $tema, string $titulo, array $columnas, array $filas, string $nota = ''): array
    {
        $total = null;
        if (count($filas) > 1) {
            $total = array_fill(0, count($columnas), '');
            foreach ($columnas as $i => [, $tipo]) {
                if ($tipo === 'numero' || $tipo === 'pesos') {
                    $total[$i] = array_sum(array_column($filas, $i));
                }
            }
            $total[0] = 'TOTAL';
        }

        return ['tema' => $tema, 'titulo' => $titulo, 'columnas' => $columnas, 'filas' => $filas, 'total' => $total, 'nota' => $nota];
    }

    /** Igual que el tablero y el Informe de Caja: sin el permiso 5 solo se suman las compras de menores. */
    private function soloNormales(): bool
    {
        return ! $this->permisos->tiene(5);
    }

    private function notaMenores(string $nota): string
    {
        return $this->soloNormales() ? $nota : '';
    }

    /**
     * @param  array<int, list<int>>  $mapa
     * @return list<int>
     */
    private function tipos(array $mapa): array
    {
        return array_keys(array_filter($mapa, fn (array $permisos): bool => (bool) array_filter($permisos, fn (int $p): bool => $this->permisos->tiene($p))));
    }

    /**
     * @param  list<int>  $tipos
     * @param  array<int, list<int>>  $mapa
     */
    private function notaTipos(array $tipos, array $mapa): string
    {
        return count($tipos) === count($mapa) ? '' : ' Solo los tipos que su perfil puede ver: '
            .implode(', ', array_map(fn (int $t): string => DashboardController::NOMBRE_TIPO[$t], $tipos)).'.';
    }
}
