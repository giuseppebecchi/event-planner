<?php

namespace App\Notifications;

use App\Models\Template;
use App\Support\Language;
use App\Support\OrganizationMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class PaymentReceivedNotification extends Notification
{
    public function __construct(public array $payload)
    {
        $this->locale(Language::resolve($payload['language'] ?? null)->value);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $language = Language::resolve($this->payload['language'] ?? null);
        $organizationId = $this->payload['organization_id'] ?? null;
        $template = Template::localized($organizationId, 'mail-payment-received', $language, fallback: true)->firstOrFail();
        $render = function (string $text): string {
            foreach ($this->payload as $key => $value) {
                $text = str_replace(['{{ '.$key.' }}', '{{'.$key.'}}'], e((string) $value), $text);
            }
            return $text;
        };
        $signature = Template::localized($organizationId, 'mail-signature', $language, fallback: true)->value('content');

        return OrganizationMail::message($organizationId)
            ->subject(Str::of($render($template->subject ?: $template->title))->stripTags()->squish()->value())
            ->view('mail.lead-contract', ['bodyHtml' => $render($template->content)."\n".$render($signature ?? '')]);
    }
}
