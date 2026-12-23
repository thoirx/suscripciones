<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Services\AccessAudit;
use App\Services\ManageAccountAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateFirstSysOp extends Command
{
    protected $signature = 'zanev:sysop-create';

    protected $description = 'Create the first verified SysOp through a private interactive console';

    public function handle(ManageAccountAccess $access, AccessAudit $audit): int
    {
        if (! $this->input->isInteractive()) {
            return self::FAILURE;
        }
        $email = Str::lower(trim((string) $this->ask('Email')));
        $name = trim((string) $this->ask('Name'));
        $password = $this->secret('Password (minimum 12 characters)', false);
        $confirmation = $this->secret('Confirm password', false);
        if ($password !== $confirmation || ! is_string($password) || strlen($password) > 72) {
            $this->error('Password confirmation or length is invalid.');

            return self::FAILURE;
        }
        $data = Validator::make(compact('email', 'name', 'password'), [
            'email' => ['required', 'email:rfc', 'max:254'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', Password::min(12)],
        ])->validate();

        $created = DB::transaction(function () use ($data, $access, $audit): bool {
            $access->lockPolicy();
            if (User::query()->where('rank', Rank::SysOp->value)->exists()
                || User::query()->where('email', $data['email'])->exists()) {
                return false;
            }
            $account = new User($data);
            $account->forceFill([
                'rank' => Rank::SysOp, 'status' => AccountStatus::Active,
                'approved_at' => now(), 'email_verified_at' => now(),
            ])->save();
            $audit->record(null, 'user.bootstrap-sysop', 'user', $account->id);

            return true;
        }, 3);
        $created ? $this->info('SysOp created.') : $this->error('A SysOp or that email already exists.');

        return $created ? self::SUCCESS : self::FAILURE;
    }
}
