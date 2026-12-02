<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * El servidor es solo la API: en la raiz no hay ninguna pagina (antes salia la de bienvenida de Laravel).
     */
    public function test_the_root_serves_no_page_and_the_health_check_answers(): void
    {
        $this->get('/')->assertNotFound();
        $this->get('/up')->assertOk();
    }
}
