<?php

namespace App\Notifications;

use App\Support\Language;
use App\Support\SubscriptionDocuments;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TrialAccountInvitation extends Notification
{
    public function __construct(public readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->mailer(app()->isLocal() ? 'log' : config('mail.default'))
            ->subject(__('Your Aurily trial is active'))
            ->markdown('mail.subscription-activation', [
                'intro' => __('We approved your request. Your Aurily workspace is ready for its first project.'),
                'actionLabel' => __('Set your password'),
                'actionUrl' => $this->url,
                'passwordHelp' => __('If the link expires, request a new one from the sign-in page.'),
                'documents' => app(SubscriptionDocuments::class)->links(Language::current()),
            ]);
    }
}
