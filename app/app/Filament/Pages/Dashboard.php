<?php

namespace App\Filament\Pages;

use App\Filament\Pages\CustomerWelcome;
use App\Filament\Resources\LeadResource;
use App\Filament\Resources\ProjectResource;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectChecklistOption;
use App\Models\ProjectEvent;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Dashboard extends \Filament\Pages\Dashboard
{
    protected static bool $shouldRegisterNavigation = true;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Dashboard';

    public static function getNavigationLabel(): string
    {
        return __(parent::getNavigationLabel());
    }

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.dashboard';

    public bool $showMyChecklistDeadlines = true;

    public bool $showCouplesChecklistDeadlines = false;

    public bool $showUpcomingEventDeadlines = true;

    public static function canAccess(): bool
    {
        return true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public function mount()
    {
        if (auth()->user()?->isCustomer()) {
            return redirect($this->customerHomeUrl());
        }
    }

    public function getTitle(): string|Htmlable
    {
        return __('Dashboard');
    }

    protected function getViewData(): array
    {
        if (auth()->user()?->isCustomer()) {
            return [
                'stats' => [],
                'hotLeads' => collect(),
                'projectsInPreparation' => collect(),
                'upcomingConfirmedEvents' => collect(),
                'upcomingFollowUps' => collect(),
                'upcomingDeadlines' => collect(),
                'upcomingPayments' => collect(),
            ];
        }

        return [
            'stats' => $this->getStats(),
            'hotLeads' => auth()->user()?->canAccessNavigationModule('leads') === false ? collect() : $this->getHotLeads(),
            'projectsInPreparation' => $this->getProjectsInPreparation(),
            'upcomingConfirmedEvents' => $this->getUpcomingConfirmedEvents(),
            'upcomingFollowUps' => auth()->user()?->canAccessNavigationModule('leads') === false ? collect() : $this->getUpcomingFollowUps(),
            'upcomingDeadlines' => $this->getUpcomingDeadlines(),
            'upcomingPayments' => auth()->user()?->canAccessProjectModule('budget') === false || auth()->user()?->canViewAmounts() === false
                ? collect() : $this->getUpcomingPayments(),
        ];
    }

    protected function customerHomeUrl(): string
    {
        $user = auth()->user();

        if (! $user?->isCustomer()) {
            return LeadResource::getUrl();
        }

        if (blank($user->customer_portal_welcomed_at)) {
            return CustomerWelcome::getUrl();
        }

        $projects = $user->projects()->orderBy('event_date')->orderBy('name')->get();

        if ($projects->count() === 1) {
            return ProjectResource::getUrl('view', ['record' => $projects->first()]);
        }

        return ProjectResource::getUrl();
    }

    protected function getStats(): array
    {
        $today = now()->startOfDay();

        return [
            [
                'label' => __('Hot leads'),
                'value' => Lead::query()
                    ->whereIn('status', ['new', 'under_review', 'call_scheduled', 'proposal_sent'])
                    ->count(),
                'caption' => __('Open opportunities to move forward'),
                'tone' => 'olive',
                'icon' => 'heroicon-o-fire',
                'url' => LeadResource::getUrl(),
                'module' => 'leads',
            ],
            [
                'label' => __('Projects in preparation'),
                'value' => Project::query()
                    ->whereIn('status', ['proposal', 'confirmed'])
                    ->where(function ($query) use ($today): void {
                        $query->whereNull('event_date')
                            ->orWhereDate('event_date', '>=', $today);
                    })
                    ->count(),
                'caption' => __('Active weddings being planned'),
                'tone' => 'blue',
                'icon' => 'heroicon-o-folder-open',
                'url' => ProjectResource::getUrl(),
                'module' => 'projects',
            ],
            [
                'label' => __('Pending follow ups'),
                'value' => LeadFollowUp::query()
                    ->where('status', 'pending')
                    ->count(),
                'caption' => __('Calls, reminders and appointments'),
                'tone' => 'rose',
                'icon' => 'heroicon-o-chat-bubble-left-right',
                'url' => $this->getPendingFollowUpsUrl(),
                'module' => 'leads',
            ],
        ];
    }

    protected function getPendingFollowUpsUrl(): string
    {
        $followUp = LeadFollowUp::query()
            ->with('lead')
            ->where('status', 'pending')
            ->orderByRaw("case priority when 'urgent' then 1 when 'high' then 2 when 'normal' then 3 else 4 end")
            ->orderBy('due_at')
            ->first();

        return $followUp?->lead
            ? LeadResource::getUrl('follow-ups', ['record' => $followUp->lead])
            : LeadResource::getUrl();
    }

    protected function getHotLeads(): Collection
    {
        return Lead::query()
            ->withCount([
                'followUps as pending_follow_ups_count' => fn ($query) => $query->where('status', 'pending'),
            ])
            ->whereIn('status', ['new', 'under_review', 'call_scheduled', 'proposal_sent'])
            ->orderByRaw("
                case status
                    when 'call_scheduled' then 1
                    when 'proposal_sent' then 2
                    when 'under_review' then 3
                    else 4
                end
            ")
            ->orderByDesc('requested_at')
            ->limit(6)
            ->get()
            ->map(function (Lead $lead): array {
                return [
                    'name' => $lead->couple_name ?: trim(($lead->first_name ?? '') . ' ' . ($lead->last_name ?? '')),
                    'status' => __(Lead::STATUS_OPTIONS[$lead->status] ?? $lead->status),
                    'region' => $lead->desired_region ?: __('Region to define'),
                    'weddingPeriod' => $lead->wedding_period ?: __('Period to define'),
                    'guestCount' => $lead->estimated_guest_count ?: null,
                    'pendingFollowUps' => $lead->pending_follow_ups_count,
                    'url' => LeadResource::getUrl('edit', ['record' => $lead]),
                ];
            });
    }

    protected function getProjectsInPreparation(): Collection
    {
        return Project::query()
            ->with('lead')
            ->whereIn('status', ['proposal', 'confirmed'])
            ->orderByRaw("
                case status
                    when 'proposal' then 1
                    when 'confirmed' then 2
                    else 3
                end
            ")
            ->orderBy('event_date')
            ->limit(6)
            ->get()
            ->map(function (Project $project): array {
                return [
                    'name' => $project->name,
                    'couple' => $project->lead?->couple_name ?: $project->coupleNames(),
                    'status' => __(Project::STATUS_OPTIONS[$project->status] ?? $project->status),
                    'place' => collect([$project->region, $project->locality])->filter()->join(' / ') ?: __('Venue to define'),
                    'date' => $project->event_date?->locale(app()->getLocale())->translatedFormat('d M Y') ?: __('Date to define'),
                    'url' => ProjectResource::getUrl('edit', ['record' => $project]),
                ];
            });
    }

    protected function getUpcomingConfirmedEvents(): Collection
    {
        $today = today();

        return Project::query()
            ->with('lead')
            ->where('status', 'confirmed')
            ->whereDate('event_date', '>=', $today)
            ->orderBy('event_date')
            ->limit(5)
            ->get()
            ->map(function (Project $project) use ($today): array {
                return [
                    'name' => $project->name,
                    'couple' => $project->lead?->couple_name ?: $project->coupleNames(),
                    'date' => $project->event_date?->locale(app()->getLocale())->translatedFormat('d M Y'),
                    'days' => (int) $today->diffInDays($project->event_date),
                    'guests' => $project->final_guest_count ?: $project->estimated_guest_count,
                    'place' => collect([$project->region, $project->locality])->filter()->join(' / ') ?: __('Venue to define'),
                    'url' => ProjectResource::getUrl('edit', ['record' => $project]),
                ];
            });
    }

    protected function getUpcomingFollowUps(): Collection
    {
        return LeadFollowUp::query()
            ->with('lead')
            ->where('status', 'pending')
            ->orderByRaw("case priority when 'urgent' then 1 when 'high' then 2 when 'normal' then 3 else 4 end")
            ->orderBy('due_at')
            ->limit(8)
            ->get()
            ->map(function (LeadFollowUp $followUp): array {
                return [
                    'subject' => $followUp->subject,
                    'lead' => $followUp->lead?->couple_name ?: __('Lead'),
                    'type' => __(LeadFollowUp::TYPE_OPTIONS[$followUp->follow_up_type] ?? $followUp->follow_up_type),
                    'priority' => __(LeadFollowUp::PRIORITY_OPTIONS[$followUp->priority] ?? $followUp->priority),
                    'dueAt' => $followUp->due_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?: __('No due date'),
                    'url' => $followUp->lead ? LeadResource::getUrl('follow-ups', ['record' => $followUp->lead]) : LeadResource::getUrl(),
                ];
            });
    }

    protected function getUpcomingDeadlines(): Collection
    {
        $today = now()->startOfDay();
        $activeProjectStatuses = ['proposal', 'confirmed'];

        $checklists = collect();

        if (($this->showMyChecklistDeadlines || $this->showCouplesChecklistDeadlines)
            && auth()->user()?->canAccessProjectModule('checklist') !== false) {
            $checklists = ProjectChecklistOption::query()
                ->with(['project', 'supplier'])
                ->where('enabled', true)
                ->where(function ($query): void {
                    $query
                        ->where('completed', false)
                        ->orWhereNull('completed');
                })
                ->whereNull('completed_at')
                ->whereNotNull('due_date')
                ->whereIn('assigned_to', collect([
                    $this->showMyChecklistDeadlines ? 'admin' : null,
                    $this->showCouplesChecklistDeadlines ? 'client' : null,
                ])->filter()->all())
                ->whereHas('project', fn ($query) => $query->whereIn('status', $activeProjectStatuses))
                ->get()
                ->map(fn (ProjectChecklistOption $item): array => $this->deadlinePayload(
                    title: $item->title ?: __('Checklist item'),
                    context: collect([$item->project?->name, $item->supplier?->name])->filter()->implode(' · '),
                    date: $item->due_date->copy()->startOfDay(),
                    kind: 'Checklist',
                    url: $item->project ? ProjectResource::getUrl('checklist', ['record' => $item->project]) : ProjectResource::getUrl(),
                    today: $today,
                ));
        }

        $events = $this->showUpcomingEventDeadlines && auth()->user()?->canAccessProjectModule('calendar') !== false
            ? ProjectEvent::query()
                ->with('project')
                ->where('starts_at', '>=', $today)
                ->whereHas('project', fn ($query) => $query->whereIn('status', $activeProjectStatuses))
                ->get()
                ->map(fn (ProjectEvent $event): array => $this->deadlinePayload(
                    title: $event->title ?: __('Project event'),
                    context: $event->project?->name ?? __('Project'),
                    date: $event->starts_at,
                    kind: 'Event',
                    url: $event->project ? ProjectResource::getUrl('calendar', ['record' => $event->project]) : ProjectResource::getUrl(),
                    today: $today,
                    includeTime: ! $event->is_all_day,
                ))
            : collect();

        return $checklists
            ->concat($events)
            ->sortBy(fn (array $deadline): string => sprintf('%s-%s-%s', $deadline['date_sort'], $deadline['kind'], mb_strtolower($deadline['title'])))
            ->take(10)
            ->values();
    }

    protected function getUpcomingPayments(): Collection
    {
        $today = now()->startOfDay();
        $activeProjectStatuses = ['proposal', 'confirmed'];

        return Payment::query()
            ->with(['project', 'supplier', 'categoryBudgetSupplier.categoryBudget'])
            ->whereNotNull('due_date')
            ->where('payment_status', '!=', Payment::STATUS_PAID)
            ->whereHas('project', fn ($query) => $query->whereIn('status', $activeProjectStatuses))
            ->get()
            ->map(function (Payment $payment) use ($today): array {
                $proposal = $payment->categoryBudgetSupplier;
                $url = ($payment->project && $proposal?->categoryBudget)
                    ? ProjectResource::getUrl('budget-manage', [
                        'record' => $payment->project,
                        'categoryBudget' => $proposal->categoryBudget,
                    ])
                    : ($payment->project ? ProjectResource::getUrl('suppliers', ['record' => $payment->project]) : ProjectResource::getUrl());

                return $this->deadlinePayload(
                    title: $payment->reason ?: __('Supplier payment'),
                    context: collect([$payment->project?->name, $payment->supplier?->name])->filter()->implode(' · '),
                    date: $payment->due_date->copy()->startOfDay(),
                    kind: 'Payment',
                    url: $url,
                    today: $today,
                ) + [
                    'amount' => $payment->amount !== null ? 'EUR ' . number_format((float) $payment->amount, 2, ',', '.') : null,
                ];
            })
            ->sortBy(fn (array $payment): string => sprintf('%s-%s', $payment['date_sort'], mb_strtolower($payment['title'])))
            ->take(10)
            ->values();
    }

    protected function deadlinePayload(
        string $title,
        string $context,
        Carbon $date,
        string $kind,
        string $url,
        Carbon $today,
        bool $includeTime = false,
    ): array {
        $dateDay = $date->copy()->startOfDay();
        $days = (int) $today->diffInDays($dateDay, false);
        $isOverdue = $days < 0;
        $formattedDate = $date->copy()->locale(app()->getLocale())
            ->translatedFormat($includeTime ? 'd M Y, H:i' : 'd M Y');

        $tone = match (true) {
            $isOverdue || $days === 0 => 'rose',
            $days <= 7 => 'gold',
            $days <= 30 => 'blue',
            default => 'olive',
        };

        $urgency = match (true) {
            $isOverdue => trans_choice(':count day overdue|:count days overdue', abs($days)),
            $days === 0 => __('Due today'),
            $days === 1 => __('Due tomorrow'),
            $days <= 30 => trans_choice(':count day left|:count days left', $days),
            default => $formattedDate,
        };

        return [
            'title' => $title,
            'context' => $context ?: __('Project'),
            'due' => $formattedDate,
            'urgency' => $urgency,
            'kind' => $kind,
            'tone' => $tone,
            'url' => $url,
            'date_sort' => $date->format('YmdHis'),
            'is_critical' => $days <= 7,
        ];
    }
}
