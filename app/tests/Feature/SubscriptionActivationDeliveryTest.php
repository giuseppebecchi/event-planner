<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\SubscriptionActivated;
use App\Notifications\TrialAccountInvitation;
use App\Support\Language;
use App\Support\SubscriptionActivationDelivery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SubscriptionActivationDeliveryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_scheduled_subscription_notifies_its_admin_once_at_activation(): void
    {
        Notification::fake();
        $company = Organization::create(['name' => 'Activation Studio', 'slug' => 'activation-studio']);
        $admin = User::factory()->create([
            'organization_id' => $company->id, 'interface_locale' => 'en',
            'role_id' => Role::firstOrCreate(['name' => Role::ADMIN])->id,
        ]);
        $subscription = $company->subscriptions()->create([
            'subscription_plan_id' => SubscriptionPlan::firstOrFail()->id, 'billing_cycle' => 'monthly',
            'payment_status' => 'paid', 'amount' => 49,
            'starts_on' => today()->addDay(), 'ends_on' => today()->addDays(30),
        ]);
        app(SubscriptionActivationDelivery::class)->notify($subscription);
        Notification::assertNothingSent();

        $this->travel(1)->days();
        $this->artisan('aurily:send-subscription-activations')->assertSuccessful();
        $this->artisan('aurily:send-subscription-activations')->assertSuccessful();
        $this->assertNotNull($subscription->refresh()->activation_email_sent_at);
        Notification::assertCount(1);
        Notification::assertSentOnDemand(SubscriptionActivated::class, function ($notification, $channels, $notifiable) use ($admin): bool {
            $this->assertSame($admin->email, $notifiable->routes['mail']);
            $this->assertSame('en', $notification->locale);
            $mail = Language::English->run(fn () => $notification->toMail($notifiable));
            $this->assertSame('Your Aurily subscription is active', $mail->subject);
            $this->assertCount(4, $mail->viewData['documents']);
            $body = (string) app(Markdown::class)->render($mail->markdown, $mail->viewData);
            $this->assertStringContainsString('href="'.$mail->viewData['documents'][0]['url'].'"', $body);

            return true;
        });
    }

    public function test_italian_trial_invitation_includes_the_italian_document_links(): void
    {
        $mail = Language::Italian->run(fn () => (new TrialAccountInvitation('http://localhost/reset'))->toMail(new User));

        $this->assertSame('Il tuo periodo di prova Aurily è attivo', $mail->subject);
        $this->assertSame('Contratto di abbonamento B2B', $mail->viewData['documents'][0]['title']);
        $this->assertCount(4, $mail->viewData['documents']);
    }
}
