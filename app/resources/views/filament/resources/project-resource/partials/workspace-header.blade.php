@php
    $daysToGo = $record->event_date
        ? now()->startOfDay()->diffInDays($record->event_date->startOfDay(), false)
        : null;

    $dateLabel = \App\Support\Language::current()->date($record->event_date) ?? __('Date to be defined');
    $locationLabel = $record->displayLocationLabel();
    $partnerLabel = $record->coupleNames() ?: 'Partners not set';
    $overviewUrl = \App\Filament\Resources\ProjectResource::getUrl('view', ['record' => $record]);
    $checklistUrl = \App\Filament\Resources\ProjectResource::getUrl('checklist', ['record' => $record]);
    $calendarUrl = \App\Filament\Resources\ProjectResource::getUrl('calendar', ['record' => $record]);
    $timelineUrl = \App\Filament\Resources\ProjectResource::getUrl('timeline', ['record' => $record]);
    $recapUrl = \App\Filament\Resources\ProjectResource::getUrl('recap', ['record' => $record]);
    $layoutsUrl = \App\Filament\Resources\ProjectResource::getUrl('layouts', ['record' => $record]);
    $websiteUrl = \App\Filament\Resources\ProjectResource::getUrl('website', ['record' => $record]);
    $moodboardUrl = \App\Filament\Resources\ProjectResource::getUrl('moodboard', ['record' => $record]);
    $guestsUrl = \App\Filament\Resources\ProjectResource::getUrl('guests', ['record' => $record]);
    $budgetUrl = \App\Filament\Resources\ProjectResource::getUrl('budget', ['record' => $record]);
    $suppliersUrl = \App\Filament\Resources\ProjectResource::getUrl('suppliers', ['record' => $record]);
    $documentsUrl = \App\Filament\Resources\ProjectResource::getUrl('documents', ['record' => $record]);
    $infoUrl = \App\Filament\Resources\ProjectResource::getUrl('edit', ['record' => $record]);
    $isCustomer = auth()->user()?->isCustomer();
    $moduleLinks = [
        'budget' => $budgetUrl,
        'suppliers' => $suppliersUrl,
        'documents' => $documentsUrl,
        'checklist' => $checklistUrl,
        'calendar' => $calendarUrl,
        'timeline' => $timelineUrl,
        'moodboard' => $moodboardUrl,
        'moodboard-studio' => \App\Filament\Resources\ProjectResource::getUrl('moodboard-studio', ['record' => $record]),
        'guests' => $guestsUrl,
        'layouts' => $layoutsUrl,
        'website' => $websiteUrl,
        'recap' => $recapUrl,
    ];
@endphp

<section class="wm-event-card wm-event-top">
    <div class="wm-event-top-head">
        <div class="wm-event-top-primary">
            <h2 class="wm-event-top-title">{{ $record->name }}</h2>
            <div class="wm-event-top-meta">
                <span>{{ $locationLabel }}</span>
                <span>{{ $dateLabel }}</span>
                <span>{{ __(\App\Models\Project::STATUS_OPTIONS[$record->status] ?? $record->status) }}</span>
                <span>{{ $partnerLabel }}</span>
            </div>
        </div>

        <div class="wm-event-top-side">
            @if (auth()->user()?->canAccessProjectModule('guests') ?? true)
            <div class="wm-event-summary-chip">
                <div>
                    <p class="wm-event-summary-chip-label">{{ __('Guests') }}</p>
                    <p class="wm-event-summary-chip-value">{{ $record->final_guest_count ?: $record->estimated_guest_count ?: '—' }}</p>
                </div>
            </div>
            @endif

            <div class="wm-event-countdown">
                <div class="wm-event-countdown-head">
                    <p class="wm-event-countdown-label">{{ __('Countdown') }}</p>

                    @if (! $isCustomer)
                        <button
                            type="button"
                            class="wm-event-countdown-edit"
                            wire:click="openProjectDateEditor"
                            aria-label="{{ $record->event_date ? __('Edit event date') : 'Set event date' }}"
                        >
                            <x-heroicon-o-pencil-square />
                        </button>
                    @endif
                </div>
                <p class="wm-event-countdown-value">{{ $daysToGo !== null ? $daysToGo . ' days to go' : __('Date pending') }}</p>
                <p class="wm-event-countdown-meta">{{ $dateLabel }}</p>
            </div>
        </div>
    </div>

    <div class="wm-event-top-date-tools">
        @if (! $isCustomer && $showProjectDateEditor)
            <div class="wm-event-date-editor">
                <div class="wm-event-date-grid is-single">
                    <div>
                        <label class="wm-event-date-label" for="project-event-date">{{ __('Event date') }}</label>
                        <input
                            id="project-event-date"
                            type="date"
                            class="wm-event-date-input"
                            wire:model="projectDateForm.event_date"
                        >
                    </div>
                </div>

                <label class="wm-event-date-toggle">
                    <input type="checkbox" wire:model.live="projectDateForm.is_multi_day">
                    <span>{{ __('Event spans multiple days') }}</span>
                </label>

                @if ($projectDateForm['is_multi_day'] ?? false)
                    <div class="wm-event-date-grid">
                        <div>
                            <label class="wm-event-date-label" for="project-start-date">{{ __('Start date') }}</label>
                            <input
                                id="project-start-date"
                                type="date"
                                class="wm-event-date-input"
                                wire:model="projectDateForm.start_date"
                            >
                        </div>

                        <div>
                            <label class="wm-event-date-label" for="project-end-date">{{ __('End date') }}</label>
                            <input
                                id="project-end-date"
                                type="date"
                                class="wm-event-date-input"
                                min="{{ filled($projectDateForm['start_date'] ?? null) ? \Illuminate\Support\Carbon::parse($projectDateForm['start_date'])->addDay()->toDateString() : '' }}"
                                wire:model="projectDateForm.end_date"
                            >
                        </div>
                    </div>
                @endif

                <div class="wm-event-date-actions">
                    <x-filament::button size="sm" wire:click="saveProjectDateEditor">
                        {{ __('Save') }}
                    </x-filament::button>

                    <x-filament::button color="gray" size="sm" wire:click="cancelProjectDateEditor">
                        {{ __('Cancel') }}
                    </x-filament::button>
                </div>
            </div>
        @endif
    </div>

    <nav class="wm-event-workspace" aria-label="{{ __('Event workspace navigation') }}">
        <a href="{{ $overviewUrl }}" class="wm-event-workspace-link {{ ($activeSection ?? null) === 'dashboard' ? 'is-active' : '' }}">{{ __('Dashboard') }}</a>
        @if (! $isCustomer)
            <a href="{{ $infoUrl }}" class="wm-event-workspace-link {{ ($activeSection ?? null) === 'info' ? 'is-active' : '' }}">{{ __('Edit info') }}</a>
        @endif
        @foreach ($moduleLinks as $module => $url)
            @continue($module === 'calendar' && $isCustomer)
            @continue($module === 'moodboard-studio' && ! \App\Models\MoodboardStudio::allowsAccess($record))
            @continue(auth()->user() && (! auth()->user()->canAccessProjectModule($module) || ($module === 'budget' && ! auth()->user()->canViewAmounts())))
            <a href="{{ $url }}" class="wm-event-workspace-link {{ ($activeSection ?? null) === $module ? 'is-active' : '' }}">{{ __(\App\Models\SubscriptionPlan::PROJECT_MODULES[$module]) }}</a>
        @endforeach
    </nav>
</section>
