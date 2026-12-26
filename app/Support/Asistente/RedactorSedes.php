<?php

namespace App\Support\Asistente;

/** WCD-AI-004: escribe en frases cortas las tablas de ConsultaSedesService. Solo repite sus cifras; no calcula ni opina. */
final class RedactorSedes
{
    /**
     * @param  list<array<string, mixed>>  $secciones
     * @param  list<string>  $negados
     * @param  list<string>  $ignoradas
     * @return array{texto: string, puntos: list<array{texto: string, titulo?: string}>}
     */
    public static function redactar(array $secciones, array $negados, array $ignoradas = []): array
    {
        if ($secciones === []) {
            return ['texto' => self::sinPermiso($negados), 'puntos' => []];
        }
        $varias = count($secciones) > 1;
        $puntos = [];
        foreach ($secciones as $s) {
            if ($varias) {
                $puntos[] = ['titulo' => $s['titulo'], 'texto' => ''];
            }
            array_push($puntos, ...self::puntos($s));
            if ($s['nota'] !== '') {
                $puntos[] = ['texto' => $s['nota']];
            }
        }
        if ($negados) {
            $puntos[] = ['texto' => self::sinPermiso($negados)];
        }

        $aviso = $ignoradas ? 'Atención: no tuve en cuenta "'.implode('", "', $ignoradas).'". Estas cifras son el total, sin separar por eso. ' : '';

        return ['texto' => $aviso.($varias ? 'Esto dicen los datos del sistema:' : $secciones[0]['titulo'].':'), 'puntos' => $puntos];
    }

    /** @param  list<string>  $negados */
    public static function sinPermiso(array $negados): string
    {
        return 'Su perfil no tiene permiso para ver '.implode(', ', $negados).', así que no puedo mostrar esas cifras.';
    }

    /**
     * @param  array<string, mixed>  $s
     * @return list<array{texto: string, titulo?: string}>
     */
    private static function puntos(array $s): array
    {
        if ($s['filas'] === []) {
            return [['texto' => $s['tema'] === 'deudas' ? 'No hay dinero pendiente entre sucursales.' : 'Ninguna sucursal tuvo movimientos en ese periodo.']];
        }
        if ($s['tema'] === 'deudas') {
            return array_map(fn (array $f): array => ['titulo' => $f[0].' debe a '.$f[1], 'texto' => ArchivoConsulta::valor($f[4], 'pesos').' · '.$f[2].' · desde el '.Periodo::legible($f[5])], $s['filas']);
        }
        if (count($s['filas']) === 1) {
            return [['titulo' => $s['filas'][0][0], 'texto' => ''], ...array_map(fn (string $p): array => ['texto' => $p], self::partes($s, $s['filas'][0]))];
        }

        return array_map(fn (array $f): array => ['titulo' => $f[0], 'texto' => implode(' · ', self::partes($s, $f))], [...$s['filas'], $s['total']]);
    }

    /**
     * "Renovaciones: 12 por $1.200.000" si a la cantidad le sigue su valor; si no, "Saldo: $900.000".
     *
     * @param  array<string, mixed>  $s
     * @param  list<mixed>  $fila
     * @return list<string>
     */
    private static function partes(array $s, array $fila): array
    {
        $partes = [];
        for ($i = 1; $i < count($fila); $i++) {
            [$nombre, $tipo] = $s['columnas'][$i];
            $texto = $nombre.': '.ArchivoConsulta::valor($fila[$i], $tipo);
            if ($tipo === 'numero' && ($s['columnas'][$i + 1][1] ?? '') === 'pesos') {
                $texto .= ' por '.ArchivoConsulta::valor($fila[++$i], 'pesos');
            }
            $partes[] = $texto;
        }

        return $partes;
    }
}
