<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Verifica la negociación del error y el retorno de validación que usa el navegador. */
class FeedbackAndErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_documents_keep_status_headers_language_and_safe_bodies(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_fixture/error/{code}', function (string $code): never {
            $headers = match ((int) $code) {
                401 => ['WWW-Authenticate' => 'Basic realm="fixture"'],
                405 => ['Allow' => 'GET, HEAD'],
                429, 503 => ['Retry-After' => '30'],
                default => [],
            };
            abort((int) $code, 'unrendered-fixture-detail', $headers);
        });

        foreach (['es', 'en'] as $locale) {
            foreach ([400, 401, 403, 404, 405, 408, 410, 413, 419, 422, 429, 451, 500, 502, 503, 504, 507] as $code) {
                $response = $this->withSession(['locale' => $locale])->get('/_fixture/error/'.$code);
                $variant = match ($code) {451 => '4xx', 507 => '5xx', default => (string) $code};
                $response->assertStatus($code)->assertHeader('Referrer-Policy', 'no-referrer')
                    ->assertHeader('Content-Type', 'text/html; charset=utf-8')
                    ->assertSee('data-error-variant="'.$variant.'"', false)->assertSee('lang="'.$locale.'"', false)
                    ->assertSee('ZanevSpace')->assertSee((string) $code)
                    ->assertDontSee('unrendered-fixture-detail')->assertHeaderMissing('Location');

                $json = $this->getJson('/_fixture/error/'.$code)->assertStatus($code)
                    ->assertHeader('Content-Type', 'application/json')->assertHeader('Referrer-Policy', 'no-referrer')
                    ->assertJsonStructure(['message'])
                    ->assertDontSee('unrendered-fixture-detail')->assertHeaderMissing('Location');
                if ($code >= 500) {
                    $this->assertMatchesRegularExpression('/\A[a-f0-9]{12}\z/', $json->json('reference'));
                }
                if ($code === 401) {
                    $response->assertHeader('WWW-Authenticate', 'Basic realm="fixture"');
                    $json->assertHeader('WWW-Authenticate', 'Basic realm="fixture"');
                } elseif ($code === 405) {
                    $response->assertHeader('Allow', 'GET, HEAD');
                    $json->assertHeader('Allow', 'GET, HEAD');
                } elseif (in_array($code, [429, 503], true)) {
                    $response->assertHeader('Retry-After', '30');
                    $json->assertHeader('Retry-After', '30');
                }
            }
        }

        $this->get('/catalog/images/99999')->assertNotFound()->assertHeaderMissing('Location')
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertContent('');
        $this->post('/dashboard')->assertStatus(405)->assertHeader('Allow', 'GET, HEAD');
    }

    public function test_unmatched_document_honors_the_browser_language_without_requiring_session(): void
    {
        $this->withHeader('Accept-Language', 'en-GB,en;q=0.9')->get('/_fixture/unmatched')
            ->assertNotFound()->assertSee('<html lang="en">', false)
            ->assertSee('This page drifted out of orbit')->assertHeaderMissing('Location');
    }

    public function test_public_error_documents_can_render_without_a_database_or_session(): void
    {
        $default = config('database.default');
        config(['app.debug' => false, 'database.default' => 'database_not_available']);
        Route::get('/_fixture/no-database', fn () => abort(503));

        try {
            $this->get('/_fixture/no-database')->assertStatus(503)
                ->assertHeaderMissing('Location')->assertSee('/zs-errors/errors.css', false);
        } finally {
            config(['database.default' => $default]);
        }
    }

    public function test_html_server_error_exposes_only_the_reference_from_the_sanitized_log(): void
    {
        config(['app.debug' => false]);
        Log::spy();
        Route::get('/_fixture/logged-server-error', function (): never {
            throw new RuntimeException('private-exception-detail');
        });

        $response = $this->get('/_fixture/logged-server-error')
            ->assertStatus(500)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('Location')
            ->assertSee('/zs-errors/errors.css', false)
            ->assertDontSee('private-exception-detail');

        $reference = $response->headers->get('X-Error-Reference');
        $this->assertIsString($reference);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{12}\z/', $reference);
        $response->assertDontSee($reference);
        Log::shouldHaveReceived('error')->once()->with('HTTP request failed.', [
            'type' => RuntimeException::class,
            'reference' => $reference,
        ]);

        $this->get('/_fixture/unknown')->assertNotFound()->assertHeaderMissing('X-Error-Reference');
    }

    public function test_registration_summary_links_to_each_invalid_field_in_both_languages(): void
    {
        foreach (['es', 'en'] as $locale) {
            $this->withSession(['locale' => $locale])->post('/register', [
                'name' => 'Fixture',
                'email' => 'invalid',
                'password' => 'synthetic-password',
                'password_confirmation' => 'different-synthetic-password',
            ])->assertRedirect('/register')->assertSessionHasErrors(['email', 'password_confirmation']);

            $this->get('/register')
                ->assertSee('href="#email" data-feedback-link', false)
                ->assertSee('href="#password-confirmation" data-feedback-link', false)
                ->assertSee('aria-describedby="email-error"', false)
                ->assertSee('password-confirmation-error')
                ->assertDontSee('different-synthetic-password');
        }
    }

    public function test_scoped_profile_feedback_survives_resource_request_without_flashing_passwords(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $this->actingAs($owner)->withSession(['auth_version' => $owner->auth_version])
            ->from('/catalog/images/9999')->patch('/profile', [
                'name' => 'Ordinary Fixture', 'email' => 'invalid', 'password' => 'synthetic-password',
                'current_password' => 'synthetic-current-password', 'account_code' => 'synthetic-code',
            ])->assertRedirect('/profile')->assertSessionHasErrors(['email', 'currency', 'timezone'])
            ->assertSessionHas('feedback_target', ['path' => '/profile', 'method' => 'PATCH'])
            ->assertSessionHas('_old_input', ['name' => 'Ordinary Fixture', 'email' => 'invalid']);

        $this->get('/catalog/images/99999')->assertNotFound()->assertCookieMissing(config('session.cookie'));
        $this->get('/profile')->assertOk()->assertSee('data-feedback-path="/profile"', false)
            ->assertDontSee('synthetic-current-password')->assertDontSee('synthetic-code');
    }
}
