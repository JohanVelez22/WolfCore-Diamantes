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
    public const GRUPOS = ['LISTO' => 'Listo para remate', 'APLAZADO' => 'Aplazado', 'REVISAR' => 'Por revisar', 'RENOVADO' => 'Renovado', 'VIGENTE' => 'No entra todavía', 'PROCESADO' => 'Ya procesado'];

    public const CASOS = ['LISTO' => 'Listo', 'APLAZADO' => 'Aplazado', 'NO_REMATAR' => 'No rematar', 'PROMESA_VENCIDA' => 'Promesa vencida', 'PLAZO_VENCIDO' => 'Plazo vencido', 'POR_VERIFICAR' => 'Por verificar',
        'INCONSISTENTE' => 'Datos por corregir', 'FUERA_DEL_LOTE' => 'Falta incluirlo', 'RENOVADO' => 'Renovado', 'PAGO_OTRA_SEDE' => 'Pagó en otra sucursal', 'VIGENTE' => 'Al día', 'EN_ESPERA' => 'En espera', 'PROCESADO' => 'Ya procesado'];

    public function __construct(private Configuracion $configuracion, private ImagenesService $imagenes) {}

    public function disponible(): bool
    {
        return DB::scalar("SELECT to_regprocedure('dipei.fn_remate_confirmar(integer, integer, integer, date, character varying, character varying)') IS NOT NULL") === true;
    }

    /**
     * Todo lo que pinta la pantalla.
     *
     * @return array<string, mixed>
     */
    public function datos(int $negocio, int $usuario, string $hoy): array
    {
        $lote = $this->loteAbierto($negocio);
        $filas = $this->filas($negocio, $hoy);
        $borrador = $lote === null ? null : ConsultaCi::fila("SELECT datos, to_char(guardado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS guardado FROM dipei.remate_borrador WHERE fk_lote = ? AND fk_usuario = ?",
            [(int) $lote->lote_id, $usuario]);

        return [
            'lote' => $lote,
            'hoy' => $hoy,
            'filas' => $filas,
            'resumen' => self::resumen($filas),
            'borrador' => $borrador === null ? null : ['datos' => json_decode((string) $borrador->datos, true), 'guardado' => $borrador->guardado],
            'actualizado' => now('America/Bogota')->format('d/m/Y h:i a'),
            'proximo' => ConsultaCi::fila('SELECT proxima_fecha FROM dipei.remate_sede WHERE fk_negocio = ?', [$negocio])?->proxima_fecha,
            'alerta' => (int) $this->configuracion->valor('remate_aplazamientos_alerta', 0),
        ];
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
        $filas = DB::select("SELECT e.*, c.compra_fechaco AS original, btrim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_cedula AS documento, art.articulos, pro.numero AS renovacion, pro.fecha AS ultima
            FROM dipei.fn_remate_evaluar(?, ?) e JOIN dipei.compra c ON c.compra_id = e.compra_id LEFT JOIN dipei.persona p ON p.persona_id = e.fk_persona
            LEFT JOIN LATERAL (SELECT json_agg(json_build_object('id', d.deco_id, 'texto', btrim(d.deco_descrip), 'grupo', COALESCE(initcap(g.grupo_nombre), 'Sin categoría'), 'tipo', btrim(s.subgrupo_nombre), 'valor', d.deco_valor) ORDER BY d.deco_conse) AS articulos
                FROM dipei.deco d LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo LEFT JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo WHERE d.fk_compra = e.compra_id AND d.deco_estado) art ON true
            LEFT JOIN LATERAL (SELECT r.prorroga_numero AS numero, r.prorroga_fecha AS fecha FROM dipei.prorroga r WHERE r.fk_compra = e.compra_id AND r.prorroga_activa ORDER BY r.prorroga_id DESC LIMIT 1) pro ON true
            ORDER BY array_position(ARRAY['REVISAR','LISTO','APLAZADO','RENOVADO','PROCESADO','VIGENTE'], e.grupo::text), e.dias_vencido DESC, e.numero", [$negocio, $hoy]);

        return array_map(fn (stdClass $f): array => [
            'id' => (int) $f->compra_id, 'numero' => (int) $f->numero, 'cliente' => (string) $f->cliente, 'documento' => (string) $f->documento,
            'articulos' => json_decode((string) ($f->articulos ?? '[]'), true), 'capital' => (float) $f->capital, 'dias' => (int) $f->dias_vencido, 'vence' => $f->vence, 'original' => $f->original,
            'grupo' => $f->grupo, 'codigo' => $f->codigo, 'explicacion' => $f->explicacion, 'en_lote' => (bool) $f->en_lote,
            'meses' => (int) $f->meses_sin_pagar, 'regla' => $f->meses_regla === null ? null : (int) $f->meses_regla, 'pagados' => (int) $f->meses_pagados,
            'renovacion' => $f->renovacion === null ? null : (int) $f->renovacion, 'ultima' => $f->ultima,
            'aplazamiento' => $f->aplazamiento_id === null ? null : (int) $f->aplazamiento_id, 'compromiso' => $f->fecha_compromiso, 'aplazamientos' => (int) $f->aplazamientos, 'otra_sede' => (bool) $f->pago_otra_sede, 'pago_reciente' => (bool) $f->pago_reciente,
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
            $salida[$grupo] = ['contratos' => count($del), 'clientes' => count(array_unique(array_column($del, 'documento'))),
                'articulos' => (int) array_sum(array_map(fn (array $f): int => count($f['articulos']), $del)), 'capital' => (float) array_sum(array_column($del, 'capital'))];
        }

        return $salida;
    }

    /**
     * Resumen antes de confirmar: vuelve a evaluar y devuelve la huella que la confirmación exige.
     *
     * @return array<string, mixed>
     */
    public function paraConfirmar(int $negocio, string $hoy): array
    {
        return DB::transaction(function () use ($negocio, $hoy): array {
            // La huella y las filas salen de la misma foto de la base
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $filas = $this->filas($negocio, $hoy);
            $listos = array_values(array_filter($filas, fn (array $f): bool => $f['grupo'] === 'LISTO'));

            return ['lote' => $this->loteAbierto($negocio), 'huella' => (string) DB::scalar('SELECT dipei.fn_remate_huella(?, ?)', [$negocio, $hoy]), 'filas' => $filas, 'resumen' => self::resumen($filas), 'categorias' => self::porCategoria($listos),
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
        $prorrogas = ConsultaCi::filas("SELECT p.prorroga_id AS id, p.prorroga_numero AS numero, p.prorroga_fecha AS fecha, p.prorroga_valor AS valor, p.prorroga_meses AS meses, p.prorroga_fecha_vence AS vence, u.usuario_nombre AS usuario,
                dipei.fn_sede_nombre(s.fk_negocio_recibe) AS otra_sede, s.estado AS estado_sede
            FROM dipei.prorroga p LEFT JOIN dipei.usuario u ON u.usuario_id = p.fk_usuario LEFT JOIN dipei.prorroga_sede s ON s.fk_prorroga = p.prorroga_id AND s.estado <> 'ANULADA'
            WHERE p.fk_compra = ? AND p.prorroga_activa ORDER BY p.prorroga_id", [$id]);
        $abonos = ConsultaCi::filas('SELECT abono_fecha AS fecha, abono_valor AS valor, capital_antes, capital_despues FROM dipei.abono_capital WHERE fk_compra = ? AND abono_activo ORDER BY abono_capital_id', [$id]);
        $aplazamientos = ConsultaCi::filas("SELECT a.aplazamiento_id AS id, (a.creado AT TIME ZONE 'America/Bogota')::date AS fecha, a.motivo, a.texto, a.observacion, a.fecha_compromiso, a.estado, a.resultado, u.usuario_nombre AS usuario, a.responsable
            FROM dipei.remate_aplazamiento a JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario WHERE a.fk_compra = ? ORDER BY a.aplazamiento_id", [$id]);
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
            $linea[] = ['fecha' => $p->fecha, 'que' => 'Renovación N.º '.$p->numero, 'clase' => 'pago', 'detalle' => (int) $p->meses.((int) $p->meses === 1 ? ' mes' : ' meses').' por $'.pesos((float) $p->valor)
                .($p->otra_sede === null ? '' : '. Pagó en '.$p->otra_sede.self::dineroEntreSedes((string) $p->estado_sede)).'.'];
        }
        foreach ($abonos as $a) {
            $linea[] = ['fecha' => $a->fecha, 'que' => 'Abono a capital', 'detalle' => '$'.pesos((float) $a->valor).'. El capital pasó de $'.pesos((float) $a->capital_antes).' a $'.pesos((float) $a->capital_despues).'.', 'clase' => 'pago'];
        }
        foreach ($aplazamientos as $a) {
            $linea[] = ['fecha' => $a->fecha, 'que' => 'Aplazado: '.$a->motivo, 'detalle' => trim($a->texto.' '.$a->observacion).' ('.$a->usuario.')'.($a->resultado === null ? '' : ' '.$a->resultado), 'clase' => 'aplazado'];
        }
        usort($linea, fn (array $a, array $b): int => strcmp((string) $a['fecha'], (string) $b['fecha']));

        return [
            'contrato' => $c, 'estado' => $estado, 'articulos' => $articulos, 'aplazamientos' => array_reverse($aplazamientos), 'linea' => $linea,
            'original' => ['fecha' => $c->original, 'capital' => (float) $capitalOriginal, 'vence' => $c->vence_original],
            'ultima' => $ultima === null ? null : ['numero' => $ultima->numero, 'fecha' => $ultima->fecha, 'capital' => (float) $capitalUltima, 'vence' => $ultima->vence, 'valor' => (float) $ultima->valor, 'meses' => (int) $ultima->meses, 'sede' => $ultima->otra_sede ?? $c->sede],
            'renovaciones' => count($prorrogas), 'fotos' => $this->fotos($negocio, $id),
        ];
    }

    /** @param list<int> $compras @return list<stdClass> compra_id, numero, guardado, mensaje */
    public function aplazar(array $compras, int $negocio, int $usuario, string $hoy, string $plantilla, ?string $fecha, string $observacion, ?int $sucursal, string $responsable, bool $probar): array
    {
        return DB::select('SELECT * FROM dipei.fn_remate_aplazar(?::integer[], ?, ?, ?::date, ?, ?::date, ?, ?, ?, ?::boolean)',
            ['{'.implode(',', $compras).'}', $negocio, $usuario, $hoy, $plantilla, $fecha, $observacion, $sucursal, $responsable, $probar ? 'true' : 'false']);
    }

    public function incluir(int $compra, int $negocio, int $usuario, string $hoy, string $nota): void
    {
        DB::select('SELECT dipei.fn_remate_incluir(?, ?, ?, ?::date, ?)', [$compra, $negocio, $usuario, $hoy, $nota]);
    }

    public function preparar(int $negocio, int $usuario, string $hoy): ?int
    {
        $lote = DB::scalar('SELECT dipei.fn_remate_preparar(?, ?, ?::date)', [$negocio, $usuario, $hoy]);

        return $lote === null ? null : (int) $lote;
    }

    public function cancelar(int $lote, int $negocio, int $usuario): int
    {
        return (int) DB::scalar('SELECT dipei.fn_remate_cancelar(?, ?, ?)', [$lote, $negocio, $usuario]);
    }

    /** Devuelve el acta. Repetir la llamada devuelve la misma acta, sin otro movimiento. */
    public function confirmar(int $lote, int $negocio, int $usuario, string $hoy, string $huella, string $observacion): int
    {
        return (int) DB::transaction(fn (): mixed => DB::scalar('SELECT dipei.fn_remate_confirmar(?, ?, ?, ?::date, ?, ?)', [$lote, $negocio, $usuario, $hoy, $huella, $observacion]));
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
                a.motivo, a.texto, a.observacion, a.fecha_compromiso, a.estado, a.resultado, u.usuario_nombre AS usuario, to_char(a.creado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY') AS creado,
                (SELECT count(*) FROM dipei.remate_aplazamiento h WHERE h.fk_compra = a.fk_compra) AS veces,
                CASE WHEN a.estado <> 'VIGENTE' THEN 'cerrado' WHEN a.bloquea THEN 'verificar' WHEN a.fecha_compromiso < ?::date THEN 'vencida' WHEN a.fecha_compromiso = ?::date THEN 'hoy' WHEN a.fecha_compromiso = ?::date + 1 THEN 'manana' ELSE 'luego' END AS cuando
            FROM dipei.remate_aplazamiento a JOIN dipei.compra c ON c.compra_id = a.fk_compra LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario
            WHERE a.fk_negocio = ?".($soloPromesas ? ' AND a.es_promesa' : '')." AND (a.estado = 'VIGENTE' OR a.cerrado > now() - interval '90 days')
            ORDER BY a.estado <> 'VIGENTE', a.fecha_compromiso NULLS FIRST, a.aplazamiento_id DESC LIMIT 1000", [$hoy, $hoy, $hoy, $negocio]);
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
