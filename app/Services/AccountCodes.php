<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Notifications\AccountCode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AccountCodes
{
    public const RESET = 'reset';
    public const VERIFY = 'verify';
    public const MINUTES = 30;
    public const FORMAT = '/\A[a-f0-9]{32}\z/iD';

    private const MAX_ATTEMPTS = 5;

    public function __construct(private AccessAudit $audit, private ManageAccountAccess $access) {}

    public function requestReset(#[\SensitiveParameter] string $email): void
    {
        $account = User::where('email', $email)->first();
        if ($account) {
            $this->send($account, self::RESET);
        }
    }

    public function send(User $recipient, string $purpose): void
    {
        try {
            $mailer = config('mail.default');
            $transport = config("mail.mailers.{$mailer}.transport");
            if ($transport !== 'smtp' && ! ($transport === 'array' && app()->environment('local', 'testing'))) {
                Log::warning('Account code delivery transport is disabled.', ['purpose' => $purpose]);

                return;
            }

            $issued = DB::transaction(function () use ($recipient, $purpose): ?array {
                $account = User::lockForUpdate()->find($recipient->id);
                if (! $account || $account->email !== $recipient->email || $account->auth_version !== $recipient->auth_version
                    || ! $this->eligible($account, $purpose)) {
                    return null;
                }

                $row = $this->entry($account, $purpose);
                $existing = $row->first();
                if ($existing && now()->diffInSeconds($existing->issued_at, true) < 60) {
                    return null;
                }

                $code = bin2hex(random_bytes(16));
                $row->updateOrInsert(['user_id' => $account->id, 'purpose' => $purpose], [
                    'digest' => $this->digest($account, $purpose, $code),
                    'issued_at' => now(),
                    'expires_at' => now()->addMinutes(self::MINUTES),
                    'attempts' => 0,
                    'consumed_at' => null,
                ]);

                return [$account, $code];
            }, 3);

            if ($issued) {
                [$account, $code] = $issued;
                $account->notify(new AccountCode($purpose, $code));
            }
        } catch (Throwable $error) {
            // Delivery exceptions can contain the message body or recipient.
            Log::warning('Account code issuance did not finish.', ['purpose' => $purpose, 'type' => $error::class]);
        }
    }

    public function reset(#[\SensitiveParameter] string $email, #[\SensitiveParameter] string $code, #[\SensitiveParameter] string $password): bool
    {
        return DB::transaction(function () use ($email, $code, $password): bool {
            $account = User::where('email', $email)->lockForUpdate()->first();
            if (! $account || ! $this->redeem($account, self::RESET, $code)) {
                return false;
            }

            $account->forceFill([
                'password' => $password,
                'auth_version' => $account->auth_version + 1,
                'remember_token' => null,
            ])->save();
            $this->audit->record($account, 'user.reset-password', 'user', $account->id);

            return true;
        }, 3);
    }

    public function verify(User $actor, #[\SensitiveParameter] string $code): ?User
    {
        return DB::transaction(function () use ($actor, $code): ?User {
            $manual = $this->access->lockPolicy();
            $account = User::lockForUpdate()->find($actor->id);
            if (! $account || $account->auth_version !== $actor->auth_version || ! $this->redeem($account, self::VERIFY, $code)) {
                return null;
            }

            $account->forceFill([
                'email_verified_at' => now(),
                'status' => $manual ? AccountStatus::Approval : AccountStatus::Active,
            ])->save();
            $this->audit->record($account, 'user.verify', 'user', $account->id);

            return $account;
        }, 3);
    }

    /** Call under the same user row lock as the credential change. */
    public function revoke(User $account): void
    {
        DB::table('account_codes')->where('user_id', $account->id)->delete();
    }

    private function redeem(User $account, string $purpose, #[\SensitiveParameter] string $code): bool
    {
        if (! $this->eligible($account, $purpose)) {
            return false;
        }

        $entry = $this->entry($account, $purpose);
        $row = $entry->whereNull('consumed_at')->where('expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS)->first();
        if (! $row) {
            return false;
        }

        if (! hash_equals($row->digest, $this->digest($account, $purpose, strtolower($code)))) {
            $entry->increment('attempts');

            return false;
        }

        return $entry->update(['consumed_at' => now()]) === 1;
    }

    private function entry(User $account, string $purpose): Builder
    {
        return DB::table('account_codes')->where(['user_id' => $account->id, 'purpose' => $purpose]);
    }

    private function eligible(User $account, string $purpose): bool
    {
        return match ($purpose) {
            self::RESET => ! $account->status->restricted(),
            self::VERIFY => $account->status === AccountStatus::Verification && ! $account->hasVerifiedEmail(),
        };
    }

    private function digest(User $account, string $purpose, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', "account-code\0{$purpose}\0{$account->id}\0{$account->email}\0{$account->auth_version}\0{$code}", config('app.key'));
    }
}
