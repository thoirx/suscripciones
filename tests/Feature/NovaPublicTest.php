<?php

namespace Tests\Feature;

use App\Enums\Rank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Comprueba los límites de la demo, la galería y las páginas públicas. */
class NovaPublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_uses_only_read_only_sample_data_even_with_an_authenticated_browser(): void
    {
        $member = User::factory()->create(['status'=>'active','name'=>'Private TASK0044 holder']);
        $this->get(route('demo.show', ['language'=>'es']))->assertOk()
            ->assertSee('Datos de ejemplo')->assertDontSee('name="_token"', false)
            ->assertDontSee('href="'.route('dashboard').'"', false)
            ->assertDontSee('href="'.route('reference.index').'"', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeaderMissing('Set-Cookie');
        $this->assertGuest();

        $this->actingAs($member)->withSession(['auth_version'=>0]);
        $before = DB::table('users')->where('id', $member->id)->first();
        $response = $this->get(route('demo.show', ['language'=>'en']))
            ->assertOk()->assertSee('Sample data')->assertDontSee($member->name)
            ->assertDontSee('<form', false)->assertDontSee('<script', false)->assertHeaderMissing('Set-Cookie');
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'none'", $csp);
        $this->assertStringContainsString("form-action 'none'", $csp);
        $this->assertEquals($before, DB::table('users')->where('id', $member->id)->first());
        $this->post(route('demo.show', ['language'=>'en']))->assertStatus(405);
        $this->get('/demo/fr')->assertNotFound();
        $this->get('/dashboard')->assertOk();
    }

    public function test_gallery_requires_an_active_account_with_the_admin_capability(): void
    {
        $gallery = route('reference.index');
        $this->get('/')->assertDontSee('href="'.$gallery.'"', false);
        $this->get($gallery)->assertRedirect(route('login'));

        $member = User::factory()->create(['status'=>'active', 'rank'=>Rank::User]);
        $this->actingAs($member)->withSession(['auth_version'=>0])->get($gallery)->assertForbidden();
        $this->get('/')->assertDontSee('href="'.$gallery.'"', false);
        $sysop = User::factory()->create(['status'=>'active', 'rank'=>Rank::SysOp]);
        $this->actingAs($sysop)->get($gallery)->assertOk()
            ->assertSee('Todas las vistas')->assertSee('admin.html');
        $this->get('/')->assertSee('href="'.$gallery.'"', false);
    }

    public function test_public_pages_offer_the_orbit_demo_and_authorized_license_files(): void
    {
        $this->get('/')->assertOk()->assertSee('data-pub-orbit="netflix"', false)
            ->assertSee('href="'.route('demo.show', ['language'=>'es']).'"', false)
            ->assertSee('id="preguntas"', false);
        $this->get(route('catalog.trademarks'))->assertOk()
            ->assertSee('Aviso de marcas y propiedad intelectual')->assertSee('id="section-6"', false);
        $this->post('/locale', ['locale'=>'en','return_route'=>'catalog.trademarks'])->assertRedirect(route('catalog.trademarks'));
        $this->get(route('catalog.trademarks'))->assertSee('Trademark and Intellectual Property Notice');
        $this->get(route('catalog.credits'))->assertOk()->assertSee('Credits and attributions');
        $this->get(route('catalog.license', ['name'=>'inter']))->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->get('/catalog/licenses/unknown')->assertNotFound();
    }
}
