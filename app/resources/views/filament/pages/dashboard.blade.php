<x-filament-panels::page>
    <style>
        .wm-dashboard {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .wm-hero {
            display: grid;
            grid-template-columns: minmax(0, 1.3fr) minmax(0, 0.9fr);
            gap: 1rem;
            align-items: stretch;
        }

        .wm-hero-card,
        .wm-panel {
            border: 1px solid #e8e3dc;
            border-radius: 1.4rem;
            background: rgba(255, 255, 255, 0.88);
            box-shadow: 0 18px 40px rgba(45, 42, 38, 0.06);
        }

        .wm-hero-main {
            padding: 1.5rem 1.6rem;
            background:
                radial-gradient(circle at top left, rgba(242, 198, 160, 0.26), transparent 34%),
                radial-gradient(circle at right center, rgba(122, 143, 123, 0.2), transparent 36%),
                linear-gradient(135deg, rgba(255, 255, 255, 0.96), rgba(247, 243, 237, 0.96));
        }

        .wm-eyebrow {
            margin: 0 0 0.55rem;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.22em;
            text-transform: uppercase;
            color: #c9a96a;
        }

        .wm-hero-title {
            margin: 0;
            font-family: 'Cinzel', serif;
            font-size: clamp(1.6rem, 2.6vw, 2.4rem);
            line-height: 1.08;
            color: #2d2a26;
        }

        .wm-hero-copy {
            max-width: 42rem;
            margin: 0.9rem 0 0;
            font-size: 0.95rem;
            line-height: 1.7;
            color: #746d66;
        }

        .wm-hero-side {
            padding: 1.35rem 1.4rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background:
                linear-gradient(160deg, rgba(46, 74, 98, 0.96), rgba(36, 60, 81, 0.96));
            color: #f8f4ef;
        }

        .wm-hero-side-title {
            margin: 0;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.7);
        }

        .wm-hero-side-list {
            display: flex;
            flex-direction: column;
            gap: 0.8rem;
            margin-top: 1rem;
        }

        .wm-hero-side-item {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            padding-bottom: 0.7rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }

        .wm-hero-side-item:last-child {
            border-bottom: 0;
            padding-bottom: 0;
        }

        .wm-hero-side-label {
            font-size: 0.9rem;
            font-weight: 600;
        }

        .wm-hero-side-value {
            font-size: 0.82rem;
            color: rgba(255, 255, 255, 0.74);
        }

        .wm-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        .wm-stat {
            display: block;
            padding: 1.15rem 1.2rem;
            position: relative;
            overflow: hidden;
            color: inherit;
            text-decoration: none;
            transition: transform 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
        }

        .wm-stat::before {
            content: "";
            position: absolute;
            inset: 0 auto 0 0;
            width: 0.35rem;
            background: var(--tone, #7a8f7b);
        }

        .wm-stat:hover {
            transform: translateY(-2px);
            border-color: color-mix(in srgb, var(--tone, #7a8f7b) 45%, #e8e3dc);
            box-shadow: 0 22px 44px rgba(45, 42, 38, 0.09);
        }

        .wm-stat-label {
            margin: 0;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #8b847d;
        }

        .wm-stat-head,
        .wm-panel-heading {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .wm-icon-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 999px;
            flex-shrink: 0;
        }

        .wm-icon-chip svg {
            width: 1.15rem;
            height: 1.15rem;
        }

        .wm-icon-chip.olive {
            background: rgba(122, 143, 123, 0.16);
            color: #617563;
        }

        .wm-icon-chip.blue {
            background: rgba(46, 74, 98, 0.12);
            color: #2e4a62;
        }

        .wm-icon-chip.gold {
            background: rgba(201, 169, 106, 0.16);
            color: #9a7a39;
        }

        .wm-icon-chip.rose {
            background: rgba(227, 183, 178, 0.22);
            color: #9c6f6b;
        }

        .wm-stat-value {
            margin: 0.55rem 0 0.35rem;
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
            color: #2d2a26;
        }

        .wm-stat-caption {
            margin: 0;
            font-size: 0.86rem;
            line-height: 1.55;
            color: #746d66;
        }

        .wm-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        .wm-stack {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .wm-panel {
            padding: 1.15rem 1.2rem;
        }

        .wm-panel-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .wm-panel-title {
            margin: 0;
            font-family: 'Cinzel', serif;
            font-size: 1.04rem;
            color: #2d2a26;
        }

        .wm-panel-subtitle {
            margin: 0.35rem 0 0;
            font-size: 0.83rem;
            line-height: 1.55;
            color: #8b847d;
        }

        .wm-link {
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: #2e4a62;
            text-decoration: none;
        }

        .wm-list {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .wm-item {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 0.9rem;
            align-items: start;
            padding: 0.95rem 1rem;
            border: 1px solid #eee7e0;
            border-radius: 1rem;
            background: #fffdfa;
            text-decoration: none;
        }

        .wm-item:hover {
            border-color: #d9c4ab;
            background: #fffaf4;
        }

        .wm-item-title {
            margin: 0;
            font-size: 0.96rem;
            font-weight: 700;
            color: #2d2a26;
        }

        .wm-item-meta,
        .wm-item-copy {
            margin: 0.28rem 0 0;
            font-size: 0.84rem;
            line-height: 1.55;
            color: #756f68;
        }

        .wm-item-aside {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.5rem;
            min-width: 7.5rem;
        }

        .wm-badge {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 0.35rem 0.62rem;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .wm-badge.olive { background: rgba(122, 143, 123, 0.16); color: #617563; }
        .wm-badge.blue { background: rgba(46, 74, 98, 0.12); color: #2e4a62; }
        .wm-badge.gold { background: rgba(201, 169, 106, 0.16); color: #9a7a39; }
        .wm-badge.rose { background: rgba(227, 183, 178, 0.22); color: #9c6f6b; }

        .wm-filter-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            margin: -0.15rem 0 0.95rem;
            border: 1px solid #e8e0d8;
            border-radius: 1rem;
            padding: 0.55rem;
            background: rgba(250, 247, 242, 0.75);
        }

        .wm-filter-label {
            display: inline-flex;
            align-items: center;
            min-height: 2rem;
            padding: 0 0.2rem;
            color: #8b847d;
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }

        .wm-filter-toggle {
            position: relative;
            display: inline-flex;
        }

        .wm-filter-toggle input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            pointer-events: none;
        }

        .wm-filter-toggle span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 2rem;
            border: 1px solid #e2d6ca;
            border-radius: 999px;
            padding: 0.42rem 0.72rem;
            background: #fffdfa;
            color: #756f68;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            cursor: pointer;
            transition: border-color 140ms ease, background 140ms ease, color 140ms ease;
        }

        .wm-filter-toggle input:checked + span {
            border-color: rgba(46, 74, 98, 0.48);
            background: rgba(46, 74, 98, 0.1);
            color: #2e4a62;
        }

        .wm-filter-toggle input:focus-visible + span {
            outline: 2px solid rgba(46, 74, 98, 0.32);
            outline-offset: 2px;
        }

        .wm-item-note {
            font-size: 0.79rem;
            color: #9a938c;
            text-align: right;
        }

        .wm-deadlines {
            display: grid;
            gap: 0.65rem;
        }

        .wm-deadline {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 0.75rem;
            align-items: start;
            border: 1px solid #eee7e0;
            border-radius: 1rem;
            padding: 0.95rem 1rem;
            background: #fffdfa;
            text-decoration: none;
        }

        .wm-deadline:hover {
            border-color: #d9c4ab;
            background: #fffaf4;
        }

        .wm-deadline.is-critical {
            border-color: rgba(201, 169, 106, 0.48);
            background: rgba(201, 169, 106, 0.08);
        }

        .wm-deadline.is-critical.rose {
            border-color: rgba(156, 67, 67, 0.38);
            background: rgba(227, 183, 178, 0.18);
        }

        .wm-deadline-due {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.4rem;
            min-width: 7rem;
        }

        .wm-deadline-date {
            color: #2d2a26;
            font-size: 0.82rem;
            font-weight: 800;
            white-space: nowrap;
        }

        .wm-empty {
            padding: 1rem;
            border: 1px dashed #d8cdc1;
            border-radius: 1rem;
            color: #8c857e;
            background: rgba(255, 255, 255, 0.55);
            font-size: 0.88rem;
        }

        @media (max-width: 1200px) {
            .wm-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .wm-hero {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 1400px) {
            .wm-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 720px) {
            .wm-stats,
            .wm-deadlines,
            .wm-grid {
                grid-template-columns: 1fr;
            }

            .wm-item {
                grid-template-columns: 1fr;
            }

            .wm-item-aside {
                align-items: flex-start;
                min-width: 0;
            }
        }
    </style>

    <div class="wm-dashboard">
        <section class="wm-hero">
            <div class="wm-hero-card wm-hero-main">
                <p class="wm-eyebrow">{{ __('Planning cockpit') }}</p>
                <h1 class="wm-hero-title">{{ __('Keep hot leads and active weddings in view.') }}</h1>
                <p class="wm-hero-copy">
                    {{ __('The dashboard is organized to surface what needs attention first: promising leads, active projects, confirmed upcoming events, operational deadlines, payments, and next follow ups.') }}
                </p>
            </div>

            <div class="wm-hero-card wm-hero-side">
                <div>
                    <h2 class="wm-hero-side-title">{{ __('Today’s focus') }}</h2>
                    <div class="wm-hero-side-list">
                        <div class="wm-hero-side-item">
                            <div class="wm-hero-side-label">{{ __('Review warm conversations') }}</div>
                            <div class="wm-hero-side-value">{{ trans_choice(':count lead ready|:count leads ready', $hotLeads->count()) }}</div>
                        </div>
                        <div class="wm-hero-side-item">
                            <div class="wm-hero-side-label">{{ __('Check production status') }}</div>
                            <div class="wm-hero-side-value">{{ trans_choice(':count active project|:count active projects', $projectsInPreparation->count()) }}</div>
                        </div>
                        <div class="wm-hero-side-item">
                            <div class="wm-hero-side-label">{{ __('Prepare upcoming events') }}</div>
                            <div class="wm-hero-side-value">{{ trans_choice(':count confirmed event coming up|:count confirmed events coming up', $upcomingConfirmedEvents->count()) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="wm-stats">
            @foreach($stats as $stat)
                @continue(auth()->user()?->canAccessNavigationModule($stat['module']) === false)
                <a class="wm-hero-card wm-stat" href="{{ $stat['url'] }}" aria-label="{{ __('Open :label', ['label' => $stat['label']]) }}" style="--tone:
                    {{ $stat['tone'] === 'blue' ? '#2E4A62' : ($stat['tone'] === 'gold' ? '#C9A96A' : ($stat['tone'] === 'rose' ? '#E3B7B2' : '#7A8F7B')) }};">
                    <div class="wm-stat-head">
                        <span class="wm-icon-chip {{ $stat['tone'] }}">
                            <x-filament::icon :icon="$stat['icon']" />
                        </span>
                        <p class="wm-stat-label">{{ $stat['label'] }}</p>
                    </div>
                    <p class="wm-stat-value">{{ $stat['value'] }}</p>
                    <p class="wm-stat-caption">{{ $stat['caption'] }}</p>
                </a>
            @endforeach
        </section>

        <section class="wm-grid">
            <div class="wm-stack">
                <article class="wm-panel">
                    <div class="wm-panel-header">
                        <div class="wm-panel-heading">
                            <span class="wm-icon-chip olive">
                                <x-filament::icon icon="heroicon-o-fire" />
                            </span>
                            <div>
                                <h2 class="wm-panel-title">{{ __('Hot leads') }}</h2>
                                <p class="wm-panel-subtitle">{{ __('Leads with active momentum and immediate commercial relevance.') }}</p>
                            </div>
                        </div>
                        @if (auth()->user()?->canAccessNavigationModule('leads') ?? true)
                            <a class="wm-link" href="{{ \App\Filament\Resources\LeadResource::getUrl() }}">{{ __('All leads') }}</a>
                        @endif
                    </div>

                    <div class="wm-list">
                        @forelse($hotLeads as $lead)
                            <a class="wm-item" href="{{ $lead['url'] }}">
                                <div>
                                    <p class="wm-item-title">{{ $lead['name'] }}</p>
                                    <p class="wm-item-meta">{{ $lead['region'] }} · {{ $lead['weddingPeriod'] }}</p>
                                    <p class="wm-item-copy">
                                        {{ $lead['guestCount'] ? trans_choice(':count guest expected|:count guests expected', $lead['guestCount']) : __('Guest count to define') }}
                                        @if($lead['pendingFollowUps'])
                                            · {{ trans_choice(':count pending follow-up|:count pending follow-ups', $lead['pendingFollowUps']) }}
                                        @endif
                                    </p>
                                </div>
                                <div class="wm-item-aside">
                                    <span class="wm-badge olive">{{ $lead['status'] }}</span>
                                </div>
                            </a>
                        @empty
                            <div class="wm-empty">{{ __('No hot leads at the moment.') }}</div>
                        @endforelse
                    </div>
                </article>

                <article class="wm-panel">
                    <div class="wm-panel-header">
                        <div class="wm-panel-heading">
                            <span class="wm-icon-chip blue">
                                <x-filament::icon icon="heroicon-o-folder-open" />
                            </span>
                            <div>
                                <h2 class="wm-panel-title">{{ __('Projects in preparation') }}</h2>
                                <p class="wm-panel-subtitle">{{ __('Weddings being built, coordinated, or finalized right now.') }}</p>
                            </div>
                        </div>
                        @if (auth()->user()?->canAccessNavigationModule('projects') ?? true)
                            <a class="wm-link" href="{{ \App\Filament\Resources\ProjectResource::getUrl() }}">{{ __('All projects') }}</a>
                        @endif
                    </div>

                    <div class="wm-list">
                        @forelse($projectsInPreparation as $project)
                            <a class="wm-item" href="{{ $project['url'] }}">
                                <div>
                                    <p class="wm-item-title">{{ $project['name'] }}</p>
                                    <p class="wm-item-meta">{{ $project['couple'] }}</p>
                                    <p class="wm-item-copy">{{ $project['place'] }} · {{ $project['date'] }}</p>
                                </div>
                                <div class="wm-item-aside">
                                    <span class="wm-badge blue">{{ $project['status'] }}</span>
                                </div>
                            </a>
                        @empty
                            <div class="wm-empty">{{ __('No active projects in preparation.') }}</div>
                        @endforelse
                    </div>
                </article>
            </div>

            <div class="wm-stack">
                <article class="wm-panel">
                    <div class="wm-panel-header">
                        <div class="wm-panel-heading">
                            <span class="wm-icon-chip rose">
                                <x-filament::icon icon="heroicon-o-clipboard-document-check" />
                            </span>
                            <div>
                                <h2 class="wm-panel-title">{{ __('Deadlines') }}</h2>
                                <p class="wm-panel-subtitle">{{ __('Next 10 operational dates from checklist items and project events.') }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="wm-filter-group" aria-label="{{ __('Deadline filters') }}">
                        <span class="wm-filter-label">{{ __('Filters') }}</span>
                        <label class="wm-filter-toggle">
                            <input type="checkbox" wire:model.live="showMyChecklistDeadlines">
                            <span>{{ __('My checklist') }}</span>
                        </label>
                        <label class="wm-filter-toggle">
                            <input type="checkbox" wire:model.live="showCouplesChecklistDeadlines">
                            <span>{{ __('Couples checklist') }}</span>
                        </label>
                        <label class="wm-filter-toggle">
                            <input type="checkbox" wire:model.live="showUpcomingEventDeadlines">
                            <span>{{ __('Upcoming events') }}</span>
                        </label>
                    </div>

                    <div class="wm-deadlines">
                        @forelse($upcomingDeadlines as $deadline)
                            <a class="wm-deadline {{ $deadline['is_critical'] ? 'is-critical' : '' }} {{ $deadline['tone'] }}" href="{{ $deadline['url'] }}">
                                <div>
                                    <span class="wm-badge {{ $deadline['tone'] }}">{{ __($deadline['kind']) }}</span>
                                    <p class="wm-item-title" style="margin-top: .55rem;">{{ $deadline['title'] }}</p>
                                    <p class="wm-item-meta">{{ $deadline['context'] }}</p>
                                </div>
                                <div class="wm-deadline-due">
                                    <span class="wm-deadline-date">{{ $deadline['due'] }}</span>
                                    <span class="wm-badge {{ $deadline['tone'] }}">{{ $deadline['urgency'] }}</span>
                                </div>
                            </a>
                        @empty
                            <div class="wm-empty">{{ __('No upcoming operational deadlines found.') }}</div>
                        @endforelse
                    </div>
                </article>

                <article class="wm-panel">
                    <div class="wm-panel-header">
                        <div class="wm-panel-heading">
                            <span class="wm-icon-chip blue">
                                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" />
                            </span>
                            <div>
                                <h2 class="wm-panel-title">{{ __('Upcoming appointments / follow up') }}</h2>
                                <p class="wm-panel-subtitle">{{ __('Next planned calls, reminders, and touchpoints.') }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="wm-list">
                        @forelse($upcomingFollowUps as $followUp)
                            <a class="wm-item" href="{{ $followUp['url'] }}">
                                <div>
                                    <p class="wm-item-title">{{ $followUp['subject'] }}</p>
                                    <p class="wm-item-meta">{{ $followUp['lead'] }}</p>
                                    <p class="wm-item-copy">{{ $followUp['type'] }} · {{ $followUp['dueAt'] }}</p>
                                </div>
                                <div class="wm-item-aside">
                                    <span class="wm-badge rose">{{ $followUp['priority'] }}</span>
                                </div>
                            </a>
                        @empty
                            <div class="wm-empty">{{ __('No pending follow ups scheduled.') }}</div>
                        @endforelse
                    </div>
                </article>
            </div>

            <div class="wm-stack">
                <article class="wm-panel">
                    <div class="wm-panel-header">
                        <div class="wm-panel-heading">
                            <span class="wm-icon-chip gold">
                                <x-filament::icon icon="heroicon-o-banknotes" />
                            </span>
                            <div>
                                <h2 class="wm-panel-title">{{ __('Payments') }}</h2>
                                <p class="wm-panel-subtitle">{{ __('Unpaid and next payments across active projects.') }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="wm-deadlines">
                        @forelse($upcomingPayments as $payment)
                            <a class="wm-deadline {{ $payment['is_critical'] ? 'is-critical' : '' }} {{ $payment['tone'] }}" href="{{ $payment['url'] }}">
                                <div>
                                    <span class="wm-badge {{ $payment['tone'] }}">{{ __($payment['kind']) }}</span>
                                    <p class="wm-item-title" style="margin-top: .55rem;">{{ $payment['title'] }}</p>
                                    <p class="wm-item-meta">{{ $payment['context'] }}</p>
                                </div>
                                <div class="wm-deadline-due">
                                    <span class="wm-deadline-date">{{ $payment['due'] }}</span>
                                    @if($payment['amount'])
                                        <span class="wm-badge {{ $payment['tone'] }}">{{ $payment['amount'] }}</span>
                                    @else
                                        <span class="wm-badge {{ $payment['tone'] }}">{{ $payment['urgency'] }}</span>
                                    @endif
                                </div>
                            </a>
                        @empty
                            <div class="wm-empty">{{ __('No unpaid upcoming payments found.') }}</div>
                        @endforelse
                    </div>
                </article>

                <article class="wm-panel">
                    <div class="wm-panel-header">
                        <div class="wm-panel-heading">
                            <span class="wm-icon-chip gold">
                                <x-filament::icon icon="heroicon-o-calendar-days" />
                            </span>
                            <div>
                                <h2 class="wm-panel-title">{{ __('Upcoming confirmed events') }}</h2>
                                <p class="wm-panel-subtitle">{{ __('Confirmed celebrations approaching soon.') }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="wm-list">
                        @forelse($upcomingConfirmedEvents as $event)
                            <a class="wm-item" href="{{ $event['url'] }}">
                                <div>
                                    <p class="wm-item-title">{{ $event['name'] }}</p>
                                    <p class="wm-item-meta">{{ $event['couple'] }}</p>
                                    <p class="wm-item-copy">{{ $event['place'] }} · {{ $event['guests'] ? trans_choice(':count guest|:count guests', $event['guests']) : __('Guest list to define') }}</p>
                                </div>
                                <div class="wm-item-aside">
                                    <span class="wm-badge gold">{{ $event['date'] }}</span>
                                    <div class="wm-item-note">{{ trans_choice(':count day|:count days', $event['days']) }}</div>
                                </div>
                            </a>
                        @empty
                            <div class="wm-empty">{{ __('No confirmed upcoming events found.') }}</div>
                        @endforelse
                    </div>
                </article>
            </div>
        </section>
    </div>
</x-filament-panels::page>
