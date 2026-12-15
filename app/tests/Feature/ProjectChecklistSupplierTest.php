<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectResource\Pages\ManageProjectConfirmedSupplier;
use App\Filament\Resources\ProjectResource\Pages\ViewProjectChecklist;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CategoryBudgetSupplier;
use App\Models\Checklist;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectChecklistSupplierTest extends TestCase
{
    use DatabaseTransactions;

    public function test_checklist_uses_only_confirmed_suppliers_for_new_assignments(): void
    {
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $project = Project::create(['name' => 'Wedding checklist options', 'last_name' => 'Client']);
        $category = Category::create(['label' => 'Checklist vendor', 'label_it' => 'Fornitore checklist']);
        $budget = CategoryBudget::create(['project_id' => $project->id, 'category_id' => $category->id]);
        foreach (['confirmed', 'requested', 'received'] as $status) {
            $supplier = Supplier::create(['name' => 'Checklist vendor '.$status, 'category_id' => $category->id]);
            $budget->supplierProposals()->create([
                'supplier_id' => $supplier->id,
                'proposal_status' => $status,
            ]);
            $suppliers[$status] = $supplier;
        }

        $checklist = Checklist::create(['title' => 'Client checklist vendor test', 'options' => []]);
        $task = $project->projectChecklistOptions()->create([
            'checkbox_id' => $checklist->id, 'order' => 1, 'title' => 'Send final menu', 'assigned_to' => 'client', 'enabled' => true,
        ]);
        $options = [$suppliers[CategoryBudgetSupplier::STATUS_CONFIRMED]->id => $suppliers[CategoryBudgetSupplier::STATUS_CONFIRMED]->name];

        $page = Livewire::test(ViewProjectChecklist::class, ['record' => $project->id])
            ->set('expandedChecklistItemId', $task->id)
            ->assertSee($suppliers['confirmed']->name)
            ->assertDontSee($suppliers['requested']->name)
            ->assertDontSee($suppliers['received']->name);
        $this->assertSame($options, $page->instance()->getSupplierOptions());
        $page->set("checklistForms.{$task->id}.supplier_id", $suppliers['requested']->id)->assertHasErrors(['supplier_id']);
        $this->assertNull($task->fresh()->supplier_id);
        $page->set("checklistForms.{$task->id}.supplier_id", $suppliers['confirmed']->id)->assertHasNoErrors();
        $this->assertSame($suppliers['confirmed']->id, $task->fresh()->supplier_id);

        $supplierPage = Livewire::test(ManageProjectConfirmedSupplier::class, ['record' => $project->id, 'categoryBudget' => $budget->id]);
        $this->assertSame($options, $supplierPage->instance()->getSupplierOptions());

        $task->update(['supplier_id' => $suppliers['requested']->id]);
        Livewire::test(ViewProjectChecklist::class, ['record' => $project->id])
            ->set("checklistForms.{$task->id}.title", 'Send updated menu')
            ->assertHasNoErrors();
        $this->assertSame($suppliers['requested']->id, $task->fresh()->supplier_id);
    }
}
