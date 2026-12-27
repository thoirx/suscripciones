<?php

/* Nota de aprendizaje. Comprueba destinos internos y exclusión de secretos del flash. */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_validation_ignores_resource_and_external_returns(): void
    {
        foreach (['/catalog/images/16', '/build/assets/test.css', 'https://other.example.test/', '/subscriptions/9/edit'] as $candidate) {
            $this->withSession(['_previous' => ['url' => $candidate]])->post('/register', [
                'name' => 'Fixture', 'email' => 'invalid', 'password' => 'short-fixture',
                'password_confirmation' => 'different-fixture', 'account_code' => 'synthetic-code',
            ])->assertRedirect('/register')->assertSessionHasErrors(['email', 'password_confirmation'])
                ->assertSessionHas('feedback_form', 'register.store')
                ->assertSessionHas('_old_input', ['name' => 'Fixture', 'email' => 'invalid']);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_errors_do_not_follow_referer_or_flash_credentials(): void
    {
        $this->withHeader('Referer', 'https://other.example.test/return')->post('/login', [
            'email' => 'ordinary-fixture@example.test', 'password' => 'synthetic-incorrect-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email')
            ->assertSessionHas('_old_input', ['email' => 'ordinary-fixture@example.test']);

        $this->postJson('/login', ['email' => 'ordinary-fixture@example.test', 'password' => 'synthetic-incorrect-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_login_only_returns_to_named_allowed_pages_and_drops_query_data(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        foreach ([
            '/catalog/images/16' => '/', '/subscriptions/9/edit' => '/', '/admin/users' => '/',
            'https://other.example.test/dashboard' => '/', '/dashboard?token=synthetic' => '/dashboard',
        ] as $candidate => $expected) {
            $this->withSession(['url.intended' => $candidate])->post('/login', ['email' => $owner->email, 'password' => 'password'])
                ->assertRedirect($expected)->assertSessionMissing('url.intended');
            $this->assertAuthenticatedAs($owner);
            $this->post('/logout')->assertRedirect('/');
        }
    }

    public function test_retired_fields_never_enter_flash(): void
    {
        // Un navegador antiguo aún puede enviar campos retirados.
        $this->from('/catalog/images/16')->post('/register', [
            'name' => 'Fixture', 'email' => 'malformed', 'password' => 'synthetic-password',
            'cf-turnstile-response' => 'retired-fixture', 'account_code' => 'synthetic-code',
        ])->assertRedirect('/register')->assertSessionHasErrors('email')
            ->assertSessionHas('_old_input', ['name' => 'Fixture', 'email' => 'malformed']);
        $this->assertDatabaseCount('users', 0);
    }
}
