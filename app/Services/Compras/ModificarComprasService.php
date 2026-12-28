<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Modificar compras de Proyectodiamantes 3.9.0: la compra a hoy (ConsultaComprasService), la parte de
 * compras/M_GuardarCompras que guarda la modificación (dipei.fn_compra_modificar, ADR-002) y compras/M_CorregirCompras
 * (corrección de datos sin valores en el mismo registro, con evento del antes y el después).
 */
class ModificarComprasService
{
    /** Estados en que se corrige: VIGENTE, PARA VENTA, SEPARADO, EN PROCESO DE REMATE. */
    public const ESTADOS_CORREGIBLES = [1, 3, 5, 8];

    public const CAMPOS_VEHICULO = ['vehiculo_placa', 'vehiculo_clase', 'vehiculo_marca', 'vehiculo_linea', 'vehiculo_modelo', 'vehiculo_color',
        'vehiculo_kilometraje', 'vehiculo_cilindraje', 'vehiculo_servicio', 'vehiculo_chasis', 'vehiculo_motor', 'vehiculo_observacion'];

    /** Compra por número del negocio y tipo con cliente, avaluador y estado, a hoy (M_ConsultaCompras::consultarCompra). */
    public function compra(mixed $numero, mixed $negocio, mixed $tipoCompra): ?stdClass
    {
        return app(ConsultaComprasService::class)->compra($numero, $negocio, $tipoCompra);
    }

    /** Tipo guardado de la compra si es de esa sede; null si no existe allí. */
    public function tipo(mixed $idCompra, mixed $negocio): ?int
    {
        $tipo = ctype_digit((string) $idCompra)
            ? ConsultaCi::fila('SELECT fk_tipo_compra FROM dipei.compra WHERE compra_id = ? AND fk_negocio = ?', [$idCompra, (int) $negocio])?->fk_tipo_compra : null;

        return $tipo === null ? null : (int) $tipo;
    }

    /**
     * dipei.fn_compra_modificar y, si devolvió un id, los artículos nuevos (o el vehículo con placa), todo o nada.
     * Los errores de la base suben como QueryException. Si el valor de la compra no queda igual a la suma de sus artículos
     * no se guarda nada (WCD-FIX-015).
     *
     *
     * @param  list<mixed>  $parametros  los 12 parámetros en su orden
     * @param  array<int|string, mixed>|null  $articulos
     *
     * @throws ModificacionRechazada
     */
    public function modificar(array $parametros, ?array $articulos, mixed $tipoCompra, mixed $idCompra): int|string
    {
        return DB::transaction(function () use ($parametros, $articulos, $tipoCompra, $idCompra): int|string {
            $antes = $this->sumaArticulos($idCompra);
            $fila = DB::selectOne('SELECT dipei.fn_compra_modificar(?::integer, ?::integer, ?::integer, ?::integer, ?::date, ?::integer, ?::numeric, ?::numeric,
                ?::varchar, ?::varchar, ?::integer, ?::varchar) AS resultado', $parametros);
            if (! $fila) {
                return 'Error';
            }
            if ($articulos && ! empty($fila->resultado) && $fila->resultado > 0) {
                if ($tipoCompra == 4) {
                    if ($articulos['vehiculo_placa']) {
                        DB::table('dipei.vehiculo')->insert(['fk_compra' => $idCompra] + $articulos);
                    }
                } else {
                    DB::table('dipei.deco')->insert(array_map(fn (array $articulo): array => [
                        'deco_conse' => $articulo['deco_conse'], 'fk_compra' => $idCompra, 'fk_subgrupo' => $articulo['fk_subgrupo'],
                        'deco_descrip' => $articulo['deco_descrip'], 'deco_peso' => $articulo['deco_peso'], 'deco_peso_oro' => $articulo['deco_peso_oro'],
                        'deco_valor' => $articulo['deco_valor'], 'deco_valminven' => empty($articulo['deco_valminven']) ? $articulo['deco_valor'] : $articulo['deco_valminven'],
                        'deco_estado' => true, 'deco_valor_min_admin' => empty($articulo['deco_valminven']) ? $articulo['deco_valor'] : $articulo['deco_valminven'],
                    ], $articulos));
                }
            }
            $despues = $tipoCompra == 4 ? null : $this->sumaArticulos($idCompra);
            if ($despues && (int) $despues->valor !== (int) $despues->suma && $despues != $antes) {
                throw new ModificacionRechazada('El valor de la compra ($'.number_format((float) $despues->valor).') no coincide con la suma de sus artículos ($'
                    .number_format((float) $despues->suma).'). No se registró ningún cambio; vuelva a consultar la compra e intente de nuevo.');
            }

            return $fila->resultado;
        });
    }

    /**
     * Valor de la compra y suma de sus artículos activos. Una compra vieja que ya venía descuadrada se puede seguir
     * modificando si el cambio no toca ni su valor ni sus artículos.
     */
    private function sumaArticulos(mixed $idCompra): ?stdClass
    {
        return ConsultaCi::fila('SELECT c.compra_valorico::bigint AS valor, (SELECT COALESCE(sum(d.deco_valor), 0)::bigint FROM dipei.deco d
            WHERE d.fk_compra = c.compra_id AND d.deco_estado) AS suma FROM dipei.compra c WHERE c.compra_id = ?', [(int) $idCompra]);
    }

    /** Valor mínimo de venta del administrador y deco_id del primer artículo de la compra. */
    public function valorMinimoAdmin(mixed $idCompra): ?stdClass
    {
        return ConsultaCi::fila('SELECT deco_valor_min_admin as valor_admin, deco_id FROM dipei.deco WHERE fk_compra = ? LIMIT 1', [$idCompra]);
    }

    /**
     * Nuevo valor mínimo de venta del administrador en los artículos de la compra, con su evento.
     *
     * @param  array<string, mixed>  $evento
     */
    public function cambiarValorMinimoAdmin(mixed $idCompra, int $valor, array $evento): void
    {
        DB::update('UPDATE dipei.deco SET deco_valor_min_admin = ? WHERE fk_compra = ?', [$valor, $idCompra]);
        DB::table('dipei.evento')->insert($evento);
    }

    /** Compra activa del negocio por número y tipo con cliente y avaluador, para corregir datos. */
    public function compraCorregible(mixed $negocio, mixed $numero, int $tipo): ?stdClass
    {
        return ConsultaCi::fila('SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.fk_estado_compra, c.compra_estado, c.compra_obser,
				c.fk_avaluador, c.fk_persona, e.estado_compra AS estado, p.persona_cedula, p.persona_nombre, p.persona_apellido,
				p.persona_telefono, p.persona_direccion, p.persona_email, p.fk_ciudad, ci.fk_estado AS fk_departamento,
				EXISTS (SELECT 1 FROM dipei.factura_detalle fd JOIN dipei.factura f ON f.factura_id = fd.fk_factura
				         WHERE fd.fk_compra = c.compra_id AND f.factura_estado) AS tiene_facturas
			FROM dipei.compra c
			LEFT JOIN dipei.estado_compra e ON e.estado_compra_id = c.fk_estado_compra
			LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona
			LEFT JOIN dipei.ciudad ci ON ci.ciudad_id = p.fk_ciudad
			WHERE c.fk_negocio = ? AND c.compra_compra = ? AND c.fk_tipo_compra = ? AND c.compra_estado
			ORDER BY c.compra_id DESC LIMIT 1', [(int) $negocio, (int) $numero, $tipo]);
    }

    /**
     * Artículos activos con su grupo y los subgrupos del mismo grupo.
     *
     * @return list<stdClass>
     */
    public function articulos(mixed $compraId): array
    {
        $filas = ConsultaCi::filas('SELECT d.deco_id, d.deco_conse, d.deco_descrip, d.deco_peso, d.deco_peso_oro, d.fk_subgrupo, s.fk_grupo,
				s.subgrupo_nombre, g.grupo_nombre
			FROM dipei.deco d JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo
			WHERE d.fk_compra = ? AND d.deco_estado ORDER BY d.deco_conse', [(int) $compraId]);
        $subgrupos = [];
        foreach ($filas as $fila) {
            $subgrupos[$fila->fk_grupo] ??= ConsultaCi::filas('SELECT subgrupo_id AS id, subgrupo_nombre AS nombre FROM dipei.subgrupo
					WHERE fk_grupo = ? ORDER BY subgrupo_nombre', [(int) $fila->fk_grupo]);
            $fila->subgrupos = $subgrupos[$fila->fk_grupo];
        }

        return $filas;
    }

    public function vehiculo(mixed $compraId): ?stdClass
    {
        return ConsultaCi::fila('SELECT vehiculo_id, '.implode(', ', self::CAMPOS_VEHICULO).' FROM dipei.vehiculo
			WHERE fk_compra = ? AND vehiculo_estado ORDER BY vehiculo_id DESC LIMIT 1', [(int) $compraId]);
    }

    public function avaluadorValido(int $avaluador, int $negocio): bool
    {
        return count(DB::select('SELECT 1 FROM dipei.avaluador WHERE avaluador_id = ? AND fk_negocio = ? AND avaluador_estado', [$avaluador, $negocio])) === 1;
    }

    public function avaluadorActual(mixed $avaluador): ?stdClass
    {
        return ConsultaCi::fila('SELECT avaluador_nombre AS nombre, COALESCE(avaluador_estado, FALSE) AS activo FROM dipei.avaluador WHERE avaluador_id = ?', [(int) $avaluador]);
    }

    public function ciudadValida(int $ciudad): bool
    {
        return count(DB::select('SELECT 1 FROM dipei.ciudad WHERE ciudad_id = ?', [$ciudad])) === 1;
    }

    /**
     * Aplica la corrección en el mismo registro y deja el evento con el antes, el después y el motivo. Si un
     * artículo no se puede cambiar no se guarda nada: antes el avaluador y el cliente cambiaban sin registro (WCD-FIX-038).
     *
     * @param  array{avaluador: int, observacion: string, cliente: ?array<string, mixed>, articulos: array<int, array<string, mixed>>, vehiculo: ?array<string, string>, motivo: string, usuario: int, negocio: int}  $nuevo
     * @return array<string, mixed> ok, mensaje y cambios
     */
    public function corregir(stdClass $c, array $nuevo): array
    {
        $antes = [];
        $despues = [];
        DB::beginTransaction();
        try {
            DB::select('SELECT 1 FROM dipei.compra WHERE compra_id = ? FOR UPDATE', [(int) $c->compra_id]);
            $cabecera = [];
            if ((int) $nuevo['avaluador'] !== (int) $c->fk_avaluador) {
                $cabecera['fk_avaluador'] = (int) $nuevo['avaluador'];
            }
            if ((string) $nuevo['observacion'] !== self::normalizar($c->compra_obser)) {
                $cabecera['compra_obser'] = $nuevo['observacion'];
            }
            if ($cabecera) {
                $antes['compra'] = array_intersect_key(['fk_avaluador' => $c->fk_avaluador, 'compra_obser' => $c->compra_obser], $cabecera);
                $despues['compra'] = $cabecera;
                DB::table('dipei.compra')->where('compra_id', (int) $c->compra_id)->update($cabecera);
            }
            if ($nuevo['cliente'] !== null && $c->fk_persona) {
                $actual = ['persona_telefono' => $c->persona_telefono, 'persona_direccion' => $c->persona_direccion,
                    'persona_email' => $c->persona_email, 'fk_ciudad' => $c->fk_ciudad];
                $persona = [];
                foreach ($nuevo['cliente'] as $campo => $valor) {
                    if ((string) $valor !== ($campo === 'persona_direccion' ? self::normalizar($actual[$campo]) : trim((string) $actual[$campo]))) {
                        $persona[$campo] = $valor;
                    }
                }
                if ($persona) {
                    $antes['persona'] = array_intersect_key($actual, $persona);
                    $despues['persona'] = $persona;
                    DB::table('dipei.persona')->where('persona_id', (int) $c->fk_persona)->update($persona);
                }
            }
            foreach ($this->articulos($c->compra_id) as $a) {
                if (! isset($nuevo['articulos'][(int) $a->deco_id])) {
                    continue;
                }
                $n = $nuevo['articulos'][(int) $a->deco_id];
                $actual = ['deco_descrip' => $a->deco_descrip, 'fk_subgrupo' => $a->fk_subgrupo, 'deco_peso' => $a->deco_peso, 'deco_peso_oro' => $a->deco_peso_oro];
                $cambio = [];
                if ($n['descrip'] !== self::normalizar($a->deco_descrip)) {
                    if (self::verdadero($c->tiene_facturas)) {
                        DB::rollBack();

                        return ['ok' => false, 'mensaje' => 'El artículo '.$a->deco_conse.' ya aparece en facturas: su descripción no se puede cambiar.'];
                    }
                    $cambio['deco_descrip'] = $n['descrip'];
                }
                if ((int) $n['subgrupo'] !== (int) $a->fk_subgrupo) {
                    $valido = false;
                    foreach ($a->subgrupos as $subgrupo) {
                        $valido = $valido || (int) $subgrupo->id === (int) $n['subgrupo'];
                    }
                    if (! $valido) {
                        DB::rollBack();

                        return ['ok' => false, 'mensaje' => 'El subgrupo del artículo '.$a->deco_conse.' debe ser del mismo grupo ('.$a->grupo_nombre.').'];
                    }
                    $cambio['fk_subgrupo'] = (int) $n['subgrupo'];
                }
                foreach (['peso' => 'deco_peso', 'peso_oro' => 'deco_peso_oro'] as $campo => $columna) {
                    $viejo = $actual[$columna] === null ? null : (float) $actual[$columna];
                    $valor = $n[$campo] === null ? null : (float) $n[$campo];
                    if ($viejo !== $valor) {
                        $cambio[$columna] = $n[$campo];
                    }
                }
                if ($cambio) {
                    $antes['deco'][$a->deco_id] = array_intersect_key($actual, $cambio);
                    $despues['deco'][$a->deco_id] = $cambio;
                    DB::table('dipei.deco')->where('deco_id', (int) $a->deco_id)->update($cambio);
                }
            }
            if ($nuevo['vehiculo'] !== null && ($vehiculo = $this->vehiculo($c->compra_id))) {
                $cambio = [];
                foreach (self::CAMPOS_VEHICULO as $campo) {
                    if (array_key_exists($campo, $nuevo['vehiculo']) && (string) $nuevo['vehiculo'][$campo] !== self::normalizar($vehiculo->$campo)) {
                        $cambio[$campo] = $nuevo['vehiculo'][$campo];
                    }
                }
                if ($cambio) {
                    $antes['vehiculo'] = array_intersect_key((array) $vehiculo, $cambio);
                    $despues['vehiculo'] = $cambio;
                    DB::table('dipei.vehiculo')->where('vehiculo_id', (int) $vehiculo->vehiculo_id)->update($cambio);
                }
            }
            if (! $despues) {
                DB::commit();

                return ['ok' => false, 'mensaje' => 'No hay cambios para guardar.'];
            }
            DB::table('dipei.evento')->insert([
                'fk_usuario' => (int) $nuevo['usuario'],
                'fk_negocio' => (int) $nuevo['negocio'],
                'evento_key' => (int) $c->compra_id,
                'evento_tabla' => 'compra',
                'evento_compra' => (int) $c->compra_id,
                'evento_operacion' => 'MODIFICACION',
                'evento_descripcion' => 'CORRIGE DATOS COMPRA',
                'evento_observacion' => mb_substr($nuevo['motivo'], 0, 200),
                'evento_cambios' => json_encode(['antes' => $antes, 'despues' => $despues], JSON_UNESCAPED_UNICODE),
            ]);
            DB::commit();
        } catch (\Throwable $error) {
            DB::rollBack();
            report($error);

            return ['ok' => false, 'mensaje' => 'No se pudo guardar la corrección.'];
        }

        return ['ok' => true, 'mensaje' => 'Datos corregidos.', 'cambios' => $despues];
    }

    /** Texto como lo guarda la corrección (mayúsculas, sin espacios repetidos). */
    public static function normalizar(mixed $texto): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $texto)), 'UTF-8');
    }

    public static function verdadero(mixed $valor): bool
    {
        return $valor === true || $valor === 't' || $valor === 'true';
    }
}
