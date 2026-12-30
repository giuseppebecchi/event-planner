<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EditProfile;
use App\Filament\Resources\LeadResource;
use App\Filament\Resources\LeadResource\Pages\ViewLeadContract;
use App\Filament\Resources\LeadResource\Pages\ViewLeadProposal;
use App\Filament\Resources\ProjectResource;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProposalTemplate;
use App\Models\Role;
use App\Models\User;
use App\Notifications\CustomerCredentialsNotification;
use App\Notifications\LeadContractNotification;
use App\Notifications\LeadQuestionnaireRequestNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class LanguagePreferencesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_profile_language_changes_the_panel_and_is_independent_of_the_couples_language(): void
    {
        Storage::fake('public');
        $company = Organization::create(['name' => 'Studio dashboard', 'slug' => 'studio-dashboard']);
        $admin = $this->staff(Role::SUPER_ADMIN, $company);
        $lead = new Lead(['couple_name' => 'English couple', 'status' => 'under_review']);
        $lead->organization()->associate($company);
        $lead->save();
        $project = new Project(['name' => 'English event', 'last_name' => 'Example']);
        $project->organization()->associate($company);
        $project->save();
        $this->assertSame('en', $lead->fresh()->preferred_language);

        Livewire::test(EditProfile::class)
            ->fillForm(['interface_locale' => 'it'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('it', $admin->refresh()->interface_locale);

        $this->get(route('filament.admin.resources.organizations.index'))->assertOk()
            ->assertSee('lang="it"', false)->assertSee('Aziende')->assertSee('Abbonamenti')->assertSee('Cambia azienda');
        $this->get(Dashboard::getUrl(panel: 'admin'))->assertOk()
            ->assertSee('Centro operativo')
            ->assertSee('Richieste prioritarie')
            ->assertSee('In valutazione')
            ->assertSee('1 richiesta da seguire')
            ->assertDontSee('Hot leads')
            ->assertDontSee('Deadline filters');
        $this->get(route('filament.admin.pages.leads.stats'))->assertOk()
            ->assertSee('Andamento mensile delle richieste')->assertDontSee('Monthly lead trend');
        $this->get(LeadResource::getUrl('form-data', ['record' => $lead], panel: 'admin'))->assertOk()
            ->assertSee('Come vi chiamate?')->assertSee('Nessuna risposta')->assertDontSee('What are your names?');
        $this->get(ProjectResource::getUrl('view', ['record' => $project], panel: 'admin'))->assertOk()
            ->assertSee('Giorni rimanenti')->assertSee('Scadenze calcolate')->assertDontSee('Days to go');
        $this->get(ProjectResource::getUrl('website', ['record' => $project], panel: 'admin'))->assertOk()
            ->assertSee('Frase di apertura')->assertDontSee('Hero phrase');
        $this->get(ProjectResource::getUrl('calendar', ['record' => $project], panel: 'admin'))->assertOk()
            ->assertSee('>Lun</div>', false)->assertDontSee('>Mon</div>', false);
        $this->get(route('public.lead-form.show', $lead->public_form_hash))->assertOk()
            ->assertSee('lang="en"', false)->assertSee('What are your names?');
    }

    public function test_italian_lead_uses_localized_templates_and_passes_its_language_to_the_project(): void
    {
        Storage::fake('public');
        $organization = Organization::create(['name' => 'Studio lingue', 'slug' => 'studio-lingue']);
        $this->staff(Role::SUPER_ADMIN, $organization);
        $lead = new Lead([
            'couple_name' => 'Anna e Marco', 'last_name' => 'Rossi', 'email' => 'coppia@example.test',
            'wedding_date' => '2027-09-18', 'preferred_language' => 'it',
        ]);
        $lead->organization()->associate($organization);
        $lead->save();

        $this->get(route('public.lead-form.show', $lead->public_form_hash))->assertOk()
            ->assertSee('lang="it"', false)->assertSee('Come vi chiamate?')
            ->assertSee('Simbolica')->assertSee('value="Symbolic"', false);
        $mail = (new LeadQuestionnaireRequestNotification($lead))->toMail(new \stdClass);
        $this->assertSame('Il vostro questionario di matrimonio', $mail->subject);

        $template = ProposalTemplate::where('organization_id', $organization->id)->where('slug', 'tuscany')
            ->where('language', 'it')->firstOrFail();
        Livewire::test(ViewLeadProposal::class, ['record' => $lead->id])
            ->callAction('generatePhase', data: ['template_id' => $template->id])
            ->assertHasNoActionErrors();
        $this->get(route('admin.leads.proposal.preview', $lead))->assertOk()
            ->assertSee('lang="it"', false)->assertSee('18 settembre 2027');

        Livewire::test(ViewLeadContract::class, ['record' => $lead->id])
            ->callAction('generatePhase')->assertHasNoActionErrors();
        $this->assertSame('it', $lead->refresh()->contract_language);
        $this->assertStringContainsString('Dettagli del matrimonio', $lead->contract_content);
        $this->assertSame('Il vostro contratto di wedding planning', (new LeadContractNotification($lead))->toMail(new \stdClass)->subject);

        $project = Project::create(['lead_id' => $lead->id, 'name' => 'Matrimonio di Anna e Marco', 'last_name' => 'Rossi']);
        $this->assertSame('it', $project->refresh()->preferred_language);
        $this->assertSame('Il vostro accesso al portale è pronto!', (new CustomerCredentialsNotification($project, 'coppia@example.test', 'test'))->toMail(new \stdClass)->subject);
        $this->get(route('public.project-website.show', $project->alias))->assertOk()->assertSee('lang="it"', false);
    }

    public function test_a_sent_proposal_keeps_its_document_language_after_the_couples_preference_changes(): void
    {
        $this->staff(Role::ADMIN);
        $lead = Lead::create([
            'couple_name' => 'Existing couple', 'proposal_sent_at' => now(),
            'proposal_content' => '<p>Original proposal</p>',
        ]);
        $lead->update(['preferred_language' => 'it']);

        $this->assertSame('it', $lead->materialLanguage()->value);
        $this->assertSame('en', $lead->proposalLanguage()->value);
        $this->assertSame('<p>Original proposal</p>', $lead->refresh()->proposal_content);
    }

    private function staff(string $roleName, ?Organization $organization = null): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->make(['role_id' => $role->id]);
        $user->organization()->associate($organization ?? Organization::firstWorkspace());
        $user->save();
        $this->actingAs($user);

        return $user;
    }
}
