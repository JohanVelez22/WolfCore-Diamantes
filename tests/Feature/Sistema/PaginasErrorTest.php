<?php

namespace Tests\Feature\Sistema;

use Tests\TestCase;

/**
 * Páginas de error y mantenimiento (docs/modulos/4-errores.md): código HTTP de cada una y enlaces, sin sesión.
 * El HTML se compara contra CodeIgniter en tests/Paridad/casos/4-errores.php.
 */
class PaginasErrorTest extends TestCase
{
    public function test_cada_pagina_responde_con_su_codigo_y_sin_sesion(): void
    {
        $this->get('/error404')->assertNotFound()->assertSee('No pudimos encontrar esta página')->assertSee('Ir al panel');
        $this->get('/error500')->assertStatus(500)->assertSee('Algo salió mal')->assertSee('Ir al panel');
    }

    public function test_mantenimiento_responde_503_sin_enlaces_ni_codigo(): void
    {
        $this->get('/mantenimiento')->assertStatus(503)
            ->assertSee('La aplicación está en mantenimiento')
            ->assertSee('<title>Página en mantenimiento · WolfCore Diamantes</title>', false)
            ->assertDontSee('Ir al panel')
            ->assertDontSee('dl-error-codigo', false);
    }
}
