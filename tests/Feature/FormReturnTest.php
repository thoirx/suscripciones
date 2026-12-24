<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    public function test_turnstile_returns_to_named_forms_and_uses_body_only(): void
    {
        config(['services.turnstile' => [
            'enabled' => true, 'mode' => 'live', 'site_key' => 'fixture-public',
            'secret_key' => 'fixture-private', 'hostname' => '127.0.0.1',
        ]]);
        Http::fake();

        $this->withHeader('Referer', 'http://127.0.0.1/catalog/images/16')->post('/register?cf-turnstile-response=synthetic', [
            'name' => 'Fixture', 'password' => 'synthetic-password', 'email' => 'register-fixture@example.test',
        ])->assertRedirect('/register')->assertSessionHasErrors('cf-turnstile-response')
            ->assertSessionHas('_old_input', ['name' => 'Fixture', 'email' => 'register-fixture@example.test']);

        $this->post('/forgot-password', ['email' => 'private-fixture@example.test', 'account_code' => 'synthetic-code'])
            ->assertRedirect('/forgot-password')->assertSessionHasErrors('cf-turnstile-response')->assertSessionMissing('_old_input');
        Http::assertNothingSent();
        $this->assertDatabaseCount('account_codes', 0);
    }
}
