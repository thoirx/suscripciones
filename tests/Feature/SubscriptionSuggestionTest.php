<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionSuggestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_suggests_stable_global_id_and_preserves_a_private_selection(): void
    {
        $this->artisan('zanev:catalog-import')->assertSuccessful();
        $owner=$this->account('es');
        $other=$this->account('en');
        $global=CatalogCategory::where('slug','ai')->sole()->expenseSuggestion;
        $global->forceFill(['name'=>'Nombre renombrado','name_en'=>'Renamed category'])->save();
        $private=ExpenseCategory::create(['user_id'=>$owner->id,'name'=>'Nombre renombrado']);
        $foreign=ExpenseCategory::create(['user_id'=>$other->id,'name'=>'Private other']);

        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $this->get('/catalog?q=chatgpt')->assertSee('/subscriptions/create?service=chatgpt');
        $this->get('/subscriptions/create?service=chatgpt')->assertSee('value="'.$global->id.'" selected',false)
            ->assertDontSee('value="'.$private->id.'" selected',false);
        $this->post('/locale',['locale'=>'en'])->assertRedirect();
        $this->get('/subscriptions/create?service=chatgpt')->assertSee('Renamed category')
            ->assertSee('value="'.$global->id.'" selected',false);
        $service=\App\Models\CatalogService::where('slug','chatgpt')->sole();
        $body=[
            'name'=>'Synthetic selected','catalog_service_id'=>$service->id,'expense_category_id'=>$private->id,
            'amount'=>'10','currency'=>'EUR','start_date'=>'2030-01-01','anchor_date'=>'2030-01-31',
            'frequency_interval'=>0,'frequency_unit'=>'month','auto_renew'=>1,
        ];
        $form='/subscriptions/create?service=chatgpt';
        $this->from($form)->post('/subscriptions',$body)->assertRedirect($form)->assertSessionHasErrors('frequency_interval');
        $this->get($form)->assertSee('value="'.$private->id.'" selected',false);
        $body['frequency_interval']=1;
        $this->post('/subscriptions',$body)->assertSessionHasNoErrors();
        $item=Subscription::query()->sole();
        $this->assertSame($private->id,$item->expense_category_id);
        $this->get('/subscriptions/'.$item->id.'/edit')->assertSee('value="'.$private->id.'" selected',false);
        $body['expense_category_id']=$foreign->id;
        $this->put('/subscriptions/'.$item->id,$body)->assertSessionHasErrors('expense_category_id');
        $this->assertSame($private->id,$item->fresh()->expense_category_id);
        $this->get('/subscriptions/create')->assertDontSee('name="catalog_service_id"',false);
        $this->artisan('zanev:catalog-import')->expectsOutput('Added categories: 0; added services: 0.')->assertSuccessful();
        $this->assertSame($global->id,$service->fresh()->category->expenseSuggestion->id);
        $this->assertSame('Nombre renombrado',$global->fresh()->name);
    }

    private function account(string $locale): User
    {
        $user=User::factory()->create();
        $user->forceFill(['status'=>'active','locale'=>$locale])->save();

        return $user;
    }
}
