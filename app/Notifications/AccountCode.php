<?php

namespace App\Notifications;

use App\Support\AccountMail;
use App\Support\AccountOrigin;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountCode extends Notification
{
    public function __construct(public readonly string $purpose, #[\SensitiveParameter] public readonly string $code) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $route = $this->purpose === 'reset' ? 'password.reset' : 'verification.notice';

        return AccountMail::make($this->purpose, AccountOrigin::urls()->route($route), $this->code);
    }
}
