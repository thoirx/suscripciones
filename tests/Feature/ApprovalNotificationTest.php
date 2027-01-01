<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountApproved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApprovalNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_committed_approval_notifies_once_per_recipient_in_each_language(): void
    {
        Notification::fake();
        $admin = $this->account('administrator','es','active');
        $ordinary = $this->account('user','en','active');
        $es = $this->account('user','es','pending_approval');
        $en = $this->account('user','en','pending_approval');

        $this->actingAs($ordinary)->withSession(['auth_version'=>0])
            ->patch('/admin/users/'.$es->id,['expected_version'=>$es->auth_version, 'action'=>'approve'])->assertForbidden();
        Notification::assertNothingSent();

        $this->actingAs($admin)->patch('/admin/users/'.$es->id,['expected_version'=>$es->auth_version, 'action'=>'approve'])->assertRedirect('/admin/users');
        $this->patch('/admin/users/'.$es->id,['expected_version'=>$es->fresh()->auth_version, 'action'=>'approve'])->assertSessionHasErrors('action');
        $this->patch('/admin/users/'.$en->id,['expected_version'=>$en->auth_version, 'action'=>'approve'])->assertRedirect('/admin/users');
        Notification::assertSentToTimes($es, AccountApproved::class, 1);
        Notification::assertSentToTimes($en, AccountApproved::class, 1);
        Notification::assertSentTo($es,AccountApproved::class,function (AccountApproved $notification, array $channels, User $account): bool {
            return $channels === ['mail'] && $account->preferredLocale() === 'es';
        });
        Notification::assertSentTo($en,AccountApproved::class,function (AccountApproved $notification, array $channels, User $account): bool {
            return $channels === ['mail'] && $account->preferredLocale() === 'en';
        });
    }

    public function test_rollback_of_approval_discards_notification_and_audit(): void
    {
        Notification::fake();
        $admin = $this->account('administrator','es','active');
        $pending = $this->account('user','en','pending_approval');
        DB::beginTransaction();
        try {
            $this->actingAs($admin)->withSession(['auth_version'=>0])
                ->patch('/admin/users/'.$pending->id,['expected_version'=>$pending->auth_version, 'action'=>'approve'])->assertRedirect('/admin/users');
            $this->assertDatabaseHas('users',['id'=>$pending->id,'status'=>'active']);
            Notification::assertNothingSent();
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseHas('users',['id'=>$pending->id,'status'=>'pending_approval']);
        $this->assertDatabaseMissing('audit_logs',['action'=>'user.approve','target_id'=>$pending->id]);
        Notification::assertNothingSent();
    }

    private function account(string $rank, string $locale, string $status): User
    {
        $account = User::factory()->create();
        $account->forceFill(compact('rank','locale','status'))->save();

        return $account;
    }
}
