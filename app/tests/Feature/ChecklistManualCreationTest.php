<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectResource\Pages\ManageProjectConfirmedSupplier;
use App\Filament\Resources\ProjectResource\Pages\ViewProjectChecklist;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CategoryBudgetSupplier;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChecklistManualCreationTest extends TestCase
{
    use DatabaseTransactions;

    public static function checklistPages(): array
    {
        return ['project checklist' => [false], 'supplier checklist' => [true]];
    }

    #[DataProvider('checklistPages')]
    public function test_new_tasks_persist_only_on_save_and_existing_tasks_keep_autosave(bool $supplierWorkspace): void
    {
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $project = Project::create([
            'name' => 'Checklist creation test', 'last_name' => 'Client', 'event_date' => '2028-05-08', 'event_end_date' => '2028-05-10',
        ]);
        $arguments = ['record' => $project->id];
        $supplierId = null;
        if ($supplierWorkspace) {
            $category = Category::create(['label' => 'Task vendor', 'label_it' => 'Fornitore attività']);
            $supplierId = Supplier::create(['name' => 'Task vendor', 'category_id' => $category->id])->id;
            $budget = CategoryBudget::create(['project_id' => $project->id, 'category_id' => $category->id]);
            $budget->supplierProposals()->create(['supplier_id' => $supplierId, 'proposal_status' => CategoryBudgetSupplier::STATUS_CONFIRMED]);
            $arguments['categoryBudget'] = $budget->id;
        }

        $page = Livewire::test($supplierWorkspace ? ManageProjectConfirmedSupplier::class : ViewProjectChecklist::class, $arguments);
        if ($supplierWorkspace) {
            $page->call('setActiveWorkspaceTab', 'checklist');
        }
        $count = $project->projectChecklistOptions()->count();
        $page->call('addChecklistItem', 'client')
            ->assertSeeHtml('wire:submit="saveNewChecklistItem"')
            ->call('saveNewChecklistItem')->assertHasErrors(['newChecklistForm.title']);
        $this->assertSame($count, $project->projectChecklistOptions()->count());

        $page->set('newChecklistForm.title', 'Abandoned task')->call('cancelNewChecklistItem');
        $this->assertSame($count, $project->projectChecklistOptions()->count());
        $this->assertFalse($project->projectChecklistOptions()->where('title', 'Abandoned task')->exists());

        $page->call('addChecklistItem', 'client')
            ->set('newChecklistForm.title', 'Share the menu')
            ->set('newChecklistForm.details', 'Ask the couple to confirm')
            ->set('newChecklistForm.due_date_mode', 'relative')
            ->set('newChecklistForm.anticipation_value', '2')
            ->set('newChecklistForm.anticipation_unit', 'days')
            ->set('newChecklistForm.anticipation_direction', 'after');
        $this->assertSame($count, $project->projectChecklistOptions()->count());

        $page->call('saveNewChecklistItem')->assertHasNoErrors();
        $item = $project->projectChecklistOptions()->where('title', 'Share the menu')->sole();
        $this->assertSame('Ask the couple to confirm', $item->details);
        $this->assertSame('client', $item->assigned_to);
        $this->assertSame($supplierId, $item->supplier_id);
        $this->assertSame($arguments['categoryBudget'] ?? null, $item->category_budget_id);
        $this->assertSame('2028-05-12', $item->due_date->toDateString());

        $page->call('expandChecklistItem', $item->id)
            ->assertSeeHtml('saveChecklistItem('.$item->id.', true)')
            ->set("checklistForms.{$item->id}.title", 'Share the final menu');
        $this->assertSame('Share the final menu', $item->fresh()->title);

        $page->call('saveChecklistItem', $item->id, true)->assertHasNoErrors()->assertSet('expandedChecklistItemId', null);
        $this->assertSame('2028-05-12', $item->fresh()->due_date->toDateString());
        $this->assertSame($count + 1, $project->projectChecklistOptions()->count());
    }
}
