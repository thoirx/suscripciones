<?php

/* Nota de aprendizaje. Comprueba que el selector de idioma vuelve solo a pantallas permitidas. */

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_switches_language_and_external_return_is_rejected(): void
    {
        $this->get('/')->assertOk()->assertSee('lang="es"', false)->assertSee('Idioma');
        $this->from('http://elsewhere.test/redirect')->post('/locale', ['locale' => 'en'])
            ->assertRedirect(route('home'))->assertSessionHas('locale', 'en');
        $this->get('/')->assertSee('lang="en"', false)->assertSee('Language');
        $this->postJson('/locale', ['locale' => 'es-MX'])
            ->assertUnprocessable()->assertJsonValidationErrors('locale')
            ->assertJsonPath('errors.locale.0', 'The selected language is invalid.');
        $this->from('/')->post('/locale', ['locale' => 'es'])->assertSessionHas('locale', 'es');
        $this->get('/')->assertSee('lang="es"', false);
        $this->postJson('/locale', ['locale' => 'xx'])
            ->assertJsonPath('errors.locale.0', 'El valor seleccionado para idioma no es válido.');
    }

    public function test_guest_returns_to_the_rendered_page_after_a_logo_request(): void
    {
        foreach (['home', 'login', 'password.request'] as $name) {
            $fields = $this->returnFields(route($name));
            $this->assertSame(['return_route' => $name], $fields);

            foreach (['en', 'es'] as $language) {
                $this->withSession(['_previous' => ['url' => route('catalog.logo', 1)]])
                    ->post('/locale', $fields + ['locale' => $language])
                    ->assertRedirect(route($name));
                $this->get(route($name))->assertOk()->assertSee('lang="'.$language.'"', false);
            }
        }
    }

    public function test_private_return_preserves_navigation_filters_and_permissions(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $this->actingAs($user)->withSession(['auth_version' => $user->auth_version]);
        $filters = ['q' => 'Vídeo', 'sort' => 'amount', 'dir' => 'desc', 'page' => '2'];
        $target = route('subscriptions.index', $filters);
        $this->assertSame([
            'return_route' => 'subscriptions.index',
            'return_filters[q]' => 'Vídeo',
            'return_filters[sort]' => 'amount',
            'return_filters[dir]' => 'desc',
            'return_filters[page]' => '2',
        ], $this->returnFields($target));
        $this->post('/locale', [
            'locale' => 'en',
            'return_route' => 'subscriptions.index',
            'return_filters' => $filters + ['signature' => 'fixture-marker', 'email' => 'fixture@example.test'],
        ])->assertRedirect($target);
        $this->assertSame('en', $user->fresh()->locale);
        $this->get($target)->assertOk()->assertSee('lang="en"', false);

        $this->post('/locale', ['locale' => 'es', 'return_route' => 'admin.users.index'])
            ->assertRedirect(route('admin.users.index'));
        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_sensitive_or_unrecognized_return_values_are_not_replayed(): void
    {
        $reset = route('password.reset', ['token' => 'fixture-marker', 'email' => 'fixture@example.test']);
        $fields = $this->returnFields($reset);
        $this->assertSame(['return_route' => 'password.reset'], $fields);
        $this->post('/locale', $fields + ['locale' => 'en'])->assertRedirect(route('password.reset'));

        foreach (['https://elsewhere.test/', 'catalog.logo', 'verification.verify', 'password.update'] as $target) {
            $this->from($reset)->post('/locale', ['locale' => 'es', 'return_route' => $target])
                ->assertRedirect(route('home'));
        }
        $this->from($reset)->post('/locale', ['locale' => 'xx', 'return_route' => 'password.request'])
            ->assertRedirect(route('password.request'))->assertSessionHasErrors('locale');
        $this->post('/locale', ['locale' => 'en', 'return_route' => 'subscriptions.show', 'return_id' => '42'])
            ->assertRedirect(route('subscriptions.show', 42));
    }

    private function returnFields(string $url): array
    {
        $document = new DOMDocument;
        $document->loadHTML($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $fields = [];
        foreach ((new DOMXPath($document))->query('//*[@id="site-locale"]/input[starts-with(@name, "return_")]') as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        return $fields;
    }

    public function test_guest_choice_transfers_on_login_and_logout_does_not_leak_it(): void
    {
        Route::middleware('web')->post('/test-login/{user}', function (Request $request, User $user) {
            Auth::login($user);
            $request->session()->regenerate();

            return redirect('/');
        });
        Route::middleware('web')->post('/test-logout', function (Request $request) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/');
        });

        $first = User::factory()->create(['name' => 'Café & Co.']);
        $second = User::factory()->create();
        $second->forceFill(['locale' => 'en'])->save();
        $this->assertSame('es', $first->fresh()->locale);
        $this->post('/locale', ['locale' => 'en']);
        $this->post('/test-login/'.$first->id)->assertSessionMissing('locale');
        $this->assertSame('en', $first->fresh()->locale);
        $this->post('/locale', ['locale' => 'es'])->assertSessionMissing('locale');
        $this->assertSame('es', $first->fresh()->locale);
        $this->assertSame('en', $second->fresh()->locale);
        $this->assertSame('Café & Co.', $first->fresh()->name);
        $this->post('/test-logout')->assertSessionMissing('locale');
        $this->get('/')->assertSee('lang="es"', false);
        $this->post('/test-login/'.$second->id);
        $this->get('/')->assertSee('lang="en"', false);
        $this->assertSame('en', $second->fresh()->locale);
    }

    public function test_translations_have_matching_keys_and_placeholders_and_es_is_the_fallback(): void
    {
        foreach (['ui', 'validation', 'errors'] as $group) {
            $es = Arr::dot(require lang_path("es/$group.php"));
            $en = Arr::dot(require lang_path("en/$group.php"));
            $this->assertSame(array_keys($es), array_keys($en));
            foreach ($es as $key => $message) {
                preg_match_all('/:[a-z_]+/i', $message, $esParams);
                preg_match_all('/:[a-z_]+/i', $en[$key], $enParams);
                $this->assertEqualsCanonicalizing($esParams[0], $enParams[0]);
                [$section, $attribute] = array_pad(explode('.', $key, 2), 2, null);
                if ($group === 'validation' && in_array($section, ['attributes', 'values'], true)) {
                    $this->assertSame($en[$key], Arr::dot(app('translator')->get("$group.$section", [], 'en', false))[$attribute]);
                    $this->assertSame($message, Arr::dot(app('translator')->get("$group.$section", [], 'es', false))[$attribute]);
                } else {
                    $this->assertTrue(app('translator')->hasForLocale("$group.$key", 'en'), $key);
                    $this->assertTrue(app('translator')->hasForLocale("$group.$key", 'es'), $key);
                }
            }
        }

        app('translator')->addLines(['probe.fallback' => 'Respaldo'], 'es');
        app()->setLocale('en');
        $this->assertSame('es', config('app.fallback_locale'));
        $this->assertSame('Respaldo', __('probe.fallback'));
    }
}
