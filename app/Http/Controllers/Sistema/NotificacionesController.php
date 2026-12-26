<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Services\Informes\FaltantesInventarioService;
use App\Services\Informes\TrasladoArticulosService;
use App\Services\Movimientos\CierreCajaService;
use App\Services\Movimientos\CuentasSedesService;
use App\Services\Peticiones\PeticionesService;
use App\Services\Sistema\NotificacionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Interfaz;
use App\Support\Permisos;
use App\Support\Peticiones\ReglasAprobacion;
use App\Support\Vista;
use Closure;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Campana de notificaciones de la barra superior: GET notificaciones (solo AJAX o Accept: application/json; si no,
 * 404). Migrado de misc/C_Notificaciones (Proyectodiamantes 3.9.0). Cada grupo sale solo si el usuario tiene el
 * permiso de la pantalla a la que lleva. Respuesta (contrato fijo que consume skin-diamante.js):
 * {ok, total, grupos:[{clave, titulo, icono, tono, cantidad, url, items:[{texto, detalle, url}]}]}.
 */
class NotificacionesController extends Controller
{
    private const MAX_ITEMS = 5;

    private const DIAS_PRONTO = 3;

    /** Por tipo de compra: [permiso, ruta, admite ?numero=] de Consulta; Renovación como alternativa. */
    private const CONSULTA_CONTRATO = [1 => [52, 'consulta_compras', true], 3 => [53, 'consulta_compras_mayores', true], 4 => [54, 'consulta_compras_vehiculos', true]];

    private const RENOVACION_CONTRATO = [1 => [9, 'renovacion_compras', false], 3 => [10, 'renovacion_compras_mayores', false], 4 => [11, 'renovacion_compras_vehiculos', false]];

    private const CONSULTA_DIRECTA = [2 => [55, 'consulta_compras_almacen', false], 5 => [56, 'consulta_compras_almacen_mayores', false]];

    private const ABONAR_DIRECTA = [2 => [23, 'abonar_compras_almacen', false], 5 => [24, 'abonar_compras_almacen_mayores', false]];

    private const PERMISOS_REMATE = [29, 38];

    private const PERMISO_CIERRE = 106;

    private const PERMISO_REABRIR = 108;

    private const PERMISO_MEKANO = 131;

    public function __construct(private NotificacionesService $notificaciones, private CierreCajaService $cierres,
        private SesionCi $sesion, private Permisos $permisos, private Configuracion $configuracion,
        private CuentasSedesService $cuentas, private ReglasAprobacion $reglas,
        private TrasladoArticulosService $traslados, private FaltantesInventarioService $faltantes) {}

    public function index(Request $request): Response
    {
        if (! Vista::esAjax($request) && stripos((string) $request->headers->get('Accept'), 'application/json') === false) {
            abort(404);
        }
        $negocio = (int) $this->sesion->get('negocioId');
        $fecha = (string) $this->sesion->get('fechaUsuario');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! strtotime($fecha)) {
            $fecha = date('Y-m-d');
        }
        $pronto = date('Y-m-d', (int) strtotime($fecha.' +'.self::DIAS_PRONTO.' day'));
        $manana = date('Y-m-d', (int) strtotime($fecha.' +1 day'));
        $grupos = [];

        $pantallas = $this->pantallasPorTipo(self::CONSULTA_CONTRATO, self::RENOVACION_CONTRATO);
        if ($pantallas) {
            $tipos = array_keys($pantallas);
            $vence = fn (stdClass $f): string => 'Vence '.$f->compra_fecvenci.' · $'.$this->dinero($f->compra_valactual);
            $this->agregarGrupo($grupos, 'vencen_hoy', 'Contratos que vencen hoy', 'fa-solid fa-calendar-day', 'warning',
                $this->notificaciones->contratosPorVencer($negocio, $tipos, $fecha, $fecha, self::MAX_ITEMS), $pantallas, $vence);
            $this->agregarGrupo($grupos, 'vencen_pronto', 'Contratos que vencen en los próximos '.self::DIAS_PRONTO.' días', 'fa-solid fa-calendar-week', 'info',
                $this->notificaciones->contratosPorVencer($negocio, $tipos, $manana, $pronto, self::MAX_ITEMS), $pantallas, $vence);
        }

        if (array_filter(self::PERMISOS_REMATE, fn (int $p): bool => $this->permisos->tiene($p))) {
            $remate = [1 => ['retirar_vencidos', false]];
            $this->agregarGrupo($grupos, 'remate_pendiente', 'Contratos en remate sin decisión', 'fa-solid fa-gavel', 'danger',
                $this->notificaciones->rematePendiente($negocio, self::MAX_ITEMS), $remate,
                fn (stdClass $f): string => 'Venció '.$f->compra_fecvenci.' · $'.$this->dinero($f->compra_valactual));
            $this->agregarGrupo($grupos, 'aplazados_vencen', 'Aplazamientos de remate cumplidos', 'fa-solid fa-hourglass-end', 'warning',
                $this->notificaciones->aplazadosVencidos($negocio, $fecha, self::MAX_ITEMS), $remate,
                fn (stdClass $f): string => 'Aplazado hasta '.$f->decision_fecha_aplazamiento.' · '.$this->recortar($f->decision_motivo, 60));
        }

        $pantallas = $this->pantallasPorTipo(self::CONSULTA_DIRECTA, self::ABONAR_DIRECTA);
        if ($pantallas) {
            $this->agregarGrupo($grupos, 'separados_vencen', 'Separados vencidos o por vencer', 'fa-solid fa-hand-holding-dollar', 'info',
                $this->notificaciones->separadosPorVencer($negocio, array_keys($pantallas), $pronto, self::MAX_ITEMS), $pantallas,
                fn (stdClass $f): string => ($f->separado_fecha_max < $fecha ? 'Venció ' : 'Vence ').$f->separado_fecha_max.' · saldo $'.$this->dinero($f->separado_saldo));
        }

        // WCD-NOT-002: solo hay avisos con prorroga_entre_sedes encendido
        $sedes = $this->permisos->tiene(CuentasSedesService::PERMISO_VER) ? $this->cuentas->avisos($negocio) : [];
        if ($this->permisos->tiene(CuentasSedesService::PERMISO_REPORTE)) {
            array_push($sedes, ...$this->cuentas->demorados($negocio)); // R-024: lo que otras sedes no han entregado a tiempo
        }
        if ($sedes) {
            $grupos[] = ['clave' => 'dinero_sedes', 'titulo' => 'Dinero pendiente entre sucursales', 'icono' => 'fa-solid fa-people-arrows', 'tono' => array_filter(array_column($sedes, 'atrasado')) ? 'danger' : 'warning',
                'cantidad' => count($sedes), 'url' => Vista::url('cuentas_sedes'),
                'items' => array_map(fn (array $a): array => ['texto' => $a['texto'], 'detalle' => $a['detalle'], 'url' => $a['url']], array_slice($sedes, 0, self::MAX_ITEMS))];
        }

        // WCD-REQ-007 y 008: artículos que vienen de otra sede y los que faltaron en el último conteo
        $articulos = [...($this->permisos->tiene(TrasladoArticulosService::PERMISO) ? $this->traslados->avisos($negocio) : []),
            ...($this->permisos->tiene(FaltantesInventarioService::PERMISO) ? $this->faltantes->avisos($negocio) : [])];
        if ($articulos) {
            $grupos[] = ['clave' => 'articulos', 'titulo' => 'Artículos entre sedes y conteo', 'icono' => 'fa-solid fa-truck', 'tono' => 'warning',
                'cantidad' => count($articulos), 'url' => $articulos[0]['url'],
                'items' => array_map(fn (array $a): array => ['texto' => $a['texto'], 'detalle' => $a['detalle'], 'url' => $a['url']], $articulos)];
        }

        if ($this->permisos->tiene(self::PERMISO_CIERRE)) {
            $this->gruposCierre($grupos, $negocio, $fecha);
        }

        if ($this->permisos->tiene(self::PERMISO_MEKANO) && $this->notificaciones->mekanoDisponible()) {
            $avisos = $this->notificaciones->recordatoriosMekano($negocio, $fecha, $this->configuracion->entero('recordatorio_mekano_dia', 25));
            if ($avisos) {
                $url = Vista::url('pendientes_mekano');
                $grupos[] = ['clave' => 'mekano_pendiente', 'titulo' => 'Pendientes por hacer en Mekano', 'icono' => 'fa-solid fa-list-check',
                    'tono' => array_filter(array_column($avisos, 'urgente')) ? 'danger' : 'warning', 'cantidad' => count($avisos), 'url' => $url,
                    'items' => array_map(fn (array $a): array => ['texto' => $a['texto'], 'detalle' => $a['detalle'], 'url' => $url], $avisos)];
            }
        }

        if ((config('wolfcore.peticiones.activo') && Interfaz::nueva($request)) || $this->reglas->bandeja(false)) {
            $propias = [];
            $this->gruposPeticiones($propias, $negocio);
            $grupos = [...$propias, ...$grupos];
        }

        $total = array_sum(array_column($grupos, 'cantidad'));
        $json = json_encode(['ok' => true, 'total' => $total, 'grupos' => $grupos],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return response((string) $json, 200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * WCD-REQ-003 (en el diseño nuevo con la bandeja prendida, y siempre con las reglas R-006, R-007 o R-009): al administrador, las peticiones por aprobar de la
     * sede; a quien pidió, la respuesta de las suyas hasta que abra Mis solicitudes. Van de primeras en la campana.
     *
     * @param  list<array<string, mixed>>  $grupos
     */
    private function gruposPeticiones(array &$grupos, int $negocio): void
    {
        $url = Vista::url('peticiones');
        $peticiones = app(PeticionesService::class);
        if ($this->sesion->get('admin') === 't') {
            $otras = $this->reglas->diferenciaCaja() ? $peticiones->diferenciasDeOtrasSedes(array_map('intval', array_keys((array) $this->sesion->get('negocios', []))), $negocio) : [];
            $pendientes = array_slice([...$peticiones->pendientesDelNegocio($negocio, self::MAX_ITEMS), ...$otras], 0, self::MAX_ITEMS);
            if ($pendientes) {
                $grupos[] = ['clave' => 'peticiones_pendientes', 'titulo' => 'Peticiones por aprobar', 'icono' => 'fa-solid fa-inbox', 'tono' => 'warning',
                    'cantidad' => $peticiones->pendientes($negocio) + count($otras), 'url' => $url,
                    'items' => array_map(fn (stdClass $p): array => ['texto' => 'N.º '.$p->peticion_id.' · '.$this->recortar((empty($p->sede) ? '' : $p->sede.' · ').$p->peticion_resumen, 70),
                        'detalle' => 'Pidió '.$p->solicita_usuario.' el '.PeticionesService::fechaLegible($p->peticion_fecha), 'url' => $url], $pendientes)];
            }
        }
        $resueltas = $peticiones->resueltasSinVer((int) $this->sesion->get('usuarioId'), self::MAX_ITEMS);
        if ($resueltas) {
            $estados = ['aprobada' => 'aprobada ✅', 'rechazada' => 'rechazada ❌', 'fallida' => 'no se pudo aplicar ⚠️'];
            $grupos[] = ['clave' => 'peticiones_resueltas', 'titulo' => 'Respuesta a sus solicitudes', 'icono' => 'fa-solid fa-user-check',
                'tono' => in_array('rechazada', array_column($resueltas, 'peticion_estado'), true) ? 'danger' : 'success',
                'cantidad' => count($resueltas), 'url' => $url,
                'items' => array_map(fn (stdClass $p): array => ['texto' => 'N.º '.$p->peticion_id.' '.($estados[$p->peticion_estado] ?? $p->peticion_estado),
                    'detalle' => $this->recortar((string) ($p->peticion_respuesta ?: $p->peticion_resultado ?: $p->peticion_resumen), 70), 'url' => $url], $resueltas)];
        }
    }

    /**
     * Por tipo de compra, [ruta, admite ?numero=] de la primera pantalla permitida.
     *
     * @param  array<int, array{int, string, bool}>  $consulta
     * @param  array<int, array{int, string, bool}>  $alterna
     * @return array<int, array{string, bool}>
     */
    private function pantallasPorTipo(array $consulta, array $alterna): array
    {
        $pantallas = [];
        foreach ($consulta as $tipo => $c) {
            if ($this->permisos->tiene($c[0])) {
                $pantallas[$tipo] = [$c[1], $c[2]];
            } elseif (isset($alterna[$tipo]) && $this->permisos->tiene($alterna[$tipo][0])) {
                $pantallas[$tipo] = [$alterna[$tipo][1], $alterna[$tipo][2]];
            }
        }

        return $pantallas;
    }

    /**
     * Días anteriores sin cierre (7 días) y, con el permiso de reabrir, cierres de 15 días con diferencia o que
     * cambiaron después de cerrar.
     *
     * @param  list<array<string, mixed>>  $grupos
     */
    private function gruposCierre(array &$grupos, int $negocio, string $fecha): void
    {
        $ayer = date('Y-m-d', (int) strtotime($fecha.' -1 day'));
        $dias = $this->cierres->diasSinCierre($negocio, date('Y-m-d', (int) strtotime($fecha.' -7 day')), $ayer, 7);
        if ($dias) {
            $items = [];
            foreach (array_slice($dias, 0, self::MAX_ITEMS) as $d) {
                $items[] = ['texto' => 'Caja del '.$d->fecha.' sin cerrar', 'detalle' => (int) $d->operaciones.' registros · neto $'.$this->dinero($d->neto),
                    'url' => Vista::url('cierre_caja?fecha='.$d->fecha)];
            }
            $grupos[] = ['clave' => 'caja_sin_cerrar', 'titulo' => 'Días con la caja sin cerrar', 'icono' => 'fa-solid fa-cash-register',
                'tono' => 'warning', 'cantidad' => count($dias), 'url' => Vista::url('cierre_caja?fecha='.$dias[0]->fecha), 'items' => $items];
        }
        if (! $this->permisos->tiene(self::PERMISO_REABRIR)) {
            return;
        }
        $revisar = [];
        foreach ($this->cierres->lista($negocio, date('Y-m-d', (int) strtotime($fecha.' -15 day')), $fecha) as $k) {
            if ($k->cierre_activo !== 't' && $k->cierre_activo !== true) {
                continue;
            }
            $cambio = round((float) $k->saldo_actual - (float) $k->cierre_saldo_sistema);
            // Con la regla R-006 la diferencia ya sale en las peticiones hasta que se resuelve
            if ((abs((float) $k->cierre_diferencia) >= 1 && ! $this->reglas->diferenciaCaja()) || abs($cambio) >= 1) {
                $revisar[] = ['texto' => 'Cierre del '.$k->cierre_fecha.' ('.$k->usuario.')',
                    'detalle' => abs($cambio) >= 1 ? 'Cambió después del cierre: $'.$this->dinero($cambio) : 'Diferencia en el arqueo: $'.$this->dinero($k->cierre_diferencia),
                    'url' => Vista::url('cierre_caja?fecha='.$k->cierre_fecha)];
            }
        }
        if ($revisar) {
            $grupos[] = ['clave' => 'cierre_revisar', 'titulo' => 'Cierres de caja por revisar', 'icono' => 'fa-solid fa-scale-unbalanced',
                'tono' => 'danger', 'cantidad' => count($revisar), 'url' => Vista::url('cierre_caja'), 'items' => array_slice($revisar, 0, self::MAX_ITEMS)];
        }
    }

    /**
     * Agrega un grupo si tiene filas: hasta 5 ítems y la cantidad real.
     *
     * @param  list<array<string, mixed>>  $grupos
     * @param  array{cantidad: int, items: list<stdClass>}  $datos
     * @param  array<int, array{string, bool}>  $pantallas
     * @param  Closure(stdClass): string  $detalle
     */
    private function agregarGrupo(array &$grupos, string $clave, string $titulo, string $icono, string $tono, array $datos, array $pantallas, Closure $detalle): void
    {
        if ($datos['cantidad'] < 1) {
            return;
        }
        $primera = reset($pantallas);
        $items = [];
        foreach ($datos['items'] as $fila) {
            $p = $pantallas[$fila->fk_tipo_compra] ?? $primera;
            $texto = (in_array((int) $fila->fk_tipo_compra, [2, 5], true) ? 'Compra ' : 'Contrato ').$fila->compra_compra
                .($fila->descripcion !== null && $fila->descripcion !== '' ? ' · '.$this->recortar($fila->descripcion, 40) : '');
            $items[] = ['texto' => $texto, 'detalle' => $detalle($fila),
                'url' => Vista::url($p[0].($p[1] ? '?numero='.rawurlencode((string) $fila->compra_compra) : ''))];
        }
        $grupos[] = ['clave' => $clave, 'titulo' => $titulo, 'icono' => $icono, 'tono' => $tono, 'cantidad' => (int) $datos['cantidad'],
            'url' => Vista::url($primera[0]), 'items' => $items];
    }

    private function dinero(mixed $valor): string
    {
        return number_format((float) $valor, 0, ',', '.');
    }

    /** Texto plano en una línea, recortado a $largo caracteres con "…". */
    private function recortar(mixed $texto, int $largo): string
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', (string) $texto));

        return mb_strlen($texto) > $largo ? rtrim(mb_substr($texto, 0, $largo - 1)).'…' : $texto;
    }
}
