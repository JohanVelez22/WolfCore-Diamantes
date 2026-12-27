<?php

namespace App\Services\Movimientos;

use App\Services\Compras\ComprasService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-FIN-008 · Prórrogas pagadas en una sede distinta a la del contrato (respuesta Q-03 B del dueño). La plata queda en
 * la caja que la recibió, como ajena, hasta que se la entrega al mensajero (en tránsito) y la sede del contrato confirma que
 * le llegó, completa o con diferencia (WCD-FIN-009). Los movimientos y sus validaciones están en la base
 * (dipei.fn_prorroga_sede_*, dipei.fn_traslado_sede_*, database/sql/2026-12_prorrogas_entre_sedes.sql).
 * Lo pagado por banco no se debe ni se entrega, porque la cuenta es de todas las sedes: solo se anota dónde se pagó (WCD-FIN-011).
 * Ficha: docs/modulos/4-cuentas-entre-sedes.md.
 */
class CuentasSedesService
{
    /** Ver la pantalla y los avisos. */
    public const PERMISO_VER = 150;

    /** Registrar entregas y recepciones, y corregirlas. */
    public const PERMISO_CONFIRMAR = 151;

    /** Reporte de todas las sucursales. */
    public const PERMISO_REPORTE = 152;

    public function __construct(private Configuracion $configuracion) {}

    /** El ajuste solo existe si la base tiene la migración; sin él todo queda como en CodeIgniter. */
    public function activo(): bool
    {
        return $this->configuracion->booleano('prorroga_entre_sedes', false);
    }

    /** La base ya tiene la versión vigente del archivo SQL (traslados, pagos por banco y diferencias cerradas). */
    public function conTraslados(): bool
    {
        return ConsultaCi::fila("SELECT to_regprocedure('dipei.fn_traslado_sede_resolver(integer,integer,varchar,varchar)') IS NOT NULL AS hay")->hay === 't';
    }

    /** Turnos de consecutivos de las dos sedes, antes de la primera renovación de la operación. */
    public function esperar(int $dueno, int $recibe): void
    {
        DB::select('SELECT dipei.fn_sedes_esperar(?::integer, ?::integer)', [$dueno, $recibe]);
    }

    /**
     * Anota que la renovación que se acaba de hacer al contrato se pagó en otra sede (misma transacción).
     *
     * @return array{efectivo: float, banco: float} lo que queda por entregar y lo que entró a la cuenta de todas las sedes
     */
    public function registrar(int $compra, int $recibe, int $usuario): array
    {
        $id = DB::selectOne('SELECT dipei.fn_prorroga_sede_nueva((SELECT max(p.prorroga_id) FROM dipei.prorroga p WHERE p.fk_compra = ?::integer AND p.prorroga_activa),
            ?::integer, ?::integer) AS id', [$compra, $recibe, $usuario])->id;

        $fila = DB::selectOne('SELECT valor, valor_banco FROM dipei.prorroga_sede WHERE prorroga_sede_id = ?', [$id]);

        return ['efectivo' => (float) $fila->valor, 'banco' => (float) $fila->valor_banco];
    }

    /** La sede que cobró entrega la plata al mensajero. Devuelve el número del traslado. @param list<int> $ids */
    public function entregar(array $ids, int $recibe, int $usuario, string $fecha, string $mensajero, string $observacion): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_traslado_sede_entregar(?::integer[], ?::integer, ?::integer, ?::date, ?, ?) AS id',
            ['{'.implode(',', $ids).'}', $recibe, $usuario, ComprasService::fecha($fecha), $mensajero, $observacion])->id;
    }

    /** La sede del contrato confirma cuánto recibió: 'CONCILIADO', o 'DIFERENCIA' si llegó menos. */
    public function recibir(int $traslado, int $dueno, int $usuario, string $fecha, int $contado, string $nota): string
    {
        return (string) DB::selectOne('SELECT dipei.fn_traslado_sede_recibir(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?) AS estado',
            [$traslado, $dueno, $usuario, ComprasService::fecha($fecha), $contado, $nota])->estado;
    }

    /** Apareció todo lo que faltaba de un traslado con diferencia. Devuelve cuánto entró. */
    public function completar(int $traslado, int $dueno, int $usuario, string $fecha, string $nota): float
    {
        return (float) DB::selectOne('SELECT dipei.fn_traslado_sede_completar(?::integer, ?::integer, ?::integer, ?::date, ?) AS valor',
            [$traslado, $dueno, $usuario, ComprasService::fecha($fecha), $nota])->valor;
    }

    /** WCD-FIN-012: un administrador cierra la diferencia con motivo y responsable, sin mover plata. Devuelve cuánto faltó. */
    public function resolver(int $traslado, int $usuario, string $responsable, string $motivo): float
    {
        return (float) DB::selectOne('SELECT dipei.fn_traslado_sede_resolver(?::integer, ?::integer, ?, ?) AS falta', [$traslado, $usuario, $responsable, $motivo])->falta;
    }

    /** Corrige una entrega ('DEVUELTO': vuelve a quedar por entregar) o una recepción ('TRANSITO': vuelve a estar en camino). */
    public function deshacer(int $traslado, int $sede, int $usuario, string $motivo): string
    {
        return (string) DB::selectOne('SELECT dipei.fn_traslado_sede_deshacer(?::integer, ?::integer, ?::integer, ?) AS estado', [$traslado, $sede, $usuario, $motivo])->estado;
    }

    /**
     * Lo que la sede tiene sin conciliar, una fila por la otra sede: 'entregar' = plata que tiene y es de otra; 'cobrar' =
     * prórrogas de sus contratos que otra cobró y no ha enviado; 'sale' y 'llega' = en tránsito; 'faltante' = diferencias.
     *
     * @return array{cobrar: list<stdClass>, entregar: list<stdClass>, sale: list<stdClass>, llega: list<stdClass>, faltante: list<stdClass>}
     */
    public function resumen(int $negocio): array
    {
        if (! $this->activo()) {
            return ['cobrar' => [], 'entregar' => [], 'sale' => [], 'llega' => [], 'faltante' => []];
        }
        $prorrogas = fn (string $mia, string $otra): array => ConsultaCi::filas("SELECT dipei.fn_sede_nombre(s.$otra) AS sede, count(*) AS cantidad, sum(s.valor) AS total, min(s.fecha_pago) AS desde
            FROM dipei.prorroga_sede s WHERE s.$mia = ? AND s.estado = 'PENDIENTE' GROUP BY s.$otra ORDER BY 1", [$negocio]);
        $conTraslados = $this->conTraslados();
        $traslados = fn (string $mia, string $otra, string $estado): array => $conTraslados ? ConsultaCi::filas("SELECT dipei.fn_sede_nombre(t.$otra) AS sede,
                count(*) AS cantidad, sum(t.valor - COALESCE(t.valor_recibido, 0)) AS total
            FROM dipei.traslado_sede t WHERE t.$mia = ? AND t.estado = ? GROUP BY t.$otra ORDER BY 1", [$negocio, $estado]) : [];

        return [
            'cobrar' => $prorrogas('fk_negocio_dueno', 'fk_negocio_recibe'),
            'entregar' => $prorrogas('fk_negocio_recibe', 'fk_negocio_dueno'),
            'sale' => $traslados('fk_negocio_recibe', 'fk_negocio_dueno', 'TRANSITO'),
            'llega' => $traslados('fk_negocio_dueno', 'fk_negocio_recibe', 'TRANSITO'),
            'faltante' => array_merge($traslados('fk_negocio_dueno', 'fk_negocio_recibe', 'DIFERENCIA'), $traslados('fk_negocio_recibe', 'fk_negocio_dueno', 'DIFERENCIA')),
        ];
    }

    /**
     * WCD-NOT-002: quién le debe a quién, una fila por par de sedes y estado.
     * 'PENDIENTE' = la cobró y no la ha entregado; 'TRANSITO' = va con el mensajero; 'DIFERENCIA' = llegó menos.
     *
     * @return list<stdClass> estado, debe_id, debe, recibe_id, recibe, cantidad, total, desde (fecha del más antiguo)
     */
    public function deudas(): array
    {
        if (! $this->activo() || ! $this->conTraslados()) {
            return [];
        }

        return ConsultaCi::filas("SELECT q.estado, q.debe AS debe_id, dipei.fn_sede_nombre(q.debe) AS debe, q.recibe AS recibe_id, dipei.fn_sede_nombre(q.recibe) AS recibe,
                count(*) AS cantidad, sum(q.valor) AS total, min(q.fecha) AS desde
            FROM (
                SELECT 'PENDIENTE' AS estado, fk_negocio_recibe AS debe, fk_negocio_dueno AS recibe, valor, fecha_pago AS fecha FROM dipei.prorroga_sede WHERE estado = 'PENDIENTE'
                UNION ALL SELECT estado, fk_negocio_recibe, fk_negocio_dueno, valor - COALESCE(valor_recibido, 0), fecha_entrega
                    FROM dipei.traslado_sede WHERE estado IN ('TRANSITO', 'DIFERENCIA')
            ) q GROUP BY q.estado, q.debe, q.recibe
            ORDER BY CASE q.estado WHEN 'PENDIENTE' THEN 0 WHEN 'DIFERENCIA' THEN 1 ELSE 2 END, min(q.fecha), 3, 5");
    }

    /**
     * WCD-NOT-003 (R-024): último día para entregar lo que se cobró en $desde. Es el siguiente día fijo del mensajero o, si no
     * hay días fijos, los días del aviso. Un día que el mes no tiene es el último de ese mes.
     *
     * @param  list<int>  $diasFijos  días del mes
     */
    public static function limite(string $desde, int $dias, array $diasFijos): string
    {
        $cobro = CarbonImmutable::parse($desde)->startOfDay();
        $fechas = [];
        foreach ([$cobro->startOfMonth(), $cobro->startOfMonth()->addMonth()] as $mes) {
            foreach ($diasFijos as $dia) {
                $fechas[] = $mes->addDays(min($dia, $mes->daysInMonth) - 1);
            }
        }
        $fechas = array_filter($fechas, fn (CarbonImmutable $f): bool => $f->greaterThan($cobro));

        return ($fechas === [] ? $cobro->addDays($dias) : min($fechas))->format('Y-m-d');
    }

    /** Días que lleva, hasta cuándo hay plazo y si ya se pasó, en palabras. @return array{dias: int, atrasado: bool, texto: string} */
    public function plazo(string $desde): array
    {
        $hoy = CarbonImmutable::today();
        $limite = CarbonImmutable::parse(self::limite($desde, $this->diasAviso(), $this->diasEntrega()));
        $dias = max(0, (int) CarbonImmutable::parse($desde)->startOfDay()->diffInDays($hoy));
        $atrasado = $limite->lessThan($hoy);
        $lleva = $dias === 0 ? 'Se cobró hoy' : 'Lleva '.$dias.($dias === 1 ? ' día' : ' días').' aquí';

        return ['dias' => $dias, 'atrasado' => $atrasado, 'texto' => $lleva.match (true) {
            $atrasado => '. ATRASADO: debió entregarse el '.$limite->format('d/m/Y').'.',
            $limite->equalTo($hoy) => '. Se debe entregar HOY.',
            default => '. Se debe entregar a más tardar el '.$limite->format('d/m/Y').'.',
        }];
    }

    private function diasAviso(): int
    {
        return $this->configuracion->entero('traslado_sede_dias_aviso', 2);
    }

    /** @return list<int> */
    private function diasEntrega(): array
    {
        return array_map(intval(...), array_values(array_filter(explode(',', $this->configuracion->valor('traslado_sede_dias_entrega', '')), is_numeric(...))));
    }

    /**
     * Aviso a los administradores (R-024): lo que otras sedes tienen sin entregar o sin confirmar hace los días configurados, o
     * pasado el día fijo, y las diferencias desde que aparecen. Las de $negocio van en avisos().
     *
     * @return list<array{texto: string, detalle: string, url: string, atrasado: bool}>
     */
    public function demorados(int $negocio): array
    {
        $avisos = [];
        foreach ($this->deudas() as $d) {
            $desde = implode('/', array_reverse(explode('-', (string) $d->desde)));
            $plazo = $this->plazo((string) $d->desde);
            if (in_array($negocio, [(int) $d->debe_id, (int) $d->recibe_id], true) || ($d->estado !== 'DIFERENCIA' && $plazo['dias'] < $this->diasAviso() && ! $plazo['atrasado'])) {
                continue;
            }
            $valor = '$'.pesos((float) $d->total);
            [$texto, $detalle] = match ($d->estado) {
                'PENDIENTE' => ["{$d->debe} tiene $valor de {$d->recibe}", str_replace(' aquí', ' sin entregarlo', $plazo['texto'])],
                'TRANSITO' => ["{$d->debe} envió $valor a {$d->recibe}", "Va con el mensajero desde el $desde y {$d->recibe} no ha confirmado que llegó."],
                default => ["Faltan $valor de {$d->debe} a {$d->recibe}", "Diferencia sin cerrar desde el $desde."],
            };
            $avisos[] = ['texto' => $texto, 'detalle' => $detalle, 'url' => base_url('cuentas_sedes?ver=reporte&sucursal='.(int) $d->debe_id), 'atrasado' => $d->estado === 'PENDIENTE' && $plazo['atrasado']];
        }

        return $avisos;
    }

    /**
     * Avisos del tablero. 'atrasado' = la sede tiene dinero ajeno y ya pasó el día de entregarlo.
     *
     * @return list<array{clave: string, texto: string, detalle: string, url: string, icono: string, urgente: bool, atrasado: bool}>
     */
    public function avisos(int $negocio): array
    {
        $textos = [
            'entregar' => ['Tiene $%2$s que NO son de esta sucursal: son de %1$s', '%3$d prórroga(s) cobradas aquí. %4$s Registre la entrega cuando se lleve la plata el mensajero.', 'fa-people-arrows'],
            'llega' => ['Vienen en camino $%2$s de %1$s', '%3$d traslado(s). Cuando llegue el mensajero, cuente el dinero y confirme la recepción.', 'fa-truck'],
            'cobrar' => ['%1$s le tiene $%2$s de %3$d prórroga(s)', 'El cliente ya pagó allá. Falta que lo entreguen al mensajero.', 'fa-hand-holding-dollar'],
            'sale' => ['En camino a %1$s: $%2$s', '%3$d traslado(s) que esa sucursal aún no confirma.', 'fa-truck'],
            'faltante' => ['Faltan $%2$s en un traslado con %1$s', '%3$d traslado(s) con diferencia por revisar.', 'fa-triangle-exclamation'],
        ];
        $ver = ['entregar' => 'entregar', 'llega' => 'recibir', 'cobrar' => 'recibir', 'sale' => 'transito', 'faltante' => 'diferencias'];
        $resumen = $this->resumen($negocio);
        $avisos = [];
        foreach ($textos as $clave => [$texto, $detalle, $icono]) {
            foreach ($resumen[$clave] as $r) {
                $plazo = $clave === 'entregar' ? $this->plazo((string) $r->desde) : ['atrasado' => false, 'texto' => ''];
                $datos = [$r->sede, pesos((float) $r->total), (int) $r->cantidad, $plazo['texto']];
                $avisos[] = ['clave' => $clave, 'texto' => vsprintf($texto, $datos), 'detalle' => vsprintf($detalle, $datos), 'url' => base_url('cuentas_sedes?ver='.$ver[$clave]),
                    'icono' => $icono, 'urgente' => $clave !== 'sale', 'atrasado' => $plazo['atrasado']];
            }
        }

        return $avisos;
    }

    /**
     * Cierre de Caja: de quién es el efectivo que debe haber al final de ese día (los días anteriores se ven como quedaron
     * ese día). Null si la sede no tenía nada con otras. 'banco' es lo que se atendió aquí ese día y entró a la cuenta de todas:
     * no está en la caja ni se entrega.
     *
     * @return array{ajeno: list<stdClass>, propio: float, total_ajeno: float, banco: float, por_recibir: float, sale: float, llega: float, faltante: float}|null
     */
    public function enCierre(int $negocio, string $fecha, float $efectivoEsperado): ?array
    {
        if (! $this->activo() || ! $this->conTraslados()) {
            return null;
        }
        $ajeno = ConsultaCi::filas("SELECT dipei.fn_sede_nombre(s.fk_negocio_dueno) AS sede, count(*) AS cantidad, sum(s.valor) AS total
            FROM dipei.prorroga_sede s
            LEFT JOIN dipei.traslado_sede t ON t.traslado_sede_id = s.fk_traslado
            WHERE s.fk_negocio_recibe = ? AND s.estado NOT IN ('ANULADA', 'BANCO') AND s.fecha_pago <= ?::date AND (t.fecha_entrega IS NULL OR t.fecha_entrega > ?::date)
            GROUP BY s.fk_negocio_dueno ORDER BY 1", [$negocio, $fecha, $fecha]);
        $r = ConsultaCi::fila("SELECT
                (SELECT COALESCE(sum(s.valor), 0) FROM dipei.prorroga_sede s LEFT JOIN dipei.traslado_sede t ON t.traslado_sede_id = s.fk_traslado
                  WHERE s.fk_negocio_dueno = n.id AND s.estado <> 'ANULADA' AND s.fecha_pago <= n.f AND (t.fecha_entrega IS NULL OR t.fecha_entrega > n.f)) AS por_recibir,
                (SELECT COALESCE(sum(t.valor), 0) FROM dipei.traslado_sede t
                  WHERE t.fk_negocio_recibe = n.id AND t.estado <> 'DEVUELTO' AND t.fecha_entrega <= n.f AND (t.fecha_recibe IS NULL OR t.fecha_recibe > n.f)) AS sale,
                (SELECT COALESCE(sum(t.valor), 0) FROM dipei.traslado_sede t
                  WHERE t.fk_negocio_dueno = n.id AND t.estado <> 'DEVUELTO' AND t.fecha_entrega <= n.f AND (t.fecha_recibe IS NULL OR t.fecha_recibe > n.f)) AS llega,
                (SELECT COALESCE(sum(t.valor - t.valor_recibido), 0) FROM dipei.traslado_sede t
                  WHERE n.id IN (t.fk_negocio_dueno, t.fk_negocio_recibe) AND t.estado = 'DIFERENCIA' AND t.fecha_recibe <= n.f) AS faltante,
                (SELECT COALESCE(sum(s.valor_banco), 0) FROM dipei.prorroga_sede s
                  WHERE s.fk_negocio_recibe = n.id AND s.estado <> 'ANULADA' AND s.fecha_pago = n.f) AS banco
            FROM (SELECT ?::integer AS id, ?::date AS f) n", [$negocio, $fecha]);
        $total = array_sum(array_map(fn (stdClass $f): float => (float) $f->total, $ajeno));
        $otros = ['por_recibir' => (float) $r->por_recibir, 'sale' => (float) $r->sale, 'llega' => (float) $r->llega, 'faltante' => (float) $r->faltante, 'banco' => (float) $r->banco];
        if ($total <= 0 && array_sum($otros) <= 0) {
            return null;
        }

        return ['ajeno' => $ajeno, 'propio' => $efectivoEsperado - $total, 'total_ajeno' => $total] + $otros;
    }

    /**
     * Prórrogas sin entregar. $mia = papel de la sede: 'dueno' (son de sus contratos) o 'recibe' (las cobró).
     *
     * @return list<stdClass>
     */
    public function pendientes(int $negocio, string $mia): array
    {
        $sede = $mia === 'dueno' ? 's.fk_negocio_dueno = ?' : 's.fk_negocio_recibe = ?';

        return ConsultaCi::filas("SELECT s.prorroga_sede_id AS id, s.fk_negocio_dueno AS dueno_id, dipei.fn_sede_nombre(s.fk_negocio_dueno) AS dueno,
                s.fk_negocio_recibe AS recibe_id, dipei.fn_sede_nombre(s.fk_negocio_recibe) AS recibe, c.compra_compra AS contrato, p.prorroga_meses AS meses, s.valor,
                s.fecha_pago, to_char(s.creado, 'HH24:MI') AS hora_pago, trim(COALESCE(pe.persona_nombre, '') || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente,
                u.usuario_usuario AS usuario_pago
            FROM dipei.prorroga_sede s
            JOIN dipei.prorroga p ON p.prorroga_id = s.fk_prorroga
            JOIN dipei.compra c ON c.compra_id = s.fk_compra
            LEFT JOIN dipei.persona pe ON pe.persona_id = c.fk_persona
            JOIN dipei.usuario u ON u.usuario_id = s.fk_usuario_pago
            WHERE $sede AND s.estado = 'PENDIENTE' ORDER BY s.fecha_pago, s.prorroga_sede_id LIMIT 500", [$negocio]);
    }

    /**
     * WCD-FIN-011: prórrogas de contratos de otra sede con algo pagado por banco, entre dos fechas. No se entregan: la lista
     * dice de qué sede es cada pago. Con $negocio null, las de todas las sucursales.
     *
     * @return list<stdClass>
     */
    public function porBanco(?int $negocio, string $desde, string $hasta): array
    {
        $sede = $negocio === null ? '' : 'AND ? IN (s.fk_negocio_dueno, s.fk_negocio_recibe)';

        return ConsultaCi::filas("SELECT dipei.fn_sede_nombre(s.fk_negocio_dueno) AS dueno, dipei.fn_sede_nombre(s.fk_negocio_recibe) AS recibe, c.compra_compra AS contrato,
                trim(COALESCE(pe.persona_nombre, '') || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente, s.fecha_pago, to_char(s.creado, 'HH24:MI') AS hora_pago,
                u.usuario_usuario AS usuario_pago, s.valor_banco AS banco, s.valor AS efectivo
            FROM dipei.prorroga_sede s
            JOIN dipei.compra c ON c.compra_id = s.fk_compra
            LEFT JOIN dipei.persona pe ON pe.persona_id = c.fk_persona
            JOIN dipei.usuario u ON u.usuario_id = s.fk_usuario_pago
            WHERE s.valor_banco > 0 AND s.estado <> 'ANULADA' AND s.fecha_pago BETWEEN ?::date AND ?::date $sede
            ORDER BY s.fecha_pago DESC, s.prorroga_sede_id DESC LIMIT 1000", $negocio === null ? [$desde, $hasta] : [$desde, $hasta, $negocio]);
    }

    /**
     * Traslados en los que participa la sede, con los contratos que llevan.
     *
     * @param  list<string>  $estados  vacío = todos
     * @return list<stdClass>
     */
    public function traslados(int $negocio, array $estados = [], ?int $id = null): array
    {
        $valores = [$negocio];
        $filtro = '';
        if ($estados !== []) {
            $filtro .= ' AND t.estado IN ('.implode(', ', array_fill(0, count($estados), '?')).')';
            array_push($valores, ...$estados);
        }
        if ($id !== null) {
            $filtro .= ' AND t.traslado_sede_id = ?';
            $valores[] = $id;
        }

        return ConsultaCi::filas("SELECT t.traslado_sede_id AS id, t.fk_negocio_dueno AS dueno_id, dipei.fn_sede_nombre(t.fk_negocio_dueno) AS dueno,
                t.fk_negocio_recibe AS recibe_id, dipei.fn_sede_nombre(t.fk_negocio_recibe) AS recibe, t.valor, t.estado, t.mensajero, t.observacion, t.nota,
                t.fecha_entrega, to_char(t.entregado, 'HH24:MI') AS hora_entrega, ue.usuario_usuario AS usuario_entrega,
                t.valor_recibido, t.fecha_recibe, to_char(t.recibido, 'HH24:MI') AS hora_recibe, ur.usuario_usuario AS usuario_recibe, t.fecha_completa,
                t.responsable, t.motivo_cierre, uc.usuario_usuario AS usuario_resuelve, to_char(t.resuelto, 'YYYY-MM-DD') AS fecha_resuelve,
                (SELECT string_agg(c.compra_compra || ' (\$' || replace(to_char(s.valor, 'FM999,999,999,990'), ',', '.') || ')', ', ' ORDER BY s.prorroga_sede_id)
                   FROM dipei.prorroga_sede s JOIN dipei.compra c ON c.compra_id = s.fk_compra WHERE s.fk_traslado = t.traslado_sede_id) AS contratos
            FROM dipei.traslado_sede t
            JOIN dipei.usuario ue ON ue.usuario_id = t.fk_usuario_entrega
            LEFT JOIN dipei.usuario ur ON ur.usuario_id = t.fk_usuario_recibe
            LEFT JOIN dipei.usuario uc ON uc.usuario_id = t.fk_usuario_resuelve
            WHERE ? IN (t.fk_negocio_dueno, t.fk_negocio_recibe) $filtro ORDER BY t.traslado_sede_id DESC LIMIT 200", $valores);
    }

    /**
     * Todas las sucursales con algo sin conciliar.
     *
     * @return list<stdClass> id, sede, entregar, recibir, transito (lo que envió y va en camino), faltante (diferencias de lo que recibió)
     */
    public function consolidado(): array
    {
        return ConsultaCi::filas("SELECT q.sede_id AS id, dipei.fn_sede_nombre(q.sede_id) AS sede, sum(q.entregar) AS entregar, sum(q.recibir) AS recibir,
                sum(q.transito) AS transito, sum(q.faltante) AS faltante
            FROM (
                SELECT fk_negocio_recibe AS sede_id, valor AS entregar, 0 AS recibir, 0 AS transito, 0 AS faltante FROM dipei.prorroga_sede WHERE estado = 'PENDIENTE'
                UNION ALL SELECT fk_negocio_dueno, 0, valor, 0, 0 FROM dipei.prorroga_sede WHERE estado = 'PENDIENTE'
                UNION ALL SELECT fk_negocio_recibe, 0, 0, valor, 0 FROM dipei.traslado_sede WHERE estado = 'TRANSITO'
                UNION ALL SELECT fk_negocio_dueno, 0, 0, 0, valor - valor_recibido FROM dipei.traslado_sede WHERE estado = 'DIFERENCIA'
            ) q GROUP BY q.sede_id ORDER BY 2");
    }

    /**
     * Cuánto cobró, entregó y recibió cada empleado entre dos fechas (por la fecha de cada paso).
     *
     * @return list<stdClass> usuario, sede (donde lo hizo), cobro, entrego, recibio
     */
    public function porEmpleado(string $desde, string $hasta): array
    {
        return ConsultaCi::filas("SELECT u.usuario_usuario AS usuario, dipei.fn_sede_nombre(q.sede) AS sede, sum(q.cobro) AS cobro, sum(q.entrego) AS entrego, sum(q.recibio) AS recibio
            FROM (
                SELECT fk_usuario_pago AS quien, fk_negocio_recibe AS sede, fecha_pago AS f, valor AS cobro, 0 AS entrego, 0 AS recibio FROM dipei.prorroga_sede WHERE estado NOT IN ('ANULADA', 'BANCO')
                UNION ALL SELECT fk_usuario_entrega, fk_negocio_recibe, fecha_entrega, 0, valor, 0 FROM dipei.traslado_sede WHERE estado <> 'DEVUELTO'
                UNION ALL SELECT fk_usuario_recibe, fk_negocio_dueno, fecha_recibe, 0, 0, valor_recibido FROM dipei.traslado_sede WHERE valor_recibido IS NOT NULL
            ) q JOIN dipei.usuario u ON u.usuario_id = q.quien
            WHERE q.f BETWEEN ?::date AND ?::date GROUP BY 1, 2 ORDER BY 2, 1", [$desde, $hasta]);
    }
}
