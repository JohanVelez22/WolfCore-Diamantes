<?php

namespace App\Http\Controllers\Movimientos;

use App\Http\Controllers\Controller;
use App\Services\Movimientos\CierreCajaService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Pdf\Documentos;
use App\Support\Permisos;
use App\Support\Peticiones\ReglasAprobacion;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Movimientos de Caja > Cierre de Caja (permiso 106; reabrir y autorizar compras sin fotos: 108). WCD-FEAT-040,
 * movimientos/C_CierreCaja de Proyectodiamantes 3.9.0. Al final del día se cuenta el efectivo por billetes y monedas;
 * el sistema muestra el saldo según la caja, lo cobrado por banco y la diferencia (con diferencia, observación
 * obligatoria). Un día cerrado ya no admite correcciones ni ingresos o egresos nuevos con esa fecha.
 * Ficha: docs/modulos/4-cierre-caja.md.
 */
class CierreCajaController extends Controller
{
    private const PERMISO = 106;

    private const PERMISO_REABRIR = 108;

    /** Unidades máximas por denominación. */
    private const MAX_CONTEO = 100000;

    public function __construct(private CierreCajaService $servicio, private SesionCi $sesion, private Permisos $permisos, private Configuracion $configuracion, private CuentasSedesService $cuentas, private ReglasAprobacion $reglas) {}

    /** GET cierre_caja?fecha=: resumen del día, arqueo o cierre ya hecho, días sin cerrar e historial de 30 días. */
    public function index(Request $request): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');
        $fecha = $this->texto($request->query->all()['fecha'] ?? null);
        if (! $this->fechaPermitida($fecha)) {
            $fecha = $this->fechaTrabajo();
        }
        $hasta = $this->fechaTrabajo();
        $resumen = $this->servicio->resumen($negocio, $fecha);
        $cierre = $this->servicio->cierreActivo($negocio, $fecha);
        $historial = $this->servicio->lista($negocio, date('Y-m-d', (int) strtotime($hasta.' -30 day')), $hasta);

        return response()->view('movimientos.cierre', [
            'tittle' => 'Cierre de Caja',
            'linkActivo' => self::PERMISO,
            'fecha' => $fecha,
            'fechaMin' => $this->fechaMinima(),
            'fechaMax' => $this->fechaMaxima(),
            'resumen' => $resumen,
            'cierre' => $cierre,
            'aprobaciones' => $this->aprobaciones([...array_column($historial, 'cierre_id'), ...($cierre ? [$cierre->cierre_id] : [])]),
            'apruebaDiferencias' => $this->reglas->diferenciaCaja(),
            'esAdministrador' => $this->sesion->get('admin') === 't',
            'pendientes' => $this->servicio->diasSinCierre($negocio, date('Y-m-d', (int) strtotime($hasta.' -15 day')), $hasta, 15),
            'historial' => $historial,
            'denominaciones' => CierreCajaService::DENOMINACIONES,
            'puedeReabrir' => $this->permisos->tiene(self::PERMISO_REABRIR),
            'sinFotos' => $this->comprasSinFotos($negocio, $fecha),
            'cuentasSedes' => $this->cuentas->resumen($negocio),
            'entreSedes' => $this->cuentas->enCierre($negocio, $fecha, (float) $resumen['efectivo_esperado']),
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /**
     * POST cierre_caja_guardar (AJAX): fecha, una cantidad por denominación (b100000 ... m50), otros (vales, cheques,
     * en pesos), observacion (obligatoria, 10+ caracteres, si hay diferencia); con compras sin fotos, autorizar_fotos
     * y motivo_fotos (solo con el permiso 108).
     */
    public function guardar(Request $request): Response
    {
        $this->soloAjax($request);
        $post = $request->request->all();
        $fecha = $this->texto($post['fecha'] ?? null);
        if (! $this->fechaPermitida($fecha)) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'La fecha debe estar entre '.$this->fechaMinima().' y '.$this->fechaMaxima().'.']);
        }
        $conteo = [];
        $contado = 0;
        foreach (CierreCajaService::DENOMINACIONES as $clave => $valor) {
            $n = trim($this->texto($post[$clave] ?? null));
            if ($n === '') {
                $n = '0';
            }
            if (! ctype_digit($n) || (int) $n > self::MAX_CONTEO) {
                return Respuestas::json(['ok' => false, 'mensaje' => 'Revise la cantidad de $'.number_format($valor, 0, ',', '.').'.']);
            }
            $conteo[$clave] = (int) $n;
            $contado += $valor * (int) $n;
        }
        $otros = str_replace(['.', ',', '$', ' '], '', $this->texto($post['otros'] ?? null));
        if ($otros !== '' && ! ctype_digit($otros)) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Revise el valor de otros (vales, cheques).']);
        }
        $conteo['otros'] = (int) $otros;
        $contado += (int) $otros;
        $negocio = (int) $this->sesion->get('negocioId');
        $observacion = $this->mayusculas($post['observacion'] ?? null);
        $esperado = $this->servicio->resumen($negocio, $fecha)['efectivo_esperado'];
        if (abs($contado - $esperado) >= 0.5 && mb_strlen($observacion) < 10) {
            return Respuestas::json(['ok' => false, 'codigo' => 'observacion', 'mensaje' => 'Hay una diferencia de $'.number_format($contado - $esperado, 0, ',', '.').': explique en la observación (mínimo 10 caracteres).']);
        }
        // P-3: compras del día sin sus fotos bloquean el cierre, salvo autorización de un administrador con motivo
        $fotosPendientes = '';
        $sinFotos = $this->comprasSinFotos($negocio, $fecha);
        if ($sinFotos) {
            $motivoFotos = $this->mayusculas($post['motivo_fotos'] ?? null);
            if (($post['autorizar_fotos'] ?? null) !== '1') {
                return Respuestas::json(['ok' => false, 'codigo' => 'fotos', 'sinFotos' => $sinFotos,
                    'puedeAutorizar' => $this->permisos->tiene(self::PERMISO_REABRIR),
                    'mensaje' => count($sinFotos).' compra(s) del día no tienen sus fotos. Súbalas antes de cerrar o pida la autorización de un administrador.']);
            }
            if (! $this->permisos->tiene(self::PERMISO_REABRIR)) {
                return Respuestas::json(['ok' => false, 'mensaje' => 'Solo un administrador puede autorizar el cierre con compras sin fotos.'], 403);
            }
            if (mb_strlen($motivoFotos) < 10) {
                return Respuestas::json(['ok' => false, 'codigo' => 'fotos', 'sinFotos' => $sinFotos, 'puedeAutorizar' => true,
                    'mensaje' => 'Escriba el motivo de la autorización (mínimo 10 caracteres).']);
            }
            $fotosPendientes = 'CONTRATOS: '.implode(', ', array_map(fn (array $c): string => $c['contrato'].' ('.$c['fotos'].' foto(s))', $sinFotos)).'. MOTIVO: '.$motivoFotos;
        }
        $r = $this->servicio->guardar([
            'negocio' => $negocio, 'usuario' => (int) $this->sesion->get('usuarioId'), 'fecha' => $fecha,
            'contado' => $contado, 'denominaciones' => $conteo, 'observacion' => mb_substr($observacion, 0, 300),
            'fotos_pendientes' => $fotosPendientes,
        ]);
        if ($r['ok']) {
            $r['imprimir'] = Vista::url('cierre_caja_imprimir?id='.$r['id']);
            if (abs((float) $r['diferencia']) >= 0.5 && $this->reglas->diferenciaCaja()) {
                $r['aviso'] = 'El cierre queda pendiente: un administrador debe aprobar la diferencia en Peticiones.';
            }
        }

        return Respuestas::json($r);
    }

    /** POST cierre_caja_reabrir (AJAX, permiso 108): id, motivo (10+ caracteres). */
    public function reabrir(Request $request): Response
    {
        $this->soloAjax($request);
        if (! $this->permisos->tiene(self::PERMISO_REABRIR)) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Solo un administrador puede reabrir un cierre.'], 403);
        }
        $post = $request->request->all();
        $motivo = $this->mayusculas($post['motivo'] ?? null);
        if (mb_strlen($motivo) < 10) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Escriba el motivo (mínimo 10 caracteres).']);
        }

        return Respuestas::json($this->servicio->reabrir((int) $this->sesion->get('negocioId'), (int) $this->texto($post['id'] ?? null),
            (int) $this->sesion->get('usuarioId'), mb_substr($motivo, 0, 300)));
    }

    /** GET cierre_caja_imprimir?id=: comprobante del cierre en PDF (carta), con el arqueo y firmas. */
    public function imprimir(Request $request): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');
        $k = $this->servicio->obtener($negocio, (int) $this->texto($request->query->all()['id'] ?? null));
        if (! $k) {
            return Respuestas::errorGeneral('No se encontró el cierre de caja.', 404);
        }
        Documentos::cargar();
        $n = $this->servicio->negocio($negocio);
        $pdf = new \FPDF('P', 'mm', 'letter');
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->SetMargins(15, 10, 15);
        $azul = [0, 45, 83]; // azul marino de la marca (#002d53)
        $lineas = $n ? array_filter([$n->negocio_propietario, 'NIT '.$n->nit, $n->negocio_direccion, $n->negocio_telefono]) : [];
        $y = docEncabezadoNegocio($pdf, 15, 12, 110, (string) $this->sesion->get('negocioCodigo'), $n ? $n->negocio_nombre : '', $lineas);
        $pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
        $pdf->SetLineWidth(0.4);
        $pdf->Rect(135, 12, 66, 18);
        $pdf->SetLineWidth(0.2);
        $pdf->SetTextColor($azul[0], $azul[1], $azul[2]);
        $pdf->SetXY(135, 13.5);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(66, 5, docTexto('CIERRE DE CAJA'), 0, 2, 'C');
        $pdf->SetTextColor(0);
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(66, 7, docTexto($k->cierre_fecha), 0, 0, 'C');
        $pdf->SetDrawColor(0);
        $y = max($y, 32) + 6;
        $pdf->SetXY(15, $y);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(186, 5, docTexto('Cerrado por '.$k->usuario.' el '.substr((string) $k->cierre_creado, 0, 16).' · No. '.$k->cierre_id
            .(($k->cierre_activo === 't' || $k->cierre_activo === true) ? '' : ' · REABIERTO por '.$k->usuario_reabre.' el '.substr((string) $k->cierre_reabierto, 0, 16))), 0, 1, 'L');
        $pdf->Ln(2);
        $filas = [
            ['Saldo inicial', $k->cierre_saldo_inicial], ['Ingresos del día', $k->cierre_ingresos], ['Egresos del día', $k->cierre_egresos],
            ['Saldo según el sistema', $k->cierre_saldo_sistema], ['Cobrado por otros medios (tarjeta, transferencia)', $k->cierre_no_efectivo],
            ['Efectivo esperado', $k->cierre_efectivo_esperado], ['Efectivo contado (arqueo)', $k->cierre_efectivo_contado],
            ['Diferencia ('.($k->cierre_diferencia > 0 ? 'sobrante' : ($k->cierre_diferencia < 0 ? 'faltante' : 'cuadrada')).')', $k->cierre_diferencia],
        ];
        foreach ($filas as $i => $f) {
            $pdf->SetFont('Arial', $i >= 5 ? 'B' : '', 10);
            $pdf->Cell(120, 6.5, docTexto($f[0]), 'B', 0, 'L');
            $pdf->Cell(66, 6.5, '$ '.number_format((float) $f[1], 0, ',', '.'), 'B', 1, 'R');
        }
        $pdf->Ln(4);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(186, 6, docTexto('Arqueo por denominación'), 0, 1, 'L');
        $pdf->SetFont('Arial', '', 9);
        $conteo = json_decode((string) $k->cierre_denominaciones, true) ?: [];
        foreach (CierreCajaService::DENOMINACIONES as $clave => $valor) {
            $cant = isset($conteo[$clave]) ? (int) $conteo[$clave] : 0;
            if ($cant > 0) {
                $pdf->Cell(70, 5.5, docTexto(($clave[0] === 'b' ? 'Billete' : 'Moneda').' $'.number_format($valor, 0, ',', '.')), 'B', 0, 'L');
                $pdf->Cell(30, 5.5, (string) $cant, 'B', 0, 'R');
                $pdf->Cell(40, 5.5, '$ '.number_format($valor * $cant, 0, ',', '.'), 'B', 1, 'R');
            }
        }
        if (! empty($conteo['otros'])) {
            $pdf->Cell(100, 5.5, docTexto('Otros (vales, cheques)'), 'B', 0, 'L');
            $pdf->Cell(40, 5.5, '$ '.number_format((float) $conteo['otros'], 0, ',', '.'), 'B', 1, 'R');
        }
        if ($k->cierre_observacion) {
            $pdf->Ln(4);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(186, 6, docTexto('Observación'), 0, 1, 'L');
            $pdf->SetFont('Arial', '', 10);
            $pdf->MultiCell(186, 5.5, docTexto($k->cierre_observacion), 'B', 'L');
        }
        $aprobacion = $this->aprobaciones([$k->cierre_id])[(int) $k->cierre_id] ?? null;
        if ($aprobacion) {
            $pdf->Ln(2);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(186, 6, docTexto('Aprobación de la diferencia · Petición No. '.$aprobacion->peticion_id), 0, 1, 'L');
            $pdf->SetFont('Arial', '', 10);
            $pdf->MultiCell(186, 5.5, docTexto(match ($aprobacion->peticion_estado) {
                'pendiente' => 'PENDIENTE: la debe aprobar un administrador.',
                'aprobada' => 'APROBADA por '.$aprobacion->resuelve.' el '.$aprobacion->resuelta.($aprobacion->peticion_respuesta ? '. Nota: '.$aprobacion->peticion_respuesta : ''),
                'rechazada' => 'RECHAZADA por '.$aprobacion->resuelve.' el '.$aprobacion->resuelta.': '.$aprobacion->peticion_respuesta,
                default => 'SIN APROBAR: el cierre se reabrió antes.',
            }), 'B', 'L');
        }
        if ($k->cierre_motivo_reabre) {
            $pdf->Ln(2);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(186, 6, docTexto('Motivo de la reapertura'), 0, 1, 'L');
            $pdf->SetFont('Arial', '', 10);
            $pdf->MultiCell(186, 5.5, docTexto($k->cierre_motivo_reabre), 'B', 'L');
        }
        $y = $pdf->GetY() + 25;
        $pdf->Line(15, $y, 95, $y);
        $pdf->Line(120, $y, 200, $y);
        $pdf->SetXY(15, $y + 1);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(105, 5, docTexto('CAJERO(A): '.$k->usuario), 0, 0, 'L');
        $pdf->Cell(80, 5, docTexto('REVISÓ'), 0, 0, 'L');

        return Documentos::enLinea($pdf, 'Cierre_'.$k->cierre_fecha.'_'.$k->cierre_id.'.pdf');
    }

    /** @return list<array{id: int, contrato: string, tipo: string, fotos: int}> compras del día sin las fotos mínimas (fotos_minimas; 0 = no se exigen) */
    private function comprasSinFotos(int $negocio, string $fecha): array
    {
        return $this->servicio->comprasSinFotos($negocio, $fecha, $this->configuracion->entero('fotos_minimas', 0));
    }

    /**
     * Aprobaciones de las diferencias (R-006). Sin la regla no se consulta: la tabla de peticiones puede no existir.
     *
     * @param  list<int|string>  $cierres
     * @return array<int, \stdClass>
     */
    private function aprobaciones(array $cierres): array
    {
        return $this->reglas->diferenciaCaja() ? $this->servicio->aprobaciones(array_values(array_unique(array_map('intval', $cierres)))) : [];
    }

    /** Rango en que se puede cerrar: desde la fecha mínima del usuario hasta hoy (no días futuros). */
    private function fechaPermitida(string $fecha): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) && strtotime($fecha) && $fecha >= $this->fechaMinima() && $fecha <= $this->fechaMaxima();
    }

    private function fechaMinima(): string
    {
        $f = (string) $this->sesion->get('fechaMin');

        return $f !== '' ? $f : date('Y-m-d');
    }

    private function fechaMaxima(): string
    {
        $max = (string) $this->sesion->get('fechaMax');

        return min(date('Y-m-d'), $max !== '' ? $max : date('Y-m-d'));
    }

    private function fechaTrabajo(): string
    {
        $f = (string) $this->sesion->get('fechaUsuario');

        return $this->fechaPermitida($f) ? $f : $this->fechaMaxima();
    }

    /** (string) $this->input->post($campo) de CodeIgniter: un arreglo queda como 'Array'. */
    private function texto(mixed $valor): string
    {
        return is_array($valor) ? 'Array' : (string) $valor;
    }

    /** Espacios repetidos juntos, sin bordes y en mayúsculas (observación y motivos). */
    private function mayusculas(mixed $valor): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $this->texto($valor))), 'UTF-8');
    }

    private function soloAjax(Request $request): void
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
    }
}
