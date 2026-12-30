<?php

namespace Tests\Feature;

use App\Filament\Resources\LeadResource\Pages\ViewLeadProposal;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Filament\Navigation\NavigationManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class CollaboratorPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_menu_modules_control_links_and_routes_independently_of_project_sections(): void
    {
        $collaborator = $this->collaborator();
        $this->actingAs(User::factory()->create(['role_id' => Role::firstOrCreate(['name' => Role::SUPER_ADMIN])->id]));
        $project = Project::create(['name' => 'Permission test project', 'last_name' => 'Permission']);
        Livewire::test(EditUser::class, ['record' => $collaborator->id])->fillForm([
            'navigation_module_access' => 'selected',
            'allowed_navigation_modules' => ['lead-stats', 'commissions'],
            'project_module_access' => 'selected',
            'allowed_project_modules' => ['calendar'],
        ])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['lead-stats', 'commissions'], $collaborator->refresh()->allowed_navigation_modules);
        $this->assertSame(['calendar'], $collaborator->allowed_project_modules);

        $this->actingAs($collaborator);
        $dashboard = $this->get('/admin')->assertOk();
        $dashboard->assertSee('href="'.url('/admin/leads/stats').'"', false)
            ->assertSee('href="'.url('/admin/commissions').'"', false);
        foreach (['leads', 'projects', 'calendar', 'locations', 'suppliers', 'configs', 'templates'] as $page) {
            $dashboard->assertDontSee('href="'.url('/admin/'.$page).'"', false);
            $this->get('/admin/'.$page)->assertForbidden();
        }
        $this->get('/admin/leads/stats')->assertOk();
        $this->get('/admin/commissions')->assertOk();
        $this->get('/admin/projects/'.$project->id.'/calendar')->assertOk();
        $this->get('/admin/projects/'.$project->id.'/budget')->assertForbidden();

        $collaborator->update(['allowed_navigation_modules' => ['suppliers', 'config']]);
        $this->app->forgetInstance(NavigationManager::class);
        $this->get('/admin/locations')->assertOk()
            ->assertSee('href="'.url('/admin/suppliers').'"', false)
            ->assertSee('href="'.url('/admin/configs').'"', false);
        $this->get('/admin/leads/stats')->assertForbidden();
    }

    public function test_amounts_are_hidden_and_lead_delivery_can_be_disabled_independently(): void
    {
        $collaborator = $this->collaborator();
        $lead = Lead::create(['couple_name' => 'Permission test couple', 'budget_amount' => 93847.16]);
        $project = Project::create(['name' => 'Restricted amounts project', 'last_name' => 'Permission']);
        $this->actingAs($collaborator);
        $collaborator->update(['can_view_amounts' => false, 'can_send_lead_proposal' => false]);

        $this->assertArrayNotHasKey('budget_amount', $lead->toArray());
        $this->get('/admin/leads/'.$lead->id.'/edit')->assertOk()->assertDontSee('93847.16');
        $this->get('/admin/leads/'.$lead->id.'/budget-composition')->assertForbidden();
        $this->get('/admin/leads/stats')->assertOk()->assertDontSee('93.847');
        $this->get('/admin/projects/'.$project->id.'/payments.pdf')->assertForbidden();

        $collaborator->update(['can_view_amounts' => true]);
        $this->get('/admin/leads/'.$lead->id.'/proposal')->assertOk()->assertDontSee("mountAction('markProposalSent')", false);
        Livewire::test(ViewLeadProposal::class, ['record' => $lead->id])->assertActionHidden('markProposalSent');
        $this->get('/admin/leads/'.$lead->id.'/budget-composition')->assertOk()->assertDontSee('Download client budget PDF');
        $this->get('/admin/leads/'.$lead->id.'/proposal.pdf')->assertForbidden();
        $this->get('/admin/leads/'.$lead->id.'/budget.pdf')->assertForbidden();
        $this->assertNull($lead->refresh()->proposal_sent_at);
    }

    private function collaborator(): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['name' => Role::COLLABORATOR])->id]);
    }
}
