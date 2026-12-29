<?php

namespace App\Console\Commands;

use App\Services\Compras\ComprasVencidasService;
use App\Services\Imagenes\ImagenesService;
use App\Services\Sistema\RespaldosService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use App\Support\Sistema\Respaldos;
use App\Support\Sistema\RespaldosOperaciones;
use Illuminate\Console\Command;

/**
 * php artisan wolfcore:tareas {tarea} [argumentos]
 *
 * Tareas programadas de sistema/C_Tareas (Proyectodiamantes 3.9.0). Por omisión EN SECO: dice lo que haría cada tarea
 * sin escribir en la base ni en disco. Con --ejecutar, las tareas de respaldos (respaldo, verificar, retencion,
 * restaurar_prueba) se ejecutan de verdad con RespaldosOperaciones y escriben lo mismo que CodeIgniter (WCD-FEAT-065),
 * y también fotos_heredadas (copia las fotos con ImagenesService::heredarFotos) y remate_semanal (abre el lote con
 * ComprasVencidasService::procesoRemate), con los mismos textos que C_Tareas (WCD-FEAT-066).
 * "estado" es completa porque solo lee.
 *
 * Tareas: respaldo [con_archivos|sin_archivos], verificar [id], retencion, restaurar_prueba [id] [conservar], estado,
 * fotos_heredadas [negocio], remate_semanal [AAAA-MM-DD]. Código de salida 0 = correcto, 1 = falla, como en CodeIgniter.
 */
class TareasProgramadas extends Command
{
    protected $signature = 'wolfcore:tareas
        {tarea? : respaldo, verificar, retencion, restaurar_prueba, estado, fotos_heredadas o remate_semanal}
        {argumentos?* : Los mismos de "php index.php tareas" de CodeIgniter}
        {--ejecutar : Ejecuta de verdad la tarea (sin esta opción, todo es en seco)}';

    protected $description = 'Tareas programadas de CodeIgniter (en seco por omisión; --ejecutar las hace de verdad)';

    public function handle(Respaldos $respaldos, RespaldosService $consultas): int
    {
        $tarea = (string) $this->argument('tarea');
        $argumentos = array_values((array) $this->argument('argumentos'));
        $primero = (string) ($argumentos[0] ?? '');
        if ($this->option('ejecutar') && in_array($tarea, ['respaldo', 'verificar', 'retencion', 'restaurar_prueba'], true)) {
            return $this->ejecutar($tarea, $primero, (string) ($argumentos[1] ?? ''), $consultas, app(RespaldosOperaciones::class));
        }

        return match ($tarea) {
            '' => $this->salir(true, 'Tareas: respaldo [con_archivos|sin_archivos], verificar [id], retencion, restaurar_prueba [id] [conservar], estado, fotos_heredadas [negocio], remate_semanal [AAAA-MM-DD]'),
            'estado' => $this->estado($respaldos),
            'respaldo' => $this->respaldo($respaldos, $consultas, $primero),
            'verificar' => $this->verificar($respaldos, $consultas, $primero),
            'retencion' => $this->salir(true, $this->retencion($respaldos, $consultas)),
            'restaurar_prueba' => $this->restaurarPrueba($respaldos, $consultas, $primero, (string) ($argumentos[1] ?? '')),
            'fotos_heredadas' => $this->fotosHeredadas($primero, (bool) $this->option('ejecutar')),
            'remate_semanal' => $this->remateSemanal($primero, (bool) $this->option('ejecutar')),
            default => $this->salir(false, 'Tarea desconocida: '.$tarea.'.'),
        };
    }

    /** Estado del respaldo automático (completa, solo lee): código 1 si hay alerta o problemas de configuración. */
    private function estado(Respaldos $respaldos): int
    {
        $e = $respaldos->estado();
        $p = $respaldos->problemas();
        $u = $e['ultimo'];
        $texto = 'Último automático correcto: '.($u ? '#'.$u->respaldo_id.' '.$u->respaldo_fecha.' ('.round($e['horas'], 1).' h)' : 'ninguno');
        if ($p) {
            $texto .= "\nConfiguración: ".implode(' ', $p);
        }
        if ($e['alerta']) {
            $texto .= "\nALERTA: ".$e['alerta'];
        }

        return $this->salir(! $e['alerta'] && ! $p, $texto);
    }

    private function respaldo(Respaldos $respaldos, RespaldosService $consultas, string $archivos): int
    {
        $problemas = $respaldos->problemas();
        if ($problemas) {
            return $this->salir(false, '(en seco) No se respaldaría: '.implode(' ', $problemas).' CodeIgniter registraría el intento AUTOMATICO con ERROR.');
        }
        $cfg = $respaldos->config();
        $modo = $cfg['incluir_archivos'];
        $incluir = $archivos === 'con_archivos' ? true : ($archivos === 'sin_archivos' ? false
            : ($modo === '1' || $modo === 'si' || ($modo === 'semanal' && ! $consultas->hayArchivosDesde(7))));
        $base = config('database.connections.'.config('database.default').'.database');

        return $this->salir(true, '(en seco) Se haría un respaldo AUTOMATICO de la base '.$base.($cfg['esquema'] !== '' ? ' (esquema '.$cfg['esquema'].')' : '')
            .' en '.$respaldos->dir().($incluir ? ', con fotos y planos' : ', sin fotos ni planos').".\n".$this->retencion($respaldos, $consultas));
    }

    private function verificar(Respaldos $respaldos, RespaldosService $consultas, string $id): int
    {
        if ($id === '') {
            $id = (string) ($consultas->ultimo(null, 'OK')->respaldo_id ?? 0);
        }
        $r = $consultas->obtener($id);
        if (! $r || $r->respaldo_estado !== 'OK') {
            return $this->salir(false, '#'.$id.': El respaldo no existe o no tiene archivos.');
        }
        $ruta = $respaldos->ruta((string) $r->respaldo_archivo);
        $existe = $ruta !== null && is_file($ruta);

        return $this->salir($existe, '#'.$id.': (en seco) Se verificaría '.$r->respaldo_archivo.($existe ? ' ('.Respaldos::tamano(filesize($ruta)).')' : ', que no está en la carpeta de respaldos')
            .' con pg_restore --list y su SHA-256'.($r->respaldo_archivos ? ', y el .zip '.$r->respaldo_archivos : '').'.');
    }

    /** Lo que eliminaría la retención: respaldos sin motivo para conservarse en el plan. */
    private function retencion(Respaldos $respaldos, RespaldosService $consultas): string
    {
        $plan = $respaldos->planRetencion();
        $tamanos = [];
        foreach ($consultas->vigentes() as $r) {
            $tamanos[$r->respaldo_id] = (float) $r->respaldo_tamano + (float) $r->respaldo_archivos_tamano;
        }
        $ids = array_keys(array_filter($plan, fn (?string $motivo): bool => $motivo === null));
        $liberado = array_sum(array_map(fn ($id) => $tamanos[$id] ?? 0, $ids));

        return '(en seco) Retención: '.count($ids).' respaldo(s) se eliminarían'.($ids ? ' (#'.implode(', #', $ids).')' : '').', '.Respaldos::tamano($liberado).' se liberarían.';
    }

    private function restaurarPrueba(Respaldos $respaldos, RespaldosService $consultas, string $id, string $conservar): int
    {
        if ($id === '') {
            $id = (string) ($consultas->ultimo(null, 'OK')->respaldo_id ?? 0);
        }
        $r = $consultas->obtener($id);
        if (! $r || $r->respaldo_estado !== 'OK') {
            return $this->salir(false, '#'.$id.': No se restaura un respaldo que no pasa la verificación: El respaldo no existe o no tiene archivos.');
        }
        $nueva = substr((string) preg_replace('/[^a-z0-9_]/', '_', strtolower((string) $r->respaldo_base)), 0, 40).'_verif_'.date('YmdHis');

        return $this->salir(true, '#'.$id.': (en seco) Se verificaría el respaldo, se restauraría en la base nueva '.$nueva
            .' y se compararían las filas por tabla; luego la base '.($conservar === 'conservar' ? 'se conservaría' : 'se borraría').'. La base en uso no se toca.');
    }

    /** fotos_heredadas: cuántas fotos se copiarían a cada compra con contrato de origen (sin copiar). */
    /** fotos_heredadas [negocio]: compras que vienen de otro contrato y no tienen fotos; con --ejecutar las copia. */
    private function fotosHeredadas(string $negocio, bool $ejecutar = false): int
    {
        $filtro = ctype_digit($negocio) ? (int) $negocio : 0;
        $filas = ConsultaCi::filas('SELECT compra_id, fk_compra_origen, fk_negocio, fk_tipo_compra FROM dipei.compra
			WHERE fk_compra_origen IS NOT NULL AND compra_estado AND (? = 0 OR fk_negocio = ?) ORDER BY compra_id', [$filtro, $filtro]);
        $sitio = rtrim((string) config('wolfcore.ruta_publica_ci'), '/\\');
        $imagenes = app(ImagenesService::class);
        $compras = $fotos = 0;
        foreach ($filas as $f) {
            $origen = $imagenes->contratoDeOrigen((int) $f->fk_negocio, (int) $f->fk_compra_origen, (int) $f->fk_tipo_compra);
            $n = $ejecutar
                ? $imagenes->heredarFotos((int) $f->fk_negocio, $origen, (int) $f->compra_id)
                : $this->fotosPorHeredar($sitio, (int) $f->fk_negocio, $origen, (int) $f->compra_id);
            if ($n > 0) {
                $compras++;
                $fotos += $n;
            }
        }
        $this->line($ejecutar
            ? 'Compras revisadas: '.count($filas).'; con fotos copiadas del contrato: '.$compras.' ('.$fotos.' fotos). OK'
            : 'Compras revisadas: '.count($filas).'; con fotos que se copiarían del contrato: '.$compras.' ('.$fotos.' fotos). OK (en seco)');

        return self::SUCCESS;
    }

    /** fotos_heredar() de subida_helper sin copiar: fotos del contrato de origen si la compra nueva no tiene ninguna. */
    private function fotosPorHeredar(string $sitio, int $negocio, int $origen, int $nueva): int
    {
        if ($sitio === '' || $negocio < 1 || $origen < 1 || $nueva < 1 || $origen === $nueva) {
            return 0;
        }
        $base = $sitio.'/public/imagen/'.$negocio.'/compras/';
        if (glob($base.$nueva.'/'.$nueva.'_*.jpg')) {
            return 0;
        }

        return count(array_filter(glob($base.$origen.'/'.$origen.'_*.jpg') ?: [], fn (string $a): bool => (bool) preg_match('/_(\d*)\.jpg$/', $a)));
    }

    /**
     * remate_semanal: por negocio que opera, cuántos contratos con restricción (tipo 1) irían a proceso de remate. En seco
     * usa dipei.fn_compras_vencidas sin modificar fecha_retiro y no pasa nada a estado 8 ni abre lotes. Con --ejecutar
     * hace lo de C_Tareas::remate_semanal: con el usuario tarea_auto y origen TAREA en la auditoría, llama procesoRemate
     * (el mismo del botón "Proceso de Remate") en cada negocio sin un lote abierto. Nunca retira.
     */
    private function remateSemanal(string $fecha, bool $ejecutar = false): int
    {
        if (! app(Configuracion::class)->booleano('remate_lote_semanal', false)) {
            $this->line('Lote semanal desactivado en el Centro de Configuración. OK');

            return self::SUCCESS;
        }
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : date('Y-m-d');
        $tarea = ConsultaCi::fila("SELECT usuario_id FROM dipei.usuario WHERE usuario_usuario = 'tarea_auto'");
        if (! $tarea) {
            $this->line('Falta el usuario tarea_auto: ejecute sql/2026-11_diamante_remate_auto.sql.');

            return self::SUCCESS;
        }
        $cerrados = ConsultaCi::fila("SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'dipei'
			AND table_name = 'negocio' AND column_name = 'negocio_solo_consulta') AS hay")->hay === 't';
        $negocios = ConsultaCi::filas('SELECT negocio_id, negocio_globus FROM dipei.negocio WHERE negocio_estado'.($cerrados ? ' AND NOT negocio_solo_consulta' : '').' ORDER BY negocio_id');
        $vencidas = app(ComprasVencidasService::class);
        $dia = date_add(date_create($fecha), date_interval_create_from_date_string('-1 days'));
        $corte = date_add(clone $dia, date_interval_create_from_date_string('-1 month'))->format('Y/m').'/17';
        foreach ($negocios as $n) {
            $abierto = ConsultaCi::fila("SELECT lote_id, fk_tipo_compra FROM dipei.remate_lote WHERE fk_negocio = ? AND lote_estado = 'A' LIMIT 1", [(int) $n->negocio_id]);
            if ($abierto) {
                $this->line("{$n->negocio_globus}: lote {$abierto->lote_id} (tipo {$abierto->fk_tipo_compra}) abierto, no se toca");

                continue;
            }
            if ($ejecutar) {
                ConsultaCi::fila("SELECT set_config('diamond.negocio_id', ?, false), set_config('diamond.usuario_id', ?, false), set_config('diamond.origen', 'TAREA', false)",
                    [(string) $n->negocio_id, (string) $tarea->usuario_id]);
                $cantidad = $vencidas->procesoRemate((int) $n->negocio_id, 1, $fecha, (int) $tarea->usuario_id);
                $this->line("{$n->negocio_globus}: {$cantidad} contrato(s) en proceso de remate");

                continue;
            }
            $compras = [];
            foreach ((array) $vencidas->parametros(1) as $p) {
                foreach ((array) $vencidas->vencidas($dia->format('Y-m-d'), $n->negocio_id, 1, $p->parametro_meses, $p->parametro_desde, $p->parametro_hasta, 3, $corte) as $fila) {
                    foreach ((array) $fila as $registro) {
                        $compras[explode(',', str_replace(['(', ')'], '', (string) $registro))[0]] = true;
                    }
                }
            }
            $this->line("{$n->negocio_globus}: ".count($compras).' contrato(s) irían a proceso de remate (en seco)');
        }
        $this->line($ejecutar ? 'OK' : 'OK (en seco)');

        return self::SUCCESS;
    }

    /**
     * Tareas de respaldos de verdad, con los mismos textos y códigos de salida que C_Tareas: respaldo AUTOMATICO y,
     * si salió bien, la retención; verificar y restaurar_prueba (por omisión el último correcto; la base de verificación
     * se borra al final salvo con "conservar"); retención.
     */
    private function ejecutar(string $tarea, string $primero, string $segundo, RespaldosService $consultas, RespaldosOperaciones $operaciones): int
    {
        if (in_array($tarea, ['verificar', 'restaurar_prueba'], true) && $primero === '') {
            $primero = (string) ($consultas->ultimo(null, 'OK')->respaldo_id ?? 0);
        }
        if ($tarea === 'respaldo') {
            $r = $operaciones->crear('AUTOMATICO', $primero === 'con_archivos' ? true : ($primero === 'sin_archivos' ? false : null));
            $texto = $r['mensaje'];
            if ($r['ok']) {
                $ret = $operaciones->retencion();
                if ($ret['eliminados']) {
                    $texto .= "\nRetención: ".count($ret['eliminados']).' respaldo(s) eliminado(s) (#'.implode(', #', $ret['eliminados']).'), '
                        .Respaldos::tamano($ret['liberado']).' liberados.';
                }
            }

            return $this->salir($r['ok'], $texto);
        }
        if ($tarea === 'verificar') {
            $r = $operaciones->verificar($primero);

            return $this->salir($r['ok'], '#'.$primero.': '.$r['mensaje']);
        }
        if ($tarea === 'retencion') {
            $ret = $operaciones->retencion();

            return $this->salir(true, count($ret['eliminados']).' respaldo(s) eliminado(s)'.($ret['eliminados'] ? ' (#'.implode(', #', $ret['eliminados']).')' : '')
                .', '.Respaldos::tamano($ret['liberado']).' liberados.');
        }
        $r = $operaciones->restaurarPrueba($primero, null, $segundo !== 'conservar');

        return $this->salir($r['ok'], '#'.$primero.': '.$r['mensaje']);
    }

    /** Resultado con fecha, como C_Tareas::salir(), y código de salida. */
    private function salir(bool $ok, string $texto): int
    {
        $this->line('['.date('Y-m-d H:i:s').'] '.($ok ? 'OK' : 'ERROR').' '.$texto);

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
