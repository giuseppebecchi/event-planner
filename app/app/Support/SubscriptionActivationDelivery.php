<?php

namespace App\Support;

use App\Models\OrganizationSubscription;
use App\Notifications\SubscriptionActivated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class SubscriptionActivationDelivery
{
    public function notify(OrganizationSubscription $subscription): void
    {
        try {
            DB::transaction(function () use ($subscription): void {
                $active = OrganizationSubscription::query()->awaitingActivationEmail()
                    ->with(['organization', 'plan'])->lockForUpdate()->find($subscription->getKey());
                if (! $active) {
                    return;
                }

                $admin = $active->organization->adminUsers()->orderBy('users.id')->first();
                $email = $admin?->email ?? (new CompanyProfile($active->organization))->text('company-email');
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return;
                }

                Notification::route('mail', $email)->notifyNow(
                    (new SubscriptionActivated($active))->locale($admin?->preferredLocale() ?? Language::Italian->value)
                );

                OrganizationSubscription::query()->whereKey($active->getKey())->update(['activation_email_sent_at' => now()]);
            });
        } catch (TransportExceptionInterface $exception) {
            Log::warning('Subscription activation mail pending', ['subscription' => $subscription->getKey(), 'error_type' => $exception::class]);
        }
    }
}
