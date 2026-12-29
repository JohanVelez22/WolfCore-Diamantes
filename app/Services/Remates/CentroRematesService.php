<?php

namespace App\Services\Remates;

use App\Services\Imagenes\ImagenesService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-REQ-011 · Centro de Remates. Las reglas viven en la base (dipei.fn_remate_evaluar y compañía): aquí solo se consulta y
 * se llaman, para que la pantalla, el resumen, la confirmación y los informes digan lo mismo. Ficha: docs/modulos/4-centro-remates.md.
 */
class CentroRematesService
{
    public const PERMISO = 160;

    public const PERMISO_CONFIRMAR = 168;

    public const PERMISO_VARIOS = 169;

    /** Cómo se llama cada grupo en la pantalla y en los informes. */
    public const GRUPOS = ['CANDIDATO' => 'Candidato', 'APLAZADO' => 'Aplazado', 'REVISAR' => 'Por revisar', 'RENOVADO' => 'Renovado', 'VIGENTE' => 'No entra todavía', 'PROCESADO' => 'Ya procesado'];

    public const CASOS = ['DISPONIBLE' => 'Disponible', 'EN_CONSIDERACION' => 'En consideración', 'PRIORITARIO' => 'Atención prioritaria', 'ESPECIAL' => 'Caso especial', 'APLAZADO' => 'Aplazado', 'NO_REMATAR' => 'No rematar',
        'PROMESA_VENCIDA' => 'Promesa vencida', 'PLAZO_VENCIDO' => 'Reevaluar', 'POR_AUTORIZAR' => 'Falta autorizar', 'POR_VERIFICAR' => 'Por verificar', 'INCONSISTENTE' => 'Datos por corregir', 'FUERA_DEL_LOTE' => 'Falta incluirlo',
        'RENOVADO' => 'Renovado', 'PAGO_OTRA_SEDE' => 'Pagó en otra sucursal', 'VIGENTE' => 'Vigente', 'EN_ESPERA' => 'En espera', 'PROCESADO' => 'Ya procesado'];

    public function __construct(private Configuracion $configuracion, private ImagenesService $imagenes) {}

    public function disponible(): bool
    {
        return DB::scalar("SELECT to_regprocedure('dipei.fn_remate_confirmar(integer, integer, integer, date, integer[], character varying, character varying)') IS NOT NULL") === true;
    }

    /**
     * Todo lo que pinta la pantalla. Sin remate preparado se puede consultar con otra fecha de evaluación.
     *
     * @return array<string, mixed>
     */
    public function datos(int $negocio, int $usuario, string $hoy, ?string $fecha = null): array
    {
        $lote = $this->loteAbierto($negocio);
        $fecha = $lote === null && $fecha !== null ? $fecha : $hoy;
        $filas = $this->filas($negocio, $fecha);
        $borrador = $lote === null ? null : ConsultaCi::fila("SELECT datos, to_char(guardado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS guardado FROM dipei.remate_borrador WHERE fk_lote = ? AND fk_usuario = ?",
            [(int) $lote->lote_id, $usuario]);

        return [
            'lote' => $lote,
            'pagos' => $this->pagos($negocio),
            'hoy' => $hoy,
            'fecha' => $lote->fecha ?? $fecha,
            'gerencia' => (bool) DB::scalar('SELECT dipei.fn_remate_gerencia(?)', [$usuario]),
            'referencia' => (int) $this->configuracion->valor('remate_meses_referencia', 5),
            'por_comprar' => (int) DB::scalar("SELECT count(*) FROM dipei.fn_remate_articulos(?) WHERE estado = 'EN_REMATE'", [$negocio]),
            'otros' => $this->otrosVencidos($negocio, $hoy),
            'filas' => $filas,
            'resumen' => self::resumen($filas),
            'borrador' => $borrador === null ? null : ['datos' => json_decode((string) $borrador->datos, true), 'guardado' => $borrador->guardado],
            'actualizado' => now('America/Bogota')->format('d/m/Y h:i a'),
            'alerta' => (int) $this->configuracion->valor('remate_aplazamientos_alerta', 0),
        ];
    }

    /**
     * Mayores y vehículos vencidos: son otra operación y se retiran uno por uno en su pantalla. Del más viejo al más nuevo.
     *
     * @return array{mayores: int, vehiculos: int, filas: list<stdClass>}
     */
    private function otrosVencidos(int $negocio, string $hoy): array
    {
        $filas = ConsultaCi::filas("SELECT c.compra_compra AS numero, c.fk_tipo_compra AS tipo, btrim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, to_char(c.compra_fecvenci, 'DD/MM/YYYY') AS vence, c.compra_valactual AS capital
            FROM dipei.compra c LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona
            WHERE c.fk_negocio = ? AND c.fk_tipo_compra IN (3, 4) AND c.compra_estado AND c.fk_estado_compra IN (1, 8) AND c.compra_fecvenci < ?::date ORDER BY c.compra_fecvenci, c.compra_id", [$negocio, $hoy]);
        $mayores = count(array_filter($filas, fn (stdClass $f): bool => (int) $f->tipo === 3));

        return ['mayores' => $mayores, 'vehiculos' => count($filas) - $mayores, 'filas' => $filas];
    }

    /** Marca que cambia cuando alguien renueva o anula una renovación de esta sede, desde cualquier sucursal (WCD-REQ-012). */
    public function pagos(int $negocio): string
    {
        return (string) DB::scalar("SELECT concat_ws('|', max(r.creado), max(r.anulada)) FROM dipei.remate_renovacion r JOIN dipei.compra c ON c.compra_id = r.fk_compra WHERE c.fk_negocio = ?", [$negocio]);
    }

    public function loteAbierto(int $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT l.lote_id, l.lote_fecha_vencidos AS fecha, u.usuario_nombre AS responsable, to_char(l.lote_creado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS creado,
                (SELECT max(a.fecha) FROM dipei.remate_acta a WHERE a.fk_negocio = l.fk_negocio) AS anterior
            FROM dipei.remate_lote l JOIN dipei.usuario u ON u.usuario_id = l.fk_usuario
            WHERE l.fk_negocio = ? AND l.lote_estado = 'A' AND l.fk_tipo_compra = 1", [$negocio]);
    }

    /**
     * Contratos de la sede ya clasificados, primero lo que pide atención.
     *
     * @return list<array<string, mixed>>
     */
    public function filas(int $negocio, string $hoy): array
    {
        $filas = DB::select("SELECT e.*, c.compra_fechaco AS original, btrim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_cedula AS documento, ap.motivo, art.articulos, pro.numero AS renovacion, pro.fecha AS ultima
            FROM dipei.fn_remate_evaluar(?, ?) e JOIN dipei.compra c ON c.compra_id = e.compra_id LEFT JOIN dipei.persona p ON p.persona_id = e.fk_persona LEFT JOIN dipei.remate_aplazamiento ap ON ap.aplazamiento_id = e.aplazamiento_id
            LEFT JOIN LATERAL (SELECT json_agg(json_build_object('id', d.deco_id, 'texto', btrim(d.deco_descrip), 'grupo', COALESCE(initcap(g.grupo_nombre), 'Sin categoría'), 'tipo', btrim(s.subgrupo_nombre), 'valor', d.deco_valor) ORDER BY d.deco_conse) AS articulos
                FROM dipei.deco d LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo LEFT JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo WHERE d.fk_compra = e.compra_id AND d.deco_estado) art ON true
            LEFT JOIN LATERAL (SELECT r.prorroga_numero AS numero, r.prorroga_fecha AS fecha FROM dipei.prorroga r WHERE r.fk_compra = e.compra_id AND r.prorroga_activa ORDER BY r.prorroga_id DESC LIMIT 1) pro ON true
            ORDER BY array_position(ARRAY['REVISAR','CANDIDATO','APLAZADO','RENOVADO','PROCESADO','VIGENTE'], e.grupo::text), e.dias_vencido DESC, e.numero", [$negocio, $hoy]);

        return array_map(fn (stdClass $f): array => [
            'id' => (int) $f->compra_id, 'numero' => (int) $f->numero, 'cliente' => (string) $f->cliente, 'documento' => (string) $f->documento,
            'articulos' => json_decode((string) ($f->articulos ?? '[]'), true), 'capital' => (float) $f->capital, 'dias' => (int) $f->dias_vencido, 'vence' => $f->vence, 'original' => $f->original,
            'grupo' => $f->grupo, 'codigo' => $f->codigo, 'explicacion' => $f->explicacion, 'en_lote' => (bool) $f->en_lote,
            'meses' => (int) $f->meses_sin_pagar, 'regla' => $f->meses_regla === null ? null : (int) $f->meses_regla, 'pagados' => (int) $f->meses_pagados,
            'renovacion' => $f->renovacion === null ? null : (int) $f->renovacion, 'ultima' => $f->ultima,
            'aplazamiento' => $f->aplazamiento_id === null ? null : (int) $f->aplazamiento_id, 'compromiso' => $f->fecha_compromiso, 'aplazamientos' => (int) $f->aplazamientos, 'otra_sede' => (bool) $f->pago_otra_sede, 'pago_reciente' => (bool) $f->pago_reciente,
            'sueltos' => (int) $f->dias_sueltos, 'siguiente' => $f->siguiente_mes, 'propuesto' => (bool) $f->propuesto, 'motivo' => $f->motivo,
        ], $filas);
    }

    /**
     * Totales por grupo. «Evaluados» son todos los contratos normales activos de la sede: a todos se les aplicó la regla.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, array{contratos: int, clientes: int, articulos: int, capital: float}>
     */
    public static function resumen(array $filas): array
    {
        $salida = [];
        foreach (['TOTAL', ...array_keys(self::GRUPOS)] as $grupo) {
            $del = $grupo === 'TOTAL' ? $filas : array_filter($filas, fn (array $f): bool => $f['grupo'] === $grupo);
            $salida[$grupo] = self::totales($del);
        }

        return $salida;
    }

    /**
     * @param  array<int, array<string, mixed>>  $filas
     * @return array{contratos: int, clientes: int, articulos: int, capital: float}
     */
    private static function totales(array $filas): array
    {
        return ['contratos' => count($filas), 'clientes' => count(array_unique(array_column($filas, 'documento'))),
            'articulos' => (int) array_sum(array_map(fn (array $f): int => count($f['articulos']), $filas)), 'capital' => (float) array_sum(array_column($filas, 'capital'))];
    }

    /**
     * Resumen de los contratos elegidos: vuelve a evaluar y devuelve la huella que la confirmación exige.
     *
     * @param  list<int>  $elegidos
     * @return array<string, mixed>
     */
    public function paraConfirmar(int $negocio, string $hoy, array $elegidos): array
    {
        return DB::transaction(function () use ($negocio, $hoy, $elegidos): array {
            // La huella y las filas salen de la misma foto de la base
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $filas = $this->filas($negocio, $hoy);
            $rematar = array_values(array_filter($filas, fn (array $f): bool => $f['grupo'] === 'CANDIDATO' && in_array($f['id'], $elegidos, true)));

            return ['lote' => $this->loteAbierto($negocio), 'huella' => (string) DB::scalar('SELECT dipei.fn_remate_huella(?, ?)', [$negocio, $hoy]), 'filas' => $filas, 'resumen' => self::resumen($filas), 'rematar' => $rematar, 'elegidos' => array_column($rematar, 'id'),
                'total' => self::totales($rematar), 'categorias' => self::porCategoria($rematar), 'ya_no' => count($elegidos) - count($rematar),
                'sin_verificar' => count(array_filter($filas, fn (array $f): bool => $f['grupo'] === 'REVISAR' && $f['en_lote']))];
        });
    }

    /**
     * Reparte artículos y capital por categoría. Un contrato con artículos de dos categorías cuenta en las dos.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{categoria: string, contratos: int, articulos: int, capital: float}>
     */
    public static function porCategoria(array $filas): array
    {
        $grupos = [];
        foreach ($filas as $f) {
            foreach ($f['articulos'] as $a) {
                $g = $a['grupo'];
                $grupos[$g] ??= ['categoria' => $g, 'contratos' => [], 'articulos' => 0, 'capital' => 0.0];
                $grupos[$g]['contratos'][$f['id']] = true;
                $grupos[$g]['articulos']++;
                $grupos[$g]['capital'] += (float) $a['valor'];
            }
        }
        usort($grupos, fn (array $a, array $b): int => $b['capital'] <=> $a['capital']);

        return array_map(fn (array $g): array => ['contratos' => count($g['contratos'])] + $g, $grupos);
    }

    /**
     * Ficha y comparador de un contrato: original, última renovación, situación de hoy y la línea de tiempo.
     *
     * @return array<string, mixed>|null
     */
    public function contrato(int $id, int $negocio, string $hoy): ?array
    {
        $c = ConsultaCi::fila("SELECT c.compra_id, c.compra_compra AS numero, c.compra_fechaco AS original, c.compra_plazo AS plazo, c.compra_fecvenci AS vence, c.compra_valorico AS capital, c.compra_sobre AS tasa,
                dipei.fn_vencimiento(c.compra_fechaco, c.compra_plazo) AS vence_original, dipei.fn_sede_nombre(c.fk_negocio) AS sede, u.usuario_nombre AS responsable, c.compra_obser AS observacion,
                btrim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_cedula AS documento, p.persona_telefono AS telefono
            FROM dipei.compra c LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona LEFT JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario WHERE c.compra_id = ? AND c.fk_negocio = ? AND c.fk_tipo_compra = 1", [$id, $negocio]);
        if ($c === null) {
            return null;
        }
        $estado = ConsultaCi::fila('SELECT * FROM dipei.fn_remate_evaluar(?, ?) WHERE compra_id = ?', [$negocio, $hoy, $id]);
        $prorrogas = ConsultaCi::filas("SELECT p.prorroga_id AS id, p.prorroga_numero AS numero, p.prorroga_fecha AS fecha, p.prorroga_valor AS valor, p.prorroga_meses AS meses, p.prorroga_fecha_vence AS vence, u.usuario_nombre AS usuario, to_char(p.prorroga_fecha_creacion, 'HH24:MI:SS') AS hora,
                dipei.fn_sede_nombre(s.fk_negocio_recibe) AS otra_sede, s.estado AS estado_sede
            FROM dipei.prorroga p LEFT JOIN dipei.usuario u ON u.usuario_id = p.fk_usuario LEFT JOIN dipei.prorroga_sede s ON s.fk_prorroga = p.prorroga_id AND s.estado <> 'ANULADA'
            WHERE p.fk_compra = ? AND p.prorroga_activa ORDER BY p.prorroga_id", [$id]);
        $remates = DB::select('SELECT * FROM dipei.fn_contrato_remates(?)', [$id]);
        $renovo = array_column(array_filter($remates, fn (stdClass $m): bool => $m->fk_prorroga !== null && ! $m->anulada), null, 'fk_prorroga');
        $abonos = ConsultaCi::filas('SELECT abono_fecha AS fecha, abono_valor AS valor, capital_antes, capital_despues FROM dipei.abono_capital WHERE fk_compra = ? AND abono_activo ORDER BY abono_capital_id', [$id]);
        $aplazamientos = ConsultaCi::filas("SELECT a.aplazamiento_id AS id, (a.creado AT TIME ZONE 'America/Bogota')::date AS fecha, to_char(a.creado AT TIME ZONE 'America/Bogota', 'HH24:MI:SS') AS hora, a.motivo, a.texto, a.observacion, a.fecha_compromiso, a.estado, a.resultado, u.usuario_nombre AS usuario, q.usuario_nombre AS autoriza
            FROM dipei.remate_aplazamiento a JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario LEFT JOIN dipei.usuario q ON q.usuario_id = a.fk_usuario_autoriza WHERE a.fk_compra = ? ORDER BY a.aplazamiento_id", [$id]);
        $articulos = ConsultaCi::filas('SELECT d.deco_id AS id, btrim(d.deco_descrip) AS texto, btrim(s.subgrupo_nombre) AS tipo, d.deco_peso AS peso, d.deco_valor AS valor FROM dipei.deco d LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo WHERE d.fk_compra = ? AND d.deco_estado ORDER BY d.deco_conse', [$id]);
        $ultima = end($prorrogas) ?: null;
        $capitalOriginal = $abonos === [] ? $c->capital : $abonos[0]->capital_antes;
        $capitalUltima = $c->capital;
        foreach ($abonos as $abono) {
            if ($ultima !== null && $abono->fecha > $ultima->fecha) {
                $capitalUltima = $abono->capital_antes;
                break;
            }
        }
        $linea = [['fecha' => $c->original, 'que' => 'Contrato original', 'detalle' => 'Por $'.pesos((float) $capitalOriginal).', con plazo de '.(int) $c->plazo.' meses.', 'clase' => 'original']];
        foreach ($prorrogas as $p) {
            $linea[] = ['fecha' => $p->fecha, 'hora' => $p->hora, 'que' => 'Renovación N.º '.$p->numero, 'clase' => 'pago', 'detalle' => (int) $p->meses.((int) $p->meses === 1 ? ' mes' : ' meses').' por $'.pesos((float) $p->valor)
                .($p->otra_sede === null ? '' : '. Pagó en '.$p->otra_sede.self::dineroEntreSedes((string) $p->estado_sede)).'.'.self::comoQuedo($renovo[$p->id] ?? null)];
        }
        foreach ($remates as $m) {
            if ($m->fk_prorroga === null || $m->anulada) {
                $linea[] = ['fecha' => $m->fecha, 'hora' => substr((string) $m->momento, 11, 8), 'que' => $m->anulada ? 'Renovación anulada' : ($m->movimiento === 'ENTRADA' ? 'Entró a remate' : 'Salió de remate'), 'detalle' => $m->motivo.'.'.($m->usuario === null ? '' : ' Registró: '.$m->usuario.'.'), 'clase' => 'remate'];
            }
        }
        foreach ($abonos as $a) {
            $linea[] = ['fecha' => $a->fecha, 'hora' => '24', 'que' => 'Abono a capital', 'detalle' => '$'.pesos((float) $a->valor).'. El capital pasó de $'.pesos((float) $a->capital_antes).' a $'.pesos((float) $a->capital_despues).'.', 'clase' => 'pago'];
        }
        foreach ($aplazamientos as $a) {
            $linea[] = ['fecha' => $a->fecha, 'hora' => $a->hora, 'que' => 'Aplazado: '.$a->motivo, 'detalle' => trim($a->texto.' '.$a->observacion).' Registró: '.$a->usuario.'. '.($a->autoriza === null ? 'Sin autorizar.' : 'Autorizó: '.$a->autoriza.'.').($a->resultado === null ? '' : ' '.$a->resultado), 'clase' => 'aplazado'];
        }
        usort($linea, fn (array $a, array $b): int => strcmp($a['fecha'].($a['hora'] ?? ''), $b['fecha'].($b['hora'] ?? '')));

        return [
            'contrato' => $c, 'estado' => $estado, 'meses' => DB::selectOne('SELECT * FROM dipei.fn_contrato_meses(?, ?)', [$id, $hoy]), 'articulos' => $articulos, 'aplazamientos' => array_reverse($aplazamientos), 'linea' => $linea,
            'original' => ['fecha' => $c->original, 'capital' => (float) $capitalOriginal, 'vence' => $c->vence_original],
            'ultima' => $ultima === null ? null : ['numero' => $ultima->numero, 'fecha' => $ultima->fecha, 'capital' => (float) $capitalUltima, 'vence' => $ultima->vence, 'valor' => (float) $ultima->valor, 'meses' => (int) $ultima->meses, 'sede' => $ultima->otra_sede ?? $c->sede,
                'abonos' => (float) array_sum(array_map(fn (stdClass $a): float => $a->fecha > $ultima->fecha ? 0.0 : (float) $a->valor, $abonos))],
            'abonos' => (float) array_sum(array_map(fn (stdClass $a): float => (float) $a->valor, $abonos)),
            'renovaciones' => count($prorrogas), 'fotos' => $this->fotos($negocio, $id),
        ];
    }

    /** Lo que debía, lo que quedó debiendo y si con ese pago salió de remate. */
    private static function comoQuedo(?stdClass $m): string
    {
        if ($m === null || $m->habiles === null) {
            return '';
        }

        return ' Debía '.(int) $m->debidos.' y quedó '.((int) $m->pendientes === 0 ? 'al día' : 'debiendo '.(int) $m->pendientes.', con plazo hasta el '.date('d/m/Y', (int) strtotime((string) $m->habiles_hasta)))
            .($m->movimiento === 'SALIDA' ? '. Con este pago salió de remate.' : '.');
    }

    /** @param list<int> $compras @return list<stdClass> compra_id, numero, guardado, mensaje */
    public function aplazar(array $compras, int $negocio, int $usuario, string $hoy, string $plantilla, ?string $fecha, string $observacion, ?int $sucursal): array
    {
        return DB::select('SELECT * FROM dipei.fn_remate_aplazar(?::integer[], ?, ?, ?::date, ?, ?::date, ?, ?)',
            ['{'.implode(',', $compras).'}', $negocio, $usuario, $hoy, $plantilla, $fecha, $observacion, $sucursal]);
    }

    /** @param list<int> $aplazamientos */
    public function autorizar(array $aplazamientos, int $negocio, int $usuario, bool $aprueba, string $nota): int
    {
        return (int) DB::scalar('SELECT dipei.fn_remate_autorizar(?::integer[], ?, ?, ?::boolean, ?)', ['{'.implode(',', $aplazamientos).'}', $negocio, $usuario, $aprueba ? 'true' : 'false', $nota]);
    }

    public function incluir(int $compra, int $negocio, int $usuario, string $hoy, string $nota): void
    {
        DB::select('SELECT dipei.fn_remate_incluir(?, ?, ?, ?::date, ?)', [$compra, $negocio, $usuario, $hoy, $nota]);
    }

    public function preparar(int $negocio, int $usuario, string $hoy, string $fecha): ?int
    {
        $lote = DB::scalar('SELECT dipei.fn_remate_preparar(?, ?, ?::date, ?::date)', [$negocio, $usuario, $hoy, $fecha]);

        return $lote === null ? null : (int) $lote;
    }

    public function cancelar(int $lote, int $negocio, int $usuario): int
    {
        return (int) DB::scalar('SELECT dipei.fn_remate_cancelar(?, ?, ?)', [$lote, $negocio, $usuario]);
    }

    /**
     * Remata los elegidos y devuelve el acta. Repetir la llamada devuelve la misma acta, sin otro movimiento.
     *
     * @param  list<int>  $elegidos
     */
    public function confirmar(int $lote, int $negocio, int $usuario, string $hoy, array $elegidos, string $huella, string $observacion): int
    {
        return (int) DB::transaction(fn (): mixed => DB::scalar('SELECT dipei.fn_remate_confirmar(?, ?, ?, ?::date, ?::integer[], ?, ?)', [$lote, $negocio, $usuario, $hoy, '{'.implode(',', $elegidos).'}', $huella, $observacion]));
    }

    /** @param array<string, mixed> $datos */
    public function guardarBorrador(int $lote, int $negocio, int $usuario, array $datos): string
    {
        return (string) DB::scalar("SELECT to_char(dipei.fn_remate_borrador_guardar(?, ?, ?, ?::jsonb) AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am')", [$lote, $negocio, $usuario, json_encode($datos)]);
    }

    /** @return list<stdClass> motivos en uso */
    public function plantillas(bool $todas = false): array
    {
        return ConsultaCi::filas('SELECT * FROM dipei.remate_plantilla'.($todas ? '' : ' WHERE activo').' ORDER BY orden, codigo');
    }

    /** @return list<stdClass> id, sede */
    public function sedes(int $negocio): array
    {
        return ConsultaCi::filas('SELECT negocio_id AS id, dipei.fn_sede_nombre(negocio_id) AS sede FROM dipei.negocio WHERE negocio_estado AND negocio_id <> ? ORDER BY 2', [$negocio]);
    }

    /**
     * Aplazamientos y promesas de la sede.
     *
     * @param  bool  $soloPromesas  promesas del cliente, sin las verificaciones ni las autorizaciones
     * @return list<stdClass> con cuando: vencida, hoy, manana, luego, verificar o cerrado
     */
    public function seguimiento(int $negocio, string $hoy, bool $soloPromesas): array
    {
        return ConsultaCi::filas("SELECT a.aplazamiento_id AS id, a.fk_compra, c.compra_compra AS numero, btrim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_telefono AS telefono, c.compra_valorico AS capital,
                a.motivo, a.texto, a.observacion, a.fecha_compromiso, a.estado, a.resultado, u.usuario_nombre AS usuario, to_char(a.creado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS creado, q.usuario_nombre AS autoriza, to_char(a.autorizado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS autorizado,
                (SELECT count(*) FROM dipei.remate_aplazamiento h WHERE h.fk_compra = a.fk_compra) AS veces,
                CASE WHEN a.estado = 'PROPUESTO' THEN 'autorizar' WHEN a.estado <> 'VIGENTE' THEN 'cerrado' WHEN a.bloquea THEN 'verificar' WHEN a.fecha_compromiso < ?::date THEN 'vencida' WHEN a.fecha_compromiso = ?::date THEN 'hoy' WHEN a.fecha_compromiso = ?::date + 1 THEN 'manana' ELSE 'luego' END AS cuando
            FROM dipei.remate_aplazamiento a JOIN dipei.compra c ON c.compra_id = a.fk_compra LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario LEFT JOIN dipei.usuario q ON q.usuario_id = a.fk_usuario_autoriza
            WHERE a.fk_negocio = ?".($soloPromesas ? ' AND a.es_promesa' : '')." AND (a.cerrado IS NULL OR a.cerrado > now() - interval '90 days')
            ORDER BY a.estado <> 'PROPUESTO', a.estado <> 'VIGENTE', a.fecha_compromiso NULLS FIRST, a.aplazamiento_id DESC LIMIT 1000", [$hoy, $hoy, $hoy, $negocio]);
    }

    private static function dineroEntreSedes(string $estado): string
    {
        return in_array($estado, ['PENDIENTE', 'TRANSITO', 'DIFERENCIA'], true) ? ' (el dinero todavía no ha llegado; el pago ya cuenta)' : '';
    }

    /** @return list<int> números de foto del contrato */
    private function fotos(int $negocio, int $compra): array
    {
        $numeros = [];
        foreach (glob($this->imagenes->carpeta($negocio, $compra).'/'.$compra.'_*.jpg') ?: [] as $archivo) {
            if (preg_match('/_(\d*)\.jpg$/', $archivo, $m)) {
                $numeros[] = (int) $m[1];
            }
        }
        sort($numeros);

        return $numeros;
    }
}
