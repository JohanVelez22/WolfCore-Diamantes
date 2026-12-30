<?php

namespace App\Support;

use App\Support\CodeIgniter\SesionCi;
use Illuminate\Http\Request;

/**
 * WCD-UI-002: diseño nuevo del tablero y del menú como vista previa que cada usuario activa en su navegador
 * (cookie "wc_interfaz=nueva"). Sin la cookie todo sale igual que en CodeIgniter (paridad intacta).
 * No cambia permisos, cálculos ni rutas: los accesos frecuentes salen del menú que la sesión ya trae
 * filtrado por el perfil del usuario (menuNivel0..3).
 */
class Interfaz
{
    public const COOKIE = 'wc_interfaz';

    public const VALOR_NUEVA = 'nueva';

    /** Diseño de siempre pedido a propósito donde el nuevo es el inicial: dura hasta cerrar el navegador (WCD-FIX-051) */
    public const VALOR_POR_AHORA = 'actual';

    /** Duración de la preferencia en el navegador (segundos) */
    public const DURACION = 31536000;

    /**
     * Accesos de trabajo diario en orden de uso: [ruta, nombre corto, descripción, icono, tono].
     * Solo se muestran los que el perfil del usuario tiene en su menú.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public const ACCESOS_OPERACION = [
        ['compras', 'Contrato nuevo', 'Compra con restricción', 'fa fa-file-signature', 'primary'],
        ['renovacion_compras', 'Renovar', 'Renovación de contrato', 'fa fa-sync-alt', 'success'],
        ['retroventa_compras', 'Retroventa', 'Devolver la prenda', 'fa fa-upload', 'green'],
        ['venta_compras_almacen', 'Vender', 'Venta de almacén', 'fa fa-shopping-cart', 'info'],
        ['compras_almacen', 'Compra directa', 'Ingreso a almacén', 'fa fa-cart-arrow-down', 'purple'],
        ['abonar_compras_almacen', 'Abonar', 'Abono a separado', 'fas fa-money-bill-wave', 'warning'],
        ['consulta_clientes', 'Clientes', 'Buscar y actualizar', 'fa fa-users', 'info'],
        ['consulta_compras', 'Contratos', 'Consultar vigentes', 'fa fa-magnifying-glass', 'primary'],
        ['operaciones_diarias', 'Caja del día', 'Informe de caja', 'fa fa-cash-register', 'inverse'],
        ['ingresos', 'Ingreso', 'Movimiento de caja', 'fa fa-arrow-down', 'success'],
        ['egresos', 'Egreso', 'Movimiento de caja', 'fa fa-arrow-up', 'danger'],
        ['cierre_caja', 'Cierre de caja', 'Cuadre del día', 'fa fa-lock', 'inverse'],
    ];

    /**
     * Accesos de gerencia (se suman al final si el perfil los tiene).
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public const ACCESOS_GERENCIA = [
        ['indicadores', 'Indicadores', 'Metas del mes', 'fa fa-bullseye', 'purple'],
        ['flujo_caja', 'Flujo de caja', 'Entradas y salidas', 'fa fa-money-bill-trend-up', 'success'],
        ['herramientas_gerenciales', 'Análisis', 'Herramientas gerenciales', 'fa fa-chart-pie', 'info'],
    ];

    /** Máximo de accesos de operación y de gerencia en el tablero */
    public const MAXIMO_OPERACION = 8;

    public const MAXIMO_GERENCIA = 2;

    /**
     * ¿El usuario activó el diseño nuevo en este navegador? Donde el nuevo es el inicial, vale salvo que pida el otro (WCD-FIX-051).
     */
    public static function nueva(?Request $request = null): bool
    {
        if (! config('wolfcore.interfaz_nueva', true)) {
            return false;
        }
        $request ??= request();
        $elegida = $request->cookies->get(self::COOKIE);

        return self::inicial() ? $elegida !== self::VALOR_POR_AHORA : $elegida === self::VALOR_NUEVA;
    }

    /**
     * WOLFCORE_INTERFAZ_INICIAL=nueva (demostración): el programa abre siempre con el diseño nuevo. Las pantallas no ofrecen volver,
     * porque la elección quedaba guardada un año; con /interfaz_actual se ve el de siempre hasta cerrar el navegador.
     */
    public static function inicial(): bool
    {
        return config('wolfcore.interfaz_inicial') === self::VALOR_NUEVA;
    }

    /**
     * Rutas (menu_referencia con enlace) que el perfil de la sesión tiene en su menú.
     *
     * @return array<string, true>
     */
    public static function rutasPermitidas(SesionCi $sesion): array
    {
        $rutas = [];
        foreach (['menuNivel0', 'menuNivel1', 'menuNivel2', 'menuNivel3'] as $nivel) {
            foreach ((array) $sesion->get($nivel) as $nodo) {
                $nodo = (object) $nodo;
                if (($nodo->menu_link ?? 'f') === 't' && isset($nodo->menu_referencia)) {
                    $rutas[basename(trim((string) $nodo->menu_referencia, '/'))] = true;
                }
            }
        }

        return $rutas;
    }

    /**
     * Accesos frecuentes del usuario según su perfil: primero los de operación (hasta 8) y luego los de
     * gerencia (hasta 2). Un cajero ve solo lo que puede hacer; un administrador suma gerencia.
     *
     * @return list<array{ruta: string, nombre: string, detalle: string, icono: string, tono: string}>
     */
    public static function accesosFrecuentes(SesionCi $sesion): array
    {
        $permitidas = self::rutasPermitidas($sesion);
        $elegir = function (array $lista, int $maximo) use ($permitidas): array {
            $salida = [];
            foreach ($lista as [$ruta, $nombre, $detalle, $icono, $tono]) {
                if (isset($permitidas[$ruta]) && count($salida) < $maximo) {
                    $salida[] = ['ruta' => $ruta, 'nombre' => $nombre, 'detalle' => $detalle, 'icono' => $icono, 'tono' => $tono];
                }
            }

            return $salida;
        };

        return array_merge(
            $elegir(self::ACCESOS_OPERACION, self::MAXIMO_OPERACION),
            $elegir(self::ACCESOS_GERENCIA, self::MAXIMO_GERENCIA),
        );
    }

    /**
     * ¿El perfil de la sesión tiene esta pantalla en su menú?
     */
    public static function puede(SesionCi $sesion, string $ruta): bool
    {
        return isset(self::rutasPermitidas($sesion)[$ruta]);
    }
}
