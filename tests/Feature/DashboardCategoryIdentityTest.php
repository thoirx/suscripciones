<?php
/* Nota de aprendizaje.
 * Verifica que las categorías se agregan por identidad persistida aunque compartan una
 * etiqueta visible.
 */

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** Dos filas deben sumar el total de su categoría sin cambiar sus cobros anuales. */
    #[DataProvider('monthlyCases')]
    public function test_monthly_category_entries_add_up_to_the_displayed_total(
        string $locale,
        int $annual,
        int $total,
        array $rounded,
        string $totalLabel,
    ): void {
        $this->travelTo(CarbonImmutable::parse('2030-01-01 12:00:00', 'UTC'));
        $owner = $this->account($locale);
        $other = $this->account($locale === 'es' ? 'en' : 'es');
        $category = ExpenseCategory::create(['user_id' => $owner->id, 'name' => 'Private homonym']);
        $secondCategory = ExpenseCategory::create(['user_id' => $owner->id, 'name' => 'Second category']);
        $foreign = ExpenseCategory::create(['user_id' => $other->id, 'name' => 'Private homonym']);
        $first = $this->item($owner, $category, 'First GBP member', 'GBP', $annual, 'year');
        $second = $this->item($owner, $category, 'Second GBP member', 'GBP', $annual, 'year');
        $this->item($owner, $category, 'USD member', 'USD', $annual, 'year');
        $this->item($owner, $secondCategory, 'Other category member', 'GBP', 1201);
        $this->item($other, $foreign, 'Foreign GBP member', 'GBP', $annual, 'year');

        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $response = $this->get('/dashboard?currency=GBP&horizon=3')->assertOk()
            ->assertSee($totalLabel)->assertDontSee('USD member')->assertDontSee('Foreign GBP member');
        $groups = $response->viewData('groups');
        $this->assertSame(['GBP'], array_keys($groups));
        $categories = $groups['GBP']['categories'];
        $this->assertSame([$category->id, $secondCategory->id], array_keys($categories));
        $this->assertSame(1201, $categories[$secondCategory->id]['amount']);
        $row = $categories[$category->id];

        $this->assertSame($total, $row['amount']);
        $amounts = array_column($row['entries'], 'amount');
        $this->assertSame($total, array_sum($amounts), 'La suma de las filas visibles debe coincidir con el total.');
        $this->assertSame($rounded, $amounts);
        $this->assertSame([$first->id, $second->id], array_map(fn (array $entry) => $entry['item']->id, $row['entries']));

        // La previsión usa los cobros originales y conserva las cuotas persistidas.
        $this->assertSame(2 * $annual + 1201, $groups['GBP']['forecast']['2030-01']);
        $this->assertSame($annual, $first->fresh()->amount_minor);
        $this->assertSame($annual, $second->fresh()->amount_minor);
        $this->actingAs($other)->get('/subscriptions/'.$first->id)->assertForbidden();
    }

    /** Repite los dos redondeos del hallazgo y sus equivalentes enteros en los dos idiomas. */
    public static function monthlyCases(): array
    {
        return [
            'ES, restos' => ['es', 12006, 2001, [1001, 1000], '20,01 £'],
            'EN, restos' => ['en', 24006, 4001, [2001, 2000], '£40.01'],
            'ES, exacto' => ['es', 12000, 2000, [1000, 1000], '20,00 £'],
            'EN, exacto' => ['en', 24000, 4000, [2000, 2000], '£40.00'],
        ];
    }

    private function account(string $locale): User
    {
        $user=User::factory()->create();
        $user->forceFill(['status'=>'active','locale'=>$locale])->save();

        return $user;
    }

    private function item(User $user, ExpenseCategory $category, string $name, string $currency, int $amount = 1200, string $unit = 'month'): Subscription
    {
        $item=new Subscription([
            'name'=>$name,'expense_category_id'=>$category->id,'amount_minor'=>$amount,'currency'=>$currency,
            'start_date'=>'2025-01-01','anchor_date'=>'2025-01-01','frequency_unit'=>$unit,
            'frequency_interval'=>1,'auto_renew'=>true,'status'=>'active',
        ]);
        $item->user_id=$user->id;
        $item->save();

        return $item;
    }
}
