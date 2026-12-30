<?php

namespace App\Support;

/**
 * WCD-UX-039 · El peso del artículo entre paréntesis después de su descripción: «ANILLO DE ORO 18K (5,5 g)». Es el peso real y, si no se
 * registró, el estimado en oro. Sin peso queda solo la descripción.
 */
final class PesoArticulo
{
    /** SQL de la descripción con su peso. $articulo es el alias de dipei.deco en la consulta. */
    public static function descripcion(string $articulo = 'd'): string
    {
        $peso = "COALESCE(NULLIF($articulo.deco_peso, 0), NULLIF($articulo.deco_peso_oro, 0))";

        return "concat_ws(' ', btrim($articulo.deco_descrip), '(' || replace(rtrim(to_char($peso, 'FM999999990.999'), '.'), '.', ',') || ' g)')";
    }
}
