<?php

namespace App\Filament\Resources\ProjectResource\Pages\Concerns;

use App\Models\Checklist;
use App\Support\ChecklistTiming;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

trait InteractsWithChecklistDrafts
{
    #[Locked]
    public ?string $newChecklistSection = null;

    #[Locked]
    public ?string $newChecklistAssignee = null;

    public array $newChecklistForm = [];

    protected function openChecklistDraft(string $section, string $assignee, ?int $supplierId): void
    {
        if ($this->newChecklistSection !== null) {
            return;
        }

        $this->newChecklistSection = $section;
        $this->newChecklistAssignee = $assignee;
        $this->newChecklistForm = [
            'title' => '',
            'details' => '',
            'supplier_id' => $supplierId,
            'to_be_filled' => false,
            'insert_into_recap' => false,
            'due_date_mode' => 'exact',
            'exact_due_date' => '',
            'anticipation_value' => '',
            'anticipation_unit' => 'weeks',
            'anticipation_direction' => 'before',
        ];
    }

    public function cancelNewChecklistItem(): void
    {
        $this->newChecklistSection = null;
        $this->newChecklistAssignee = null;
        $this->newChecklistForm = [];
        $this->resetValidation('newChecklistForm.*');
    }

    public function saveNewChecklistItem(): void
    {
        abort_if(auth()->user()?->isCustomer(), 403);

        if ($this->newChecklistAssignee === null) {
            return;
        }

        $data = $this->validate([
            'newChecklistForm.title' => ['required', 'string'],
            'newChecklistForm.details' => ['nullable', 'string'],
            'newChecklistForm.supplier_id' => ['nullable', 'integer', Rule::in(array_keys($this->getSupplierOptions()))],
            'newChecklistForm.to_be_filled' => ['boolean'],
            'newChecklistForm.insert_into_recap' => ['boolean'],
            'newChecklistForm.due_date_mode' => ['required', Rule::in(['exact', 'relative'])],
            'newChecklistForm.exact_due_date' => ['exclude_unless:newChecklistForm.due_date_mode,exact', 'nullable', 'date_format:Y-m-d'],
            'newChecklistForm.anticipation_value' => ['exclude_unless:newChecklistForm.due_date_mode,relative', 'required', 'integer', 'min:1'],
            'newChecklistForm.anticipation_unit' => ['exclude_unless:newChecklistForm.due_date_mode,relative', 'required', Rule::in(['days', 'weeks', 'months'])],
            'newChecklistForm.anticipation_direction' => ['exclude_unless:newChecklistForm.due_date_mode,relative', 'required', Rule::in(['before', 'after'])],
        ], attributes: ['newChecklistForm.title' => 'task description'])['newChecklistForm'];

        $item = DB::transaction(function () use ($data) {
            $project = $this->getRecord()->newQuery()->lockForUpdate()->findOrFail($this->getRecord()->getKey());
            $checklist = Checklist::query()->firstOrCreate(['title' => 'Custom checklist'], ['category_id' => null, 'options' => []]);
            $nextOrder = (int) $project->projectChecklistOptions()->where('checkbox_id', $checklist->id)->max('order') + 1;

            return $project->projectChecklistOptions()->create([
                'checkbox_id' => $checklist->id,
                'category_budget_id' => $this->newChecklistBudgetId(),
                'order' => $nextOrder,
                'title' => trim($data['title']),
                'details' => filled($data['details'] ?? null) ? trim($data['details']) : null,
                'supplier_id' => filled($data['supplier_id'] ?? null) ? (int) $data['supplier_id'] : null,
                'to_be_filled' => $data['to_be_filled'],
                'insert_into_recap' => $data['insert_into_recap'],
                'assigned_to' => $this->newChecklistAssignee,
                'enabled' => true,
                'default' => false,
                'completed' => false,
                ...$this->checklistScheduleAttributes($data),
            ]);
        }, attempts: 3);

        $this->cancelNewChecklistItem();
        $this->reloadChecklistState();
        $this->expandedChecklistItemId = null;
        $this->pinnedChecklistItemId = $item->id;
    }

    protected function newChecklistBudgetId(): ?int
    {
        return null;
    }

    protected function checklistScheduleAttributes(array $data): array
    {
        if (($data['due_date_mode'] ?? 'relative') === 'exact') {
            return [
                'anticipation' => null,
                'due_date' => filled($data['exact_due_date'] ?? null) ? Carbon::parse($data['exact_due_date'])->startOfDay() : null,
            ];
        }

        $timing = ChecklistTiming::fromForm($data);

        return ['anticipation' => $timing, 'due_date' => $this->getRecord()->checklistDueDate($timing)];
    }
}
