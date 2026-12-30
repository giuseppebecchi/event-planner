<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\Concerns\InteractsWithProjectDateEditor;
use App\Models\CategoryBudget;
use App\Models\CategoryBudgetSupplier;
use App\Models\ProjectChecklistOption;
use App\Support\Language;
use App\Support\RichEditorHtmlNormalizer;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

class ViewProject extends ViewRecord
{
    use InteractsWithProjectDateEditor;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.resources.project-resource.pages.view-project';

    protected static ?string $breadcrumb = 'Overview';

    protected Width|string|null $maxContentWidth = Width::Full;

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

    public function manageInternalNotesAction(): Action
    {
        return Action::make('manageInternalNotes')
            ->label(__('Manage notes'))
            ->modalHeading(__('Internal notes'))
            ->modalDescription(__('These notes are private and are never visible to the client.'))
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel(__('Save notes'))
            ->visible(fn (): bool => ! auth()->user()?->isCustomer())
            ->fillForm(fn (): array => [
                'internal_notes' => $this->getRecord()->internal_notes ?? '',
            ])
            ->form([
                RichEditor::make('internal_notes')
                    ->label(__('Notes'))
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
            ->action(function (array $data): void {
                abort_if(auth()->user()?->isCustomer(), 403);

                $this->getRecord()->forceFill([
                    'internal_notes' => $this->normalizeInternalNotes($data['internal_notes'] ?? null),
                ])->save();

                $this->record = $this->getRecord()->fresh();

                Notification::make()
                    ->title(__('Internal notes saved'))
                    ->success()
                    ->send();
            });
    }

    protected function normalizeInternalNotes(mixed $html): ?string
    {
        if (is_array($html)) {
            $html = RichContentRenderer::make($html)->toHtml();
        }

        $html = RichEditorHtmlNormalizer::normalizeListItems(trim((string) $html));

        return trim(strip_tags(html_entity_decode($html))) !== '' ? $html : null;
    }

    public function getBudgetSummary(): array
    {
        abort_unless($this->showsModule('budget'), 403);
        $project = $this->getRecord()->loadMissing('categoryBudgets.category', 'categoryBudgets.supplierProposals');
        $budgets = (bool) $project->venue_included_in_budget
            ? $project->categoryBudgets
            : $project->categoryBudgets
                ->reject(fn (CategoryBudget $budget): bool => $this->isVenueBudget($budget))
                ->values();
        $confirmed = $budgets->where('budget_status', 'confirmed');
        $inEvaluation = $budgets->where('budget_status', 'in_evaluation');

        $estimatedTotal = (float) $budgets->sum(fn (CategoryBudget $budget) => (float) ($budget->initial_estimated_amount ?? 0));
        $comparisonTotal = (float) $budgets->sum(fn (CategoryBudget $budget) => (float) ($budget->comparison_amount ?? $budget->initial_estimated_amount ?? 0));
        $finalTotal = (float) $confirmed->sum(fn (CategoryBudget $budget) => (float) ($budget->final_amount ?? 0));
        $confirmedHypotheticalTotal = (float) $confirmed->sum(
            fn (CategoryBudget $budget) => (float) ($budget->initial_estimated_amount ?? 0)
        );

        return [
            'categories_count' => $budgets->count(),
            'confirmed_count' => $confirmed->count(),
            'in_evaluation_count' => $inEvaluation->count(),
            'estimated_total' => $estimatedTotal,
            'comparison_total' => $comparisonTotal,
            'final_total' => $finalTotal,
            'confirmed_hypothetical_total' => $confirmedHypotheticalTotal,
            'completion' => $budgets->count() > 0 ? (int) round(($confirmed->count() / $budgets->count()) * 100) : 0,
        ];
    }

    protected function isVenueBudget(CategoryBudget $budget): bool
    {
        $category = $budget->category;

        return strcasecmp((string) ($category?->label ?? ''), 'Venue') === 0
            || strcasecmp((string) ($category?->label_it ?? ''), 'Location') === 0;
    }

    public function getSupplierSummary(): array
    {
        abort_unless($this->showsModule('suppliers'), 403);
        $project = $this->getRecord()->loadMissing('categoryBudgetSuppliers.supplier');
        $proposals = $project->categoryBudgetSuppliers;

        return [
            'total' => $proposals->count(),
            'awaiting' => $proposals->where('availability_status', 'pending')->count(),
            'received' => $proposals->where('proposal_status', 'received')->count(),
            'shortlist' => $proposals->where('scouting_status', 'shortlist')->count(),
            'finalists' => $proposals->where('scouting_status', 'finalist')->count(),
            'confirmed' => $proposals->where('proposal_status', 'confirmed')->count(),
            'completion' => $proposals->count() > 0 ? (int) round(($proposals->where('proposal_status', 'confirmed')->count() / $proposals->count()) * 100) : 0,
        ];
    }

    public function getSupplierScoutingSummary(): array
    {
        abort_unless($this->showsModule('suppliers'), 403);
        $project = $this->getRecord()->loadMissing('categoryBudgets.category', 'categoryBudgets.supplierProposals');
        $budgets = $project->categoryBudgets
            ->sortBy(fn (CategoryBudget $budget) => mb_strtolower($budget->displayLabel()))
            ->values();

        $items = $budgets->map(function (CategoryBudget $budget): array {
            $proposals = $budget->supplierProposals;

            $hasConfirmed = $budget->budget_status === CategoryBudget::STATUS_CONFIRMED
                || $proposals->contains(fn (CategoryBudgetSupplier $proposal): bool => $proposal->proposal_status === CategoryBudgetSupplier::STATUS_CONFIRMED);

            $hasResponses = $proposals->contains(function (CategoryBudgetSupplier $proposal): bool {
                return filled($proposal->responded_at)
                    || filled($proposal->response_text)
                    || filled($proposal->proposed_amount)
                    || filled($proposal->proposal_summary)
                    || filled($proposal->costs_and_conditions)
                    || in_array($proposal->proposal_status, [
                        CategoryBudgetSupplier::STATUS_RECEIVED,
                        CategoryBudgetSupplier::STATUS_CONFIRMED,
                        'presented',
                        'shortlist',
                        'finalist',
                        'selected',
                    ], true);
            });

            $status = $hasConfirmed ? 'confirmed' : ($hasResponses ? 'responded' : 'pending');

            return [
                'label' => $budget->displayLabel(),
                'status' => $status,
                'proposals_count' => $proposals->count(),
                'responses_count' => $proposals->filter(function (CategoryBudgetSupplier $proposal): bool {
                    return filled($proposal->responded_at)
                        || filled($proposal->response_text)
                        || filled($proposal->proposed_amount)
                        || filled($proposal->proposal_summary)
                        || filled($proposal->costs_and_conditions)
                        || in_array($proposal->proposal_status, [
                            CategoryBudgetSupplier::STATUS_RECEIVED,
                            CategoryBudgetSupplier::STATUS_CONFIRMED,
                            'presented',
                            'shortlist',
                            'finalist',
                            'selected',
                        ], true);
                })->count(),
            ];
        });

        return [
            'items' => $items->all(),
            'confirmed_count' => $items->where('status', 'confirmed')->count(),
            'responded_count' => $items->where('status', 'responded')->count(),
            'pending_count' => $items->where('status', 'pending')->count(),
            'categories_count' => $items->count(),
        ];
    }

    public function getPreparationItems(): array
    {
        $summary = $this->getChecklistSummary();

        return [
            ['label' => __('Checklist groups created'), 'done' => $summary['groups'] > 0],
            ['label' => __('Default checklist items enabled'), 'done' => $summary['enabled'] > 0],
            ['label' => __('Due dates calculated'), 'done' => $summary['dated'] > 0 || blank($this->getRecord()->event_date)],
            ['label' => __('Event date defined'), 'done' => filled($this->getRecord()->event_date)],
        ];
    }

    public function getChecklistSummary(): array
    {
        abort_unless($this->showsModule('checklist'), 403);
        if ($this->getRecord()->projectChecklistOptions()->doesntExist()) {
            $this->getRecord()->syncChecklistOptionsFromTemplates();
            $this->getRecord()->refresh();
        }

        $items = $this->getRecord()->loadMissing('projectChecklistOptions')->projectChecklistOptions;

        return [
            'groups' => $items->pluck('checkbox_id')->unique()->count(),
            'total' => $items->count(),
            'enabled' => $items->where('enabled', true)->count(),
            'optional' => $items->where('enabled', false)->count(),
            'dated' => $items->whereNotNull('due_date')->count(),
            'due_soon' => $items
                ->where('enabled', true)
                ->filter(fn (ProjectChecklistOption $item): bool => $item->due_date !== null && $item->due_date->between(now()->startOfDay(), now()->addDays(30)->startOfDay()))
                ->count(),
        ];
    }

    public function getTodoItems(): array
    {
        $project = $this->getRecord();
        $budgetSummary = $this->showsModule('budget') ? $this->getBudgetSummary() : null;
        $supplierSummary = $this->showsModule('suppliers') ? $this->getSupplierSummary() : null;

        $items = collect([
            blank($project->event_date) ? __('Set the event date to unlock countdown and planning milestones.') : null,
            ($budgetSummary['categories_count'] ?? null) === 0 ? __('Create the first category budgets for venue, flowers, catering and key services.') : null,
            ($supplierSummary['awaiting'] ?? 0) > 0 ? trans_choice('Review :count supplier proposals still awaiting a reply.', $supplierSummary['awaiting']) : null,
            ($budgetSummary['in_evaluation_count'] ?? 0) > 0 ? trans_choice('Compare and confirm :count budget categories still under evaluation.', $budgetSummary['in_evaluation_count']) : null,
            $this->showsModule('guests') && blank($project->final_guest_count) ? __('Confirm the working guest count to sharpen supplier comparisons.') : null,
        ])->filter()->values();

        return $items->isNotEmpty()
            ? $items->take(4)->all()
            : [__('No urgent to-dos right now. The event dashboard is aligned with the current data.')];
    }

    public function getImportantItems(): array
    {
        $project = $this->getRecord();
        $budgetSummary = $this->showsModule('budget') ? $this->getBudgetSummary() : null;
        $supplierSummary = $this->showsModule('suppliers') ? $this->getSupplierSummary() : null;

        $items = collect([
            blank($project->email) ? __('Main contact email is still missing.') : null,
            blank($project->locality) && blank($project->region) ? __('Event area has not been defined yet.') : null,
            ($budgetSummary['categories_count'] ?? 0) > 0 && $budgetSummary['confirmed_count'] === 0 ? __('No category budget is confirmed yet.') : null,
            ($supplierSummary['total'] ?? 0) > 0 && $supplierSummary['confirmed'] === 0 ? __('No supplier proposal has been confirmed yet.') : null,
        ])->filter()->values();

        return $items->isNotEmpty()
            ? $items->take(4)->all()
            : [__('No blocking items detected in the current event setup.')];
    }

    public function getDaysToGo(): ?int
    {
        $startDate = $this->getRecord()->event_date;

        if (! $startDate) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($startDate->startOfDay(), false);
    }

    public function getPlanningHighlights(): Collection
    {
        $project = $this->getRecord();
        $budgetSummary = $this->showsModule('budget') ? $this->getBudgetSummary() : null;
        $supplierSummary = $this->showsModule('suppliers') ? $this->getSupplierSummary() : null;

        return collect([
            $budgetSummary === null ? null : [
                'label' => __('Budget categories'),
                'value' => $budgetSummary['categories_count'],
                'caption' => __(':count confirmed', ['count' => $budgetSummary['confirmed_count']]),
                'tone' => 'olive',
            ],
            $supplierSummary === null ? null : [
                'label' => __('Supplier proposals'),
                'value' => $supplierSummary['total'],
                'caption' => __(':count awaiting', ['count' => $supplierSummary['awaiting']]),
                'tone' => 'blue',
            ],
            ! $this->showsModule('guests') ? null : [
                'label' => __('Estimated number of guests'),
                'value' => $project->final_guest_count ?: $project->estimated_guest_count ?: 0,
                'caption' => $project->final_guest_count ? __('final headcount') : __('working estimate'),
                'tone' => 'gold',
            ],
            [
                'label' => __('Days to go'),
                'value' => $this->getDaysToGo() ?? '—',
                'caption' => Language::current()->date($project->event_date, 'd M Y', 'd M Y') ?? __('date pending'),
                'tone' => 'rose',
            ],
        ])->filter()->values();
    }

    public function showsModule(string $module): bool
    {
        return (auth()->user()?->canAccessProjectModule($module) ?? true)
            && ($module !== 'budget' || (auth()->user()?->canViewAmounts() ?? true));
    }
}
