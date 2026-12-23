<?php

namespace App\Services\Automatizaciones;

use App\Support\Sistema\Respaldos;
use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Centro de Automatizaciones (WCD-AUT-001, no existe en CodeIgniter): inventario de las tareas automáticas de WolfCore,
 * dónde corre cada una, su estado, la última y la próxima ejecución, el historial y una simulación EN SECO.
 *
 * Nunca ejecuta de verdad: las simulaciones llaman los comandos sin --ejecutar (wolfcore:tareas) o con --en-seco
 * (wolfcore:avisos). Los envíos reales (SMS, WhatsApp, facturación, Mekano) siguen en CodeIgniter y apagados hasta
 * que el dueño los autorice. El historial es un archivo JSON por líneas en storage/logs (no toca dipei).
 */
class AutomatizacionesService
{
    public const ZONA = 'America/Bogota';

    /** Estados que muestra la pantalla: [texto, tono]. */
    public const ESTADOS = [
        'programada' => ['Programada', 'success'],
        'apagada' => ['Apagada', 'secondary'],
        'servidor' => ['La programa el servidor', 'info'],
        'manual' => ['Se corre a mano', 'info'],
        'bloqueada' => ['Requiere autorización', 'danger'],
    ];

    public function __construct(private Respaldos $respaldos) {}

    /**
     * Catálogo de automatizaciones. 'simular' = comando seguro (en seco) o null si no se puede simular aquí.
     * 'cron' = expresión cuando la frecuencia es fija (para calcular la próxima ejecución).
     *
     * @return array<string, array{nombre: string, grupo: string, icono: string, descripcion: string, donde: string, frecuencia: string, cron: ?string, estado: string, simular: ?string, comando: string}>
     */
    public function catalogo(): array
    {
        $avisos = (bool) config('wolfcore.avisos.activo');
        $canal = (bool) config('wolfcore.asistente_canal.activo');
        $hora = (string) config('wolfcore.asistente_canal.hora_resumen', '07:30');
        [$h, $m] = array_map('intval', explode(':', $hora.':0'));

        return [
            'respaldo' => ['nombre' => 'Copia de seguridad diaria', 'grupo' => 'Respaldos', 'icono' => 'fa-database',
                'descripcion' => 'Saca la copia completa de la base y la deja en la carpeta de respaldos.',
                'donde' => 'Programador de tareas del servidor (CodeIgniter: php index.php tareas respaldo)', 'frecuencia' => 'Todos los días, 2:00 a. m. (recomendado)',
                'cron' => '0 2 * * *', 'estado' => 'servidor', 'simular' => 'wolfcore:tareas respaldo', 'comando' => 'php artisan wolfcore:tareas respaldo --ejecutar'],
            'verificar' => ['nombre' => 'Comprobar el último respaldo', 'grupo' => 'Respaldos', 'icono' => 'fa-shield-halved',
                'descripcion' => 'Revisa que el archivo del último respaldo exista, pese lo esperado y se pueda leer.',
                'donde' => 'A mano o en el Programador de tareas', 'frecuencia' => 'Después de cada respaldo (recomendado)',
                'cron' => null, 'estado' => 'manual', 'simular' => 'wolfcore:tareas verificar', 'comando' => 'php artisan wolfcore:tareas verificar --ejecutar'],
            'restaurar_prueba' => ['nombre' => 'Restauración de prueba', 'grupo' => 'Respaldos', 'icono' => 'fa-rotate-left',
                'descripcion' => 'Restaura el último respaldo en una base aparte para probar que sirve. No toca la base en uso.',
                'donde' => 'A mano (pantalla Copias de Seguridad o comando)', 'frecuencia' => 'Una vez por semana (recomendado)',
                'cron' => null, 'estado' => 'manual', 'simular' => 'wolfcore:tareas restaurar_prueba', 'comando' => 'php artisan wolfcore:tareas restaurar_prueba --ejecutar'],
            'retencion' => ['nombre' => 'Limpieza de respaldos viejos', 'grupo' => 'Respaldos', 'icono' => 'fa-broom',
                'descripcion' => 'Borra los respaldos automáticos que pasaron los días de retención configurados.',
                'donde' => 'A mano o en el Programador de tareas', 'frecuencia' => 'Diaria, después del respaldo (recomendado)',
                'cron' => null, 'estado' => 'manual', 'simular' => 'wolfcore:tareas retencion', 'comando' => 'php artisan wolfcore:tareas retencion --ejecutar'],
            'estado' => ['nombre' => 'Alerta de respaldo atrasado', 'grupo' => 'Alertas', 'icono' => 'fa-bell',
                'descripcion' => 'Avisa si el último respaldo automático correcto tiene más de 24 horas o si falta configuración.',
                'donde' => 'Pantalla Copias de Seguridad y comando', 'frecuencia' => 'Cada vez que se consulta',
                'cron' => null, 'estado' => 'manual', 'simular' => 'wolfcore:tareas estado', 'comando' => 'php artisan wolfcore:tareas estado'],
            'remate_semanal' => ['nombre' => 'Remate semanal', 'grupo' => 'Contratos', 'icono' => 'fa-gavel',
                'descripcion' => 'Arma el lote propuesto de contratos vencidos de cada sede. No toca lotes abiertos y nunca retira.',
                'donde' => 'Programador de tareas del servidor (CodeIgniter: php index.php tareas remate_semanal)', 'frecuencia' => 'Una vez por semana',
                'cron' => null, 'estado' => 'servidor', 'simular' => 'wolfcore:tareas remate_semanal', 'comando' => 'php artisan wolfcore:tareas remate_semanal --ejecutar'],
            'fotos_heredadas' => ['nombre' => 'Fotos de almacén heredadas', 'grupo' => 'Contratos', 'icono' => 'fa-images',
                'descripcion' => 'Copia a cada artículo de almacén las fotos del contrato del que salió.',
                'donde' => 'A mano, una vez después de publicar', 'frecuencia' => 'Una sola vez',
                'cron' => null, 'estado' => 'manual', 'simular' => 'wolfcore:tareas fotos_heredadas', 'comando' => 'php artisan wolfcore:tareas fotos_heredadas --ejecutar'],
            'avisos' => ['nombre' => 'Avisos a gerencia', 'grupo' => 'Mensajería', 'icono' => 'fa-paper-plane',
                'descripcion' => 'Avisa a administradores y gerencia de anulaciones, bajas y modificaciones, sin datos de clientes. Canal simulado.',
                'donde' => 'Programador de Laravel (schedule:run)', 'frecuencia' => 'Cada minuto',
                'cron' => '* * * * *', 'estado' => $avisos ? 'programada' : 'apagada', 'simular' => 'wolfcore:avisos --en-seco', 'comando' => 'php artisan wolfcore:avisos'],
            'resumen_ai' => ['nombre' => 'Resumen de la mañana de Diamantes AI', 'grupo' => 'Mensajería', 'icono' => 'fa-wand-magic-sparkles',
                'descripcion' => 'Manda a los contactos autorizados la caja, los contratos y lo pendiente del día. Canal simulado.',
                'donde' => 'Programador de Laravel (schedule:run)', 'frecuencia' => sprintf('Todos los días, %d:%02d %s', $h % 12 ?: 12, $m, $h < 12 ? 'a. m.' : 'p. m.'),
                'cron' => sprintf('%d %d * * *', $m, $h), 'estado' => $canal ? 'programada' : 'apagada', 'simular' => null, 'comando' => 'php artisan wolfcore:ai-canal --resumen-diario'],
            'prevencimientos' => ['nombre' => 'Recordatorios de vencimiento por SMS y WhatsApp', 'grupo' => 'Mensajería', 'icono' => 'fa-comment-sms',
                'descripcion' => 'Avisa a los clientes que su contrato está por vencer. Hace envíos reales: sigue en CodeIgniter y no se activa sin autorización.',
                'donde' => 'CodeIgniter (prevencimientos_enviar)', 'frecuencia' => 'Según la pantalla Pre-vencimientos',
                'cron' => null, 'estado' => 'bloqueada', 'simular' => null, 'comando' => '—'],
            'facturacion' => ['nombre' => 'Facturación electrónica, DIAN y Mekano', 'grupo' => 'Integraciones', 'icono' => 'fa-file-invoice-dollar',
                'descripcion' => 'Envío de facturas y asientos contables. Queda para el final, junto con la revisión de facturas repetidas (decisión del dueño).',
                'donde' => 'CodeIgniter (facte*, pendientes_mekano)', 'frecuencia' => 'Al facturar',
                'cron' => null, 'estado' => 'bloqueada', 'simular' => null, 'comando' => '—'],
        ];
    }

    /** Próxima ejecución en hora de Colombia, o null si no tiene frecuencia fija o está apagada. */
    public function proxima(array $tarea, ?DateTimeImmutable $ahora = null): ?string
    {
        if ($tarea['cron'] === null || in_array($tarea['estado'], ['apagada', 'bloqueada'], true)) {
            return null;
        }
        $ahora ??= new DateTimeImmutable('now', new DateTimeZone(self::ZONA));
        $siguiente = (new CronExpression($tarea['cron']))->getNextRunDate($ahora, 0, false, self::ZONA);

        return self::legible($siguiente->format('Y-m-d H:i:sP'));
    }

    /** Última ejecución conocida: la del historial o, para el respaldo, el último AUTOMATICO de dipei.respaldo. */
    public function ultima(string $clave, array $historial): ?array
    {
        foreach ($historial as $fila) {
            if ($fila['clave'] === $clave && $fila['origen'] !== 'simulacion') {
                return $fila;
            }
        }
        if ($clave === 'respaldo') {
            try {
                $ultimo = $this->respaldos->estado()['ultimo'] ?? null;
            } catch (Throwable) {
                $ultimo = null;
            }
            if ($ultimo) {
                return ['clave' => 'respaldo', 'fecha' => (string) $ultimo->respaldo_fecha, 'ok' => true, 'origen' => 'servidor',
                    'detalle' => 'Respaldo #'.$ultimo->respaldo_id.' (tabla de respaldos)', 'usuario' => null];
            }
        }

        return null;
    }

    /**
     * Historial más reciente primero (ejecuciones del programador y simulaciones de la pantalla).
     *
     * @return list<array{clave: string, fecha: string, ok: bool, origen: string, detalle: string, usuario: ?string}>
     */
    public function historial(int $limite = 50): array
    {
        $ruta = $this->archivo();
        if (! is_file($ruta)) {
            return [];
        }
        $lineas = array_slice(file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -500);
        $filas = [];
        foreach (array_reverse($lineas) as $linea) {
            $fila = json_decode($linea, true);
            if (is_array($fila) && isset($fila['clave'], $fila['fecha'])) {
                $filas[] = $fila + ['ok' => false, 'origen' => '', 'detalle' => '', 'usuario' => null];
            }
            if (count($filas) >= $limite) {
                break;
            }
        }

        return $filas;
    }

    /** Anota una ejecución en el historial (origen: programador, simulacion o servidor). */
    public function registrar(string $clave, bool $ok, string $detalle, string $origen, ?string $usuario = null): void
    {
        $fila = ['clave' => $clave, 'fecha' => (new DateTimeImmutable('now', new DateTimeZone(self::ZONA)))->format('Y-m-d H:i:sP'),
            'ok' => $ok, 'origen' => $origen, 'detalle' => mb_substr(trim($detalle), 0, 4000), 'usuario' => $usuario];
        @mkdir(dirname($this->archivo()), 0775, true);
        file_put_contents($this->archivo(), json_encode($fila, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * Corre la simulación en seco de una automatización y la anota. Nunca pasa --ejecutar.
     *
     * @return array{ok: bool, salida: string}
     */
    public function simular(string $clave, string $usuario): array
    {
        $comando = $this->catalogo()[$clave]['simular'] ?? null;
        if ($comando === null) {
            return ['ok' => false, 'salida' => 'Esta automatización no se puede simular desde aquí.'];
        }
        $partes = explode(' ', $comando);
        $parametros = [];
        foreach (array_slice($partes, 1) as $parte) {
            if (str_starts_with($parte, '--')) {
                $parametros[$parte] = true;
            } else {
                $parametros['tarea'] = $parte;
            }
        }
        $salida = new BufferedOutput;
        try {
            $codigo = Artisan::call($partes[0], $parametros, $salida);
            $texto = $salida->fetch();
        } catch (Throwable $error) {
            $codigo = 1;
            $texto = 'No se pudo simular: '.$error->getMessage();
        }
        $texto = trim($texto) !== '' ? trim($texto) : 'Sin salida.';
        $this->registrar($clave, $codigo === 0, $texto, 'simulacion', $usuario);

        return ['ok' => $codigo === 0, 'salida' => $texto];
    }

    /** Engancha el historial a los eventos del programador de Laravel (routes/console.php). */
    public static function seguir(Event $evento, string $clave): Event
    {
        return $evento
            ->onSuccess(fn () => app(self::class)->registrar($clave, true, 'Terminó bien.', 'programador'))
            ->onFailure(fn () => app(self::class)->registrar($clave, false, 'Terminó con error. Ver storage/logs.', 'programador'));
    }

    /** Las tareas de Laravel que el programador tiene hoy (para el pie de la pantalla). */
    public function programadas(): int
    {
        return count(app(Schedule::class)->events());
    }

    public static function legible(string $fecha): string
    {
        $f = (new DateTimeImmutable($fecha))->setTimezone(new DateTimeZone(self::ZONA));

        return $f->format('d/m/Y g:i ').($f->format('H') < 12 ? 'a. m.' : 'p. m.');
    }

    private function archivo(): string
    {
        return (string) config('wolfcore.automatizaciones.historial', storage_path('logs/automatizaciones.jsonl'));
    }
}
