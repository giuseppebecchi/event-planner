<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Support\CompanyProfile;
use App\Support\Language;
use App\Support\SideEventBudget;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class LeadBudgetPdfController extends Controller
{
    public function __invoke(Lead $lead)
    {
        $lead->loadMissing('project');
        $sections = $this->sections($lead);
        $sideEvents = SideEventBudget::rows($lead->only([...SideEventBudget::INCLUSION_FIELDS, ...array_keys(SideEventBudget::ESTIMATES)]));

        $pdf = Pdf::loadView('pdf.lead-budget', [
            'lead' => $lead,
            'companyName' => CompanyProfile::forRecord($lead)->organization->name,
            'summary' => $this->summary($lead),
            'sections' => $sections,
            'sideEvents' => $sideEvents,
            'totals' => $this->budgetTotals($sections, $sideEvents),
            'money' => fn (mixed $amount): string => $this->money($amount),
        ])->setPaper('a4', 'portrait');

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $dompdf->getCanvas()->page_text(470, 810, __('Page {PAGE_NUM} of {PAGE_COUNT}'), $font, 7, [0.33, 0.27, 0.22]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($lead).'"',
        ]);
    }

    protected function summary(Lead $lead): array
    {
        $project = $lead->project;

        return [
            'couple' => $lead->couple_name ?: ($project?->coupleNames() ?: '') ?: __('Client'),
            'email' => $project?->email ?: $lead->email,
            'phone' => $project?->phone ?: $lead->phone,
            'date' => Language::current()->date($project?->event_start_date, 'F jS Y') ?: $lead->wedding_period ?: __('To be confirmed'),
            'location' => $project?->locality ?: $project?->region ?: $lead->desired_region ?: __('Italy'),
            'guests' => $project?->estimated_guest_count ?? $lead->estimated_guest_count,
            'client_budget' => $project?->budget_amount ?? $lead->budget_amount,
            'issued_at' => Language::current()->date(now(), 'F jS Y'),
        ];
    }

    protected function sections(Lead $lead): array
    {
        return [
            [
                'title' => __('Estimated vendor budget'),
                'description' => __('Expected third-party vendor costs by category.'),
                'rows' => $this->normalizedRows($lead->budget_vendors, true),
            ],
            [
                'title' => __('Wedding planner fee'),
                'description' => __('Planning and coordination fee for the wedding services described in the proposal.'),
                'rows' => $this->normalizedRows($lead->budget_wedding_planner),
            ],
            [
                'title' => __('Optional extra services'),
                'description' => __('Additional services available when required by the final event scope.'),
                'rows' => $this->normalizedRows($lead->budget_wedding_planner_extra_services, onlyAddToBudget: true),
            ],
            [
                'title' => __('Special packages'),
                'description' => __('Custom packages or special arrangements prepared for this client.'),
                'rows' => $this->normalizedRows($lead->budget_wedding_planner_special_packages, onlyAddToBudget: true),
            ],
        ];
    }

    protected function normalizedRows(mixed $rows, bool $excludeWeddingPlanner = false, bool $onlyAddToBudget = false): array
    {
        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)
            ->map(function (array $row): array {
                $label = trim((string) ($row['label'] ?? ''));
                $notes = trim((string) ($row['notes'] ?? ''));

                return [
                    'label' => $label,
                    'notes' => $notes,
                    'amount' => $this->numericAmount($row['amount'] ?? null),
                    'add_to_budget' => (bool) ($row['add_to_budget'] ?? false),
                ];
            })
            ->when($excludeWeddingPlanner, fn ($rows) => $rows->reject(fn (array $row): bool => $this->isWeddingPlannerRow($row)))
            ->when($onlyAddToBudget, fn ($rows) => $rows->filter(fn (array $row): bool => $row['add_to_budget']))
            ->filter(fn (array $row): bool => $row['amount'] > 0)
            ->values()
            ->all();
    }

    protected function isWeddingPlannerRow(array $row): bool
    {
        $label = mb_strtolower(trim((string) ($row['label'] ?? '')));

        return in_array($label, ['wedding planner', 'wedding planning'], true);
    }

    protected function budgetTotals(array $sections, array $sideEvents): array
    {
        $baseTotal = collect($sections)->sum(fn (array $section): float => array_sum(array_column($section['rows'], 'amount')));

        return SideEventBudget::totals($baseTotal, $sideEvents);
    }

    protected function numericAmount(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '.', (string) $value);
    }

    protected function money(mixed $value): string
    {
        $amount = $this->numericAmount($value);

        if ($amount <= 0) {
            return '-';
        }

        return 'EUR '.number_format($amount, 2, ',', '.');
    }

    protected function filename(Lead $lead): string
    {
        $name = Str::slug($lead->couple_name ?: 'budget');

        return sprintf('%s-%s-budget.pdf', $name, CompanyProfile::forRecord($lead)->organization->slug);
    }
}
