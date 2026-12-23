<?php

namespace Tests\Feature;

use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Fix0008Test extends TestCase
{
    use RefreshDatabase;

    public function test_paid_occurrence_is_recomputed_and_an_explicit_exception_remains(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $fields = $this->fields();

        $this->post('/subscriptions', $fields + ['first_payment_made' => 1])->assertSessionHasNoErrors();
        $item = Subscription::query()->sole();
        $this->assertNull($item->resume_date);
        $this->assertSame('2027-01-22', $item->next_renewal_date->toDateString());
        $annual = array_replace($fields, ['frequency_unit' => 'year']);
        $this->put(route('subscriptions.update', $item), $annual + ['preview_renewal' => 1])->assertSessionHasNoErrors();
        $this->get(route('subscriptions.edit', $item))->assertSee('22 de diciembre de 2027');
        $this->assertSame('month', $item->fresh()->frequency_unit);
        $this->put(route('subscriptions.update', $item), $annual)->assertSessionHasNoErrors();
        $this->assertNext($item, '2027-12-22', 0);
        $this->put(route('subscriptions.update', $item), $fields)->assertSessionHasNoErrors();
        $this->assertNext($item, '2027-01-22', 2300);
        $this->put(route('subscriptions.update', $item), array_replace($fields, ['frequency_interval' => 2]))->assertSessionHasNoErrors();
        $this->assertNext($item, '2027-02-22', 0);
        $this->put(route('subscriptions.update', $item), array_replace($fields, ['anchor_date' => '2027-01-31']))->assertSessionHasNoErrors();
        $this->assertNext($item, '2027-01-31', 2300);
        $this->put(route('subscriptions.update', $item), $fields + ['renewal_override' => '2027-02-01'])->assertSessionHasNoErrors();
        $this->put(route('subscriptions.update', $item), $annual)->assertSessionHasNoErrors();
        $this->assertNext($item, '2027-02-01', 0);
        $this->put(route('subscriptions.update', $item), array_replace($annual, ['anchor_date' => '2027-03-01']))
            ->assertSessionHasErrors('renewal_override');
        $this->assertSame('2027-02-01', $item->fresh()->next_renewal_date->toDateString());
    }

    public function test_ambiguous_history_requires_a_decision_and_paused_without_auto_renewal_can_resume(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $owner = $this->owner();
        $legacy = $this->subscription($owner, ['resume_date' => '2027-01-22']);
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $annual = array_replace($this->fields(), ['frequency_unit' => 'year']);
        $this->put(route('subscriptions.update', $legacy), $annual)->assertSessionHasErrors('renewal_choice');
        $this->assertSame('2027-01-22', $legacy->fresh()->resume_date->toDateString());
        $this->put(route('subscriptions.update', $legacy), $annual + ['renewal_choice' => 'keep'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-22', $legacy->fresh()->next_renewal_date->toDateString());

        $item = $this->subscription($owner, ['auto_renew' => false, 'name' => 'No charge']);
        $route = route('subscriptions.change', $item);
        $this->patch($route, ['action' => 'pause'])->assertSessionHasNoErrors();
        $this->get(route('subscriptions.show', $item))->assertSee('Reanudarás la suscripción')->assertDontSee('name="resume_date"', false);
        $this->post('/locale', ['locale' => 'en'])->assertRedirect();
        $this->get(route('subscriptions.show', $item))->assertSee('The subscription will resume with auto-renewal disabled.');
        $this->patch($route, ['action' => 'resume', 'resume_date' => '2027-01-01'])->assertSessionHasErrors('resume_date');
        $this->patch($route, ['action' => 'resume'])->assertSessionHasNoErrors();
        $this->assertSame('active', $item->fresh()->status);
        $this->assertFalse($item->fresh()->auto_renew);
        $this->get(route('subscriptions.show', $item))->assertSee('Auto-renewal is disabled.');
        $this->assertSame([], $this->get('/calendar?month=2026-12&service=custom:'.$item->id)->viewData('events'));
        $this->assertNull($item->fresh()->next_renewal_date);
        $this->assertDatabaseHas('subscription_history', ['subscription_id' => $item->id, 'event_type' => 'resume']);

        foreach (['2026-12-22', '2026-12-21'] as $end) {
            $item->update(['status' => 'paused', 'end_date' => $end]);
            $before = $item->fresh()->getAttributes();
            $this->get(route('subscriptions.show', $item))->assertSee(__('subscriptions.resume_unavailable'));
            $this->patch($route, ['action' => 'resume'])->assertSessionHasErrors('resume_date');
            $this->assertSame($before, $item->fresh()->getAttributes());
        }
        $this->actingAs($this->owner())->withSession(['auth_version' => 0])->patch($route, ['action' => 'resume'])->assertForbidden();
    }

    public function test_calendar_uses_catalog_identity_separate_from_custom_and_localizes_accessible_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $operator = $this->owner('administrator');
        $other = $this->owner();
        $this->artisan('zanev:catalog-import')->assertSuccessful();
        $service = CatalogService::whereSlug('chatgpt')->sole();
        $a = $this->subscription($operator, ['catalog_service_id' => $service->id, 'name' => 'A', 'amount_minor' => 2300]);
        $b = $this->subscription($operator, ['catalog_service_id' => $service->id, 'name' => 'B', 'amount_minor' => 1000, 'currency' => 'USD']);
        $custom = $this->subscription($operator, ['name' => $service->name]);
        $this->subscription($operator, ['name' => $service->name]);
        $foreign = $this->subscription($other, ['catalog_service_id' => $service->id, 'name' => 'Foreign fixture']);
        $this->actingAs($operator)->withSession(['auth_version' => 0]);

        $route = '/calendar?month=2026-12&service=catalog:'.$service->id.'&type=renewal&category='.$a->expense_category_id;
        $first = $this->get($route)->assertOk()->assertSee('22 de diciembre de 2026')
            ->assertSee('datetime="2026-12-22"', false)->assertDontSee('Foreign fixture');
        $this->assertSame(2, $first->viewData('renewalCount'));
        $this->assertSame(['EUR' => 2300, 'USD' => 1000], $first->viewData('totals'));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], collect($first->viewData('displayEvents')['2026-12-22'])->pluck('item.id')->all());
        $this->assertSame(2, $this->get($route.'&day=2026-12-22')->viewData('renewalCount'));
        $this->assertSame(2, $this->get(str_replace('2026-12', '2027-01', $route))->viewData('renewalCount'));
        $this->assertSame(1, $this->get('/calendar?month=2026-12&service=custom:'.$custom->id)->viewData('renewalCount'));
        $this->assertSame(0, $this->get('/calendar?month=2026-12&service=custom:'.$foreign->id)->viewData('renewalCount'));

        $this->post('/locale', ['locale' => 'en'])->assertRedirect();
        $this->get($route)->assertOk()->assertSee('December 22, 2026');
    }

    public function test_catalog_provenance_enriches_existing_versions_preserving_manual_attribution(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 23:30', 'UTC'));
        $operator = $this->owner('administrator');
        Storage::fake('local');
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->assertSuccessful();
        $versions = CatalogLogo::all();
        $this->assertCount(6, $versions->filter(fn ($row) => isset($row->provenance['author'])));
        $this->assertCount(15, $versions->filter(fn ($row) => isset($row->provenance['terms_url'])));
        $candidate = $versions->first(fn ($row) => isset($row->provenance['author']));
        $hash = $candidate->sha256;
        $author = $candidate->provenance['author'];
        $candidate->update(['status' => 'rejected', 'attribution' => 'Manual credit', 'provenance' => null]);

        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->expectsOutput('Added private mark versions: 0.')->assertSuccessful();
        $row = $candidate->fresh();
        $this->assertSame('rejected', $row->status);
        $this->assertSame('Manual credit', $row->attribution);
        $this->assertSame($author, $row->provenance['author']);
        $this->assertSame($hash, $row->sha256);
        $this->assertDatabaseCount('catalog_logos', 150);
        $route = '/admin/catalog/services/'.$row->catalog_service_id;
        $this->actingAs($operator)->withSession(['auth_version' => 0])->get($route)->assertOk()
            ->assertSee($author)->assertSee('23 de diciembre de 2026')->assertSee('datetime="2026-12-22T23:30:00+00:00"', false);
        $this->post('/locale', ['locale' => 'en'])->assertRedirect();
        $this->get($route)->assertOk()->assertSee('December 23, 2026');
    }

    public function test_confirmed_payment_keeps_its_identity_after_moving_the_anchor_back(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $this->actingAs($this->owner())->withSession(['auth_version' => 0]);
        $fields = array_replace($this->fields(), ['start_date' => '2026-11-22']);
        $this->post('/subscriptions', $fields + ['first_payment_made' => 1])->assertSessionHasNoErrors();
        $item = Subscription::query()->sole();
        $edit = array_replace($fields, ['anchor_date' => '2026-11-22']);

        $this->putJson(route('subscriptions.update', $item), $edit + ['preview_renewal' => 1])
            ->assertOk()->assertJsonPath('next', '22 de enero de 2027');
        $this->assertSame('2026-12-22', $item->fresh()->anchor_date->toDateString());
        $this->assertDatabaseCount('subscription_history', 1);
        $this->put(route('subscriptions.update', $item), $edit)->assertSessionHasNoErrors();

        $this->assertNext($item, '2027-01-22', 2300);
        $dashboard = $this->get('/dashboard?horizon=3')->viewData('groups')['EUR'];
        $this->assertSame(0, $dashboard['forecast']['2026-12']);
        $this->assertSame(2300, $dashboard['month']);
        $this->assertSame([], $this->get('/calendar?month=2026-12')->viewData('totals'));
        $this->assertSame('2026-12-22', $item->fresh()->renewalSchedule()['paid_anchor']);
        $this->assertDatabaseCount('subscription_history', 2);
    }

    public function test_anchor_correction_keeps_pending_and_different_later_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $this->actingAs($this->owner())->withSession(['auth_version' => 0]);
        $fields = array_replace($this->fields(), ['start_date' => '2026-11-22']);

        foreach ([['2026-11-22', 0, '2026-12-22'], ['2026-11-23', 1, '2026-12-23']] as [$anchor, $paid, $next]) {
            $this->post('/subscriptions', $fields + ['first_payment_made' => $paid])->assertSessionHasNoErrors();
            $item = Subscription::query()->latest('id')->firstOrFail();
            $this->put(route('subscriptions.update', $item), array_replace($fields, ['anchor_date' => $anchor]))
                ->assertSessionHasNoErrors();
            $this->assertNext($item, $next, 2300);
            $this->delete(route('subscriptions.destroy', $item), ['confirm' => '1'])->assertRedirect();
        }
    }

    public function test_current_non_renewing_subscription_can_resume_when_its_anchor_equals_its_future_end(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $this->actingAs($this->owner())->withSession(['auth_version' => 0]);
        $fields = array_replace($this->fields(), [
            'auto_renew' => 0, 'start_date' => '2026-11-22',
            'anchor_date' => '2027-12-22', 'end_date' => '2027-12-22',
        ]);
        $this->post('/subscriptions', $fields + ['first_payment_made' => 0])->assertSessionHasNoErrors();
        $item = Subscription::query()->sole();
        $route = route('subscriptions.change', $item);
        $this->patch($route, ['action' => 'pause'])->assertSessionHasNoErrors();
        $this->get(route('subscriptions.show', $item))->assertSee('Reanudarás la suscripción')
            ->assertDontSee('name="resume_date"', false);
        $this->patch($route, ['action' => 'resume'])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('active', $item->status);
        $this->assertFalse($item->auto_renew);
        $this->assertNull($item->next_renewal_date);
        $this->assertSame($fields['start_date'], $item->start_date->toDateString());
        $this->assertSame($fields['end_date'], $item->end_date->toDateString());
        $this->assertSame($fields['anchor_date'], $item->anchor_date->toDateString());
        $this->assertDatabaseHas('subscription_history', ['subscription_id' => $item->id, 'event_type' => 'pause']);
        $this->assertDatabaseHas('subscription_history', ['subscription_id' => $item->id, 'event_type' => 'resume']);
        $this->assertNull($item->renewalSchedule()['paid_anchor']);
        $this->assertSame(0, $this->get('/dashboard?horizon=3')->viewData('groups')['EUR']['forecast']['2026-12']);
        $calendar = $this->get('/calendar?month=2027-12');
        $this->assertSame(0, $calendar->viewData('renewalCount'));
        $this->assertSame([], $calendar->viewData('totals'));
        $this->assertSame('expiry', $calendar->viewData('events')['2027-12-22'][0]['type']);
    }

    private function assertNext(Subscription $item, string $next, int $january): void
    {
        $this->assertSame($next, $this->get(route('subscriptions.show', $item))->viewData('nextRenewal')?->toDateString());
        $this->assertSame($next, $this->get('/subscriptions?sort=renewal')->viewData('renewalDates')[$item->id]?->toDateString());
        $this->assertSame($january, $this->get('/dashboard?horizon=3')->viewData('groups')['EUR']['forecast']['2027-01']);
        $this->assertSame($january, $this->get('/calendar?month=2027-01')->viewData('totals')['EUR'] ?? 0);
    }

    private function fields(): array
    {
        return [
            'name' => 'Synthetic renewal', 'expense_category_id' => ExpenseCategory::value('id'),
            'amount' => '23', 'currency' => 'EUR', 'start_date' => '2026-12-22',
            'anchor_date' => '2026-12-22', 'frequency_unit' => 'month',
            'frequency_interval' => 1, 'auto_renew' => 1,
        ];
    }

    private function owner(string $rank = 'user'): User
    {
        return User::factory()->create(['timezone' => 'Europe/Madrid', 'status' => 'active', 'rank' => $rank]);
    }

    private function subscription(User $owner, array $fields): Subscription
    {
        $values = $this->fields();
        unset($values['amount']);
        $item = new Subscription($fields + $values + ['amount_minor' => 2300, 'status' => 'active']);
        $item->user_id = $owner->id;
        $item->save();

        return $item;
    }
}
