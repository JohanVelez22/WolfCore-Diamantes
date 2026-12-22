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
            Intencion::Cartera->value => $this->cartera($datos['cartera'] ?? null),
            Intencion::Almacen->value => $this->almacen($datos['almacen'] ?? null),
            Intencion::Ayuda->value => $this->ayuda($datos['manuales'] ?? []),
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

        return ['texto' => 'No encontré nada con eso. Puedo responder sobre la caja, los contratos que vencen, el almacén, '
            .'buscar un cliente o un contrato por número, o explicar cómo se hace algo según los manuales.', 'puntos' => []];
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
