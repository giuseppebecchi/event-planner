<?php

namespace App\Notifications;

use App\Models\OrganizationSubscription;
use App\Support\SubscriptionDocuments;
use App\Support\Language;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionActivated extends Notification
{
    public function __construct(public readonly OrganizationSubscription $subscription) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $language = Language::current();
        $subscription = $this->subscription;

        return (new MailMessage)
            ->mailer(app()->isLocal() ? 'log' : config('mail.default'))
            ->subject(__('Your Aurily subscription is active'))
            ->markdown('mail.subscription-activation', [
                'intro' => __('The :plan plan for :company is active from :start to :end.', [
                    'plan' => $subscription->plan->name,
                    'company' => $subscription->organization->name,
                    'start' => $language->date($subscription->starts_on),
                    'end' => $language->date($subscription->ends_on),
                ]),
                'actionLabel' => __('Open Aurily'),
                'actionUrl' => route('filament.admin.auth.login'),
                'documents' => app(SubscriptionDocuments::class)->links($language),
            ]);
    }
}
