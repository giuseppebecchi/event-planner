<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\SubscriptionPlan;
use App\Notifications\SurveyFilledNotification;
use App\Support\ActiveOrganization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrganizationMailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_delivery_uses_an_agency_profile_only_for_its_own_active_company(): void
    {
        $agency = Organization::create(['slug' => 'smtp-test-agency', 'name' => 'SMTP Agency']);
        $studio = Organization::create(['slug' => 'smtp-test-studio', 'name' => 'SMTP Studio']);
        $unconfigured = Organization::create(['slug' => 'smtp-test-unconfigured', 'name' => 'SMTP Unconfigured Agency']);
        $subscription = $this->subscribe($agency, SubscriptionPlan::AGENCY);
        $this->subscribe($studio, 'Studio');
        $this->subscribe($unconfigured, SubscriptionPlan::AGENCY);

        config([
            'mail.default' => 'notify',
            'mail.agency_mailers' => [$agency->slug => 'test-agency', $studio->slug => 'test-studio'],
            'mail.mailers.notify' => $this->arrayMailer('notify@aurily.app'),
            'mail.mailers.test-agency' => $this->arrayMailer('agency@example.test'),
            'mail.mailers.test-studio' => $this->arrayMailer('studio@example.test'),
        ]);

        $agencyLead = $this->lead($agency);
        $studioLead = $this->lead($studio);
        $unconfiguredLead = $this->lead($unconfigured);
        app(ActiveOrganization::class)->organization = $studio;
        $this->sendSurveyNotification($agencyLead);
        $this->sendSurveyNotification($studioLead);
        $this->sendSurveyNotification($unconfiguredLead);

        $subscription->update(['cancelled_at' => now()]);
        $this->sendSurveyNotification($agencyLead);

        $this->assertSame(['agency@example.test'], $this->senders('test-agency'));
        $this->assertSame([], $this->senders('test-studio'));
        $this->assertSame(array_fill(0, 3, 'notify@aurily.app'), $this->senders('notify'));
    }

    private function subscribe(Organization $organization, string $planName): OrganizationSubscription
    {
        return $organization->subscriptions()->create([
            'subscription_plan_id' => SubscriptionPlan::where('name', $planName)->sole()->id,
            'billing_cycle' => 'annual',
            'starts_on' => today()->subDay(),
            'ends_on' => today()->addMonth(),
            'payment_status' => 'waived',
            'amount' => 0,
        ]);
    }

    private function lead(Organization $organization): Lead
    {
        $lead = new Lead(['couple_name' => 'Mail routing test']);
        $lead->organization()->associate($organization);
        $lead->save();

        return $lead;
    }

    private function arrayMailer(string $address): array
    {
        return ['transport' => 'array', 'from' => ['address' => $address, 'name' => $address]];
    }

    private function sendSurveyNotification(Lead $lead): void
    {
        Notification::sendNow(Notification::route('mail', 'recipient@example.test'), new SurveyFilledNotification($lead), ['mail']);
    }

    private function senders(string $mailer): array
    {
        return Mail::mailer($mailer)->getSymfonyTransport()->messages()
            ->map(fn ($message): string => $message->getOriginalMessage()->getFrom()[0]->getAddress())->all();
    }
}
