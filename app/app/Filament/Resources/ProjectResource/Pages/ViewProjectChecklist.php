<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\Concerns\InteractsWithChecklistDrafts;
use App\Filament\Resources\ProjectResource\Pages\Concerns\InteractsWithProjectDateEditor;
use App\Models\Project;
use App\Models\ProjectChecklistOption;
use App\Support\ChecklistTiming;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class ViewProjectChecklist extends Page
{
    use InteractsWithRecord;
    use InteractsWithChecklistDrafts;
    use InteractsWithProjectDateEditor;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.resources.project-resource.pages.view-project-checklist';

    protected static ?string $breadcrumb = 'Checklist';

    protected Width|string|null $maxContentWidth = Width::Full;

    public array $checklistForms = [];
    public bool $hideCompleted = false;
    public ?int $expandedChecklistItemId = null;
    public ?int $confirmDeleteChecklistItemId = null;
    public ?int $pinnedChecklistItemId = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        if ($this->getRecord()->projectChecklistOptions()->doesntExist()) {
            $this->getRecord()->syncChecklistOptionsFromTemplates();
            $this->getRecord()->refresh();
        }

        $this->loadChecklistForms();
    }

    public function getTitle(): string|Htmlable
    {
        return (string) $this->getRecordTitle();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function editChecklistResponseAction(): Action
    {
        return Action::make('editChecklistResponse')
            ->label(__('Edit response'))
            ->modalHeading(__('Checklist response'))
            ->modalDescription(__('Write the compiled response for this task. This content can include formatting.'))
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel(__('Save response'))
            ->modalCancelActionLabel(__('Cancel'))
            ->fillForm(function (array $arguments): array {
                $item = $this->findChecklistItem((int) ($arguments['item'] ?? 0));

                return [
                    'response' => $item->response ?? '',
                ];
            })
            ->form([
                RichEditor::make('response')
                    ->label(__('Response'))
                    ->hiddenLabel()
                    ->toolbarButtons([
                        'bold',
                        'italic',
                        'underline',
                        'strike',
                        'h2',
                        'h3',
                        'bulletList',
                        'orderedList',
                        'blockquote',
                        'link',
                        'undo',
                        'redo',
                    ])
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, array $arguments): void {
                $item = $this->findChecklistItem((int) ($arguments['item'] ?? 0));

                if (! $item->to_be_filled) {
                    return;
                }

                $item->forceFill([
                    'response' => $this->normalizeHtmlResponse($data['response'] ?? null),
                ])->save();

                $this->syncChecklistForm($item->fresh());

                Notification::make()
                    ->title(__('Response saved'))
                    ->success()
                    ->send();
            });
    }

    public function getChecklistSummary(): array
    {
        $items = $this->getManagedChecklistItems();
        $today = now()->startOfDay();
        $dueSoonLimit = now()->addDays(30)->startOfDay();

        return [
            'sections' => $this->getChecklistSections()->count(),
            'total' => $items->count(),
            'completed' => $items->where('completed', true)->count(),
            'open' => $items->where('completed', false)->count(),
            'due_soon' => $items
                ->where('completed', false)
                ->filter(fn (ProjectChecklistOption $item): bool => $item->due_date !== null && $item->due_date->between($today, $dueSoonLimit))
                ->count(),
        ];
    }

    public function getChecklistSections(): Collection
    {
        $items = $this->getManagedChecklistItems();
        $record = $this->getRecord();
        $clientLabel = $record->coupleNames();

        $sections = collect([
            [
                'key' => 'admin',
                'title' => 'ME',
                'subtitle' => 'planner',
                'avatar' => 'WP',
                'items' => $items->where('assigned_to', 'admin')->values(),
            ],
            [
                'key' => 'client',
                'title' => $clientLabel !== '' ? mb_strtoupper($clientLabel) : 'CLIENT',
                'subtitle' => 'client',
                'avatar' => $this->getClientInitials($record),
                'items' => $items->where('assigned_to', 'client')->values(),
            ],
        ]);

        $supplierSections = $items
            ->where('assigned_to', 'supplier')
            ->groupBy(fn (ProjectChecklistOption $item): string => $item->supplier_id ? 'supplier-' . $item->supplier_id : 'supplier-unassigned')
            ->map(function (Collection $supplierItems, string $key): array {
                /** @var ProjectChecklistOption $first */
                $first = $supplierItems->first();
                $supplier = $first->supplier;
                $title = $supplier?->name ? mb_strtoupper($supplier->name) : 'SUPPLIER TO ASSIGN';
                $defaultSubtitle = $supplier?->category?->label_it ?? ($supplier?->category?->label ?? 'supplier');
                $subtitle = $first->categoryBudget?->displayLabel($defaultSubtitle) ?? $defaultSubtitle;

                return [
                    'key' => $key,
                    'title' => $title,
                    'subtitle' => $subtitle,
                    'avatar' => $this->getInitials($supplier?->name ?? 'Supplier'),
                    'items' => $supplierItems->values(),
                ];
            })
            ->sortBy(fn (array $section): string => mb_strtolower($section['title']))
            ->values();

        if (auth()->user()?->isCustomer()) {
            $sections = $sections
                ->reject(fn (array $section): bool => $section['key'] === 'admin')
                ->values();
        }

        return $sections
            ->concat($supplierSections)
            ->map(function (array $section): array {
                /** @var Collection<int, ProjectChecklistOption> $sectionItems */
                $sectionItems = $section['items'];
                $visibleItems = $this->hideCompleted
                    ? $sectionItems->where('completed', false)->values()
                    : $sectionItems->values();

                return [
                    ...$section,
                    'items' => $visibleItems->sortBy(fn (ProjectChecklistOption $item): string => sprintf(
                        '%d-%s-%05d',
                        $this->pinnedChecklistItemId === $item->id ? 0 : 1,
                        $item->due_date?->format('Ymd') ?? '99999999',
                        $item->order,
                    ))->values(),
                    'count' => $visibleItems->count(),
                    'total_count' => $sectionItems->count(),
                ];
            });
    }

    public function saveChecklistItem(int $itemId, bool $finishEditing = false): void
    {
        if (auth()->user()?->isCustomer()) {
            abort(403);
        }

        $item = $this->findChecklistItem($itemId);
        $data = $this->checklistForms[$itemId] ?? [];

        validator($data, [
            'title' => ['nullable', 'string'],
            'details' => ['nullable', 'string'],
            'to_be_filled' => ['nullable', 'boolean'],
            'insert_into_recap' => ['nullable', 'boolean'],
            'supplier_id' => ['nullable', 'integer', Rule::in([...array_keys($this->getSupplierOptions()), $item->supplier_id])],
        ])->validate();

        $item->forceFill([
            'title' => trim((string) ($data['title'] ?? '')),
            'details' => filled($data['details'] ?? null) ? trim((string) $data['details']) : null,
            'to_be_filled' => (bool) ($data['to_be_filled'] ?? false),
            'insert_into_recap' => (bool) ($data['insert_into_recap'] ?? false),
            'supplier_id' => filled($data['supplier_id'] ?? null) ? (int) $data['supplier_id'] : null,
            ...($finishEditing ? $this->checklistScheduleAttributes($data) : []),
        ])->save();

        $this->syncChecklistForm($item->fresh());

        if ($finishEditing) {
            $this->expandedChecklistItemId = null;
            if ($this->pinnedChecklistItemId === $itemId) {
                $this->pinnedChecklistItemId = null;
            }
        }
    }

    public function updatedChecklistForms(mixed $value, string $name): void
    {
        if (! preg_match('/^(\d+)\.(title|details|to_be_filled|insert_into_recap|supplier_id|response|anticipation_value|anticipation_unit|anticipation_direction|exact_due_date)$/', $name, $matches)) {
            return;
        }

        if ($matches[2] === 'response') {
            $this->saveChecklistResponse((int) $matches[1]);

            return;
        }

        if (auth()->user()?->isCustomer()) {
            return;
        }

        if (in_array($matches[2], ['title', 'details', 'to_be_filled', 'insert_into_recap', 'supplier_id'], true)) {
            $this->saveChecklistItem((int) $matches[1]);

            return;
        }

        $this->saveChecklistSchedule((int) $matches[1]);
    }

    public function saveChecklistResponse(int $itemId): void
    {
        $item = $this->findChecklistItem($itemId);
        $data = $this->checklistForms[$itemId] ?? [];

        validator($data, [
            'response' => ['nullable', 'string'],
        ])->validate();

        $item->forceFill([
            'response' => $this->normalizeHtmlResponse($data['response'] ?? null),
        ])->save();

        $this->syncChecklistForm($item->fresh());
    }

    public function toggleChecklistCompleted(int $itemId, bool $completed): void
    {
        $item = $this->findChecklistItem($itemId);
        $data = $this->checklistForms[$itemId] ?? [];
        $response = filled($data['response'] ?? null)
            ? $this->normalizeHtmlResponse($data['response'])
            : null;

        if ($completed && $item->to_be_filled && blank($response)) {
            Notification::make()
                ->title(__('A response is required before completing this task'))
                ->warning()
                ->send();

            $this->syncChecklistForm($item->fresh());

            return;
        }

        $item->forceFill([
            'response' => $item->to_be_filled ? $response : $item->response,
            'completed' => $completed,
            'completed_at' => $completed ? now() : null,
        ])->save();

        $this->syncChecklistForm($item->fresh());
    }

    public function addChecklistItem(string $assignedTo, ?int $supplierId = null): void
    {
        abort_if(auth()->user()?->isCustomer(), 403);

        $assignedTo = ProjectChecklistOption::normalizeAssignedTo($assignedTo);
        $section = $assignedTo === 'supplier' ? 'supplier-'.($supplierId ?? 'unassigned') : $assignedTo;
        $supplierId = $assignedTo === 'supplier' && isset($this->getSupplierOptions()[$supplierId]) ? $supplierId : null;

        $this->openChecklistDraft($section, $assignedTo, $supplierId);
    }

    public function saveChecklistSchedule(int $itemId): void
    {
        if (auth()->user()?->isCustomer()) {
            abort(403);
        }

        $item = $this->findChecklistItem($itemId);
        $data = $this->checklistForms[$itemId] ?? [];
        $schedule = $this->checklistScheduleAttributes($data);

        if (($data['due_date_mode'] ?? 'relative') === 'relative' && $schedule['anticipation'] === null && $item->anticipation === null) {
            return;
        }

        $item->forceFill($schedule)->save();
        $this->syncChecklistForm($item->fresh());
    }

    public function promptDeleteChecklistItem(int $itemId): void
    {
        if (auth()->user()?->isCustomer()) {
            abort(403);
        }

        $item = $this->findChecklistItem($itemId);

        $this->confirmDeleteChecklistItemId = $item->id;
    }

    public function cancelDeleteChecklistItem(): void
    {
        $this->confirmDeleteChecklistItemId = null;
    }

    public function confirmDeleteChecklistItem(): void
    {
        if (! $this->confirmDeleteChecklistItemId) {
            return;
        }

        $this->deleteChecklistItem($this->confirmDeleteChecklistItemId);
    }

    public function deleteChecklistItem(int $itemId): void
    {
        if (auth()->user()?->isCustomer()) {
            abort(403);
        }

        $item = $this->findChecklistItem($itemId);

        unset($this->checklistForms[$itemId]);
        $item->delete();

        if ($this->expandedChecklistItemId === $itemId) {
            $this->expandedChecklistItemId = null;
        }

        $this->confirmDeleteChecklistItemId = null;
        $this->reloadChecklistState();

        Notification::make()
            ->title(__('Task deleted'))
            ->success()
            ->send();
    }

    public function expandChecklistItem(int $itemId): void
    {
        $this->expandedChecklistItemId = $itemId;
    }

    public function collapseChecklistItem(): void
    {
        if ($this->expandedChecklistItemId && ! auth()->user()?->isCustomer()) {
            $this->saveChecklistSchedule($this->expandedChecklistItemId);
        }

        if ($this->pinnedChecklistItemId === $this->expandedChecklistItemId) {
            $this->pinnedChecklistItemId = null;
        }

        $this->expandedChecklistItemId = null;
    }

    protected function getManagedChecklistItems(): Collection
    {
        return $this->getRecord()
            ->loadMissing([
                'projectChecklistOptions.checklist.category',
                'projectChecklistOptions.supplier.category',
                'projectChecklistOptions.categoryBudget.category',
            ])
            ->projectChecklistOptions
            ->where('enabled', true)
            ->values();
    }

    public function getSupplierOptions(): array
    {
        return $this->getRecord()->confirmedSupplierOptions();
    }

    protected function findChecklistItem(int $itemId): ProjectChecklistOption
    {
        /** @var ProjectChecklistOption $item */
        $item = $this->getRecord()
            ->projectChecklistOptions()
            ->with(['checklist', 'supplier.category'])
            ->findOrFail($itemId);

        return $item;
    }

    protected function reloadChecklistState(): void
    {
        $this->getRecord()->unsetRelation('projectChecklistOptions');
        $this->getRecord()->refresh();
        $this->loadChecklistForms();
    }

    protected function loadChecklistForms(): void
    {
        $this->checklistForms = $this->getRecord()
            ->projectChecklistOptions()
            ->get()
            ->mapWithKeys(fn (ProjectChecklistOption $item): array => [$item->id => $this->makeChecklistFormState($item)])
            ->all();
    }

    protected function syncChecklistForm(ProjectChecklistOption $item): void
    {
        $this->checklistForms[$item->id] = $this->makeChecklistFormState($item);

        $this->getRecord()->unsetRelation('projectChecklistOptions');
    }

    protected function makeChecklistFormState(ProjectChecklistOption $item): array
    {
        [$anticipationValue, $anticipationUnit, $anticipationDirection] = ChecklistTiming::parse($item->anticipation) ?? ['', 'weeks', 'before'];

        return [
            'title' => $item->title ?? '',
            'details' => $item->details ?? '',
            'response' => $item->response ?? '',
            'supplier_id' => $item->supplier_id ?? '',
            'completed' => (bool) $item->completed,
            'to_be_filled' => (bool) $item->to_be_filled,
            'insert_into_recap' => (bool) $item->insert_into_recap,
            'due_date_mode' => $item->anticipation ? 'relative' : 'exact',
            'anticipation_value' => $anticipationValue,
            'anticipation_unit' => $anticipationUnit,
            'anticipation_direction' => $anticipationDirection,
            'exact_due_date' => $item->due_date?->format('Y-m-d') ?? '',
        ];
    }

    protected function normalizeHtmlResponse(mixed $value): ?string
    {
        $html = trim((string) ($value ?? ''));

        return trim(strip_tags($html)) !== '' ? $html : null;
    }

    protected function getInitials(string $label): string
    {
        $parts = collect(preg_split('/\s+/', trim($label)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)));

        return $parts->implode('') ?: 'GB';
    }

    protected function getClientInitials(Project $project): string
    {
        $initials = collect([$project->mainContactName(), $project->secondaryContactName()])
            ->filter(fn ($name): bool => filled($name))
            ->map(fn (string $name): string => mb_strtoupper(mb_substr(trim($name), 0, 1)))
            ->values();

        if ($initials->count() >= 2) {
            return $initials->take(2)->implode('&');
        }

        return $initials->first() ?: 'C';
    }
}
