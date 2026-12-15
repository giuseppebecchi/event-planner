<?php

namespace Tests\Feature;

use App\Filament\Resources\LeadResource\Pages\ViewLeadBudgetComposition;
use App\Filament\Resources\ProjectResource\Pages\ViewProjectBudget;
use App\Models\Category;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\SideEventBudget;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class SideEventBudgetTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lead_compares_only_included_estimates_and_project_keeps_them_separate(): void
    {
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $category = Category::create(['label' => 'Budget vendor', 'label_it' => 'Fornitore preventivo']);
        $lead = Lead::create([
            'couple_name' => 'Budget example', 'last_name' => 'Client', 'budget_amount' => 30000,
            'welcome_event_included_in_budget' => true,
            'farewell_event_included_in_budget' => false,
            'budget_vendors' => [['category_id' => $category->id, 'label' => $category->label, 'amount' => 27000]],
            'budget_wedding_planner' => [['label' => 'Planning', 'amount' => 0]],
        ]);

        $page = Livewire::test(ViewLeadBudgetComposition::class, ['record' => $lead->id])
            ->set('data.welcome_event_estimate', '2000.00')
            ->set('data.farewell_event_estimate', '1000.00')
            ->call('save')->assertHasNoErrors();

        $totals = $page->instance()->getBudgetTotals();
        $this->assertSame(29000.0, $totals['included_total']);
        $this->assertSame(1000.0, $totals['outside_total']);
        $this->assertSame(30000.0, $totals['grand_total']);
        $this->assertSame(-1000.0, $totals['difference']);
        $this->assertSame('2000.00', $lead->fresh()->welcome_event_estimate);
        $this->assertSame('1000.00', $lead->fresh()->farewell_event_estimate);

        $project = Project::create(['lead_id' => $lead->id, 'name' => 'Budget handoff', 'last_name' => 'Client']);
        $project->initBudget();
        $this->assertTrue($project->welcome_event_included_in_budget);
        $this->assertFalse($project->farewell_event_included_in_budget);
        $this->assertSame('2000.00', $project->welcome_event_estimate);
        $this->assertSame('1000.00', $project->farewell_event_estimate);
        $this->assertSame('27000.00', $project->categoryBudgets()->where('category_id', $category->id)->sole()->initial_estimated_amount);
        $this->assertFalse($project->categoryBudgetSuppliers()->exists());

        Livewire::test(ViewProjectBudget::class, ['record' => $project->id])
            ->assertSeeInOrder(['Estimates from the lead', 'Welcome event', 'Included in budget', 'Farewell event', 'Outside budget']);

        $response = $this->get(route('admin.leads.budget.pdf', $lead))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_budget_estimates_can_be_cleared_and_cannot_be_negative(): void
    {
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $lead = Lead::create(['couple_name' => 'Optional estimates', 'last_name' => 'Client', 'welcome_event_estimate' => 2000]);

        Livewire::test(ViewLeadBudgetComposition::class, ['record' => $lead->id])
            ->set('data.welcome_event_estimate', '-20')
            ->call('save')->assertHasErrors(['data.welcome_event_estimate'])
            ->set('data.welcome_event_estimate', '')
            ->call('save')->assertHasNoErrors();

        $this->assertNull($lead->fresh()->welcome_event_estimate);
        $this->assertSame([], SideEventBudget::rows($lead->fresh()->getAttributes()));
        $this->assertSame([['label' => 'Welcome event', 'included' => true, 'amount' => null]], array_values(SideEventBudget::rows([
            'welcome_event_included_in_budget' => true,
        ])));
    }
}
