<?php

namespace App\Support\Sistema;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Comprobaciones básicas de Estado del Sistema (sistema/M_EstadoSistema::basico de Proyectodiamantes 3.9.0) que usa el panel
 * del Centro de Configuración: versión de PHP frente a la lista de parches y migraciones de sql/ aplicadas en la base.
 * Las listas son copia de application/config/sistema.php de CodeIgniter: al cambiarlas allá, cambiarlas aquí.
 */
class EstadoSistema
{
    /** @var array<string, string|null> mínima segura por rama (null = sin parches) */
    public const PHP_MINIMOS = [
        '7.4' => null,
        '8.0' => null,
        '8.1' => null,
        '8.2' => '8.2.35',
        '8.3' => '8.3.36',
        '8.4' => '8.4.27',
        '8.5' => '8.5.12',
    ];

    /** @var array<string, string> fin del soporte de seguridad por rama */
    public const PHP_FIN_SOPORTE = [
        '8.2' => '2026-12-31',
        '8.3' => '2027-12-31',
        '8.4' => '2028-12-31',
        '8.5' => '2029-12-31',
    ];

    public const PHP_RECOMENDADA = '8.3.36';

    public const PHP_FECHA_REFERENCIA = '2026-10-21';

    /** @var array<string, string> archivo de sql/ => consulta que devuelve verdadero si está aplicada */
    public const MIGRACIONES = [
        '2026-11_mejoras_seguridad_rendimiento.sql' => 'SELECT to_regclass(\'dipei.ix_compra_persona\') IS NOT NULL',
        '2026-11_integridad.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = \'movimiento_fk_movimiento_tipo_concepto_fkey\')',
        '2026-11_consecutivos.sql' => 'SELECT to_regprocedure(\'dipei.fn_consecutivo_esperar(integer)\') IS NOT NULL OR EXISTS (SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = \'dipei\' AND p.proname = \'fn_consecutivo_esperar\')',
        '2026-11_auditoria.sql' => 'SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = \'dipei\' AND table_name = \'evento\' AND column_name = \'evento_cambios\')',
        '2026-11_remates.sql' => 'SELECT to_regclass(\'dipei.remate_decision\') IS NOT NULL',
        '2026-11_correcciones_qa.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = \'dipei\' AND p.proname = \'fn_compra_baja\' AND p.prosrc LIKE \'%fk_estado_compra = 6%\')',
        '2026-11_facturacion.sql' => 'SELECT to_regclass(\'dipei.ux_factura_fe_numero_nuevo\') IS NOT NULL',
        '2026-11_ronda4.sql' => 'SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = \'dipei\' AND table_name = \'usuario\' AND column_name = \'usuario_bloqueo_hasta\')',
        '2026-11_ronda5.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = \'tr_auditoria_insert\' AND tgrelid = to_regclass(\'dipei.remate_decision\'))',
        '2026-11_facturacion_estado.sql' => 'SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = \'dipei\' AND table_name = \'factura\' AND column_name = \'fe_estado\')',
        '2026-11_plan_cuentas.sql' => 'SELECT to_regclass(\'dipei.cuenta_contable\') IS NOT NULL',
        '2026-11_precios_almacen.sql' => 'SELECT to_regclass(\'dipei.ajuste_precio\') IS NOT NULL',
        '2026-11_baja_compras.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = \'dipei\' AND p.proname = \'fn_compra_baja\' AND p.prosrc LIKE \'%< 10%\')',
        '2026-11_modificar_movimientos.sql' => 'SELECT to_regclass(\'dipei.caja_cierre\') IS NOT NULL',
        '2026-11_precios_oro.sql' => 'SELECT to_regclass(\'dipei.oro_precio\') IS NOT NULL',
        '2026-11_gerencia.sql' => 'SELECT to_regclass(\'dipei.cliente_score\') IS NOT NULL',
        '2026-11_respaldos.sql' => 'SELECT to_regclass(\'dipei.respaldo\') IS NOT NULL',
        '2026-11_ux_textos.sql' => 'SELECT EXISTS (SELECT 1 FROM dipei.menu WHERE menu_id = 69 AND menu_nombre = \'Facturas\')',
        '2026-11_integridad_dinero.sql' => 'SELECT to_regclass(\'dipei.envio_formulario\') IS NOT NULL AND to_regprocedure(\'dipei.fn_compra_liquidacion(integer,date)\') IS NOT NULL',
        // Anular un retiro de vehículo también anula su caja (si se reaplica integridad_dinero hay que repetirla)
        '2026-12_anular_retiro_vehiculo.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = \'dipei\' AND p.proname = \'fn_retiro_inactivar\' AND p.prosrc LIKE \'%Retiro sin detalle (vehículos)%\')',
        '2026-11_auditoria_completa.sql' => 'SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = \'dipei\' AND table_name = \'evento\' AND column_name = \'evento_peticion\') AND EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = \'tr_auditoria_update\' AND tgrelid = to_regclass(\'dipei.oro_precio\'))',
        '2026-11_integridad_operaciones.sql' => 'SELECT count(*) = 9 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = \'dipei\' AND p.prosrc LIKE \'%r8: guardia doble anulacion%\'',
        '2026-11_configuracion.sql' => 'SELECT to_regclass(\'dipei.configuracion_historial\') IS NOT NULL AND EXISTS (SELECT 1 FROM dipei.menu WHERE menu_id = 128) AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = \'dipei\' AND table_name = \'parametros_vencidos\' AND column_name = \'parametro_activo\')',
        '2026-11_diamante_vencimientos.sql' => 'SELECT to_regclass(\'dipei.festivo\') IS NOT NULL AND EXISTS (SELECT 1 FROM dipei.configuracion WHERE clave = \'fotos_minimas\') AND EXISTS (SELECT 1 FROM pg_proc WHERE proname = \'fn_prorroga_nueva\' AND prosrc LIKE \'%fn_vencimiento_mover%\')',
        '2026-11_diamante_negocio_consulta.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = \'tr_negocio_solo_consulta\' AND tgrelid = to_regclass(\'dipei.compra\'))',
        '2026-11_diamante_medio_pago.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = \'tr_caja_medio_pago\')',
        '2026-11_diamante_remate_auto.sql' => 'SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = \'tr_remate_aplazar_si_paga\') AND EXISTS (SELECT 1 FROM dipei.usuario WHERE usuario_usuario = \'tarea_auto\')',
        '2026-11_diamante_articulos_otras.sql' => 'SELECT EXISTS (SELECT 1 FROM dipei.menu WHERE menu_id = 130)',
        '2026-11_diamante_nota_credito.sql' => 'SELECT to_regclass(\'dipei.factura_nota_credito\') IS NOT NULL AND EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = \'tr_factura_nota_credito\')',
        '2026-11_diamante_pendientes_mekano.sql' => 'SELECT to_regclass(\'dipei.mekano_soporte_mes\') IS NOT NULL AND EXISTS (SELECT 1 FROM dipei.menu WHERE menu_id = 131)',
        '2026-11_diamante_remate_conceptos.sql' => 'SELECT to_regclass(\'dipei.remate_concepto\') IS NOT NULL AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = \'dipei\' AND table_name = \'remate_decision\' AND column_name = \'fk_concepto\')',
        '2026-11_diamante_secuencias.sql' => 'SELECT (SELECT last_value FROM dipei.usuario_usuario_id_seq) >= COALESCE((SELECT max(usuario_id) FROM dipei.usuario), 0) AND (SELECT last_value FROM dipei.negocio_negocio_id_seq) >= COALESCE((SELECT max(negocio_id) FROM dipei.negocio), 0)',
    ];

    /**
     * Estado de una versión de PHP frente a la lista mínima: [nivel, texto] (M_EstadoSistema::evaluarPhp).
     *
     * @param  array<string, string|null>  $minimos
     * @param  array<string, string>  $finSoporte
     * @return array{0: string, 1: string}
     */
    public static function evaluarPhp(string $version, array $minimos, array $finSoporte, ?string $hoy = null): array
    {
        $hoy = $hoy ?: date('Y-m-d');
        $rama = implode('.', array_slice(explode('.', $version), 0, 2));
        if (! array_key_exists($rama, $minimos)) {
            return ['aviso', 'Rama '.$rama.' no está en la lista de referencia (application/config/sistema.php): verifique en php.net.'];
        }
        if ($minimos[$rama] === null) {
            return ['error', 'PHP '.$rama.' ya no recibe parches de seguridad oficiales: está expuesto a CVE-2026-109618 y CVE-2026-109619. Actualice (recomendado 8.3).'];
        }
        if (version_compare($version, $minimos[$rama], '<')) {
            return ['error', 'Faltan parches de seguridad: la mínima segura de la rama '.$rama.' es '.$minimos[$rama].' (CVE-2026-109618 y CVE-2026-109619).'];
        }
        if (isset($finSoporte[$rama])) {
            $dias = (strtotime($finSoporte[$rama]) - strtotime($hoy)) / 86400;
            if ($dias < 0) {
                return ['error', 'La rama '.$rama.' terminó su soporte de seguridad el '.$finSoporte[$rama].'.'];
            }
            if ($dias <= 60) {
                return ['aviso', 'Con los parches conocidos, pero la rama '.$rama.' deja de recibirlos el '.$finSoporte[$rama].'.'];
            }
        }

        return ['ok', 'Con los parches de seguridad conocidos (mínima '.$minimos[$rama].').'];
    }

    /**
     * Primera comprobación de PHP de Estado del Sistema: nivel y detalle de la versión en uso.
     *
     * @return array{nivel: string, detalle: string}
     */
    public function php(): array
    {
        [$nivel, $texto] = self::evaluarPhp(PHP_VERSION, self::PHP_MINIMOS, self::PHP_FIN_SOPORTE);

        return ['nivel' => $nivel, 'detalle' => $texto.' Referencia del '.self::PHP_FECHA_REFERENCIA.'; recomendada '.self::PHP_RECOMENDADA
                  .'. La lista se actualiza en application/config/sistema.php.'];
    }

    /**
     * Migraciones: cada archivo sql/2026-11_*.sql de la instalación de CodeIgniter (CI_RUTA_PUBLICA) y cada detector,
     * con su consulta. Una consulta que falla cuenta como no aplicada.
     *
     * @return list<array{nombre: string, valor: string, nivel: string, detalle: string}>
     */
    public function migraciones(): array
    {
        $r = [];
        $archivos = glob(rtrim((string) config('wolfcore.ruta_publica_ci'), '/\\').'/sql/2026-11_*.sql') ?: [];
        $nombres = array_unique(array_merge(array_keys(self::MIGRACIONES), array_map('basename', $archivos)));
        foreach ($nombres as $nombre) {
            if (! isset(self::MIGRACIONES[$nombre])) {
                $r[] = ['nombre' => $nombre, 'valor' => 'Sin detector', 'nivel' => 'aviso', 'detalle' => 'Agregue en application/config/sistema.php una consulta que detecte un objeto que crea.'];

                continue;
            }
            try {
                $fila = DB::selectOne(self::MIGRACIONES[$nombre]);
                $valor = $fila ? array_values((array) $fila)[0] : null;
                $aplicada = $valor === true || $valor === 't';
            } catch (QueryException) {
                $aplicada = false;
            }
            $r[] = ['nombre' => $nombre, 'valor' => $aplicada ? 'Aplicada' : 'No aplicada', 'nivel' => $aplicada ? 'ok' : 'error',
                'detalle' => $aplicada ? '' : 'Ejecute: psql -U postgres -d <base> -f sql/'.$nombre.' (ver DEPLOY_CHECKLIST.md, en orden).'];
        }

        return $r;
    }
}
