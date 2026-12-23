<?php

namespace Tests\Feature;

use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ImportCatalog;
use App\Services\Recurrence;
use App\Support\MoneyAmount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_crud_filters_and_permissions(): void
    {
        $first = $this->account('es');
        $second = $this->account('en');
        $category = ExpenseCategory::create(['user_id' => $first->id, 'name' => 'Mi categoría']);
        $this->loginAs($first)->get('/subscriptions/create')->assertOk()->assertSee('Añadir suscripción');
        $this->post('/subscriptions', $this->payload($category, 'Proyecto privado', '12,99'))->assertRedirect();
        $item = Subscription::query()->sole();
        $this->assertSame(1299, $item->amount_minor);
        $this->get('/subscriptions?q=privado&currency=EUR')->assertOk()->assertSee('Proyecto privado');
        $this->get('/subscriptions?currency=USD')->assertOk()->assertDontSee('Proyecto privado');
        $this->get('/subscriptions/'.$item->id.'/edit')->assertOk()->assertSee('Editar suscripción');
        $this->put('/subscriptions/'.$item->id, $this->payload($category, 'Editado', '1200', 'JPY'))->assertRedirect();
        $this->assertSame(1200, $item->fresh()->amount_minor);
        $this->assertSame('JPY', $item->fresh()->currency);

        $this->loginAs($second)->get('/subscriptions')->assertOk()->assertDontSee('Editado');
        $this->get('/subscriptions/'.$item->id)->assertForbidden();
        $this->get('/subscriptions/'.$item->id.'/edit')->assertForbidden();
        $this->put('/subscriptions/'.$item->id, $this->payload($category, 'Intrusión rechazada', '5'))->assertForbidden();
        $this->patch('/subscriptions/'.$item->id.'/state', ['action'=>'cancel'])->assertForbidden();
        $this->delete('/subscriptions/'.$item->id, ['confirm'=>'1'])->assertForbidden();
        $this->post('/subscriptions', $this->payload($category, 'Otra cuenta', '5'))->assertSessionHasErrors('expense_category_id');
        $this->patch('/expense-categories/'.$category->id, ['name'=>'Ajena'])->assertForbidden();
        $this->delete('/expense-categories/'.$category->id)->assertForbidden();

        $this->loginAs($first)->get('/subscriptions/'.$item->id)->assertOk()->assertSee('¿Eliminar esta suscripción?');
        $this->delete('/subscriptions/'.$item->id)->assertSessionHasErrors('confirm');
        $this->delete('/subscriptions/'.$item->id, ['confirm'=>'1'])->assertRedirect('/subscriptions');
        $this->assertModelMissing($item);
    }

    public function test_catalog_changes_do_not_change_price_dates_or_history_and_lifecycle_uses_real_routes(): void
    {
        $owner = $this->account('en');
        $category = ExpenseCategory::whereNull('user_id')->orderBy('id')->firstOrFail();
        app(ImportCatalog::class)->run(json_decode(file_get_contents(database_path('data/catalog.json')), true));
        $service = CatalogService::where('slug','chatgpt')->sole();
        $this->loginAs($owner)->get('/subscriptions/create?service=chatgpt')->assertOk()->assertSee('ChatGPT');
        $payload = $this->payload($category, 'ChatGPT personal', '12.00');
        $payload['catalog_service_id'] = $service->id;
        $this->post('/subscriptions', $payload)->assertRedirect();
        $item = Subscription::query()->sole();
        $before = $item->only(['name','amount_minor','currency','anchor_date','frequency_unit','next_renewal_date']);
        $service->update(['name'=>'New catalog name','active'=>false]);
        $this->assertEquals($before, $item->fresh()->only(array_keys($before)));
        $this->assertDatabaseCount('subscription_history', 1);

        $this->get('/subscriptions/'.$item->id)->assertOk()->assertSee('Cancel future renewals?');
        $this->patch('/subscriptions/'.$item->id.'/state',['action'=>'pause'])->assertRedirect();
        $this->assertSame('paused',$item->fresh()->status);
        $this->patch('/subscriptions/'.$item->id.'/state',['action'=>'resume','resume_date'=>'2029-12-31'])->assertSessionHasErrors('resume_date');
        $this->assertSame('paused',$item->fresh()->status);
        $this->assertDatabaseCount('subscription_history', 2);
        $this->patch('/subscriptions/'.$item->id.'/state',['action'=>'resume','resume_date'=>'2030-01-31'])->assertSessionHasNoErrors();
        $this->assertSame('active',$item->fresh()->status);
        $this->assertSame('2030-01-31',$item->fresh()->next_renewal_date->toDateString());
        $this->patch('/subscriptions/'.$item->id.'/state',['action'=>'cancel'])->assertRedirect();
        $this->assertNull($item->fresh()->next_renewal_date);
        $this->patch('/subscriptions/'.$item->id.'/state',['action'=>'archive'])->assertRedirect();
        $this->get('/subscriptions')->assertDontSee('ChatGPT personal');
        $this->get('/subscriptions?status=archived')->assertSee('ChatGPT personal');
        $this->assertDatabaseCount('subscription_history',5);
        $this->patch('/subscriptions/'.$item->id.'/state',['action'=>'restore'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$item->fresh()->status);
        $this->assertNull($item->fresh()->next_renewal_date);
        $this->patch('/subscriptions/'.$item->id.'/state',['action'=>'restore'])->assertSessionHasErrors('action');
        $this->assertDatabaseCount('subscription_history',6);
    }

    public function test_anchor_clamps_short_months_and_recovers_leap_day(): void
    {
        $recurrence = app(Recurrence::class);
        $month = CarbonImmutable::parse('2024-01-31', 'Europe/Madrid');
        $leap = CarbonImmutable::parse('2024-02-29', 'Europe/Madrid');
        $this->assertSame('2024-02-29', $recurrence->occurrence($month,'month',1,1)->toDateString());
        $this->assertSame('2024-03-31', $recurrence->occurrence($month,'month',1,2)->toDateString());
        $this->assertSame('2025-02-28', $recurrence->occurrence($leap,'year',1,1)->toDateString());
        $this->assertSame('2028-02-29', $recurrence->occurrence($leap,'year',1,4)->toDateString());
        $this->assertSame('2024-03-31', $recurrence->occurrence(CarbonImmutable::parse('2024-03-24','Europe/Madrid'),'week',1,1)->toDateString());
        $this->assertSame(1200,MoneyAmount::fromInput('12.00','EUR'));
        $this->assertSame(12,MoneyAmount::fromInput('12','JPY'));
    }

    private function account(string $locale): User
    {
        $account = User::factory()->create();
        $account->forceFill(['status'=>'active','locale'=>$locale])->save();

        return $account;
    }

    private function loginAs(User $account): static
    {
        return $this->actingAs($account)->withSession(['auth_version'=>0]);
    }

    private function payload(ExpenseCategory $category, string $name, string $amount, string $currency = 'EUR'): array
    {
        return ['name'=>$name,'amount'=>$amount,'currency'=>$currency,'expense_category_id'=>$category->id,
            'start_date'=>'2030-01-01','anchor_date'=>'2030-01-31','trial_end_date'=>'2030-01-05',
            'frequency_interval'=>1,'frequency_unit'=>'month','auto_renew'=>'1','notes'=>'<b>Private literal</b>'];
    }
}
