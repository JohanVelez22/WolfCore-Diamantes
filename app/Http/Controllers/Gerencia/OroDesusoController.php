<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\OroDesusoService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Excel\XlsxSimple;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Oro en Desuso (permiso 119, lo exige el middleware de las rutas): candidatos (oro PARA VENTA) e historial
 * de lotes. Solo lee. Migrado de gerencia/C_OroDesuso (Proyectodiamantes 3.9.0). Siguen en CodeIgniter:
 * oro_desuso_retirar (da de baja con dipei.fn_compra_baja) y oro_desuso_exportar (Excel).
 */
class OroDesusoController extends Controller
{
    public function __construct(private OroDesusoService $oro, private Gerencia $gerencia, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET oro_desuso */
    public function index(): Response
    {
        return response()->view('gerencia.oro_desuso', [
            'lotes' => $this->oro->lotes((int) $this->sesion->get('negocioId')),
            'tiposBaja' => $this->tiposBaja(),
            'tittle' => 'Oro en Desuso',
            'linkActivo' => 119,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET oro_desuso_datos (JSON): {ok, filas, ms} */
    public function datos(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $t = microtime(true);
        $q = $request->query('q');
        $filas = $this->oro->candidatos((int) $this->sesion->get('negocioId'), $this->gerencia->fechaTrabajo(), mb_substr(trim(is_scalar($q) ? (string) $q : ''), 0, 60));

        return Gerencia::json(['ok' => true, 'filas' => $filas, 'ms' => round((microtime(true) - $t) * 1000, 1)]);
    }

    /** POST oro_desuso_retirar (AJAX, JSON): retira para fundición los artículos ids[] con una observación de 10 a 200 caracteres. */
    public function retirar(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $obs = $request->post('observacion');
        $obs = trim((string) preg_replace('/\s+/', ' ', is_array($obs) ? 'Array' : (string) $obs));
        if (mb_strlen($obs) < 10 || mb_strlen($obs) > 200) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'Escriba una observación de 10 a 200 caracteres (por ejemplo, a quién se entrega para fundir).']);
        }
        $ids = $request->post('ids');
        if (! is_array($ids) || count($ids) > 500) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'Elija entre 1 y 500 artículos.']);
        }
        if (! $this->tiposBaja()) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'Su perfil no tiene permiso de Dar de Baja.'], 403);
        }

        return Gerencia::json($this->oro->retirar((int) $this->sesion->get('negocioId'), (int) $this->sesion->get('usuarioId'), $ids, $obs, $this->tiposBaja()));
    }

    /**
     * Tipos de compra que el usuario puede dar de baja (40 → directa, 41 → directa mayor).
     *
     * @return list<int>
     */
    private function tiposBaja(): array
    {
        $tipos = [];
        if ($this->permisos->tiene(40)) {
            $tipos[] = 2;
        }
        if ($this->permisos->tiene(41)) {
            $tipos[] = 5;
        }

        return $tipos;
    }

    /** GET oro_desuso_exportar: Excel con los lotes retirados y sus artículos. */
    public function exportar(): Response
    {
        $neg = (int) $this->sesion->get('negocioId');

        return (new XlsxSimple)
            ->hoja('Lotes', 'Oro en desuso · lotes · WolfCore Diamantes', ['Lote', 'Fecha', 'Usuario', 'Observación', 'Artículos', 'Peso (g)', 'Costo', 'Valor de venta', 'Códigos'],
                array_map(fn ($l) => [(int) $l->lote_id, $l->fecha, $l->usuario, $l->observacion, (int) $l->articulos, (float) $l->peso, (float) $l->costo,
                    (float) $l->valor_venta, (string) $l->codigos], $this->oro->lotes($neg)))
            ->hoja('Detalle', 'Oro en desuso · artículos · WolfCore Diamantes', ['Lote', 'Fecha', 'Código', 'Artículo', 'Pureza', 'Peso (g)', 'Costo', 'Valor de venta'],
                array_map(fn ($d) => [(int) $d->lote_id, $d->fecha, (int) $d->codigo, (string) $d->descripcion, (string) $d->pureza, (float) $d->peso,
                    (float) $d->costo, (float) $d->valor_venta], $this->oro->detalle($neg)))
            ->descargar('oro_desuso_'.$this->gerencia->fechaTrabajo().'.xlsx');
    }
}
