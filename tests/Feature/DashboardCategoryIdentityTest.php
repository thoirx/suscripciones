<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardCategoryIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_label_is_separate_by_id_and_currency_but_same_id_sums(): void
    {
        $owner=$this->account('es');
        $other=$this->account('en');
        $global=ExpenseCategory::whereNull('user_id')->firstOrFail();
        $global->forceFill(['name'=>'Homónima','name_en'=>'Homónima'])->save();
        $private=ExpenseCategory::create(['user_id'=>$owner->id,'name'=>'Homónima']);
        $first=$this->item($owner,$global,'Global fixture','EUR');
        $second=$this->item($owner,$private,'Private fixture','EUR');
        $this->item($owner,$global,'Dollar fixture','USD');
        $this->item($other,$global,'Other scope private','EUR');

        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $es=$this->get('/dashboard')->assertOk()->assertSee('Homónima · Global')->assertSee('Homónima · Privada')
            ->assertSee('24,00 €')->assertDontSee('Other scope private');
        $groups=$es->viewData('groups');
        $this->assertSame(1200,$groups['EUR']['categories'][$global->id]['amount']);
        $this->assertSame(1200,$groups['EUR']['categories'][$private->id]['amount']);
        $this->assertSame(1200,$groups['USD']['month']);

        $this->post('/locale',['locale'=>'en'])->assertRedirect();
        $this->get('/dashboard')->assertOk()->assertSee('Homónima · Private')->assertSee('€24.00')
            ->assertSee('data-category-id="'.$global->id.'"',false)->assertSee('data-category-id="'.$private->id.'"',false);
        $third=$this->item($owner,$global,'Same ID fixture','EUR');
        $groups=$this->get('/dashboard')->viewData('groups');
        $this->assertSame(2400,$groups['EUR']['categories'][$global->id]['amount']);
        $this->assertSame(1200,$groups['EUR']['categories'][$private->id]['amount']);

        $this->put('/subscriptions/'.$second->id,[
            'name'=>$second->name,'expense_category_id'=>$private->id,'currency'=>'EUR','amount'=>'18',
            'start_date'=>'2025-01-01','anchor_date'=>'2025-01-01','frequency_interval'=>1,'frequency_unit'=>'month','auto_renew'=>1,
        ])->assertSessionHasNoErrors();
        $this->patch('/subscriptions/'.$third->id.'/state',['action'=>'cancel'])->assertSessionHasNoErrors();
        $groups=$this->get('/dashboard')->viewData('groups');
        $this->assertSame(1200,$groups['EUR']['categories'][$global->id]['amount']);
        $this->assertSame(1800,$groups['EUR']['categories'][$private->id]['amount']);
        $this->actingAs($other)->get('/dashboard')->assertOk()->assertDontSee('Private fixture');
        $this->get('/subscriptions/'.$first->id)->assertForbidden();
    }

    private function account(string $locale): User
    {
        $user=User::factory()->create();
        $user->forceFill(['status'=>'active','locale'=>$locale])->save();

        return $user;
    }

    private function item(User $user, ExpenseCategory $category, string $name, string $currency): Subscription
    {
        $item=new Subscription([
            'name'=>$name,'expense_category_id'=>$category->id,'amount_minor'=>1200,'currency'=>$currency,
            'start_date'=>'2025-01-01','anchor_date'=>'2025-01-01','frequency_unit'=>'month',
            'frequency_interval'=>1,'auto_renew'=>true,'status'=>'active',
        ]);
        $item->user_id=$user->id;
        $item->save();

        return $item;
    }
}
