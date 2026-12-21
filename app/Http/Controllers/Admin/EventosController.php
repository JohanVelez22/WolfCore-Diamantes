<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\EventosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Eventos\EventosNegocio;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administración › Eventos: visor de la auditoría (dipei.evento), permiso 84 (lo exige el middleware). Solo lectura.
 * Migrado de admin/C_Admin::ListarEventos (Proyectodiamantes 3.9.0). Vistas (GET "vista"): operaciones (por omisión,
 * una fila por operación de la cajera), detalle (un evento por fila) y linea (línea de tiempo de un contrato).
 * Las frases las arma EventosNegocio (port literal de la librería Eventos_negocio).
 */
class EventosController extends Controller
{
    /** Eventos por página en el detalle técnico */
    public const EVENTOS_POR_PAGINA = 500;

    /** Operaciones por página en la vista de operaciones */
    public const OPERACIONES_POR_PAGINA = 100;

    /** Eventos técnicos que se muestran como máximo en la ventana de detalle de una operación */
    public const DETALLE_MAXIMO = 40;

    /** @var array<string, string> */
    public const OPERACIONES = [
        'CREACION' => 'Creación', 'MODIFICACION' => 'Modificación', 'ANULACION' => 'Anulación',
        'REACTIVACION' => 'Reactivación', 'ELIMINACION' => 'Eliminación', 'EVENTO' => 'Evento (aplicación)',
    ];

    /** @var array<string, string> */
    public const VISTAS = ['operaciones' => 'Operaciones', 'detalle' => 'Detalle técnico', 'linea' => 'Línea de tiempo de un contrato'];

    private EventosNegocio $negocio;

    public function __construct(private EventosService $eventos, private SesionCi $sesion)
    {
        $this->negocio = new EventosNegocio;
    }

    /** GET eventos: filtros fecha_inicio, fecha_fin, usuario, tabla, operacion, contrato; vista; pagina o antes. */
    public function index(Request $request): Response
    {
        $negocioId = (int) $this->sesion->get('negocioId');
        $get = fn (string $campo): string => is_scalar($v = $request->query($campo)) ? (string) $v : '';
        $filtros = [
            'fechaInicio' => $this->fechaValida($get('fecha_inicio')),
            'fechaFin' => $this->fechaValida($get('fecha_fin')),
            'usuario' => ctype_digit($get('usuario')) ? $get('usuario') : '',
            'tabla' => preg_match('/^[a-z_]{1,40}$/', $get('tabla')) ? $get('tabla') : '',
            'operacion' => array_key_exists($get('operacion'), self::OPERACIONES) ? $get('operacion') : '',
            'contrato' => ctype_digit($get('contrato')) && strlen($get('contrato')) <= 9 ? $get('contrato') : '',
        ];
        $vista = array_key_exists($get('vista'), self::VISTAS) ? $get('vista') : 'operaciones';
        if ($vista === 'linea' && $filtros['contrato'] === '') {
            $vista = 'operaciones';
        }
        $data = [
            'tittle' => 'Listado de Eventos',
            'filtros' => $filtros,
            'vista' => $vista,
            'vistas' => self::VISTAS,
            'usuarios' => $this->eventos->listarUsuariosEventos(),
            'tablas' => $this->eventos->listarTablasEventos(),
            'operaciones' => self::OPERACIONES,
            'categorias' => EventosNegocio::$categorias,
            'linkActivo' => 84,
            'conDatatables' => true,
            'sinMasScripts' => false,
            // Para los enlaces de paginación y de cambio de vista (solo filtros con valor)
            'consulta' => array_filter(['fecha_inicio' => $filtros['fechaInicio'], 'fecha_fin' => $filtros['fechaFin'],
                'usuario' => $filtros['usuario'], 'tabla' => $filtros['tabla'], 'operacion' => $filtros['operacion'],
                'contrato' => $filtros['contrato']], 'strlen'),
        ];
        $data += match ($vista) {
            'detalle' => $this->vistaDetalle($negocioId, $filtros, max(1, (int) $get('pagina'))),
            'linea' => $this->vistaLinea($negocioId, (int) $filtros['contrato']),
            default => $this->vistaOperaciones($negocioId, $filtros, $get('antes')),
        };

        return response()->view('admin.eventos', $data);
    }

    /**
     * Vista de operaciones: una fila por operación, con su detalle para la ventana.
     *
     * @param  array<string, string>  $filtros
     * @return array<string, mixed>
     */
    protected function vistaOperaciones(int $negocioId, array $filtros, string $antes): array
    {
        // Cursor: marca de tiempo tal como la devuelve PostgreSQL (2026-11-04 21:17:46.951031-05)
        $antes = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d{1,6})?([+-]\d{2}(:\d{2})?)?$/', $antes) ? $antes : '';
        $r = $this->eventos->listarOperaciones($negocioId, $filtros, self::OPERACIONES_POR_PAGINA, $antes !== '' ? $antes : null);
        $this->negocio->fijarCatalogos($this->eventos->catalogosEventos($r['eventos']));
        $normalizados = [];
        foreach ($r['eventos'] as $row) {
            $normalizados[] = $this->negocio->normalizar($row);
        }
        $grupos = $this->negocio->agrupar($normalizados);

        return [
            'grupos' => $grupos,
            'detalles' => $this->detallesVentana($grupos),
            'haySiguiente' => $r['haySiguiente'],
            'siguiente' => $r['siguiente'],
            'antes' => $antes,
        ];
    }

    /**
     * Detalle técnico: un evento por fila (paginado con "pagina").
     *
     * @param  array<string, string>  $filtros
     * @return array<string, mixed>
     */
    protected function vistaDetalle(int $negocioId, array $filtros, int $pagina): array
    {
        $filas = $this->eventos->listarEventos($negocioId, $filtros, self::EVENTOS_POR_PAGINA, ($pagina - 1) * self::EVENTOS_POR_PAGINA);
        $haySiguiente = count($filas) > self::EVENTOS_POR_PAGINA;
        if ($haySiguiente) {
            array_pop($filas);
        }
        $this->negocio->fijarCatalogos($this->eventos->catalogosEventos($filas));
        $eventos = [];
        $detalles = [];
        foreach ($filas as $row) {
            $ev = $this->negocio->normalizar($row);
            $h = $this->negocio->describirEvento($ev, false);
            $ev['negocio_texto'] = $h ? $h['texto'] : '';
            $ev['resumen'] = $this->negocio->resumenTecnico($ev);
            $ev['detalle'] = $this->negocio->detalle($ev);
            $ev['operacion_texto'] = self::OPERACIONES[$ev['operacion'] !== null ? $ev['operacion'] : 'EVENTO'];
            $ev['tabla_texto'] = $this->negocio->nombreTabla($ev['tabla']);
            $eventos[] = $ev;
            // Ventana de detalle (mismo formato que las operaciones)
            $detalles['ev'.$ev['id']] = [
                'titulo' => $ev['operacion_texto'].' en '.$ev['tabla_texto'].' '.$ev['llave'],
                'origen' => $ev['origen'],
                'ip' => $ev['ip'],
                'eventos' => [['tabla' => $ev['tabla_texto'], 'operacion' => $ev['operacion_texto'],
                    'texto' => $ev['negocio_texto'] !== '' ? $ev['negocio_texto'] : $ev['resumen'], 'filas' => $ev['detalle']]],
            ];
        }

        return [
            'eventos' => $eventos,
            'detalles' => $detalles,
            'pagina' => $pagina,
            'haySiguiente' => $haySiguiente,
            'porPagina' => self::EVENTOS_POR_PAGINA,
        ];
    }

    /**
     * Línea de tiempo: contratos con ese número (uno por tipo de compra), su resumen y todo lo que les pasó.
     *
     * @return array<string, mixed>
     */
    protected function vistaLinea(int $negocioId, int $numero): array
    {
        $contratos = [];
        $detalles = [];
        foreach ($this->eventos->contratosPorNumero($negocioId, $numero) as $c) {
            $filas = $this->eventos->eventosContrato([$c->compra_id]);
            $this->negocio->fijarCatalogos($this->eventos->catalogosEventos($filas));
            $normalizados = [];
            foreach ($filas as $row) {
                $normalizados[] = $this->negocio->normalizar($row);
            }
            $grupos = $this->negocio->agrupar($normalizados);
            $detalles += $this->detallesVentana($grupos);
            $linea = $this->negocio->lineaDeTiempo($c, $this->eventos->historiaContrato((int) $c->compra_id), $grupos);
            $contratos[] = ['compra' => $c, 'linea' => $linea, 'eventos' => count($filas)];
        }

        return ['contratos' => $contratos, 'detalles' => $detalles];
    }

    /**
     * Detalle técnico de cada operación para la ventana "Ver detalle" (un solo JSON en la página).
     *
     * @param  array<int, array<string, mixed>>  $grupos
     * @return array<string, array<string, mixed>>
     */
    protected function detallesVentana(array $grupos): array
    {
        $detalles = [];
        foreach ($grupos as $g) {
            $eventos = [];
            foreach ($g['eventos'] as $i => $ev) {
                // Un retiro de remate toca miles de filas: la ventana muestra las primeras (el resto, en Detalle técnico)
                if ($i >= self::DETALLE_MAXIMO) {
                    $eventos[] = ['tabla' => '', 'operacion' => 'y '.(count($g['eventos']) - self::DETALLE_MAXIMO).' cambios más',
                        'texto' => 'Véalos en la vista Detalle técnico (filtre por fecha o por contrato).', 'filas' => []];
                    break;
                }
                $eventos[] = [
                    'tabla' => $this->negocio->nombreTabla($ev['tabla']).' '.($ev['llave'] !== null ? '#'.$ev['llave'] : ''),
                    'operacion' => self::OPERACIONES[$ev['operacion'] !== null ? $ev['operacion'] : 'EVENTO'],
                    'texto' => $ev['negocio_texto'] !== '' ? $ev['negocio_texto'] : $ev['resumen'],
                    'filas' => $this->negocio->detalle($ev),
                ];
            }
            $detalles[$g['clave']] = [
                'titulo' => $g['titulo'].' — '.substr($g['fecha'], 0, 19).' — '.$g['usuario'],
                'origen' => $g['origen'],
                'ip' => $g['ip'],
                'eventos' => $eventos,
            ];
        }

        return $detalles;
    }

    /** Fecha AAAA-MM-DD válida o ''. */
    protected function fechaValida(string $valor): string
    {
        $valor = trim($valor);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $p) && checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
            return $valor;
        }

        return '';
    }
}
