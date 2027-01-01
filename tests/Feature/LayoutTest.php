<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Comprueba los controles públicos del layout y sus destinos en los dos idiomas. */
class LayoutTest extends TestCase
{
    public function test_public_layout_has_one_accessible_language_selector_and_operational_navigation(): void
    {
        $response = $this->get('/')->assertOk()
            ->assertSee('id="main"', false)
            ->assertSee('href="#main"', false)
            ->assertSee('aria-label="Navegación principal"', false)
            ->assertSee('href="#funciones"', false)
            ->assertSee('href="https://zanevspace.es/"', false);

        $this->assertSame(1, substr_count($response->getContent(), 'id="site-locale"'));
        $this->assertSame(1, substr_count($response->getContent(), 'aria-controls="site-nav"'));
        $this->withSession(['locale' => 'en'])->get('/')
            ->assertSee('aria-label="Main navigation"', false)
            ->assertSee('Your subscriptions,');
    }

    public function test_official_brand_and_local_icons_are_present_on_main_surfaces(): void
    {
        foreach (['/', '/login', '/register', '/forgot-password'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('/images/branding/header.png', false)
                ->assertSee('/images/branding/favicon-32.png', false)
                ->assertSee('Zanev<em>Space</em>', false);
        }

        $this->get('/nonexistent-brand-test')->assertNotFound()
            ->assertSee('/zs-errors/header.png', false)
            ->assertSee('/zs-errors/errors.css', false)
            ->assertSee('Zanev<em>Space</em>', false);
    }
}
