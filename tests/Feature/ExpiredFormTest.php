<?php

/* Nota de aprendizaje. Comprueba el contrato de un formulario obsoleto sin guardar su contenido. */

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiredFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_html_form_uses_browser_language_and_links_to_a_fresh_form(): void
    {
        // PHPUnit omite CSRF en testing. El entorno local activa el middleware real.
        $this->app->instance('env', 'local');
        $response = $this->withSession(['_token' => 'current-synthetic-token'])
            ->post('/register', ['_token' => 'old-synthetic-token', 'password' => 'discarded-password'], [
                'Accept-Language' => 'en-US,en;q=0.9',
                'Sec-Fetch-Site' => 'same-origin',
            ])->assertStatus(419)
            ->assertHeader('Content-Language', 'en')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('<html lang="en">', false)
            ->assertSee('href="/register"', false)
            ->assertDontSee('old-synthetic-token')
            ->assertDontSee('discarded-password')
            ->assertSessionHas('locale', 'en')
            ->assertSessionMissing('_old_input');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('account_codes', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('cache', 0);
    }

    public function test_expired_locale_form_links_to_a_known_get_without_forwarding_fields(): void
    {
        $this->app->instance('env', 'local');
        $this->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->withSession(['_token' => 'current-synthetic-token', 'locale' => 'es']);
        $form = ['_token' => 'old-synthetic-token', 'locale' => 'en', 'return_filters' => ['q' => 'discarded-context']];

        $this->post('/locale', $form + ['return_route' => 'register'])->assertStatus(419)
            ->assertSee('href="/register"', false)
            ->assertDontSee('discarded-context')
            ->assertSessionHas('locale', 'es');
        $this->post('/locale', $form + ['return_route' => 'https://example.test/'])->assertStatus(419)
            ->assertSee('href="/"', false)
            ->assertDontSee('example.test');
    }

    public function test_current_json_token_keeps_the_existing_locale_action_available(): void
    {
        $this->app->instance('env', 'local');

        // Un cliente JSON puede acreditar la sesión con la cabecera habitual de Laravel.
        $this->withSession(['_token' => 'current-synthetic-token', 'locale' => 'es'])
            ->postJson('/locale', ['locale' => 'en', 'return_route' => 'register'], [
                'X-CSRF-TOKEN' => 'current-synthetic-token',
            ])->assertRedirect('/register')->assertSessionHas('locale', 'en');
    }

    public function test_expired_json_form_prefers_the_existing_session_language(): void
    {
        $this->app->instance('env', 'local');

        // Un formulario obsoleto también puede llegar con sesión vigente y una preferencia guardada.
        $this->withSession(['_token' => 'current-synthetic-token', 'locale' => 'es'])
            ->postJson('/locale', ['_token' => 'old-synthetic-token', 'locale' => 'en'], [
                'Accept-Language' => 'en',
                'Sec-Fetch-Site' => 'same-origin',
            ])->assertStatus(419)
            ->assertHeader('Content-Language', 'es')
            ->assertExactJson(['message' => 'Sesión caducada'])
            ->assertSessionHas('locale', 'es')
            ->assertSessionMissing('_old_input');
    }
}
