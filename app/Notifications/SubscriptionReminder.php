<?php

namespace App\Notifications;

use App\Support\AccountMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionReminder extends Notification
{
    public function __construct(private string $kind, private ?string $label, private string $date, private string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = __('alerts.kind_'.$this->kind);
        $line = $this->label === null ? __('alerts.digest_message') : __('alerts.event_message', [
            'name' => $this->label,
            'date' => \Carbon\CarbonImmutable::parse($this->date)->locale(app()->getLocale())->isoFormat('LL'),
        ]);

        return AccountMail::branded($subject, $line, __('alerts.open_workspace'), $this->url)
            ->from('no-reply@zanevspace.es', 'ZanevSpace');
    }
}
