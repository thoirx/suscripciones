<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** La navegación rápida y los contadores usan datos reales de cada titular. */
class WorkspaceQuickNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_fragment_discloses_only_own_visible_subscriptions_and_permitted_pages(): void
    {
        $owner = User::factory()->create(['status'=>'active']);
        $other = User::factory()->create(['status'=>'active']);
        $own = $this->subscription($owner, 'Café TASK0043 propio');
        $this->subscription($owner, 'Café TASK0043 archivado', 'archived');
        $this->subscription($other, 'Café TASK0043 ajeno');

        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $ajax = ['X-Requested-With'=>'XMLHttpRequest'];
        $fragment = $this->get(route('search.index', ['q'=>'cafe TASK0043']), $ajax)
            ->assertOk()->assertViewIs('search.fragment')->assertSee('data-workspace-fragment', false)
            ->assertDontSee('<!doctype html>', false)->assertDontSee('Café TASK0043 ajeno')->assertDontSee('Café TASK0043 archivado')
            ->assertSee('data-search-result href="'.route('subscriptions.show', $own).'"', false);
        $this->assertStringContainsString('no-store', $fragment->headers->get('Cache-Control'));
        $this->assertSame([$own->name], $fragment->viewData('groups')['ui.subscriptions']->pluck('title')->all());
        $this->get(route('search.index', ['q'=>'cafe TASK0043']))->assertOk()->assertViewIs('search.index');
        $category = CatalogCategory::firstOrCreate(['slug'=>'entertainment'], [
            'name_es'=>'Entretenimiento', 'name_en'=>'Entertainment', 'active'=>true, 'sort_order'=>1,
        ]);
        CatalogService::create(['name'=>'Vídeo TASK0043', 'slug'=>'video-task0043',
            'active'=>true, 'catalog_category_id'=>$category->id]);
        $this->get(route('search.index', ['q'=>'video task0043']), $ajax)->assertOk()
            ->assertSee('data-search-result href="'.route('subscriptions.create', ['service'=>'video-task0043']).'"', false);
        $this->getJson(route('search.index', ['q'=>str_repeat('x', 121)]))->assertUnprocessable();
    }

    public function test_sidebar_and_preview_count_real_owner_records_and_follow_inbox_changes(): void
    {
        $owner = User::factory()->create(['status'=>'active']);
        $other = User::factory()->create(['status'=>'active']);
        $contract = $this->subscription($owner, 'TASK0043 propia');
        $this->subscription($owner, 'TASK0043 pausada', 'paused');
        $this->subscription($owner, 'TASK0043 archivada', 'archived');
        $this->subscription($other, 'TASK0043 ajena');

        $id = $this->delivery($owner, $contract, 'TASK0043 aviso propio');
        $this->delivery($owner, $contract, 'TASK0043 correo propio', 'email');
        $foreign = $this->delivery($other, null, 'TASK0043 aviso ajeno');
        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $this->get('/dashboard')->assertOk()->assertSee('data-workspace-count>2</span>', false)
            ->assertSee('data-inbox-count>1</span>', false)->assertSee('TASK0043 aviso propio')
            ->assertSee('#message-'.$id, false)->assertDontSee('TASK0043 aviso ajeno')
            ->assertDontSee('TASK0043 correo propio');
        $this->get(route('inbox.index'))->assertOk()->assertSee('id="message-'.$id.'"', false);
        $this->patch(route('inbox.update', $foreign), ['read'=>1])->assertNotFound();
        $this->patch(route('inbox.update', $id), ['read'=>1])->assertRedirect(route('inbox.index'));
        $this->get('/dashboard')->assertOk()->assertSee('data-inbox-count>0</span>', false);
        $this->assertNull(DB::table('alert_deliveries')->where('id', $foreign)->value('read_at'));
        $this->patch(route('inbox.update', $id), ['read'=>0])->assertRedirect();
        $this->get('/dashboard')->assertOk()->assertSee('data-inbox-count>1</span>', false);
    }

    private function subscription(User $owner, string $name, string $status = 'active'): Subscription
    {
        $id = ExpenseCategory::query()->whereNull('user_id')->value('id');
        $item = new Subscription([
            'expense_category_id'=>$id,'name'=>$name,'amount_minor'=>1500,'currency'=>'EUR',
            'start_date'=>'2025-01-01','anchor_date'=>'2025-01-15','frequency_interval'=>1,
            'frequency_unit'=>'month','auto_renew'=>true,'status'=>$status,
        ]);
        $item->user_id = $owner->id;
        $item->save();

        return $item;
    }

    private function delivery(User $owner, ?Subscription $subscription, string $label, string $channel = 'web'): int
    {
        $alert = DB::table('subscription_alerts')->insertGetId([
            'user_id'=>$owner->id,'subscription_id'=>$subscription?->id,'label'=>$label,
            'event_key'=>hash('sha256', $label),'kind'=>'renewal','event_date'=>'2030-01-15','scheduled_for'=>'2030-01-14',
        ]);

        return DB::table('alert_deliveries')->insertGetId([
            'subscription_alert_id'=>$alert,'channel'=>$channel,'status'=>'sent',
        ]);
    }
}
