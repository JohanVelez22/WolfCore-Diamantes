<?php

namespace App\Support\Asistente;

/** Intérprete por reglas: sin red, sin costo y con la misma respuesta para la misma pregunta. */
class InterpreteReglas implements Interprete
{
    /** Palabras del nombre de una sede que no la distinguen de las demás */
    private const GENERICAS = ['compraventa', 'compraventas', 'diamante', 'diamantes', 'almacen', 'joyeria', 'joyerias', 'inversiones', 'grupo',
        'comercial', 'casa', 'the', 'del', 'las', 'los', 'sas', 'numero'];

    private const OPERACIONES = ['contratos' => 'contratos?|empenos?|prestamos', 'renovaciones' => 'renovacion|renovaciones|renovaron|prorrogas?',
        'retroventas' => 'retroventas?|retiros', 'ventas' => 'ventas?|vendieron|vendimos|vendio', 'abonos' => 'abonos?', 'compras' => 'compras? directas?'];

    /** Lo que sí se entiende además de sedes, temas y fechas. Una palabra fuera de aquí se avisa como no tenida en cuenta. */
    private const CONOCIDAS = 'a|al|aqui|archivo|bloc|buenas|buenos|cada|calculo|como|compara\w*|con|cual|cuales|cuant[oa]s?|dame|darme|de|deme|del|demas|desde|detalle|dia|dias|dias|dice|dime|digame|dinero'
        .'|directas?|e|el|en|entre|entro|es|esta|estan|estamos|este|esa|ese|excel|favor|fecha|fueron|general|genera\w*|generar|gerencial|ha|haber|habia|han|hacer|hace|hacen|haga\w*|hasta|hay|haz|hazme|hicieron|hicimos'
        .'|hizo|hoja|hola|hubo|informe|la|las|le|les|leer|lista|listado|llegar|lleva|llevan|llevamos|lo|local|locales|los|me|mi|mis|mostrar|movimientos?|muestr\w+|necesito|negocios?|no|nos|notas|nuestra|nuev[oa]s?|o|operaciones'
        .'|otras?|mas|menos|para|pdf|plano|plata|podria|por|puede|puedes|puntos?|que|quiero|realizad[oa]s|realizaron|recibidos|registraron|registrad[oa]s|relacion|reporte|resumen|salio|se|sede|sedes|separados?|ser|si|sobre|solo|son|su|sus|sucursal|sucursales'
        .'|tarde|tardes|dias|tenemos|tener|tengo|texto|tiene|tienen|todas?|todos?|total|totales|tuvo|tuvieron|txt|un|una|unos|va|valor|valores|van|vamos|venta|ver|voy|xlsx?|y|ya|yo|x|tal|estado|actual|ahora|momento|numero|n|efectivo'
        .'|compraventas?|diamantes?|almacen|articulos|inventario|cartera|capital|remates?|venc\w+|vigentes?|cajas?|saldos?|ingres\w+|egres\w+|contratos?|empenos?|prestamos|renov\w+|renueva\w*|prorrogas?|retroventas?|retiros|vend\w+|ventas|abonos?|compras?'
        .'|debe|deben|debemos|debiendo|deuda|deudas|pendientes?|cierre|cerrar'
        .'|hoy|ayer|antier|anteayer|antes|semana|semanas|mes|meses|ano|anos|pasad[oa]|anterior|ultim[oa]s?|mensual|anual|mensuales'
        .'|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre';

    public function interpretar(string $pregunta, ContextoConsulta $contexto): ?Consulta
    {
        $texto = trim((string) preg_replace(['/[^a-z0-9\/\-° ]+/u', '/\s+/'], ' ', Intencion::normalizar($pregunta)));
        if (in_array(Intencion::de($pregunta), [Intencion::Operacion, Intencion::Ayuda, Intencion::SinFuente], true)) {
            return null;
        }
        $comparaMeses = preg_match('/\b(compara\w*|frente|crecimiento|crecio|crecido)\b/', $texto) === 1;
        $formato = $this->formato($texto);
        [$sedes, $todas, $sinSede] = $this->sedes($texto, $contexto);
        [$temas, $operaciones] = $this->temas($texto, $formato !== null || $sedes !== null || $todas);
        if ($comparaMeses && $formato !== null) {
            throw new ConsultaRechazada('La comparación con el mes anterior no la entrego en archivo. Pida cada mes por separado, por ejemplo "operaciones de noviembre en Excel".');
        }
        if ($comparaMeses && ! ($todas && preg_match('/\bmes|frente|crec/', $texto) !== 1)) {
            // El mes contra el anterior ya lo hace el tablero, y solo para la sede actual
            if ($todas || $sinSede !== null || ($sedes !== null && $sedes !== [$contexto->actual])) {
                throw new ConsultaRechazada('Solo comparo meses de la sucursal en la que está trabajando. Para otras, pregunte un mes a la vez, por ejemplo "renovaciones de noviembre por sucursal".');
            }

            return null;
        }
        if ($temas === []) {
            if ($formato !== null) {
                throw new ConsultaRechazada('Dígame qué quiere en el archivo, por ejemplo "renovaciones de noviembre por sucursal en Excel".');
            }

            return null;
        }

        $periodo = Periodo::de($texto, $contexto->fecha);
        if (! array_intersect($temas, ['caja', 'operaciones'])) {
            if ($periodo !== null && $periodo[1] < $contexto->fecha) {
                throw new ConsultaRechazada('Los contratos vigentes, el almacén y el dinero entre sucursales solo los conozco como están hoy, no en una fecha pasada.');
            }
            $periodo = null;
        }
        $omision = $temas === ['caja'] ? [$contexto->fecha, $contexto->fecha] : [substr($contexto->fecha, 0, 8).'01', $contexto->fecha];
        [$desde, $hasta] = $periodo ?? $omision;

        if ($sinSede !== null) {
            throw new ConsultaRechazada('No reconozco la sucursal "'.mb_strtoupper($sinSede).'". Sucursales: '
                .implode(', ', array_map($contexto->codigo(...), array_keys($contexto->permitidas()))).'.');
        }
        // "¿Quién le debe a quién?" en boca de un cajero: solo lo de su sede
        $todas = $todas && ($contexto->administrador || $temas !== ['deudas']);
        if ($todas && ! $contexto->administrador) {
            $contexto->exigirPermitidas(array_diff(array_keys($contexto->sedes), [$contexto->actual]) ? array_keys($contexto->sedes) : []);
        }
        if ($sedes !== null) {
            $contexto->exigirPermitidas($sedes);
        }
        $elegidas = $todas ? array_keys($contexto->permitidas()) : ($sedes ?? [$contexto->actual]);
        $informe = Intencion::de($pregunta) === Intencion::Informe && $operaciones === [];
        $ignoradas = $temas === ['deudas'] ? [] : $this->ignoradas($texto, $contexto, $periodo !== null || $sedes !== null);

        return new Consulta($temas, $operaciones, $desde, $hasta, $elegidas, $todas, $formato,
            simple: $ignoradas === [] && ! $todas && $elegidas === [$contexto->actual] && $formato === null && $temas !== ['deudas']
                && (count($temas) === 1 || $informe) && ($periodo === null || $periodo === $omision), ignoradas: $ignoradas);
    }

    /**
     * Palabras que no cambiaron la consulta ("contratos de María ayer"): la respuesta avisa que no las tuvo en cuenta, para
     * que nadie tome el total de la sede por la cifra de una persona o de una clase de artículo.
     *
     * @return list<string>
     */
    private function ignoradas(string $texto, ContextoConsulta $contexto, bool $numerosUsados): array
    {
        $nombres = preg_split('/[^a-z0-9]+/', Intencion::normalizar(implode(' ', $contexto->sedes).' dolar')) ?: [];
        $sobran = array_filter(preg_split('/[^a-z0-9]+/', $texto) ?: [], fn (string $p): bool => $p !== '' && (ctype_digit($p) || ! in_array($p, $nombres, true))
            && preg_match('/^(?:'.self::CONOCIDAS.')$/', $p) !== 1 && ! ($numerosUsados && preg_match('/^d?\d+$/', $p) === 1));

        return array_values(array_unique($sobran));
    }

    private function formato(string $texto): ?string
    {
        return match (true) {
            preg_match('/\b(excel|xlsx?|hoja de calculo)\b/', $texto) === 1 => 'xlsx',
            preg_match('/\bpdf\b/', $texto) === 1 => 'pdf',
            preg_match('/\b(txt|archivo de texto|archivo plano|bloc de notas)\b/', $texto) === 1 => 'txt',
            default => null,
        };
    }

    /**
     * @return array{0: list<string>, 1: list<string>} temas y operaciones pedidas (vacío = todas)
     */
    private function temas(string $texto, bool $conSedeOFormato): array
    {
        if ($this->esDeuda($texto)) {
            return [['deudas'], []];
        }
        $hay = fn (string $patron): bool => preg_match('/\b(?:'.$patron.')\b/', $texto) === 1;
        $cuenta = $hay('cuant[oa]s?|total|totales|lista|listado|relacion|detalle|hicieron|hicimos|llevamos|hizo|hoy|ayer|antier|semana|mes|ano|enero|febrero|marzo|abril|mayo|junio|julio|agosto|sep?tiembre|octubre|noviembre|diciembre|lunes|martes|miercoles|jueves|viernes|sabado|domingo|\d{1,2}\/\d{1,2}(?:\/\d{4})?');

        $caja = $hay('cajas?|saldos?|ingresos?|egresos?|efectivo|cuanto entro|cuanto salio');
        $cartera = $hay('venc(?!imiento)\w+|vigentes?|cartera|capital|remates?');
        $sinVenta = (string) preg_replace('/\bpara (?:la )?venta\b/', ' ', $texto);
        $almacen = $hay('almacen|separados|para (?:la )?venta|articulos|inventario') && ! $hay('abonos?');

        $operaciones = [];
        foreach (self::OPERACIONES as $clave => $patron) {
            if (preg_match('/\b(?:'.$patron.')\b/', $sinVenta) && ! ($clave === 'contratos' && $cartera)) {
                $operaciones[] = $clave;
            }
        }
        // "contrato 1234" o "ventas de Pérez" es buscar, no contar
        $numero = preg_match('/\b\d{3,}\b/', (string) preg_replace('/\b(?:19|20)\d{2}\b/', ' ', $texto)) === 1;
        $deAlguien = $hay('clientes?|cedula|señor|senora?');
        if ($operaciones && ! $caja && (($numero || $deAlguien) && ! $hay('cuant[oa]s?')
            || (! $cuenta && ! $conSedeOFormato && ! $hay('operaciones|renovaciones|retroventas|ventas|contratos nuevos|informe|reporte')))) {
            $operaciones = [];
        }

        $temas = array_keys(array_filter(['caja' => $caja, 'operaciones' => $operaciones || $hay('operaciones'), 'cartera' => $cartera, 'almacen' => $almacen]));
        if ($temas === [] && $hay('informe|resumen|reporte|como va|como vamos|como van')) {
            $temas = ['caja', 'operaciones', 'cartera', 'almacen'];
        }

        return [$temas, $operaciones];
    }

    /** Deudas entre sedes: "¿quién le debe a quién?", "¿qué nos deben?", "deudas entre sucursales". No las de un cliente. */
    private function esDeuda(string $texto): bool
    {
        $sede = preg_match('/\b(sedes?|sucursal(?:es)?|negocios?|puntos?|compraventas?|d\s?-?\d{1,2})\b/', $texto) === 1;
        $debe = preg_match('/\b(debe|deben|debemos|deuda|deudas|debiendo)\b/', $texto) === 1;

        return ($debe && ($sede || preg_match('/\b(nos deben|les? debemos|debemos|quien le debe)\b/', $texto) === 1) && ! preg_match('/\bclientes?\b/', $texto))
            || preg_match('/\b(dinero|plata) (entre|de otras?) (las )?(sedes?|sucursal(?:es)?|negocios)\b/', $texto) === 1;
    }

    /**
     * @return array{0: list<int>|null, 1: bool, 2: string|null} sedes nombradas, si pidió todas y la que no se reconoció
     */
    private function sedes(string $texto, ContextoConsulta $contexto): array
    {
        if (preg_match('/\b(todas|todos|cada|por|entre|que|cual|cuales|las demas|otras) (?:las |los |una de las |uno de los )?(sedes?|sucursal(?:es)?|negocios?|puntos?|locales|compraventas?|cajas)\b|\b(las cajas|quien le debe)\b/', $texto)) {
            return [null, true, null];
        }
        $porCodigo = [];
        foreach (array_keys($contexto->sedes) as $id) {
            $porCodigo[(int) preg_replace('/\D/', '', $contexto->codigo($id))] = $id;
        }
        $encontradas = [];
        $numero = '/\b(?:d\s?-?0*(\d{1,2})|(?:sede|sucursal|negocio|punto|local|compraventa|diamante|la) (?:numero |no |n° ?|n )?0*(\d{1,2}))\b/u';
        preg_match_all($numero, $texto, $p, PREG_SET_ORDER);
        foreach ($p as $m) {
            $codigo = (int) ($m[1] !== '' ? $m[1] : $m[2]);
            if (! isset($porCodigo[$codigo])) {
                return [null, false, $m[0]];
            }
            $encontradas[] = $porCodigo[$codigo];
        }
        if (preg_match('/\b(?:sedes|sucursales|negocios|puntos|locales) ((?:\d{1,2}(?: y | |$))+)/', $texto, $p)) {
            preg_match_all('/\d+/', $p[1], $numeros);
            foreach ($numeros[0] as $n) {
                if (! isset($porCodigo[(int) $n])) {
                    return [null, false, 'sede '.$n];
                }
                $encontradas[] = $porCodigo[(int) $n];
            }
        } elseif ($encontradas === [] && preg_match('/\b(sedes|sucursales)\b/', $texto)) {
            return [null, true, null];
        }
        $palabras = explode(' ', str_replace(['dolar', '/'], ['dollar', ' '], $texto));
        foreach ($contexto->sedes as $id => $nombre) {
            $propias = preg_split('/[^a-z0-9]+/', Intencion::normalizar(explode('-', $nombre, 2)[1] ?? '')) ?: [];
            $propias = array_filter($propias, fn (string $w): bool => preg_match('/^[a-z]{3,}$/', $w) === 1 && ! in_array($w, self::GENERICAS, true));
            if (array_intersect($propias, $palabras)) {
                $encontradas[] = $id;
            }
        }

        return [$encontradas ? array_values(array_unique($encontradas)) : null, false, null];
    }
}
