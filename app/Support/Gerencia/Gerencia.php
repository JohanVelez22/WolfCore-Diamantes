<?php

namespace App\Support\Gerencia;

use App\Support\CodeIgniter\SesionCi;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Utilidades comunes de las pantallas de Gerencia: helpers/gerencia_helper.php de Proyectodiamantes 3.9.0
 * (respuesta JSON, solo AJAX, fecha de trabajo y período de consulta validado).
 */
class Gerencia
{
    /**
     * ger_clases(): clases de las tablas por clase, en el orden en que se muestran.
     *
     * @var array<string, string>
     */
    public const CLASES = ['ORO' => 'Oro', 'PLATA' => 'Plata', 'VARIOS' => 'Varios', 'VEHICULOS' => 'Vehículos'];

    public function __construct(private SesionCi $sesion) {}

    /**
     * ger_json(): JSON con <, >, & y comillas escapados, con el estado HTTP dado.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function json(array $datos, int $estado = 200): Response
    {
        $cuerpo = (string) json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return response($cuerpo, $estado, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /** ger_solo_ajax(): los endpoints de datos solo se llaman por AJAX o con Accept: application/json (si no, 404). */
    public static function soloAjax(Request $request): void
    {
        if ($request->header('X-Requested-With') !== 'XMLHttpRequest' && stripos((string) $request->header('Accept'), 'application/json') === false) {
            abort(404);
        }
    }

    /** ger_fecha_valida(): AAAA-MM-DD válida o null. */
    public static function fechaValida(mixed $valor): ?string
    {
        $v = is_scalar($valor) ? (string) $valor : '';
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $v;
    }

    /** ger_fecha_trabajo(): fecha de trabajo de la sesión o la de hoy. */
    public function fechaTrabajo(): string
    {
        return self::fechaValida($this->sesion->get('fechaUsuario')) ?: date('Y-m-d');
    }

    /**
     * ger_periodo(): desde/hasta (GET y luego POST, como get_post). Por defecto, el mes de la fecha de trabajo.
     * Máximo 732 días. El período anterior tiene la misma duración (si es un mes completo, el mes anterior).
     *
     * @return array{desde: string, hasta: string, ant_desde: string, ant_hasta: string, dias: int}
     */
    public function periodo(Request $request): array
    {
        $f = $this->fechaTrabajo();
        $valor = fn (string $campo): mixed => $request->query->has($campo) ? $request->query->all()[$campo] : $request->request->all()[$campo] ?? null;
        $desde = self::fechaValida($valor('desde')) ?: date('Y-m-01', (int) strtotime($f));
        $hasta = self::fechaValida($valor('hasta')) ?: date('Y-m-t', (int) strtotime($f));
        if ($hasta < $desde) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        if ((strtotime($hasta) - strtotime($desde)) / 86400 > 731) {
            $desde = date('Y-m-d', (int) strtotime($hasta.' -731 day'));
        }
        $dias = (int) round((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
        if (substr($desde, 8) === '01' && $hasta === date('Y-m-t', (int) strtotime($desde))) {
            $antDesde = date('Y-m-01', (int) strtotime($desde.' -1 month'));
            $antHasta = date('Y-m-t', (int) strtotime($antDesde));
        } else {
            $antHasta = date('Y-m-d', (int) strtotime($desde.' -1 day'));
            $antDesde = date('Y-m-d', (int) strtotime($antHasta.' -'.($dias - 1).' day'));
        }

        return ['desde' => $desde, 'hasta' => $hasta, 'ant_desde' => $antDesde, 'ant_hasta' => $antHasta, 'dias' => $dias];
    }

    /**
     * ger_sql_clase(): LATERAL con la clase (VEHICULOS si el tipo es 4; si no, la pureza del artículo de mayor
     * valor: ORO / PLATA; sin pureza, VARIOS), el peso y el número de artículos de la compra con alias $alias.
     * Sin entrada del usuario. Uso: "... FROM dipei.compra c ".Gerencia::sqlClase('c') y cl.clase, cl.peso, cl.articulos.
     */
    public static function sqlClase(string $alias = 'c'): string
    {
        return " LEFT JOIN LATERAL (SELECT CASE WHEN {$alias}.fk_tipo_compra = 4 THEN 'VEHICULOS'
				ELSE COALESCE((array_agg(op.pureza_clase ORDER BY d.deco_valor DESC, d.deco_conse))[1], 'VARIOS') END AS clase,
				COALESCE(sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)), 0) AS peso, count(d.deco_id) AS articulos
			FROM dipei.deco d
			LEFT JOIN dipei.oro_pureza_subgrupo ps ON ps.fk_subgrupo = d.fk_subgrupo
			LEFT JOIN dipei.oro_pureza op ON op.pureza_id = ps.fk_pureza
			WHERE d.fk_compra = {$alias}.compra_id) cl ON true ";
    }
}
