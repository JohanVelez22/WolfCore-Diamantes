<?php

namespace App\Support\Asistente;

/**
 * Proveedor sin red: redacta la respuesta con plantillas fijas a partir de los datos ya filtrados por permisos.
 * No inventa cifras: solo repite lo que trae la consulta (las mismas cifras del tablero y de la búsqueda global).
 */
class SimuladorLocal implements Proveedor
{
    public function nombre(): string
    {
        return 'Simulador local (sin conexión externa)';
    }

    public function responder(string $pregunta, array $consulta): array
    {
        $datos = $consulta['datos'];

        return match ($consulta['intencion']) {
            Intencion::Operacion->value => $this->operacion($datos),
            Intencion::Caja->value => $this->caja($datos['caja'] ?? null, (string) ($datos['fecha'] ?? '')),
            Intencion::Operaciones->value => $this->operaciones($datos['caja'] ?? null, (string) ($datos['fecha'] ?? '')),
            Intencion::Comparar->value => $this->comparar($datos['comparacion'] ?? null),
            Intencion::Informe->value => $this->informe($datos),
            Intencion::Cartera->value => $this->cartera($datos['cartera'] ?? null),
            Intencion::Almacen->value => $this->almacen($datos['almacen'] ?? null),
            Intencion::Ayuda->value => $this->ayuda($datos['manuales'] ?? []),
            Intencion::SinFuente->value => ['texto' => 'Eso no lo puedo responder: el programa no tiene una cifra confirmada de utilidades, ganancias ni proyecciones, y no voy a inventarla. '
                .'Sí puedo darle los ingresos, los egresos, el saldo y las operaciones de cada periodo.', 'puntos' => []],
            default => $this->buscar($datos['grupos'] ?? [], $datos['manuales'] ?? []),
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function operacion(array $datos): array
    {
        return ['texto' => 'Diamantes AI solo consulta: no anula, no cambia saldos, no registra operaciones ni envía nada. '
            .'Si necesita hacerlo, ábralo en su pantalla, donde quedan los permisos y el registro de siempre.',
            'puntos' => $this->enlaces($datos['grupos'] ?? [])];
    }

    /**
     * @param  array<string, mixed>|null  $caja
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function caja(?array $caja, string $fecha): array
    {
        if ($caja === null) {
            return ['texto' => 'Su perfil no tiene permiso para ver la caja, así que no puedo mostrar esas cifras.', 'puntos' => []];
        }

        return ['texto' => 'Caja del '.$fecha.' (las mismas cifras del tablero):', 'puntos' => [
            ['texto' => 'Saldo en caja: '.$this->pesos($caja['saldo'])],
            ['texto' => 'Ingresos del día: '.$this->pesos($caja['ingresos_hoy']).' · egresos del día: '.$this->pesos($caja['egresos_hoy'])],
            ['texto' => 'Ingresos del mes: '.$this->pesos($caja['ingresos_mes']).' · egresos del mes: '.$this->pesos($caja['egresos_mes'])],
        ]];
    }

    /**
     * WCD-AI-003: contratos nuevos, renovaciones, retroventas y ventas del mes (las mismas cifras de "Operaciones del mes").
     *
     * @param  array<string, mixed>|null  $caja
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function operaciones(?array $caja, string $fecha): array
    {
        if ($caja === null) {
            return ['texto' => 'Su perfil no tiene permiso para ver la caja, así que no puedo mostrar las operaciones del mes.', 'puntos' => []];
        }
        $puntos = [];
        foreach (['recibidos' => 'Contratos nuevos', 'renovaciones' => 'Renovaciones', 'retroventas' => 'Retroventas', 'ventas' => 'Ventas', 'abonos' => 'Abonos a separado'] as $clave => $nombre) {
            $puntos[] = ['texto' => $nombre.': '.$this->numero($caja[$clave]['n']).' por '.$this->pesos($caja[$clave]['valor'])];
        }

        return ['texto' => 'Operaciones del mes hasta el '.$fecha.' (las mismas cifras del tablero):', 'puntos' => $puntos];
    }

    /**
     * WCD-AI-003: este mes frente al mismo corte del mes anterior. Solo resta y porcentaje: no estima ni proyecta.
     *
     * @param  array{actual: array<string, mixed>, anterior: array<string, mixed>}|null  $c
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function comparar(?array $c): array
    {
        if ($c === null) {
            return ['texto' => 'Su perfil no tiene permiso para ver la caja, así que no puedo comparar los meses.', 'puntos' => []];
        }
        $a = $c['actual'];
        $b = $c['anterior'];
        $linea = fn (string $nombre, float $hoy, float $antes, ?int $nHoy = null, ?int $nAntes = null): array => ['texto' => $nombre.': '
            .$this->pesos($hoy).($nHoy !== null ? ' ('.$this->numero($nHoy).')' : '').' frente a '.$this->pesos($antes).($nAntes !== null ? ' ('.$this->numero($nAntes).')' : '')
            .' · '.$this->variacion($hoy, $antes)];

        return ['texto' => 'Del '.$a['desde'].' al '.$a['hasta'].' frente al mismo corte del mes anterior ('.$b['desde'].' al '.$b['hasta'].'):', 'puntos' => [
            $linea('Ingresos', $a['ingresos'], $b['ingresos']),
            $linea('Egresos', $a['egresos'], $b['egresos']),
            $linea('Contratos nuevos', $a['recibidos']['valor'], $b['recibidos']['valor'], $a['recibidos']['n'], $b['recibidos']['n']),
            $linea('Renovaciones', $a['renovaciones']['valor'], $b['renovaciones']['valor'], $a['renovaciones']['n'], $b['renovaciones']['n']),
            $linea('Retroventas', $a['retroventas']['valor'], $b['retroventas']['valor'], $a['retroventas']['n'], $b['retroventas']['n']),
            $linea('Ventas', $a['ventas']['valor'], $b['ventas']['valor'], $a['ventas']['n'], $b['ventas']['n']),
        ]];
    }

    /**
     * WCD-AI-003: informe del mes = caja, operaciones, cartera y almacén juntos, solo lo que el perfil puede ver.
     *
     * @param  array<string, mixed>  $datos
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function informe(array $datos): array
    {
        $puntos = [];
        foreach ([
            ($datos['caja'] ?? null) ? $this->caja($datos['caja'], (string) ($datos['fecha'] ?? '')) : null,
            ($datos['caja'] ?? null) ? $this->operaciones($datos['caja'], (string) ($datos['fecha'] ?? '')) : null,
            ($datos['cartera'] ?? null) ? $this->cartera($datos['cartera']) : null,
            ($datos['almacen'] ?? null) ? $this->almacen($datos['almacen']) : null,
        ] as $parte) {
            if ($parte) {
                $puntos[] = ['texto' => '— '.rtrim($parte['texto'], ':')];
                array_push($puntos, ...$parte['puntos']);
            }
        }
        if (! $puntos) {
            return ['texto' => 'Su perfil no tiene permiso para ver cifras del negocio.', 'puntos' => []];
        }

        return ['texto' => 'Informe del mes de la sede, armado con las cifras del tablero (revíselo antes de compartirlo):', 'puntos' => $puntos];
    }

    private function variacion(float $hoy, float $antes): string
    {
        if ($antes == 0.0) {
            return $hoy == 0.0 ? 'sin cambio' : 'el mes anterior no tuvo';
        }
        $p = ($hoy - $antes) / $antes * 100;

        return ($p >= 0 ? 'sube ' : 'baja ').number_format(abs($p), 1, ',', '.').' %';
    }

    /**
     * @param  array<string, mixed>|null  $cartera
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function cartera(?array $cartera): array
    {
        if ($cartera === null) {
            return ['texto' => 'Su perfil no tiene permiso para ver los contratos, así que no puedo mostrar la cartera.', 'puntos' => []];
        }

        return ['texto' => 'Cartera de la sede (las mismas cifras del tablero):', 'puntos' => [
            ['texto' => 'Contratos vigentes: '.$this->numero($cartera['vigentes']).' · capital '.$this->pesos($cartera['capital'])],
            ['texto' => 'Vencen en los próximos '.(int) $cartera['dias'].' días: '.$this->numero($cartera['por_vencer']).' por '.$this->pesos($cartera['por_vencer_valor'])],
            ['texto' => 'Vencidos sin procesar: '.$this->numero($cartera['vencidos']).' por '.$this->pesos($cartera['vencidos_valor'])],
            ['texto' => 'En proceso de remate: '.$this->numero($cartera['en_remate'])],
        ]];
    }

    /**
     * @param  array<string, mixed>|null  $almacen
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function almacen(?array $almacen): array
    {
        if ($almacen === null) {
            return ['texto' => 'Su perfil no tiene permiso para ver el almacén, así que no puedo mostrar esas cifras.', 'puntos' => []];
        }

        return ['texto' => 'Almacén de la sede (las mismas cifras del tablero):', 'puntos' => [
            ['texto' => 'Artículos para venta: '.$this->numero($almacen['para_venta']).' · valor '.$this->pesos($almacen['para_venta_valor'])],
            ['texto' => 'Separados: '.$this->numero($almacen['separados']).' · saldo por cobrar '.$this->pesos($almacen['separados_saldo'])],
        ]];
    }

    /**
     * @param  list<array{manual: string, texto: string}>  $manuales
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function ayuda(array $manuales): array
    {
        if (! $manuales) {
            return ['texto' => 'No encontré eso en los manuales. Pruebe con otras palabras, por ejemplo "cómo renuevo un contrato".', 'puntos' => []];
        }

        return ['texto' => 'Esto dicen los manuales:', 'puntos' => array_map(
            fn (array $m): array => ['texto' => $m['texto'].' ('.$m['manual'].')'], $manuales)];
    }

    /**
     * @param  list<array<string, mixed>>  $grupos
     * @param  list<array{manual: string, texto: string}>  $manuales
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    private function buscar(array $grupos, array $manuales): array
    {
        $puntos = $this->enlaces($grupos);
        if ($puntos) {
            return ['texto' => 'Esto encontré con sus permisos:', 'puntos' => $puntos];
        }
        if ($manuales) {
            return $this->ayuda($manuales);
        }

        return ['texto' => 'No encontré nada con eso. Puedo responder sobre la caja, los contratos y renovaciones de un periodo, los contratos que vencen, el almacén, '
            .'el dinero entre sucursales, buscar un cliente o un contrato por número, o explicar cómo se hace algo según los manuales.', 'puntos' => []];
    }

    /**
     * Resultados de la búsqueda global como puntos con su enlace (solo acciones GET).
     *
     * @param  list<array<string, mixed>>  $grupos
     * @return list<array{texto: string, url?: string}>
     */
    private function enlaces(array $grupos): array
    {
        $puntos = [];
        foreach ($grupos as $grupo) {
            foreach ($grupo['items'] as $item) {
                $punto = ['texto' => $grupo['titulo'].': '.$item['titulo'].(($item['detalle'] ?? '') !== '' ? ' · '.$item['detalle'] : '')];
                foreach ($item['acciones'] ?? [] as $accion) {
                    if (($accion['metodo'] ?? 'GET') === 'GET') {
                        $punto['url'] = $accion['url'];
                        break;
                    }
                }
                $puntos[] = $punto;
            }
        }

        return array_slice($puntos, 0, 8);
    }

    private function pesos(mixed $valor): string
    {
        return '$'.number_format((float) $valor, 0, ',', '.');
    }

    private function numero(mixed $valor): string
    {
        return number_format((float) $valor, 0, ',', '.');
    }
}
