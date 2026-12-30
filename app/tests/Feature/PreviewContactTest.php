<?php

namespace Tests\Feature;

use App\Filament\Resources\ContactInquiryResource\Pages\ViewContactInquiry;
use App\Models\ContactInquiry;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ContactInquiryReceived;
use App\Notifications\TrialAccountInvitation;
use App\Support\CompanyProfile;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PreviewContactTest extends TestCase
{
    use DatabaseTransactions;

    public function test_preview_links_to_the_wedding_demo_with_example_data_only(): void
    {
        $this->get(route('preview'))->assertOk()
            ->assertSee('planner-sopralluogo.webp')
            ->assertSeeInOrder(['Parti dalla copertina.', 'Aggiungi orari e conferme.', 'Il sito degli sposi è pronto.'])
            ->assertSee(route('preview.contact'));
        $this->get(route('preview.wedding'))->assertOk()->assertSee('Giulia & Lorenzo')->assertSee('Villa degli Ulivi')
            ->assertSee('Conferma la tua presenza')->assertDontSee('/event/');
    }

    public function test_english_preview_has_the_new_offers_and_keeps_the_contact_language(): void
    {
        Notification::fake();
        $this->get(route('preview.en', ['motivo' => 'trial']))->assertOk()
            ->assertSee('<html lang="en">', false)->assertSee('A free 10-day trial')
            ->assertSee('Flexible access for your team')->assertSee('Aurily under your brand')
            ->assertDontSee('plan-comparison', false)->assertDontSee('module-list', false)
            ->assertSee(route('preview.en.contact'));
        $this->get(route('preview.en.wedding'))->assertOk()->assertSee('12 June 2027')->assertSee('Ceremony');
        $this->post(route('preview.en.contact'), [
            'purpose' => 'quote', 'contact_name' => 'English Studio', 'email' => 'studio-en@example.test', 'message' => 'We would like a custom workspace.',
        ])->assertRedirect(route('preview.en').'#contatti');
        $this->assertDatabaseHas('contact_inquiries', ['email' => 'studio-en@example.test', 'language' => 'en']);
    }

    public function test_general_inquiry_is_saved_and_notified_without_company_data(): void
    {
        Notification::fake();
        $this->post(route('preview.contact'), [
            'purpose' => 'quote', 'contact_name' => 'Test Referente', 'email' => 'quote@example.test', 'message' => 'Vorrei un preventivo.',
        ])->assertRedirect(route('preview').'#contatti')->assertSessionHas('preview_contact_sent', 'contact');

        $inquiry = ContactInquiry::where('email', 'quote@example.test')->firstOrFail();
        $this->assertNotNull($inquiry->notified_at);
        $this->assertNull($inquiry->organization_id);
        Notification::assertSentOnDemand(ContactInquiryReceived::class, fn ($notification, $channels, $notifiable) =>
            $notifiable->routes['mail'] === 'info@aurily.app' && $notification->inquiry->is($inquiry));
    }

    public function test_trial_validation_and_review_link_do_not_provision_an_account(): void
    {
        Notification::fake();
        $this->post(route('preview.contact'), ['purpose' => 'trial', 'contact_name' => 'Test Referente', 'email' => 'trial@example.test'])
            ->assertRedirect(route('preview').'#contatti')
            ->assertSessionHasErrorsIn('previewContact', ['company_name', 'vat_number', 'phone']);
        $this->assertDatabaseMissing('contact_inquiries', ['email' => 'trial@example.test']);

        $inquiry = $this->submitTrial();
        $this->assertDatabaseMissing('users', ['email' => $inquiry->email]);
        $this->assertDatabaseMissing('organizations', ['name' => $inquiry->company_name]);

        Notification::assertSentOnDemand(ContactInquiryReceived::class, function ($notification, $channels, $notifiable) use ($inquiry): bool {
            $this->assertSame('info@aurily.app', $notifiable->routes['mail']);
            $this->assertSame(route('filament.admin.resources.contact-inquiries.view', $inquiry), $notification->reviewUrl);
            $mail = $notification->toMail(new AnonymousNotifiable);
            $body = view($mail->view, $mail->viewData)->render();
            foreach ([$inquiry->company_name, $inquiry->vat_number, $inquiry->contact_name, $inquiry->email, $inquiry->phone] as $value) {
                $this->assertStringContainsString(e($value), $body);
            }

            return true;
        });
        $detail = route('filament.admin.resources.contact-inquiries.view', $inquiry);
        $this->get($detail)->assertRedirect(route('filament.admin.auth.login'));
        $this->actingAs($this->userInRole(Role::ADMIN))->get($detail)->assertForbidden();
        $this->actingAs($this->userInRole(Role::SUPER_ADMIN))->get($detail)->assertOk()->assertSee($inquiry->company_name);
        $this->assertNull($inquiry->refresh()->approved_at);
    }

    public function test_failed_mail_leaves_the_request_saved_for_the_scheduled_retry(): void
    {
        Notification::shouldReceive('sendNow')->once()->andThrow(new TransportException('Test transport unavailable'));

        $this->post(route('preview.contact'), [
            'purpose' => 'info', 'contact_name' => 'Test Mail', 'email' => 'retry@example.test', 'message' => 'Informazioni sul servizio.',
        ])->assertRedirect(route('preview').'#contatti');

        $inquiry = ContactInquiry::where('email', 'retry@example.test')->firstOrFail();
        $this->assertNull($inquiry->notified_at);
        Notification::fake();
        $this->artisan('aurily:retry-contact-mail')->assertSuccessful();
        $this->assertNotNull($inquiry->refresh()->notified_at);
        Notification::assertSentOnDemand(ContactInquiryReceived::class);
    }

    public function test_super_admin_confirmation_creates_a_trial_company_and_password_invitation(): void
    {
        Notification::fake();
        $inquiry = $this->submitTrial();
        $operator = $this->userInRole(Role::SUPER_ADMIN);
        $this->actingAs($operator);

        Livewire::test(ViewContactInquiry::class, ['record' => $inquiry->getKey()])
            ->mountAction('approveTrial')->assertSet('mountedActions.0.data.trial_days', 10)
            ->callMountedAction()->assertHasNoActionErrors();

        $inquiry->refresh();
        $organization = Organization::findOrFail($inquiry->organization_id);
        $trial = $organization->subscriptions()->firstOrFail();
        $admin = $inquiry->trialAdmin;
        $this->assertSame($operator->id, $inquiry->approved_by);
        $this->assertSame($inquiry->company_name, $organization->name);
        $this->assertSame($inquiry->vat_number, (new CompanyProfile($organization))->settings()['vat_number']);
        $this->assertTrue($admin->isAdmin());
        $this->assertSame($organization->id, $admin->organization_id);
        $this->assertTrue($trial->isTrial());
        $this->assertNull($trial->trial_project_id);
        $this->assertSame(today()->addDays(9)->toDateString(), $trial->ends_on->toDateString());
        $this->assertNotNull($inquiry->invited_at);
        Notification::assertSentTo($admin, TrialAccountInvitation::class, fn ($notification): bool => str_contains($notification->url, '/admin/password-reset/reset'));

        Livewire::test(ViewContactInquiry::class, ['record' => $inquiry->getKey()])->assertActionHidden('approveTrial');
        $this->assertSame(1, $organization->subscriptions()->count());
    }

    private function submitTrial(): ContactInquiry
    {
        $this->post(route('preview.contact'), [
            'purpose' => 'trial', 'contact_name' => 'Trial Referente', 'email' => 'trial@example.test',
            'company_name' => 'Test Richiesta Aurily', 'vat_number' => 'it 12345678901', 'phone' => '+39 333 123 4567',
        ])->assertRedirect(route('preview').'#contatti')->assertSessionHas('preview_contact_sent', 'trial');

        return ContactInquiry::where('email', 'trial@example.test')->firstOrFail();
    }

    private function userInRole(string $role): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['name' => $role])->id]);
    }
}
