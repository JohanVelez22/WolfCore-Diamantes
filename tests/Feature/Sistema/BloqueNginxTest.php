<?php

namespace Tests\Feature\Sistema;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * WCD-OPS-001: "php artisan wolfcore:nginx" imprime el bloque de Nginx con las rutas migradas (solo pantalla).
 */
class BloqueNginxTest extends TestCase
{
    public function test_el_bloque_lleva_las_rutas_del_grupo_ci_en_trozos_que_nginx_acepta(): void
    {
        Route::get('ruta_fuera_del_grupo_ci', fn () => 'x');

        Artisan::call('wolfcore:nginx', ['--publica' => '/srv/wolfcore/public', '--php' => '127.0.0.1:9083']);
        // Symfony Console usa los saltos de línea de la plataforma.
        $salida = str_replace("\r\n", "\n", Artisan::output());

        $this->assertStringContainsString("location = / {\n", $salida);
        $this->assertStringContainsString('fastcgi_param WOLFCORE_INSTANCIA diamantes;', $salida);
        $this->assertStringContainsString('fastcgi_param SCRIPT_FILENAME /srv/wolfcore/public/index.php;', $salida);
        $this->assertMatchesRegularExpression('#location ~ \^/\([^)]*\brespaldos_crear\b[^)]*\)/\?\$ \{#', $salida);
        $this->assertMatchesRegularExpression('#location ~ \^/\(informes/C_RetirarComprasVencidas/actualizarEstadoCompra\)/ \{#', $salida);
        $this->assertStringNotContainsString('ruta_fuera_del_grupo_ci', $salida);
        foreach (explode("\n", $salida) as $linea) {
            $this->assertLessThan(4096, strlen($linea), 'Nginx no acepta parámetros de más de 4096 caracteres');
        }
    }

    public function test_la_expresion_del_proxy_manda_solo_las_rutas_migradas(): void
    {
        Artisan::call('wolfcore:nginx', ['--regex' => true]);
        $regex = '/'.trim(Artisan::output()).'/';

        foreach (['/', '/inicio', '/inicio/', '/inicio?a=1', '/respaldos_crear', '/informes/C_RetirarComprasVencidas/actualizarEstadoCompra/7'] as $url) {
            $this->assertMatchesRegularExpression($regex, $url);
        }
        foreach (['/respaldos/x', '/no_migrada', '/index.php', '/informes/C_RetirarComprasVencidas/otra'] as $url) {
            $this->assertDoesNotMatchRegularExpression($regex, $url);
        }
    }

    public function test_rechaza_valores_que_romperian_la_configuracion(): void
    {
        $this->artisan('wolfcore:nginx', ['--publica' => '/srv/x; include /etc/passwd'])->assertExitCode(1);
        $this->artisan('wolfcore:nginx', ['--php' => '127.0.0.1:9083; return 200'])->assertExitCode(1);
    }
}
