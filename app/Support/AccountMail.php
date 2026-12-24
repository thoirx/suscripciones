<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;

class AccountMail
{
    public static function make(string $kind, string $url, #[\SensitiveParameter] ?string $code = null): MailMessage
    {
        return self::branded(__("account.{$kind}_subject"), __("account.{$kind}_line"), __("account.{$kind}_button"), $url, $code);
    }

    public static function branded(string $subject, string $line, string $button, string $url, #[\SensitiveParameter] ?string $code = null): MailMessage
    {
        $cid = 'zanevspace-brand@local.zanevspace';
        $data = [
            'subject' => $subject,
            'line' => $line,
            'button' => $button,
            'url' => $url,
            'brandSrc' => 'cid:'.$cid,
            'code' => $code,
        ];

        return (new MailMessage)->subject($subject)
            ->view(['html' => 'mail.account', 'text' => 'mail.account-text'], $data)
            ->withSymfonyMessage(function (Email $message) use ($cid): void {
                $part = (new DataPart(new File(public_path('images/branding/mail.png')), 'mail.png', 'image/png'))
                    ->asInline()->setContentId($cid);
                $message->addPart($part);
            });
    }
}
