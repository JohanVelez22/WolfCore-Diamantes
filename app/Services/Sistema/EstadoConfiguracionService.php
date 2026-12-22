<?php

namespace App\Services\Sistema;

use App\Services\Gerencia\IndicadoresService;
use App\Services\Gerencia\PreciosOroService;
use App\Services\Planos\PlanCuentasService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Permisos;
use App\Support\Sistema\EstadoSistema;
use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

/**
 * Panel de estado del Centro de Configuración: M_Configuracion::estado de Proyectodiamantes 3.9.0. Reúne lo que ya
 * calculan otras pantallas (resoluciones y facturas electrónicas por enviar, reglas de vencidos, último respaldo,
 * precios del oro, metas del mes, revisión contable, PHP y migraciones) con el enlace a la pantalla donde se
 * resuelve. Solo lee. Cada bloque está aislado: si falla, esa tarjeta queda en "info" y las demás se muestran.
 */
class EstadoConfiguracionService
{
    /** Horas sin respaldo automático correcto antes de avisar (config respaldos: BACKUP_ALERTA_HORAS, 24 por defecto). */
    private int $alertaHoras;

    public function __construct(
        private SesionCi $sesion,
        private Permisos $permisos,
        private Configuracion $configuracion,
        private ConfiguracionService $ajustes,
        private PreciosOroService $preciosOro,
        private IndicadoresService $indicadores,
        private PlanCuentasService $planCuentas,
        private EstadoSistema $sistema,
    ) {
        $this->alertaHoras = max(1, (int) (getenv('BACKUP_ALERTA_HORAS') ?: 24));
    }

    /**
     * Comprobaciones del negocio a la fecha de trabajo.
     *
     * @return list<array{id: string, titulo: string, icono: string, nivel: string, valor: string, detalle: string, ruta: string, permiso: int, enlace: string, puede: bool}>
     */
    public function estado(int $negocio, string $fecha): array
    {
        $items = [];
        foreach (['estadoFacturacion', 'estadoVencidos', 'estadoRespaldo', 'estadoOro', 'estadoMetas', 'estadoPlanos', 'estadoSistema'] as $metodo) {
            try {
                foreach ($this->$metodo($negocio, $fecha) as $i) {
                    $items[] = $i;
                }
            } catch (Throwable $e) {
                Log::error('Centro de Configuración, '.$metodo.': '.$e->getMessage());
                $items[] = $this->item($metodo, 'Comprobación no disponible', 'fa fa-circle-question', 'info', 'Sin datos',
                    'No se pudo calcular esta comprobación; revise Estado del Sistema.', 'estado_sistema', 101, 'Estado del Sistema');
            }
        }

        return $items;
    }

    /**
     * Cuenta de comprobaciones por nivel.
     *
     * @param  list<array{nivel: string}>  $items
     * @return array{error: int, aviso: int, ok: int, info: int}
     */
    public static function cuenta(array $items): array
    {
        $c = ['error' => 0, 'aviso' => 0, 'ok' => 0, 'info' => 0];
        foreach ($items as $i) {
            $c[$i['nivel']]++;
        }

        return $c;
    }

    /** @return array{id: string, titulo: string, icono: string, nivel: string, valor: string, detalle: string, ruta: string, permiso: int, enlace: string, puede: bool} */
    private function item(string $id, string $titulo, string $icono, string $nivel, mixed $valor, mixed $detalle, string $ruta, int $permiso, string $enlace): array
    {
        return ['id' => $id, 'titulo' => $titulo, 'icono' => $icono, 'nivel' => $nivel, 'valor' => (string) $valor,
            'detalle' => (string) $detalle, 'ruta' => $ruta, 'permiso' => $permiso, 'enlace' => $enlace,
            'puede' => $this->permisos->tiene($permiso)];
    }

    /** Resoluciones de facturación (vencimiento y rango) y facturas electrónicas por enviar o con error. */
    private function estadoFacturacion(int $negocio, string $fecha): array
    {
        $r = [];
        $factura = $this->sesion->get('factura');
        if ($factura === 'f' || $factura === false) {
            return [$this->item('resolucion', 'Resolución de facturación', 'fa fa-file-invoice', 'info', 'El punto no factura',
                'Información Punto tiene la facturación desactivada.', 'negocio', 76, 'Información Punto')];
        }
        $tonos = ['danger' => 'error', 'warning' => 'aviso', 'success' => 'ok'];
        $nombres = ['S' => 'sobrecostos y renovaciones', 'V' => 'ventas'];
        foreach ($this->alertasResolucion($negocio, $fecha) as $a) {
            $titulo = 'Resolución de '.($nombres[$a['tipo']] ?? $a['tipo']);
            if (! empty($a['falta'])) {
                $r[] = $this->item('resolucion_'.$a['tipo'], $titulo, 'fa fa-file-invoice', 'error', 'Sin resolución activa',
                    'No se pueden numerar facturas de '.$a['nombre'].'. Registre la resolución vigente de la DIAN.', 'negocio', 76, 'Información Punto');

                continue;
            }
            $dias = (int) $a['dias'];
            $valor = $dias < 0 ? 'Venció hace '.abs($dias).' días' : ($dias === 0 ? 'Vence hoy' : 'Vence en '.$dias.' días');
            $valor .= ' · quedan '.number_format(max(0, $a['restantes']), 0, ',', '.').' números';
            $r[] = $this->item('resolucion_'.$a['tipo'], $titulo, 'fa fa-file-invoice', $tonos[$a['nivel']], $valor,
                'Prefijo '.$a['prefijo'].', resolución '.$a['codigo'].' hasta el '.$a['hasta'].'; números '.$a['inicio'].' a '.$a['fin']
                .', último '.$a['ultimo'].' ('.$a['porcentaje'].' % usado). Se avisa desde 60 días o 10 % del rango.',
                'negocio', 76, 'Información Punto');
        }
        $ind = ConsultaCi::fila("SELECT
				count(*) FILTER (WHERE f.factura_estado AND f.fe_estado = 'PENDIENTE') AS pendientes,
				count(*) FILTER (WHERE f.factura_estado AND f.fe_estado = 'ERROR') AS errores,
				min(f.factura_fecha) FILTER (WHERE f.factura_estado AND f.fe_estado IN ('PENDIENTE', 'ERROR')) AS mas_antigua
			FROM dipei.factura f
			WHERE f.fk_negocio = ? AND f.fe_estado IN ('PENDIENTE', 'ERROR')", [$negocio]);
        $pend = (int) $ind->pendientes;
        $err = (int) $ind->errores;
        $activas = (bool) config('wolfcore.integraciones_externas');
        $r[] = $this->item('facturas_envio', 'Facturas electrónicas', 'fa fa-paper-plane', $err > 0 ? 'aviso' : ($pend > 0 && $activas ? 'aviso' : ($pend > 0 ? 'info' : 'ok')),
            $err + $pend > 0 ? number_format($pend, 0, ',', '.').' por enviar · '.number_format($err, 0, ',', '.').' con error' : 'Todas enviadas',
            $err + $pend > 0 ? 'La más antigua sin enviar es del '.$ind->mas_antigua.'.'.($activas ? '' : ' El envío a Mekano está apagado en este equipo (INTEGRACIONES_EXTERNAS=0).')
                : 'No hay facturas pendientes ni con error.', 'facte_estado', 89, 'Listar Facturas');

        return $r;
    }

    /**
     * facte/M_Facturas::getAlertasResolucion: resoluciones activas (no electrónicas) del negocio con días al vencimiento y
     * números restantes; un tipo (S, V) sin resolución activa sale con 'falta'.
     *
     * @return list<array<string, mixed>>
     */
    private function alertasResolucion(int $negocio, string $fecha): array
    {
        $filas = ConsultaCi::filas('SELECT r.resolucion_id, r.resolucion_prefijo, r.resolucion_tipo, r.resolucion_codigo,
				r.resolucion_fecha, r.resolucion_fecha_fin, r.resolucion_iniciofact, r.resolucion_finfact,
				COALESCE((SELECT max(f.factura_factura) FROM dipei.factura f WHERE f.fk_resolucion = r.resolucion_id), r.resolucion_iniciofact - 1) AS ultimo,
				(r.resolucion_fecha_fin - ?::date) AS dias
			FROM dipei.resolucion r
			WHERE r.fk_negocio = ? AND r.resolucion_estado AND NOT r.facte
			ORDER BY r.resolucion_tipo, r.resolucion_id', [$fecha, $negocio]);
        $alertas = [];
        $tipos = ['S' => 'sobrecosto (renovación/retroventa)', 'V' => 'venta'];
        foreach ($filas as $r) {
            unset($tipos[$r->resolucion_tipo]);
            $rango = max(1, (int) $r->resolucion_finfact - (int) $r->resolucion_iniciofact + 1);
            $restantes = (int) $r->resolucion_finfact - (int) $r->ultimo;
            $pct = $restantes * 100 / $rango;
            $dias = (int) $r->dias;
            $nivel = 'success';
            if ($dias < 0 || $restantes <= 0 || $dias <= 15 || $pct <= 2) {
                $nivel = 'danger';
            } elseif ($dias <= 60 || $pct <= 10) {
                $nivel = 'warning';
            }
            $alertas[] = ['nivel' => $nivel, 'prefijo' => $r->resolucion_prefijo, 'tipo' => $r->resolucion_tipo, 'codigo' => $r->resolucion_codigo,
                'desde' => $r->resolucion_fecha, 'hasta' => $r->resolucion_fecha_fin, 'inicio' => (int) $r->resolucion_iniciofact,
                'fin' => (int) $r->resolucion_finfact, 'ultimo' => (int) $r->ultimo, 'restantes' => $restantes, 'porcentaje' => round(100 - $pct, 1), 'dias' => $dias];
        }
        foreach ($tipos as $tipo => $nombre) {
            $alertas[] = ['nivel' => 'danger', 'tipo' => $tipo, 'falta' => true, 'nombre' => $nombre];
        }

        return $alertas;
    }

    /** Reglas de vencidos: sin ninguna activa el Proceso de Remate no encuentra contratos; si falta un tipo, ese tipo nunca entra. */
    private function estadoVencidos(int $negocio, string $fecha): array
    {
        $activos = [];
        foreach ($this->ajustes->parametrosVencidos() as $f) {
            if ($f->parametro_activo === 't') {
                $activos[(int) $f->tipo_compra] = true;
            }
        }
        $faltan = [];
        foreach (ConfiguracionService::TIPOS_VENCIDOS as $t => $n) {
            if (! isset($activos[$t])) {
                $faltan[] = $n;
            }
        }
        $nivel = count($faltan) === count(ConfiguracionService::TIPOS_VENCIDOS) ? 'error' : ($faltan ? 'aviso' : 'ok');

        return [$this->item('vencidos', 'Parámetros de vencidos y remate', 'fa fa-gavel', $nivel,
            $nivel === 'error' ? 'Ninguna regla activa' : ($faltan ? 'Falta: '.implode(', ', $faltan) : 'Reglas activas para los 3 tipos'),
            $nivel === 'error' ? 'Proceso de Remate no encuentra contratos vencidos hasta que se registre al menos una regla.'
                : ($faltan ? 'Los contratos de '.implode(', ', $faltan).' nunca entran al Proceso de Remate.' : 'Rangos de meses pagados y meses vencidos por tipo de contrato.'),
            'centro_configuracion#cfg-vencidos', 128, 'Parámetros de vencidos')];
    }

    /** Último respaldo automático correcto (alerta de la librería Respaldos) y último respaldo de cualquier tipo. */
    private function estadoRespaldo(int $negocio, string $fecha): array
    {
        $ultimoAuto = $this->ultimoRespaldo('AUTOMATICO', 'OK');
        $intento = $this->ultimoRespaldo('AUTOMATICO', null);
        $horas = $ultimoAuto ? (time() - strtotime($ultimoAuto->respaldo_fecha)) / 3600 : null;
        $alerta = null;
        if (! $ultimoAuto) {
            $alerta = 'No hay ningún respaldo automático correcto. Programe la tarea (ver la ayuda de esta pantalla).';
        } elseif ($horas > $this->alertaHoras) {
            $alerta = 'El último respaldo automático correcto tiene '.floor($horas).' horas (más de '.$this->alertaHoras.'). Revise la tarea programada.';
        }
        if ($intento && $intento->respaldo_estado === 'ERROR') {
            $alerta = trim($alerta.' El último intento automático falló: '.$intento->respaldo_mensaje);
        }
        $ultimo = $this->ultimoRespaldo(null, 'OK');
        $hace = function (string $f): string {
            $h = (time() - strtotime($f)) / 3600;

            return $h < 48 ? 'hace '.max(0, (int) floor($h)).' h' : 'hace '.(int) floor($h / 24).' días';
        };
        $valor = $ultimo ? substr($ultimo->respaldo_fecha, 0, 16).' ('.$hace($ultimo->respaldo_fecha).', '.strtolower($ultimo->respaldo_tipo).')' : 'Ninguno';
        $detalle = $alerta ?: 'El último respaldo automático correcto es de '.substr($ultimoAuto->respaldo_fecha, 0, 16).'.';

        return [$this->item('respaldo', 'Copia de seguridad', 'fa fa-database', $alerta ? ($ultimo ? 'aviso' : 'error') : 'ok', $valor,
            $detalle, 'respaldos', 100, 'Copias de Seguridad')];
    }

    /** sistema/M_Respaldos::ultimo: el respaldo más reciente del tipo y estado (null = cualquiera). */
    private function ultimoRespaldo(?string $tipo, ?string $estado): ?stdClass
    {
        $where = ['1 = 1'];
        $params = [];
        if ($tipo !== null) {
            $where[] = 'respaldo_tipo = ?';
            $params[] = $tipo;
        }
        if ($estado !== null) {
            $where[] = 'respaldo_estado = ?';
            $params[] = $estado;
        }

        return ConsultaCi::fila('SELECT * FROM dipei.respaldo WHERE '.implode(' AND ', $where).' ORDER BY respaldo_fecha DESC, respaldo_id DESC LIMIT 1', $params);
    }

    /** Precios del oro: purezas sin precio y antigüedad de la última actualización (ajuste panel_oro_dias). */
    private function estadoOro(int $negocio, string $fecha): array
    {
        $sin = [];
        $ultima = null;
        foreach ($this->preciosOro->vigentes($negocio) as $f) {
            if ((float) $f->valor_contrato <= 0 && (float) $f->valor_compra <= 0) {
                $sin[] = $f->pureza_nombre;
            } elseif ($f->actualizado && ($ultima === null || $f->actualizado > $ultima)) {
                $ultima = $f->actualizado;
            }
        }
        $limite = $this->configuracion->entero('panel_oro_dias', 3);
        $dias = $ultima ? (int) floor((strtotime($fecha) - strtotime(substr($ultima, 0, 10))) / 86400) : null;
        if ($ultima === null) {
            $nivel = 'error';
            $valor = 'Sin cargar';
            $detalle = 'Ninguna pureza tiene precio: la cinta, el avalúo y la ayuda de compras no sugieren valores.';
        } else {
            $nivel = $dias > $limite ? 'aviso' : ($sin ? 'info' : 'ok');
            $valor = 'Actualizados '.($dias <= 0 ? 'hoy' : 'hace '.$dias.($dias === 1 ? ' día' : ' días'));
            $detalle = 'Última actualización '.$ultima.($dias > $limite ? ' (se avisa después de '.$limite.' días).' : '.')
                .($sin ? ' Sin precio: '.implode(', ', $sin).'.' : '');
        }

        return [$this->item('precios_oro', 'Precios del oro', 'fa fa-coins', $nivel, $valor, $detalle, 'avaluo_joyas', 111, 'Avalúo de Joyas')];
    }

    /** Metas del mes de la fecha de trabajo: cuántas faltan y si son propias del mes o heredadas. */
    private function estadoMetas(int $negocio, string $fecha): array
    {
        $metas = $this->indicadores->metas($negocio, substr($fecha, 0, 7).'-01');
        $faltan = [];
        foreach ($metas as $clave => $v) {
            if ($v === null) {
                $faltan[] = IndicadoresService::INDICADORES[$clave][0];
            }
        }
        $propias = 0;
        foreach ($this->indicadores->historialMetas($negocio) as $h) {
            $propias += $h->mes === substr($fecha, 0, 7) ? 1 : 0;
        }
        $total = count($metas);
        $nivel = count($faltan) === $total ? 'aviso' : ($faltan ? 'aviso' : ($propias ? 'ok' : 'info'));
        $valor = $faltan ? (count($faltan).' de '.$total.' sin definir') : ($propias ? 'Definidas para '.substr($fecha, 0, 7) : 'Heredadas de un mes anterior');
        $detalle = $faltan ? 'Falta: '.implode(', ', $faltan).'.' : ($propias ? $propias.' metas propias del mes.' : 'El mes usa las últimas metas anteriores; revíselas si cambió el objetivo.');

        return [$this->item('metas', 'Metas del mes', 'fa fa-bullseye', $nivel, $valor, $detalle, 'indicadores', 114, 'Indicadores y Metas')];
    }

    /** Revisión contable de Parámetros Planos y Plan de Cuentas (la misma que muestran esas pantallas). */
    private function estadoPlanos(int $negocio, string $fecha): array
    {
        $c = ['error' => 0, 'aviso' => 0, 'info' => 0];
        $primero = '';
        foreach ($this->planCuentas->revisar($negocio) as $h) {
            $c[$h['nivel']] = ($c[$h['nivel']] ?? 0) + 1;
            if ($primero === '' && $h['nivel'] !== 'info') {
                $primero = $h['archivo'].': '.$h['texto'];
            }
        }
        $nivel = $c['error'] ? 'error' : ($c['aviso'] ? 'aviso' : 'ok');
        $valor = $c['error'] + $c['aviso'] ? ($c['error'].' errores · '.$c['aviso'].' por revisar') : 'Sin hallazgos';
        $detalle = ($primero !== '' ? 'Primero: '.$primero.' ' : '').($c['info'] ? $c['info'].' notas informativas.' : '');
        $permiso = $this->permisos->tiene(81) || ! $this->permisos->tiene(90) ? 81 : 90;

        return [$this->item('planos', 'Parámetros Planos y Plan de Cuentas', 'fa fa-file-signature', $nivel, $valor,
            $detalle !== '' ? $detalle : 'Cuentas existentes, activas, sin duplicados y con contrapartida.', $permiso === 81 ? 'parametros' : 'plan_cuentas', $permiso,
            $permiso === 81 ? 'Parámetros Planos' : 'Plan de Cuentas')];
    }

    /** Versión de PHP y migraciones de sql/ (las mismas comprobaciones de Estado del Sistema). */
    private function estadoSistema(int $negocio, string $fecha): array
    {
        $php = $this->sistema->php();
        $migraciones = $this->sistema->migraciones();
        $noAplicadas = [];
        foreach ($migraciones as $m) {
            if ($m['nivel'] !== 'ok') {
                $noAplicadas[] = $m['nombre'].' ('.strtolower($m['valor']).')';
            }
        }
        $total = count($migraciones);

        return [
            $this->item('php', 'Versión de PHP', 'fab fa-php', $php['nivel'], PHP_VERSION, $php['detalle'], 'estado_sistema', 101, 'Estado del Sistema'),
            $this->item('migraciones', 'Migraciones de la base', 'fa fa-code-branch', $noAplicadas ? 'error' : 'ok',
                $noAplicadas ? count($noAplicadas).' de '.$total.' pendientes' : $total.' de '.$total.' aplicadas',
                $noAplicadas ? 'Pendientes: '.implode(', ', $noAplicadas).'. Aplíquelas en orden (DEPLOY_CHECKLIST.md).' : 'Todas las migraciones de sql/ están aplicadas.',
                'estado_sistema', 101, 'Estado del Sistema'),
        ];
    }
}
