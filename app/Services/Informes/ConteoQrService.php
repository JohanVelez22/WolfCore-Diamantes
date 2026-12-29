<?php

namespace App\Services\Informes;

use App\Services\Gerencia\VitrinaService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-REQ-017 · Conteo del inventario leyendo el QR de las etiquetas, sobre las tablas de la antigua aplicación del celular
 * (dipei.inventario e inventario_detalle). Escribe solo con dipei.fn_conteo_*. Ficha: docs/modulos/9-conteo-qr.md.
 */
class ConteoQrService
{
    public const PERMISO = 171;

    /** Máximo de artículos por lista. */
    public const LIMITE = 100;

    private const ARTICULO = "COALESCE((SELECT string_agg(btrim(d.deco_descrip), ' + ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado), 'Sin descripción') AS descripcion";

    /** Estados que se cuentan: vigente, para venta, separado y vencido (los de fn_nuevo_inventario). */
    private const EN_INVENTARIO = '1, 3, 5, 8';

    public function __construct(private UbicacionArticulo $ubicacion) {}

    public function disponible(): bool
    {
        return DB::getDriverName() === 'pgsql' && ConsultaCi::fila("SELECT to_regclass('dipei.inventario_conteo') IS NOT NULL AS hay")?->hay === 't';
    }

    /** Conteo abierto de la sede: id, alcance, usuario, abierto; null si no hay. */
    public function abierto(int $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT q.fk_inventario AS id, q.alcance, u.usuario_nombre AS usuario, to_char(q.abierto AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH24:MI') AS abierto
            FROM dipei.inventario_conteo q JOIN dipei.usuario u ON u.usuario_id = q.fk_usuario WHERE q.fk_negocio = ? AND q.estado = 'ABIERTO'", [$negocio]);
    }

    /** Cuánto se contaría hoy. @return array{almacen: int, contratos: int} */
    public function porContar(int $negocio): array
    {
        $f = ConsultaCi::fila('SELECT count(*) FILTER (WHERE c.fk_tipo_compra IN (2, 5)) AS almacen, count(*) FILTER (WHERE c.fk_tipo_compra NOT IN (2, 5)) AS contratos
            FROM dipei.compra c WHERE '.UbicacionArticulo::enSede('c', $negocio).' AND c.compra_estado AND c.fk_estado_compra IN ('.self::EN_INVENTARIO.')');

        return ['almacen' => (int) $f?->almacen, 'contratos' => (int) $f?->contratos];
    }

    /** Avance del conteo. @return array{leidos: int, total: int, salieron: int} salieron: sin leer que ya no están en inventario */
    public function avance(int $conteo): array
    {
        $f = ConsultaCi::fila('SELECT count(*) AS total, count(*) FILTER (WHERE d.invdetalle_estado) AS leidos,
                count(*) FILTER (WHERE NOT d.invdetalle_estado AND (NOT c.compra_estado OR c.fk_estado_compra NOT IN ('.self::EN_INVENTARIO.'))) AS salieron
            FROM dipei.inventario_detalle d JOIN dipei.compra c ON c.compra_id = d.fk_compra WHERE d.fk_inventario = ?', [$conteo]);

        return ['leidos' => (int) $f?->leidos, 'total' => (int) $f?->total, 'salieron' => (int) $f?->salieron];
    }

    /**
     * Artículos del conteo, leídos (los últimos primero) o sin leer, con búsqueda por número o descripción.
     *
     * @return list<stdClass> id, numero, almacen, tipo, descripcion, hoy, salio, hora
     */
    public function lista(int $conteo, bool $leidos, string $buscar = ''): array
    {
        $parametros = [$conteo];
        $filtro = '';
        if ($buscar !== '') {
            $filtro = " AND (c.compra_compra::text = ? OR EXISTS (SELECT 1 FROM dipei.deco x WHERE x.fk_compra = c.compra_id AND x.deco_descrip ILIKE ? ESCAPE '!'))";
            array_push($parametros, $buscar, '%'.VitrinaService::escaparLike($buscar).'%');
        }

        return ConsultaCi::filas('SELECT c.compra_id AS id, c.compra_compra AS numero, c.fk_tipo_compra IN (2, 5) AS almacen, tc.descripcion_compra AS tipo, '.self::ARTICULO.', ec.estado_compra AS hoy,
                NOT c.compra_estado OR c.fk_estado_compra NOT IN ('.self::EN_INVENTARIO.") AS salio, to_char(i.invdetalle_fecha AT TIME ZONE 'America/Bogota', 'HH24:MI') AS hora
            FROM dipei.inventario_detalle i JOIN dipei.compra c ON c.compra_id = i.fk_compra
            JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
            WHERE i.fk_inventario = ? AND ".($leidos ? '' : 'NOT ').'i.invdetalle_estado'.$filtro.'
            ORDER BY '.($leidos ? 'i.invdetalle_fecha DESC, ' : '').'c.compra_compra, c.compra_id LIMIT '.self::LIMITE, $parametros);
    }

    /**
     * Compras con ese número que se pueden contar en la sede. El número se repite entre tipos y entre sedes: puede haber varias.
     *
     * @return list<stdClass> id, numero, tipo, descripcion
     */
    public function porNumero(int $negocio, int $numero, bool $soloAlmacen): array
    {
        return ConsultaCi::filas('SELECT c.compra_id AS id, c.compra_compra AS numero, tc.descripcion_compra AS tipo, '.self::ARTICULO.'
            FROM dipei.compra c JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra
            WHERE c.compra_compra = ? AND '.UbicacionArticulo::enSede('c', $negocio).' AND c.compra_estado AND c.fk_estado_compra IN ('.self::EN_INVENTARIO.')'
            .($soloAlmacen ? ' AND c.fk_tipo_compra IN (2, 5)' : '').' ORDER BY c.fk_tipo_compra, c.compra_id', [$numero]);
    }

    /** Lo que se le muestra a la persona de una compra; null si no existe. aqui: está hoy en $negocio. */
    public function articulo(int $compra, int $negocio): ?stdClass
    {
        return ConsultaCi::fila('SELECT c.compra_id AS id, c.compra_compra AS numero, c.fk_tipo_compra AS tipo_id, tc.descripcion_compra AS tipo, '.self::ARTICULO.', ec.estado_compra AS hoy, c.fk_negocio,
                '.UbicacionArticulo::enSede('c', $negocio).' AS aqui
            FROM dipei.compra c JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
            WHERE c.compra_id = ?', [$compra]);
    }

    public function abrir(int $usuario, int $negocio, string $alcance): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_conteo_abrir(?, ?, ?) AS id', [$usuario, $negocio, $alcance])->id;
    }

    /** Resultado de dipei.fn_conteo_leer: CONTADO, REPETIDO, AGREGADO, QUITADO, SIN_LEER o por qué no se cuenta. */
    public function leer(int $conteo, int $negocio, int $compra, bool $quitar = false): string
    {
        return DB::selectOne('SELECT dipei.fn_conteo_leer(?, ?, ?, ?::boolean) AS r', [$conteo, $negocio, $compra, $quitar ? 't' : 'f'])->r;
    }

    /** Cierra el conteo y devuelve cuántos faltan; con motivo lo descarta. */
    public function terminar(int $conteo, int $negocio, int $usuario, ?string $motivo = null): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_conteo_terminar(?, ?, ?, ?) AS faltan', [$conteo, $negocio, $usuario, $motivo])->faltan;
    }

    /** Frase para la persona según el resultado. */
    public function mensaje(string $resultado, ?stdClass $articulo): string
    {
        return match ($resultado) {
            'CONTADO' => 'Contado.',
            'AGREGADO' => 'Contado. Entró después de abrir el conteo.',
            'REPETIDO' => 'Ya estaba contado.',
            'QUITADO' => 'Se quitó la lectura: vuelve a quedar sin leer.',
            'SIN_LEER' => 'Ese artículo no estaba leído.',
            'NO_SE_CUENTA' => 'Es un contrato y este conteo es solo del almacén.',
            'YA_SALIO' => 'No se contó: en el programa está '.($articulo->hoy ?? 'fuera del inventario').'. Aparte el artículo y avise.',
            'OTRA_SEDE', 'EN_CAMINO' => 'No se contó: '.(($articulo ? $this->ubicacion->aviso($articulo->id) : null) ?? 'el artículo es de otra sede.').' Aparte el artículo y avise.',
            default => 'Ese código no corresponde a ningún artículo del programa.',
        };
    }
}
