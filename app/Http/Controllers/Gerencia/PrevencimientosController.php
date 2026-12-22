<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\PrevencimientosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Excel\XlsxSimple;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Pre-vencimientos (permiso 116, lo exige el middleware de las rutas): grupos Urgentes 0-7 / Alerta 8-15 /
 * Preventivo 16-30 / Vencidos, tabla y totales. Solo lee. Migrado de gerencia/C_Prevencimientos (Proyectodiamantes 3.9.0).
 * Tipos de compra: los de las pantallas de consulta o renovación que tenga el usuario (52/9/3 → 1, 53/10/4 → 3,
 * 54/11/5 → 4). prevencimientos_aviso solo arma el texto (no envía nada). Sigue en CodeIgniter prevencimientos_enviar
 * (envío real por SMS o WhatsApp: no se activa en Laravel sin autorización).
 */
class PrevencimientosController extends Controller
{
    /** @var array<int, list<int>> */
    private const PERMISOS_TIPO = [1 => [52, 9, 3], 3 => [53, 10, 4], 4 => [54, 11, 5]];

    /** @var array<int, string> */
    private const NOMBRE_TIPO = [1 => 'Normal', 3 => 'Mayores', 4 => 'Vehículos'];

    /** Permiso de la ficha del cliente */
    private const PERMISO_FICHA = 107;

    /** @var array<string, string> */
    private const GRUPOS = ['urgente' => 'Urgentes 0-7 días', 'alerta' => 'Alerta 8-15 días', 'preventivo' => 'Preventivo 16-30 días', 'vencido' => 'Vencidos'];

    public function __construct(private PrevencimientosService $prevencimientos, private Gerencia $gerencia, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET prevencimientos */
    public function index(): Response
    {
        return response()->view('gerencia.prevencimientos', [
            'grupos' => self::GRUPOS,
            'tipos' => array_intersect_key(self::NOMBRE_TIPO, array_flip($this->tipos())),
            'puedeEnviar' => $this->puedeEnviar(),
            'verFicha' => $this->permisos->tiene(self::PERMISO_FICHA),
            'fechaTrabajo' => $this->gerencia->fechaTrabajo(),
            'tittle' => 'Pre-vencimientos',
            'linkActivo' => 116,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET prevencimientos_datos (JSON): {ok, fecha, filas, ms} */
    public function datos(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $t = microtime(true);
        $filas = $this->prevencimientos->lista((int) $this->sesion->get('negocioId'), $this->gerencia->fechaTrabajo(), $this->diasVencidos($request), $this->tipos());

        return Gerencia::json(['ok' => true, 'fecha' => $this->gerencia->fechaTrabajo(), 'filas' => $filas, 'ms' => round((microtime(true) - $t) * 1000, 1)]);
    }

    /** POST prevencimientos_aviso (AJAX): {ok, mensaje, telefono, numero, enviar} con el texto del aviso. No envía nada. */
    public function aviso(Request $request, Configuracion $configuracion): Response
    {
        Gerencia::soloAjax($request);
        $compra = $request->input('compra');
        $c = $this->prevencimientos->contrato((int) $this->sesion->get('negocioId'), (int) (is_scalar($compra) ? $compra : 0), $this->gerencia->fechaTrabajo());
        if (! $c || ! in_array((int) $c->tipo, $this->tipos(), true)) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'El contrato no está vigente o no existe.']);
        }
        $plantilla = $configuracion->valor('aviso_texto', PrevencimientosService::PLANTILLA_AVISO);

        return Gerencia::json(['ok' => true,
            'mensaje' => PrevencimientosService::textoAviso($c, $this->sesion->get('negocio'), $this->sesion->get('negocioTelefono'), $plantilla),
            'telefono' => preg_replace('/\D/', '', (string) $c->telefono), 'numero' => (int) $c->numero, 'enviar' => $this->puedeEnviar()]);
    }

    /**
     * Tipos de compra que el usuario puede ver.
     *
     * @return list<int>
     */
    private function tipos(): array
    {
        $tipos = [];
        foreach (self::PERMISOS_TIPO as $tipo => $permisos) {
            foreach ($permisos as $permiso) {
                if ($this->permisos->tiene($permiso)) {
                    $tipos[] = $tipo;
                    break;
                }
            }
        }

        return $tipos;
    }

    /** Días hacia atrás de vencidos (por defecto 90, máximo 3650). */
    private function diasVencidos(Request $request): int
    {
        $d = $request->query('vencidos');

        return $d === null || $d === '' ? 90 : max(0, min(3650, (int) (is_scalar($d) ? $d : 0)));
    }

    /** ¿Se puede enviar desde aquí? (integraciones activas y permiso de la pantalla de Mensajes) */
    private function puedeEnviar(): bool
    {
        return (bool) config('wolfcore.integraciones_externas') && $this->permisos->tiene(88);
    }

    /** GET prevencimientos_exportar[?grupo=]: Excel de la lista (o de un grupo) con fila de totales. */
    public function exportar(Request $request): Response
    {
        $grupo = is_array($g = $request->query('grupo')) ? 'Array' : (string) $g; // (string) de CI
        $fecha = $this->gerencia->fechaTrabajo();
        $filas = [];
        $tot = [0, 0, 0, 0];
        foreach ($this->prevencimientos->lista((int) $this->sesion->get('negocioId'), $fecha, $this->diasVencidos($request), $this->tipos()) as $f) {
            if (isset(self::GRUPOS[$grupo]) && $f->grupo !== $grupo) {
                continue;
            }
            $filas[] = [self::GRUPOS[$f->grupo], (int) $f->numero, self::NOMBRE_TIPO[(int) $f->tipo], $f->cliente, (string) $f->cedula, (string) $f->telefono,
                (string) $f->fecha, (string) $f->vence, (int) $f->dias, (int) $f->plazo, $f->clase, (string) $f->articulo, (int) $f->prorrogas,
                (float) $f->valor_prorroga, (float) $f->capital, (float) $f->peso];
            $tot[0]++;
            $tot[1] += (float) $f->capital;
            $tot[2] += (float) $f->valor_prorroga;
            $tot[3] += (float) $f->peso;
        }
        $filas[] = ['TOTAL', $tot[0], '', '', '', '', '', '', '', '', '', '', '', $tot[2], $tot[1], $tot[3]];

        return (new XlsxSimple)->hoja('Pre-vencimientos', 'Pre-vencimientos a '.$fecha.(isset(self::GRUPOS[$grupo]) ? ' · '.self::GRUPOS[$grupo] : '').' · WolfCore Diamantes',
            ['Grupo', 'Contrato', 'Tipo', 'Cliente', 'Cédula', 'Teléfono', 'Fecha', 'Vence', 'Días', 'Plazo', 'Clase', 'Artículo', 'Prórrogas',
                'Valor prórroga (1 mes)', 'Capital', 'Peso (g)'], $filas)
            ->descargar('prevencimientos_'.$fecha.($grupo ? '_'.preg_replace('/[^a-z]/', '', $grupo) : '').'.xlsx');
    }
}
