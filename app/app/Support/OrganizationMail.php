<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\SubscriptionPlan;
use Illuminate\Notifications\Messages\MailMessage;

class OrganizationMail
{
    public static function message(?int $organizationId): MailMessage
    {
        $message = new MailMessage;
        $mailers = config('mail.agency_mailers', []);
        if ($organizationId === null || $mailers === []) {
            return $message;
        }

        $organization = Organization::query()->whereIn('slug', array_keys($mailers))->find($organizationId, ['id', 'slug']);
        if ($organization?->activeSubscription()->whereRelation('plan', 'name', SubscriptionPlan::AGENCY)->exists()) {
            $message->mailer($mailers[$organization->slug]);
        }

        return $message;
    }
}
