<?php

namespace App\Support\Peticiones;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Interfaz;
use Illuminate\Http\Request;

/**
 * Modo revisión (WCD-REQ-003): un usuario sin el permiso de una pantalla (Anular, Modificar compras, Actualizar
 * clientes) la usa como siempre, pero al terminar lo que guarda se vuelve una petición "en revisión" que aprueba un
 * administrador. Solo con la bandeja de peticiones prendida y en el diseño nuevo: sin la cookie de la vista previa
 * todo responde igual que CodeIgniter (acceso negado), así que la paridad no cambia.
 */
class Revision
{
    public const ATRIBUTO = 'wc_revision';

    /** Pantallas que admiten el modo revisión => permiso que se salta, nombre y ruta para el menú. */
    public const PANTALLAS = [
        49 => ['Anular una operación', 'anular', 'fa fa-ban'],
        43 => ['Modificar un contrato (porcentaje)', 'modificar_compras', 'fa fa-percent'],
        46 => ['Modificar una compra de almacén (valor mínimo)', 'modificar_compras_almacen', 'fa fa-tag'],
        86 => ['Actualizar datos de un cliente', 'actualizar_clientes', 'fa fa-user-pen'],
    ];

    /** ¿Puede este usuario entrar en modo revisión? */
    public static function disponible(): bool
    {
        return (bool) config('wolfcore.peticiones.activo') && Interfaz::nueva()
            && (string) app(SesionCi::class)->get('usuarioId') !== '';
    }

    /** ¿La petición en curso entró en modo revisión (le falta el permiso)? */
    public static function activa(?Request $request = null): bool
    {
        return (bool) ($request ?? request())->attributes->get(self::ATRIBUTO, false);
    }
}
