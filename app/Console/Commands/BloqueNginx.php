<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * php artisan wolfcore:nginx [--php=127.0.0.1:9083] [--publica=/ruta/a/WolfCore-Diamantes/public] [--regex]
 *
 * Imprime el bloque `location` de Nginx que manda a Laravel las rutas migradas de la instancia (WCD-OPS-001,
 * docs/enterprise/CONVIVENCIA-DESPLIEGUE.md). Solo escribe en pantalla: no toca Nginx ni ningún archivo. La lista sale
 * de las rutas registradas en el grupo "ci" (routes/ci/*.php), así que siempre coincide con lo que Laravel sabe atender.
 *
 * Una ruta sin parámetros se envía exacta (`/ruta`, con o sin barra final): `/ruta/otra-cosa` sigue en CodeIgniter. Una
 * ruta con parámetros (`a/b/{numero}`) envía su prefijo fijo y lo que siga. El resto queda en el bloque de CodeIgniter.
 */
class BloqueNginx extends Command
{
    protected $signature = 'wolfcore:nginx
        {--php=127.0.0.1:9083 : Dirección del FastCGI de PHP 8.3 (el mismo de CodeIgniter)}
        {--publica= : Carpeta public/ de Laravel en el servidor (por omisión, la de esta instalación)}
        {--regex : Solo la expresión regular sobre la URL con consulta (la usa el proxy del laboratorio)}';

    /** Largo máximo de las alternativas de un location (Nginx corta en 4096 caracteres por parámetro). */
    private const LARGO_MAXIMO = 3000;

    protected $description = 'Imprime el bloque de Nginx con las rutas migradas que van a Laravel (no modifica nada)';

    public function handle(Router $router): int
    {
        [$exactas, $prefijos] = $this->rutasMigradas($router);
        if ($this->option('regex')) {
            $citar = fn (array $rutas): string => implode('|', array_map(fn (string $r): string => preg_quote($r, '/'), $rutas));
            $this->output->writeln('^\\/('.$citar($exactas).')\\/?(\\?|$)'.($prefijos ? '|^\\/('.$citar($prefijos).')\\/' : ''), OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        }
        $instancia = (string) config('wolfcore.instancia');
        if (! preg_match('/^[a-z]+$/', $instancia)) {
            $this->error('WOLFCORE_INSTANCIA no es válida.');

            return self::FAILURE;
        }
        $publica = rtrim(str_replace('\\', '/', (string) ($this->option('publica') ?: public_path())), '/');
        $php = (string) $this->option('php');
        if (! preg_match('/^[A-Za-z0-9_.:\/-]+$/', $php) || ! preg_match('#^[A-Za-z0-9_.:/-]+$#', $publica)) {
            $this->error('--php o --publica tienen caracteres no permitidos.');

            return self::FAILURE;
        }
        $lineas = [
            '# WolfCore Diamantes: rutas migradas a Laravel, instancia '.$instancia.'.',
            '# Generado con "php artisan wolfcore:nginx" el '.date('Y-m-d H:i').': '.count($exactas).' rutas exactas y '.count($prefijos).' con parámetros.',
            '# Va ANTES del location de CodeIgniter. Para devolver un módulo a CodeIgniter: quitar sus rutas y recargar Nginx.',
        ];
        if (in_array('', $exactas, true)) {
            $lineas[] = 'location = / {';
            $lineas = array_merge($lineas, $this->cuerpo($publica, $php, $instancia));
            $lineas[] = '}';
            $exactas = array_values(array_diff($exactas, ['']));
        }
        foreach ($this->trozos($exactas) as $trozo) {
            $lineas[] = 'location ~ ^/('.$trozo.')/?$ {';
            $lineas = array_merge($lineas, $this->cuerpo($publica, $php, $instancia));
            $lineas[] = '}';
        }
        foreach ($this->trozos($prefijos) as $trozo) {
            $lineas[] = 'location ~ ^/('.$trozo.')/ {';
            $lineas = array_merge($lineas, $this->cuerpo($publica, $php, $instancia));
            $lineas[] = '}';
        }
        $this->output->writeln($lineas, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    /**
     * Rutas del grupo "ci": las fijas (sin parámetros) y los prefijos fijos de las que llevan parámetros.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    public function rutasMigradas(Router $router): array
    {
        $exactas = $prefijos = [];
        foreach ($router->getRoutes()->getRoutes() as $ruta) {
            /** @var Route $ruta */
            if (! in_array('ci', $ruta->gatherMiddleware(), true)) {
                continue;
            }
            $uri = trim($ruta->uri(), '/');
            $posicion = strpos($uri, '{');
            if ($posicion === false) {
                $exactas[$uri] = true;
            } else {
                $prefijos[rtrim(substr($uri, 0, $posicion), '/')] = true;
            }
        }
        $exactas = array_keys($exactas);
        $prefijos = array_keys($prefijos);
        sort($exactas);
        sort($prefijos);

        return [$exactas, $prefijos];
    }

    /**
     * Alternativas de la expresión en trozos de hasta LARGO_MAXIMO caracteres: Nginx no acepta un parámetro de más de
     * 4096 ("too long parameter"), así que la lista se reparte en varios location iguales.
     *
     * @param  list<string>  $rutas
     * @return list<string>
     */
    private function trozos(array $rutas): array
    {
        $trozos = [];
        $actual = '';
        foreach ($rutas as $ruta) {
            $citada = preg_quote($ruta, '#');
            if ($actual !== '' && strlen($actual) + strlen($citada) + 1 > self::LARGO_MAXIMO) {
                $trozos[] = $actual;
                $actual = '';
            }
            $actual .= ($actual === '' ? '' : '|').$citada;
        }
        if ($actual !== '') {
            $trozos[] = $actual;
        }

        return $trozos;
    }

    /**
     * Cuerpo común: todo va al index.php de Laravel con la instancia.
     *
     * @return list<string>
     */
    private function cuerpo(string $publica, string $php, string $instancia): array
    {
        return [
            '    root '.$publica.';',
            '    include fastcgi_params;',
            '    fastcgi_pass '.$php.';',
            '    fastcgi_param SCRIPT_FILENAME '.$publica.'/index.php;',
            '    fastcgi_param SCRIPT_NAME /index.php;',
            '    fastcgi_param WOLFCORE_INSTANCIA '.$instancia.';',
        ];
    }
}
