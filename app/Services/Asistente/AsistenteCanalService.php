<?php

namespace App\Services\Asistente;

use App\Http\Controllers\Dashboard\DashboardController;
use App\Services\Dashboard\CifrasTableroService;
use App\Support\Asistente\Intencion;
use App\Support\Avisos\Canal;
use App\Support\CodeIgniter\ConsultaCi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Diamantes AI por WhatsApp y Telegram (WCD-AI-002), solo consulta y solo para números autorizados. Responde con las
 * mismas cifras del tablero (CifrasTableroService: caja del día, saldo, contratos nuevos, cartera, almacén) de las
 * sedes que tiene asignadas cada contacto, y con las peticiones pendientes. Nunca escribe en la base, no busca
 * clientes ni manda datos personales, y rechaza las operaciones. Hoy solo usa el canal simulado (Canal); un proveedor
 * real (API oficial de WhatsApp Business o Bot API de Telegram) necesita autorización del dueño.
 *
 * Contactos en config('wolfcore.asistente_canal.contactos'): "Nombre|canal|destino|13,22;Nombre|canal|destino|13".
 */
class AsistenteCanalService
{
    public function __construct(private Canal $canal, private CifrasTableroService $cifras) {}

    /**
     * @return list<array{nombre: string, canal: string, destino: string, negocios: list<int>}>
     */
    public function contactos(): array
    {
        $lista = [];
        foreach (explode(';', (string) config('wolfcore.asistente_canal.contactos', '')) as $parte) {
            $c = array_map('trim', explode('|', $parte));
            if (count($c) !== 4 || ! in_array($c[1], ['whatsapp', 'telegram'], true) || $c[2] === '') {
                continue;
            }
            $negocios = array_values(array_filter(array_map('intval', explode(',', $c[3])), fn (int $n): bool => $n > 0));
            if ($negocios !== []) {
                $lista[] = ['nombre' => $c[0], 'canal' => $c[1], 'destino' => $c[2], 'negocios' => $negocios];
            }
        }

        return $lista;
    }

    /** @return array{nombre: string, canal: string, destino: string, negocios: list<int>}|null */
    public function contacto(string $canal, string $destino): ?array
    {
        $destino = preg_replace('/\D/', '', $destino) ?: $destino;
        foreach ($this->contactos() as $c) {
            if ($c['canal'] === $canal && (preg_replace('/\D/', '', $c['destino']) ?: $c['destino']) === $destino) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Mensaje que llega por el canal: si el número está autorizado, arma la respuesta y la manda por el mismo canal.
     * A un número no autorizado no se le responde nada (no se le confirma que el servicio existe); queda en el log.
     */
    public function recibir(string $canal, string $destino, string $texto): ?string
    {
        $contacto = $this->contacto($canal, $destino);
        $pregunta = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $texto)), 0, 200);
        if ($contacto === null) {
            Log::channel('asistente')->warning('canal_no_autorizado', ['canal' => $canal, 'destino' => '…'.substr($destino, -3)]);

            return null;
        }
        $tema = self::tema($pregunta);
        $respuesta = $this->responder($tema, $contacto['negocios']);
        $this->canal->enviar($contacto, $respuesta);
        Log::channel('asistente')->info('canal', ['canal' => $canal, 'contacto' => $contacto['nombre'], 'tema' => $tema, 'pregunta' => $pregunta]);

        return $respuesta;
    }

    /** Resumen de la mañana a cada contacto (tarea programada). Devuelve cuántos mensajes salieron. */
    public function resumenDiario(): int
    {
        $enviados = 0;
        foreach ($this->contactos() as $c) {
            $enviados += $this->canal->enviar($c, "☀️ Buenos días, {$c['nombre']}.\n".$this->responder('resumen', $c['negocios']))['ok'] ? 1 : 0;
        }

        return $enviados;
    }

    /** Tema de la pregunta: operacion (se rechaza), caja, contratos, cartera, almacen, peticiones, resumen o ayuda. */
    public static function tema(string $pregunta): string
    {
        $intencion = Intencion::de($pregunta);
        if ($intencion === Intencion::Operacion) {
            return 'operacion';
        }
        $t = Intencion::normalizar($pregunta);
        foreach (['peticiones' => ['peticion', 'aprobar', 'pendiente'], 'contratos' => ['contrato', 'empeño', 'empeno', 'prestamo'],
            'resumen' => ['resumen', 'como va', 'como vamos', 'informe', 'buenos dias', 'hola']] as $tema => $palabras) {
            foreach ($palabras as $p) {
                if (str_contains($t, $p)) {
                    return $tema;
                }
            }
        }

        return match ($intencion) {
            Intencion::Caja => 'caja',
            Intencion::Cartera => 'cartera',
            Intencion::Almacen => 'almacen',
            Intencion::Operaciones => 'contratos',
            Intencion::Informe, Intencion::Comparar => 'resumen',
            default => 'ayuda',
        };
    }

    /** @param  list<int>  $negocios */
    public function responder(string $tema, array $negocios): string
    {
        if ($tema === 'operacion') {
            return "🔒 Por este canal solo doy información. Anular, modificar o registrar operaciones se hace en WolfCore; si no tiene el permiso, use Peticiones.\n".self::ayuda();
        }
        if ($tema === 'ayuda') {
            return self::ayuda();
        }
        $fecha = CarbonImmutable::now('America/Bogota')->format('Y-m-d');
        $partes = [];
        foreach ($negocios as $negocio) {
            $partes[] = '🏪 '.$this->nombreSede($negocio)."\n".$this->bloque($tema, $negocio, $fecha);
        }

        return '💎 Diamantes AI · '.CarbonImmutable::parse($fecha)->format('d/m/Y')."\n\n".implode("\n\n", $partes)
            ."\n\nCifras del tablero de WolfCore. Solo consulta.";
    }

    private function bloque(string $tema, int $negocio, string $fecha): string
    {
        return match ($tema) {
            'caja' => $this->caja($negocio, $fecha),
            'contratos' => $this->contratos($negocio, $fecha),
            'cartera' => $this->cartera($negocio, $fecha),
            'almacen' => $this->almacen($negocio),
            'peticiones' => $this->peticiones($negocio),
            default => implode("\n", [$this->caja($negocio, $fecha), $this->contratos($negocio, $fecha), $this->cartera($negocio, $fecha), $this->peticiones($negocio)]),
        };
    }

    /** Caja de hoy y saldo, con las mismas consultas del tablero (todos los tipos de compra, vista de gerencia). */
    private function caja(int $negocio, string $fecha): string
    {
        [$ingresos, $egresos] = [0.0, 0.0];
        foreach ($this->cifras->cajaMes($negocio, substr($fecha, 0, 8).'01', $fecha, false) as $f) {
            if ($f->hoy === 't' || $f->hoy === true) {
                $ingresos += (float) $f->ingresos;
                $egresos += (float) $f->egresos;
            }
        }

        return '💰 Caja: saldo $ '.self::pesos($this->cifras->saldoCaja($negocio, $fecha)).' · hoy entró $ '.self::pesos($ingresos).' y salió $ '.self::pesos($egresos);
    }

    /** Contratos nuevos de hoy y del mes (operación 21 de caja, la misma fila "Contratos nuevos" del tablero). */
    private function contratos(int $negocio, string $fecha): string
    {
        $hoy = ['n' => 0, 'v' => 0.0];
        $mes = ['n' => 0, 'v' => 0.0];
        foreach ($this->cifras->cajaMes($negocio, substr($fecha, 0, 8).'01', $fecha, false) as $f) {
            if ((int) $f->operacion !== 21) {
                continue;
            }
            $mes['n'] += (int) $f->cantidad;
            $mes['v'] += (float) $f->egresos;
            if ($f->hoy === 't' || $f->hoy === true) {
                $hoy['n'] += (int) $f->cantidad;
                $hoy['v'] += (float) $f->egresos;
            }
        }

        $texto = "📝 Contratos nuevos: hoy {$hoy['n']} por $ ".self::pesos($hoy['v'])." · en el mes {$mes['n']} por $ ".self::pesos($mes['v']);
        $porcentajes = $this->porcentajesDelDia($negocio, $fecha);

        return $porcentajes === '' ? $texto : $texto."\n   Por porcentaje hoy: ".$porcentajes;
    }

    /**
     * Contratos (tipos 1, 3 y 4) con fecha de hoy, activos, agrupados por su porcentaje (compra_sobre): "4 al 10 %, 2 al 5 %".
     * Solo cuenta filas: no calcula intereses.
     */
    protected function porcentajesDelDia(int $negocio, string $fecha): string
    {
        $filas = ConsultaCi::filas('SELECT round(compra_sobre * 100, 2) AS porcentaje, count(*) AS cantidad FROM dipei.compra
            WHERE fk_negocio = ? AND compra_fechaco = ?::date AND fk_tipo_compra IN (1, 3, 4) AND compra_estado
            GROUP BY 1 ORDER BY 2 DESC, 1 DESC', [$negocio, $fecha]);

        return implode(', ', array_map(fn (object $f): string => (int) $f->cantidad.' al '.rtrim(rtrim(number_format((float) $f->porcentaje, 2, ',', ''), '0'), ',').' %', $filas));
    }

    private function cartera(int $negocio, string $fecha): string
    {
        $hasta = CarbonImmutable::parse($fecha)->addDays(DashboardController::DIAS_POR_VENCER - 1)->format('Y-m-d');
        $c = ['vigentes' => 0, 'capital' => 0.0, 'por_vencer' => 0, 'vencidos' => 0, 'en_remate' => 0];
        foreach ($this->cifras->cartera($negocio, array_keys(DashboardController::PERMISOS_CARTERA), $fecha, $hasta) as $f) {
            foreach ($c as $k => $v) {
                $c[$k] += (float) $f->$k;
            }
        }

        return '📊 Cartera: '.(int) $c['vigentes'].' vigentes, capital $ '.self::pesos($c['capital']).' · vencen en 7 días: '.(int) $c['por_vencer']
            .' · vencidos: '.(int) $c['vencidos'].' · en remate: '.(int) $c['en_remate'];
    }

    private function almacen(int $negocio): string
    {
        $a = $this->cifras->almacen($negocio, array_keys(DashboardController::PERMISOS_ALMACEN));

        return '💍 Almacén: '.(int) $a->para_venta.' para venta ($ '.self::pesos((float) $a->para_venta_valor).') · '
            .(int) $a->separados.' separados (saldo $ '.self::pesos((float) $a->separados_saldo).')';
    }

    private function peticiones(int $negocio): string
    {
        if (! config('wolfcore.peticiones.activo')) {
            return '📥 Peticiones: la bandeja no está activa.';
        }
        $n = DB::table((string) config('wolfcore.peticiones.tabla'))->where('fk_negocio', $negocio)->where('peticion_estado', 'pendiente')->count();

        return "📥 Peticiones pendientes de aprobar: {$n}";
    }

    private function nombreSede(int $negocio): string
    {
        $fila = ConsultaCi::fila("SELECT COALESCE(NULLIF(trim(negocio_nombre_alias), ''), negocio_globus) AS nombre FROM dipei.negocio WHERE negocio_id = ?", [$negocio]);

        return $fila ? (string) $fila->nombre : 'Sede '.$negocio;
    }

    private static function ayuda(): string
    {
        return "Puede preguntarme:\n• caja (saldo y movimiento de hoy)\n• contratos (nuevos de hoy y del mes)\n• cartera (vigentes, por vencer, vencidos)\n• almacén\n• peticiones pendientes\n• resumen (todo lo anterior)";
    }

    private static function pesos(float|int $valor): string
    {
        return number_format((float) $valor, 0, ',', '.');
    }
}
