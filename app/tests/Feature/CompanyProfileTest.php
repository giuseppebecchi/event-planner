<?php

namespace Tests\Feature;

use App\Filament\Resources\ConfigResource;
use App\Filament\Resources\ConfigResource\Pages\ListConfigs;
use App\Models\Config;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectEvent;
use App\Models\Role;
use App\Models\User;
use App\Support\CompanyProfile;
use App\Support\LeadContractPdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\CompanyProfileSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class CompanyProfileTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    }

    public function test_company_settings_can_be_saved_from_configs_and_seeding_preserves_changes(): void
    {
        Storage::fake('public');
        $this->seed(CompanyProfileSeeder::class);
        $this->assertSame('0039 3534171643', app(CompanyProfile::class)->settings()['whatsapp']);
        $before = Config::where('slug', 'contract-signature')->first()?->getAttributes();
        Livewire::test(ListConfigs::class)->callAction('companyInformation', [
            'legal_name' => 'Example Company', 'address' => "Test street 1\nFlorence", 'email' => 'office@example.test',
            'phone' => '+39 055 1234', 'whatsapp' => '0039 35354171643', 'contact_notes' => 'Contact us at [WHATSAPP].',
            'social_links' => [['label' => 'Instagram', 'url' => 'https://www.instagram.com/example']],
        ])->assertHasNoActionErrors();
        $this->seed(CompanyProfileSeeder::class);
        $data = app(CompanyProfile::class)->settings();
        $this->assertSame('Example Company', $data['legal_name']);
        $this->assertSame('office@example.test', $data['email']);
        $this->assertSame('Instagram', $data['social_links'][0]['label']);
        $this->assertSame($before, Config::where('slug', 'contract-signature')->first()?->getAttributes());
    }

    public function test_questionnaire_and_contract_read_settings_from_the_record_organization(): void
    {
        $firstProfile = app(CompanyProfile::class);
        $firstProfile->save(['email' => 'first@example.test', 'questionnaire_discovery' => 'First company question?']);
        $second = Organization::create(['slug' => 'other-studio', 'name' => 'Other Studio']);
        (new CompanyProfile($second))->save([
            'email' => 'second@example.test',
            'questionnaire_discovery' => 'Other studio referral question?',
        ]);
        $lead = new Lead(['couple_name' => 'Test couple']);
        $lead->organization()->associate($second);
        $lead->save();

        $this->get(route('public.lead-form.show', $lead->public_form_hash))->assertOk()
            ->assertSee('Other Studio')->assertSee('Other studio referral question?')->assertDontSee('First company question?');
        $html = app(LeadContractPdfRenderer::class)->replacePlaceholders('{{ company-display-name }} {{ company-email }}', $lead);
        $this->assertSame('Other Studio second@example.test', $html);
        $this->assertSame('first@example.test', $firstProfile->text('company-email'));
        $this->assertNull((new CompanyProfile($second))->renderPlaceholder('contract-signature'));
    }

    public function test_invalid_contact_email_and_social_scheme_are_rejected(): void
    {
        Livewire::test(ListConfigs::class)->callAction('companyInformation', [
            'email' => 'invalid-email', 'social_links' => [['label' => 'Unsafe', 'url' => 'javascript:alert(1)']],
        ])->assertHasActionErrors(['email']);
    }

    public function test_pdf_palette_and_header_can_be_changed_without_touching_existing_profile_data(): void
    {
        Storage::fake('public');
        $this->seed(CompanyProfileSeeder::class);
        $palette = ['preset' => 'custom', 'primary' => '#654321', 'accent' => '#AB9876',
            'ink' => '#343434', 'paper' => '#FFF8F1', 'line' => '#DDCCBB'];
        Config::where('slug', 'company-events-header')->update(['img' => null]);
        Livewire::test(ListConfigs::class)->callAction('companyInformation', [
            'legal_name' => 'Custom Wedding Studio', 'pdf_palette' => $palette,
            'events_heading' => 'Your wedding journey',
            'events_header' => UploadedFile::fake()->image('appointments-header.png', 1200, 400),
        ])->assertHasNoActionErrors();
        $this->seed(CompanyProfileSeeder::class);
        $settings = app(CompanyProfile::class)->settings();
        $this->assertSame($palette, $settings['pdf_palette']);
        $this->assertSame('Your wedding journey', $settings['events_heading']);
        $this->assertNotSame('configs/events-header-watercolor.png', $settings['events_header']);
        $company = app(CompanyProfile::class)->forProject(new Project);
        $this->assertStringStartsWith('data:image/png;base64,', $company['events_header_data_uri']);
        foreach ($company['pdf_fonts'] as $font) {
            $this->assertFileExists($font);
        }
        $css = view('pdf.partials.company-program-styles', ['company' => $company])->render();
        $this->assertStringContainsString('#654321', $css);
        $this->assertStringContainsString('#FFF8F1', $css);
        $this->assertStringContainsString('PdfCinzel', $css);
        $this->assertStringContainsString('PdfScript', $css);
    }

    public function test_invalid_palette_values_cannot_be_injected_into_pdf_css(): void
    {
        Livewire::test(ListConfigs::class)->callAction('companyInformation', [
            'pdf_palette' => ['preset' => 'custom', 'primary' => 'red; background:url(https://example.test)'],
        ])->assertHasActionErrors(['pdf_palette.primary']);
        app(CompanyProfile::class)->save(['pdf_palette' => ['primary' => 'red; background:url(https://example.test)']]);
        $this->assertSame(CompanyProfile::PDF_PALETTES['olive']['primary'], app(CompanyProfile::class)->settings()['pdf_palette']['primary']);
    }

    public function test_branding_resolves_safe_local_logo_and_filters_unsafe_social_links(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('configs/test.png', UploadedFile::fake()->image('test.png')->get());
        app(CompanyProfile::class)->save(['legal_name' => 'Test brand', 'logo' => 'configs/test.png',
            'whatsapp' => '0039 353 4171643', 'contact_notes' => 'Write to [WHATSAPP].',
            'social_links' => [['label' => 'Unsafe', 'url' => 'javascript:alert(1)'], ['label' => 'Instagram', 'url' => 'https://instagram.com/example']]]);
        $company = app(CompanyProfile::class)->forProject(new Project);
        $this->assertStringStartsWith('data:image/png;base64,', $company['logo_data_uri']);
        $this->assertSame('https://wa.me/393534171643', $company['whatsapp_url']);
        $this->assertSame('Write to 0039 353 4171643.', $company['contact_notes']);
        $this->assertCount(1, $company['social_links']);
        Config::where('slug', 'company-logo')->update(['img' => '../private/secret.png']);
        $this->assertNull(app(CompanyProfile::class)->forProject(new Project)['logo_data_uri']);
    }

    public function test_both_event_pdf_downloads_use_company_settings_without_changing_event_content(): void
    {
        app(CompanyProfile::class)->save(['legal_name' => 'Configured company', 'email' => 'team@example.test',
            'whatsapp' => '0039 35354171643', 'contact_notes' => 'While in Italy, contact us at [WHATSAPP].']);
        $project = Project::create(['name' => 'Appointment program', 'last_name' => 'Client', 'event_start_date' => '2027-04-20']);
        $event = ProjectEvent::create(['project_id' => $project->id, 'title' => 'Tasting', 'description' => 'Bring your notes.',
            'starts_at' => '2027-04-20 10:00:00', 'ends_at' => '2027-04-20 12:00:00', 'program_html' => '<p>Tasting details.</p>']);
        $before = $event->fresh()->getAttributes();
        ProjectEvent::create(['project_id' => $project->id, 'title' => 'Venue visit',
            'starts_at' => '2027-04-21 10:00:00', 'ends_at' => '2027-04-21 12:00:00']);
        $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        Pdf::shouldReceive('loadView')->twice()->with(Mockery::on(fn ($view) => in_array($view, ['pdf.project-event-program', 'pdf.project-events-program'])),
            Mockery::on(function (array $data): bool {
                $this->assertSame('Configured company', $data['company']['legal_name']);
                $this->assertSame('team@example.test', $data['company']['email']);
                $this->assertStringContainsString('0039 35354171643', $data['company']['contact_notes']);

                return true;
            }))->andReturn($pdf);
        $pdf->shouldReceive('setPaper')->twice()->with('a4', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('download')->twice()->andReturn(response('branded-program'));
        foreach (['program.pdf', 'group-program.pdf'] as $type) {
            $this->get(route('admin.projects.calendar.events.'.$type, ['project' => $project, 'event' => $event]))->assertOk();
        }
        $this->assertSame($before, $event->fresh()->getAttributes());
    }

    public function test_customer_cannot_manage_company_settings(): void
    {
        $role = Role::firstOrCreate(['name' => Role::CUSTOMER]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->assertFalse(ConfigResource::canViewAny());
        $this->get(ConfigResource::getUrl('index'))->assertRedirect();
    }
}
