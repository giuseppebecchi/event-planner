<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectResource\Pages\ViewProjectChecklist;
use App\Models\Checklist;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ChecklistTimingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_after_wedding_migration_repairs_generated_dates_and_preserves_manual_dates_and_completion(): void
    {
        $checklist = Checklist::updateOrCreate(['title' => 'After the Wedding'], ['options' => [
            ['order' => 1, 'title' => 'Thank guests', 'default' => true, 'anticipation' => '2 weeks'],
            ['order' => 2, 'title' => 'Return equipment', 'default' => true, 'anticipation' => '3 days'],
        ]]);
        $project = $this->project();
        $automatic = $project->projectChecklistOptions()->where('checkbox_id', $checklist->id)->where('order', 1)->sole();
        $automatic->update(['completed' => true, 'completed_at' => '2028-04-04 10:00:00', 'response' => 'Already done']);
        $manual = $project->projectChecklistOptions()->where('checkbox_id', $checklist->id)->where('order', 2)->sole();
        $manual->update(['anticipation' => null, 'due_date' => '2028-05-30']);
        $this->assertSame('2028-04-24', $automatic->due_date->toDateString());

        (require database_path('migrations/2026_12_15_130000_fix_after_wedding_checklist_due_dates.php'))->up();

        $this->assertSame('2 weeks after', $checklist->fresh()->options[0]['anticipation']);
        $this->assertSame('2028-06-03', $automatic->fresh()->due_date->toDateString());
        $this->assertTrue($automatic->fresh()->completed);
        $this->assertSame('2028-04-04 10:00:00', $automatic->fresh()->completed_at->toDateTimeString());
        $this->assertSame('Already done', $automatic->fresh()->response);
        $this->assertSame('2028-05-30', $manual->fresh()->due_date->toDateString());

        $project->update(['event_end_date' => '2028-05-22']);
        $project->syncChecklistOptionsFromTemplates();
        $this->assertSame('2028-06-05', $automatic->fresh()->due_date->toDateString());
        $this->assertSame('2028-05-30', $manual->fresh()->due_date->toDateString());

        $newProject = $this->project();
        $due = $newProject->projectChecklistOptions()->where('checkbox_id', $checklist->id)->where('order', 2)->sole()->due_date;
        $this->assertSame('2028-05-23', $due->toDateString());
    }

    public function test_project_checklist_editor_switches_when_a_relative_date_is_due(): void
    {
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $group = Checklist::create(['title' => 'QA relative deadlines', 'options' => [
            ['order' => 1, 'title' => 'Follow up', 'default' => true, 'assigned_to' => 'admin', 'anticipation' => '1 day'],
        ]]);
        $project = $this->project();
        $item = $project->projectChecklistOptions()->where('checkbox_id', $group->id)->sole();
        $this->assertSame('2028-05-07', $item->due_date->toDateString());

        Livewire::test(ViewProjectChecklist::class, ['record' => $project->id])
            ->assertSet("checklistForms.{$item->id}.anticipation_direction", 'before')
            ->set("checklistForms.{$item->id}.anticipation_direction", 'after')
            ->assertHasNoErrors();

        $this->assertSame('1 day after', $item->fresh()->anticipation);
        $this->assertSame('2028-05-21', $item->fresh()->due_date->toDateString());
    }

    private function project(): Project
    {
        return Project::create([
            'name' => 'QA checklist schedule', 'last_name' => 'Client', 'event_date' => '2028-05-08',
            'event_start_date' => '2028-05-07', 'event_end_date' => '2028-05-20',
        ]);
    }
}
