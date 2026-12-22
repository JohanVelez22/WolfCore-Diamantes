<?php

namespace App\Support\Asistente;

/**
 * Búsqueda en los manuales por perfil (docs/manuales/*.md): devuelve los renglones que más palabras
 * comparten con la pregunta, con el nombre del manual de donde salen.
 */
class Manuales
{
    private const PALABRAS_VACIAS = ['como', 'hago', 'para', 'que', 'una', 'uno', 'los', 'las', 'del', 'con', 'por', 'se', 'el', 'la',
        'de', 'en', 'un', 'y', 'o', 'a', 'mi', 'me', 'es', 'puedo', 'hacer', 'pasos', 'manual', 'ayuda', 'explica', 'cual', 'donde'];

    /** Formas de verbos que no comparten raíz con el nombre de la pantalla en los manuales */
    private const RAICES = ['renuevo' => 'renov', 'renueva' => 'renov', 'renovar' => 'renov', 'cierro' => 'cierre', 'cerrar' => 'cierre',
        'vendo' => 'vent', 'vender' => 'vent', 'abono' => 'abon', 'abonar' => 'abon', 'separo' => 'separ', 'anulo' => 'anul', 'devuelvo' => 'retroventa'];

    public function __construct(private ?string $carpeta = null)
    {
        $this->carpeta ??= base_path('docs/manuales');
    }

    /**
     * @return list<array{manual: string, texto: string}>
     */
    public function buscar(string $pregunta, int $maximo = 3): array
    {
        $palabras = array_values(array_filter(
            explode(' ', Intencion::normalizar((string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $pregunta))),
            fn (string $p): bool => mb_strlen($p) >= 3 && ! in_array($p, self::PALABRAS_VACIAS, true),
        ));
        // Raíz corta: "contratos" encuentra "contrato", "renuevo" encuentra "Renovaciones"
        $palabras = array_values(array_unique(array_map(
            fn (string $p): string => self::RAICES[$p] ?? (mb_strlen($p) >= 6 ? mb_substr($p, 0, 5) : $p), $palabras)));
        if (! $palabras) {
            return [];
        }
        $candidatos = [];
        foreach (glob($this->carpeta.DIRECTORY_SEPARATOR.'*.md') ?: [] as $archivo) {
            if (basename($archivo) === 'README.md') {
                continue;
            }
            $lineas = file($archivo, FILE_IGNORE_NEW_LINES) ?: [];
            $manual = trim(ltrim($lineas[0] ?? basename($archivo), '# '));
            foreach ($lineas as $linea) {
                $limpia = trim((string) preg_replace('/^\s*(?:[*-]|\d+\.)\s*/', '', $linea));
                if (mb_strlen($limpia) < 25 || str_starts_with($limpia, '#') || str_starts_with($limpia, '|')) {
                    continue;
                }
                $normal = Intencion::normalizar($limpia);
                $puntos = 0;
                foreach ($palabras as $p) {
                    if (str_contains($normal, $p)) {
                        $puntos++;
                    }
                }
                if ($puntos > 0) {
                    $candidatos[] = ['puntos' => $puntos, 'manual' => $manual, 'texto' => str_replace(['**', '`'], '', $limpia)];
                }
            }
        }
        usort($candidatos, fn (array $a, array $b): int => $b['puntos'] <=> $a['puntos']);
        $salida = [];
        foreach ($candidatos as $c) {
            if (! in_array($c['texto'], array_column($salida, 'texto'), true)) {
                $salida[] = ['manual' => $c['manual'], 'texto' => $c['texto']];
            }
            if (count($salida) >= $maximo) {
                break;
            }
        }

        return $salida;
    }
}
