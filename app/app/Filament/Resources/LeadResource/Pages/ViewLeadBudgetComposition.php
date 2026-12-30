<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Filament\Resources\LeadResource\Pages\Concerns\TranslatesLeadBreadcrumb;
use App\Models\Category;
use App\Support\SideEventBudget;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;

class ViewLeadBudgetComposition extends Page
{
    use TranslatesLeadBreadcrumb;

    use InteractsWithRecord;

    protected static string $resource = LeadResource::class;

    protected string $view = 'filament.resources.lead-resource.pages.view-lead-budget-composition';

    protected static ?string $breadcrumb = 'Budget composition';

    protected Width|string|null $maxContentWidth = Width::FiveExtraLarge;

    public ?array $data = [];

    public function mount(int | string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->data = $this->getInitialData();
    }

    public function getTitle(): string
    {
        return __(':name Budget composition', ['name' => $this->getRecordTitle()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadClientBudgetPdf')
                ->label(__('Download client budget PDF'))
                ->visible(fn (): bool => auth()->user()?->canSendLeadProposal() ?? true)
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn (): string => route('admin.leads.budget.pdf', ['lead' => $this->getRecord()]))
                ->openUrlInNewTab(),
            Action::make('populateDefaults')
                ->label(__('Populate defaults'))
                ->icon('heroicon-o-sparkles')
                ->color('gray')
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->data = [...$this->data, ...$this->getDefaultData()];

                    Notification::make()
                        ->title(__('Budget defaults loaded'))
                        ->success()
                        ->send();
                }),
        ];
    }

    public function save(): void
    {
        $state = $this->data;
        $rules = [];
        foreach (array_keys(SideEventBudget::ESTIMATES) as $field) {
            $rules['data.'.$field] = ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];
        }
        $estimates = $this->validate($rules)['data'];
        foreach ($estimates as $field => $amount) {
            $estimates[$field] = filled($amount) ? $amount : null;
        }

        $this->getRecord()->forceFill([
            ...$estimates,
            'budget_vendors' => $this->normalizeRows($state['budget_vendors'] ?? [], true),
            'budget_wedding_planner' => $this->normalizeRows($state['budget_wedding_planner'] ?? []),
            'budget_wedding_planner_extra_services' => $this->normalizeRows($state['budget_wedding_planner_extra_services'] ?? []),
            'budget_wedding_planner_special_packages' => $this->normalizeRows($state['budget_wedding_planner_special_packages'] ?? []),
        ])->save();

        Notification::make()
            ->title(__('Budget saved'))
            ->success()
            ->send();
    }

    public function addSpecialPackage(): void
    {
        $this->data['budget_wedding_planner_special_packages'][] = [
            'label' => null,
            'notes' => null,
            'amount' => 0,
            'add_to_budget' => false,
        ];
    }

    public function removeSpecialPackage(int $index): void
    {
        unset($this->data['budget_wedding_planner_special_packages'][$index]);
        $this->data['budget_wedding_planner_special_packages'] = array_values($this->data['budget_wedding_planner_special_packages']);
    }

    public function getBudgetTotals(): array
    {
        $vendorsTotal = $this->rowsTotal($this->data['budget_vendors'] ?? []);
        $weddingPlannerTotal = $this->rowsTotal($this->data['budget_wedding_planner'] ?? []);
        $extraServicesTotal = $this->rowsTotal($this->data['budget_wedding_planner_extra_services'] ?? [], true);
        $specialPackagesTotal = $this->rowsTotal($this->data['budget_wedding_planner_special_packages'] ?? [], true);
        $baseTotal = $vendorsTotal + $weddingPlannerTotal + $extraServicesTotal + $specialPackagesTotal;
        $sideEvents = $this->getSideEventEstimates();
        $totals = SideEventBudget::totals($baseTotal, $sideEvents);
        $clientBudget = $this->getRecord()->budget_amount !== null ? (float) $this->getRecord()->budget_amount : null;

        return [
            'vendors_total' => $vendorsTotal,
            'wedding_planner_total' => $weddingPlannerTotal,
            'extra_services_total' => $extraServicesTotal,
            'special_packages_total' => $specialPackagesTotal,
            ...$totals,
            'client_budget' => $clientBudget,
            'difference' => $clientBudget !== null ? round($totals['included_total'] - $clientBudget, 2) : null,
        ];
    }

    public function getSideEventEstimates(): array
    {
        return SideEventBudget::rows([
            ...$this->getRecord()->only(SideEventBudget::INCLUSION_FIELDS),
            ...array_intersect_key($this->data, SideEventBudget::ESTIMATES),
        ]);
    }

    protected function getInitialData(): array
    {
        $record = $this->getRecord();

        return [
            ...$record->only(array_keys(SideEventBudget::ESTIMATES)),
            'budget_vendors' => filled($record->budget_vendors) ? $this->hydrateVendorRows($record->budget_vendors) : $this->defaultVendorRows()->all(),
            'budget_wedding_planner' => filled($record->budget_wedding_planner)
                ? $this->collapseNotesIntoLabel($record->budget_wedding_planner)
                : $this->defaultWeddingPlannerRows(),
            'budget_wedding_planner_extra_services' => filled($record->budget_wedding_planner_extra_services)
                ? $this->collapseNotesIntoLabel($record->budget_wedding_planner_extra_services)
                : $this->defaultWeddingPlannerExtraServices(),
            'budget_wedding_planner_special_packages' => filled($record->budget_wedding_planner_special_packages)
                ? $this->collapseNotesIntoLabel($record->budget_wedding_planner_special_packages)
                : [],
        ];
    }

    protected function getDefaultData(): array
    {
        return [
            'budget_vendors' => $this->defaultVendorRows()->all(),
            'budget_wedding_planner' => $this->defaultWeddingPlannerRows(),
            'budget_wedding_planner_extra_services' => $this->defaultWeddingPlannerExtraServices(),
            'budget_wedding_planner_special_packages' => [],
        ];
    }

    protected function defaultVendorRows(): Collection
    {
        return Category::query()
            ->get()
            ->reject(fn (Category $category): bool => $this->isWeddingPlannerCategory($category))
            ->map(fn (Category $category): array => [
                'category_id' => $category->id,
                'label' => $category->label,
                'notes' => null,
                'amount' => 0,
            ]);
    }

    protected function hydrateVendorRows(array $rows): array
    {
        $categoryMap = Category::query()->get()->keyBy('id');

        return collect($rows)
            ->map(function (array $row) use ($categoryMap): array {
                $categoryId = $row['category_id'] ?? null;
                $category = $categoryId ? $categoryMap->get($categoryId) : null;

                return [
                    'category_id' => $categoryId,
                    'label' => $row['label'] ?? $category?->label,
                    'notes' => $row['notes'] ?? null,
                    'amount' => blank($row['amount'] ?? null) ? 0 : $row['amount'],
                ];
            })
            ->reject(fn (array $row): bool => $this->isWeddingPlannerRow($row))
            ->values()
            ->all();
    }

    protected function defaultWeddingPlannerRows(): array
    {
        return [[
            'label' => "Planning and\ncoordination fee for\nwedding day welcome\ndinner\nfrom n to max n guests",
            'notes' => null,
            'amount' => 0,
        ]];
    }

    protected function defaultWeddingPlannerExtraServices(): array
    {
        return [
            ['label' => 'Management of guests accommodation out of the venue', 'notes' => null, 'amount' => 0],
            ['label' => "Extra guests on the wedding day\nextra every 10 guests", 'notes' => null, 'amount' => 0],
            ['label' => 'Help with guests transfers on the wedding day', 'notes' => null, 'amount' => 0],
            ['label' => "Extra coordinator from EUR 300 each per day", 'notes' => null, 'amount' => 0],
            ['label' => 'Second venue research', 'notes' => null, 'amount' => 0],
            ['label' => "Extra pre and post wedding events (planning and coordination)\neach event", 'notes' => null, 'amount' => 0],
            ['label' => "Extra video calls\neach call", 'notes' => null, 'amount' => 0],
        ];
    }

    protected function collapseNotesIntoLabel(array $rows): array
    {
        return collect($rows)
            ->map(function (array $row): array {
                $label = trim((string) ($row['label'] ?? ''));
                $notes = trim((string) ($row['notes'] ?? ''));

                if ($notes !== '') {
                    $label = trim($label . "\n" . $notes);
                }

                return [
                    'category_id' => $row['category_id'] ?? null,
                    'label' => $label,
                    'notes' => null,
                    'amount' => blank($row['amount'] ?? null) ? 0 : $row['amount'],
                    'add_to_budget' => (bool) ($row['add_to_budget'] ?? false),
                ];
            })
            ->values()
            ->all();
    }

    protected function normalizeRows(array $rows, bool $excludeWeddingPlanner = false): array
    {
        return collect($rows)
            ->map(function (array $row): array {
                return [
                    'category_id' => $row['category_id'] ?? null,
                    'label' => $row['label'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'amount' => blank($row['amount'] ?? null) ? 0 : (float) str_replace(',', '.', (string) $row['amount']),
                    'add_to_budget' => (bool) ($row['add_to_budget'] ?? false),
                ];
            })
            ->when($excludeWeddingPlanner, fn (Collection $rows): Collection => $rows->reject(fn (array $row): bool => $this->isWeddingPlannerRow($row)))
            ->values()
            ->all();
    }

    protected function rowsTotal(array $rows, bool $onlyAddToBudget = false): float
    {
        return collect($rows)
            ->when($onlyAddToBudget, fn (Collection $rows): Collection => $rows->filter(fn (array $row): bool => (bool) ($row['add_to_budget'] ?? false)))
            ->sum(fn (array $row): float => $this->numericAmount($row['amount'] ?? null));
    }

    protected function numericAmount(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '.', (string) $value);
    }

    protected function isWeddingPlannerRow(array $row): bool
    {
        if (filled($row['category_id'] ?? null)) {
            $category = Category::query()->find((int) $row['category_id']);

            if ($category && $this->isWeddingPlannerCategory($category)) {
                return true;
            }
        }

        $label = mb_strtolower(trim((string) ($row['label'] ?? '')));

        return in_array($label, ['wedding planner', 'wedding planning'], true);
    }

    protected function isWeddingPlannerCategory(Category $category): bool
    {
        return in_array(mb_strtolower(trim((string) $category->label)), ['wedding planner', 'wedding planning'], true)
            || in_array(mb_strtolower(trim((string) $category->label_it)), ['wedding planner', 'wedding planning'], true);
    }
}
