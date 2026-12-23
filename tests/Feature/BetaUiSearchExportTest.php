<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BetaUiSearchExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_results_and_csv_only_include_the_current_owners_filtered_rows(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $category = ExpenseCategory::create(['user_id' => $owner->id, 'name' => 'Edición local']);
        $foreign = ExpenseCategory::create(['user_id' => $other->id, 'name' => 'Edición ajena']);
        $owned = $this->subscription($owner, $category, 'Música propia', 'EUR', 'Plan único');
        $this->subscription($owner, $category, '  =1+1', 'EUR', '@nota');
        $this->subscription($owner, $category, 'Australiano propio', 'AUD');
        $this->subscription($other, $foreign, 'Música ajena', 'EUR');
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $this->get(route('search.index', ['q' => 'Musica']))->assertOk()
            ->assertSee($owned->name)->assertDontSee('Música ajena');
        $this->get(route('search.index', ['q' => 'edicion']))->assertOk()->assertSee($category->name)->assertDontSee($foreign->name);
        $this->get(route('search.index', ['q' => 'unico']))->assertOk()->assertSee($owned->name);
        $this->get(route('search.index', ['q' => 'Administración']))->assertOk()->assertDontSee(route('admin.overview'), false);

        $response = $this->get(route('subscriptions.export', ['currency' => 'EUR', 'sort' => 'name']))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('zanevspace-subscriptions.csv');
        $rows = explode("\n", trim($response->streamedContent()));
        $this->assertCount(3, $rows);
        $first = str_getcsv($rows[1], ',', '"', '');
        $second = str_getcsv($rows[2], ',', '"', '');
        $this->assertSame(["'  =1+1", "'@nota"], array_slice($first, 0, 2));
        $this->assertSame(['Música propia', 'Plan único'], array_slice($second, 0, 2));
        $this->assertSame('EUR', $second[4]);
    }

    private function subscription(User $user, ExpenseCategory $category, string $name, string $currency, ?string $plan = null): Subscription
    {
        $item = new Subscription(['name' => $name, 'plan' => $plan, 'currency' => $currency,
            'expense_category_id' => $category->id, 'amount_minor' => 1000, 'start_date' => '2027-01-01',
            'anchor_date' => '2027-01-01', 'frequency_unit' => 'month', 'frequency_interval' => 1,
        ]);
        $item->user_id = $user->id;
        $item->save();

        return $item;
    }
}
