<?php

namespace App\Http\Controllers\Busqueda;

use App\Http\Controllers\Controller;
use App\Services\Busqueda\BusquedaGlobalService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Búsqueda global (Ctrl+K desde cualquier pantalla): GET buscar_global?q= (solo AJAX/JSON, con sesión).
 * Migrado de misc/C_BusquedaGlobal (Proyectodiamantes 3.9.0). Devuelve tres grupos, cada uno solo con lo
 * que el usuario puede abrir: pantallas de su menú, contratos/compras por número y clientes.
 * Respuesta: {ok, q, grupos:[{clave, titulo, items:[{titulo, detalle, icono, acciones}]}]}.
 */
class BusquedaGlobalController extends Controller
{
    /** Por tipo de compra: id de menú de cada pantalla */
    private const CONSULTA = [1 => 52, 3 => 53, 4 => 54, 2 => 55, 5 => 56];

    private const RUTA_CONSULTA = [1 => 'consulta_compras', 3 => 'consulta_compras_mayores', 4 => 'consulta_compras_vehiculos',
        2 => 'consulta_compras_almacen', 5 => 'consulta_compras_almacen_mayores'];

    private const RENOVAR = [1 => 9, 3 => 10, 4 => 11];

    private const RETIRAR = [1 => 13, 3 => 14, 4 => 15];

    private const VENDER = [2 => 17, 5 => 18];

    private const SEPARAR = [2 => 20, 5 => 21];

    private const ABONAR = [2 => 23, 5 => 24];

    private const MODIFICAR = [1 => 43, 3 => 44, 4 => 45, 2 => 46, 5 => 47];

    private const TIPOS = [1 => 'Contrato', 3 => 'Contrato mayor', 4 => 'Contrato vehículo', 2 => 'Compra directa', 5 => 'Compra directa mayor'];

    private const PERMISOS_CLIENTE = [51, 86, 107];

    private const PERMISO_FICHA = 107;

    public function __construct(private BusquedaGlobalService $busqueda, private SesionCi $sesion, private Permisos $permisos) {}

    public function buscar(Request $request): Response
    {
        if (! Vista::esAjax($request) && stripos((string) $request->headers->get('Accept'), 'application/json') === false) {
            abort(404);
        }
        $q = $request->query('q');
        $q = trim((string) preg_replace('/\s+/u', ' ', is_string($q) ? $q : ''));
        $q = mb_substr($q, 0, 60);
        $grupos = $this->resultados($q);
        $json = json_encode(['ok' => true, 'q' => $q, 'grupos' => $grupos],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return response((string) $json, 200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Grupos de resultados para un texto ya limpio, solo con lo que el usuario puede abrir.
     * La usan buscar_global y Diamantes AI (solo lectura).
     *
     * @return list<array<string, mixed>>
     */
    public function resultados(string $q): array
    {
        $grupos = [];
        if (mb_strlen($q) >= 2) {
            $negocio = (int) $this->sesion->get('negocioId');
            $this->agregar($grupos, 'pantallas', 'Pantallas', $this->pantallas($q));
            if (ctype_digit($q)) {
                $this->agregar($grupos, 'contratos', 'Contratos y compras', $this->contratos($negocio, $q));
            }
            if ($this->tieneAlguno(self::PERMISOS_CLIENTE) && (ctype_digit($q) ? strlen($q) >= 3 : mb_strlen($q) >= 3)) {
                $this->agregar($grupos, 'clientes', 'Clientes', $this->clientes($negocio, $q));
            }
        }

        return $grupos;
    }

    /**
     * Opciones del menú de la sesión cuyo nombre contiene todas las palabras (máximo 6).
     *
     * @return list<array<string, mixed>>
     */
    private function pantallas(string $q): array
    {
        $palabras = preg_split('/\s+/u', $this->normalizar($q)) ?: [];
        $items = [];
        foreach (['menuNivel1', 'menuNivel2', 'menuNivel3'] as $nivel) {
            foreach ((array) $this->sesion->get($nivel) as $m) {
                if (! is_object($m) || empty($m->menu_link) || $m->menu_link === 'f' || empty($m->menu_referencia)) {
                    continue;
                }
                $nombre = trim(isset($m->menu_nombre_largo) && $m->menu_nombre_largo !== '' ? $m->menu_nombre_largo : $m->menu_nombre);
                $texto = $this->normalizar($nombre.' '.$m->menu_nombre);
                foreach ($palabras as $p) {
                    if (! str_contains($texto, $p)) {
                        continue 2;
                    }
                }
                $items[$m->menu_referencia] = ['titulo' => $nombre, 'detalle' => '', 'icono' => (string) $m->menu_icono,
                    'acciones' => [$this->accion('Abrir', $m->menu_referencia)]];
            }
        }

        return array_slice(array_values($items), 0, 6);
    }

    /**
     * Compras con ese número de los tipos que el usuario puede ver, con sus accesos directos.
     *
     * @return list<array<string, mixed>>
     */
    private function contratos(int $negocio, string $numero): array
    {
        $tipos = array_values(array_filter(array_keys(self::TIPOS), fn (int $tipo) => $this->puedeVerTipo($tipo)));
        $items = [];
        foreach ($this->busqueda->compras($negocio, $numero, $tipos) as $c) {
            $tipo = (int) $c->fk_tipo_compra;
            $estado = (int) $c->fk_estado_compra;
            $restriccion = in_array($tipo, [1, 3, 4], true);
            $acciones = [];
            if ($this->permisos->tiene(self::CONSULTA[$tipo])) {
                $acciones[] = $restriccion
                    ? $this->accion('Consultar', self::RUTA_CONSULTA[$tipo].'?numero='.rawurlencode((string) $c->compra_compra))
                    : $this->accion('Consultar', self::RUTA_CONSULTA[$tipo]);
            }
            $post = ['tipoCompra' => $tipo, 'numeroCompra' => $c->compra_compra];
            foreach ([[1, self::RENOVAR, 'Renovar', 'renovar_compras'], [1, self::RETIRAR, 'Retirar', 'retirar_compras'],
                [3, self::VENDER, 'Vender', 'vender_compras'], [3, self::SEPARAR, 'Separar', 'separar_compras'],
                [5, self::ABONAR, 'Abonar', 'abonar_compras']] as [$estadoRequerido, $operacion, $texto, $ruta]) {
                if ($estado === $estadoRequerido && $this->boton($tipo, $operacion)) {
                    $acciones[] = $this->accion($texto, $ruta, $post);
                }
            }
            if ($this->permisos->tiene(self::PERMISO_FICHA) && $restriccion && $c->persona_cedula) {
                $acciones[] = $this->accion('Ficha del cliente', 'ficha_cliente?cedula='.rawurlencode((string) $c->persona_cedula));
            }
            $detalle = [trim((string) $c->estado), '$'.number_format((float) $c->compra_valactual, 0, ',', '.')];
            if ($restriccion) {
                $detalle[] = trim((string) $c->cliente);
                if ($estado === 1) {
                    $detalle[] = 'vence '.$c->compra_fecvenci;
                }
            }
            $items[] = [
                'titulo' => self::TIPOS[$tipo].' '.$c->compra_compra.($c->descripcion ? ' · '.$this->recortar($c->descripcion, 50) : ''),
                'detalle' => implode(' · ', array_filter($detalle)),
                'icono' => in_array($tipo, [2, 5], true) ? 'fa fa-cart-arrow-down' : ($tipo === 4 ? 'fa fa-car' : 'fa fa-file-contract'),
                'acciones' => $acciones,
            ];
        }

        return $items;
    }

    /**
     * Clientes por documento o nombre con Ficha (107), Consultar (51) y Actualizar (86) según permisos.
     *
     * @return list<array<string, mixed>>
     */
    private function clientes(int $negocio, string $q): array
    {
        $items = [];
        foreach ($this->busqueda->clientes($negocio, $q) as $p) {
            $acciones = [];
            if ($this->permisos->tiene(self::PERMISO_FICHA)) {
                $acciones[] = $this->accion('Ficha', 'ficha_cliente?cedula='.rawurlencode((string) $p->persona_cedula));
            }
            if ($this->permisos->tiene(51)) {
                $acciones[] = $this->accion('Consultar', 'consulta_clientes?cedula='.rawurlencode((string) $p->persona_cedula));
            }
            if ($this->permisos->tiene(86)) {
                $acciones[] = $this->accion('Actualizar datos', 'actualizar_clientes');
            }
            $items[] = [
                'titulo' => $p->nombre,
                'detalle' => 'Doc. '.$p->persona_cedula.((int) $p->vigentes > 0 ? ' · '.(int) $p->vigentes.' contrato(s) vigente(s)' : '').($p->persona_telefono ? ' · Tel. '.$p->persona_telefono : ''),
                'icono' => 'fa fa-user',
                'acciones' => $acciones,
            ];
        }

        return $items;
    }

    /** El usuario ve las compras de un tipo si puede consultarlas, operarlas o modificarlas. */
    private function puedeVerTipo(int $tipo): bool
    {
        foreach ([self::CONSULTA, self::RENOVAR, self::RETIRAR, self::VENDER, self::SEPARAR, self::ABONAR, self::MODIFICAR] as $mapa) {
            if (isset($mapa[$tipo]) && $this->permisos->tiene($mapa[$tipo])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Misma regla que Verificar::verificarPermisoBoton: permiso de la operación del tipo, o 9 + Consulta del tipo.
     *
     * @param  array<int, int>  $operacion
     */
    private function boton(int $tipo, array $operacion): bool
    {
        if (isset($operacion[$tipo]) && $this->permisos->tiene($operacion[$tipo])) {
            return true;
        }

        // Renovar y retirar exigen el permiso del tipo (WCD-SEC-018)
        return in_array($tipo, [2, 5], true) && $this->permisos->tiene(9) && $this->permisos->tiene(self::CONSULTA[$tipo]);
    }

    /**
     * @param  array<string, mixed>|null  $post
     * @return array<string, mixed>
     */
    private function accion(string $texto, string $ruta, ?array $post = null): array
    {
        return $post === null
            ? ['texto' => $texto, 'url' => base_url($ruta), 'metodo' => 'GET']
            : ['texto' => $texto, 'url' => base_url($ruta), 'metodo' => 'POST', 'datos' => $post];
    }

    /**
     * @param  list<array<string, mixed>>  $grupos
     * @param  list<array<string, mixed>>  $items
     */
    private function agregar(array &$grupos, string $clave, string $titulo, array $items): void
    {
        if ($items) {
            $grupos[] = ['clave' => $clave, 'titulo' => $titulo, 'items' => $items];
        }
    }

    /** @param  list<int>  $permisos */
    private function tieneAlguno(array $permisos): bool
    {
        foreach ($permisos as $p) {
            if ($this->permisos->tiene($p)) {
                return true;
            }
        }

        return false;
    }

    /** Minúsculas sin tildes para comparar nombres de pantallas. */
    private function normalizar(string $texto): string
    {
        return strtr(mb_strtolower($texto, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    private function recortar(string $texto, int $largo): string
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', $texto));

        return mb_strlen($texto) > $largo ? rtrim(mb_substr($texto, 0, $largo - 1)).'…' : $texto;
    }
}
