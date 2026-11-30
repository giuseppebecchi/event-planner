<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $project->name }} - {{ $event->title }} program</title>
    <style>
        @include('pdf.partials.company-program-styles')
        .summary { margin:12px 0; width:100%; border-collapse:collapse; }
        .summary td { width:33.33%; padding:5px 10px 5px 0; border-bottom:1px solid {{ $company['pdf_palette']['line'] }}; vertical-align:top; }
        .value { margin-top:4px; font-size:14px; }
        .section { margin-top: 18px; }
        .journey-art { text-align:center; }
        .journey-art img { width:85%; }
        .journey-script { font-size:32px; line-height:42px; }
        .journey-header { margin-bottom:16px; }
    </style>
</head>
<body>
    @include('pdf.partials.company-program-branding')
    @include('pdf.partials.events-illustration')
    <header class="journey-header">
        @if ($company['events_heading'])
            <div class="journey-script">{{ $company['events_heading'] }}</div>
        @endif
        <h1>{{ $project->name }}</h1>
        <div class="meta">
            @if ($project->coupleNames())
                {{ $project->coupleNames() }}
            @endif
            @if ($project->event_start_date)
                {{ $project->coupleNames() ? ' · ' : '' }}Wedding date {{ $project->event_start_date->format('F j, Y') }}
                @if ($project->event_end_date && ! $project->event_start_date->isSameDay($project->event_end_date))
                    - {{ $project->event_end_date->format('F j, Y') }}
                @endif
            @endif
            @if ($project->displayLocationLabel())
                {{ ($project->coupleNames() || $project->event_start_date) ? ' · ' : '' }}{{ $project->displayLocationLabel() }}
            @endif
        </div>
        <div class="journey-rule"></div>
    </header>

    <section class="section">
        <h2>{{ $event->title }}</h2>
        @if ($event->description)
            <p>{{ $event->description }}</p>
        @endif
    </section>

    <table class="summary">
        <tr>
            <td>
                <div class="label">Start</div>
                <div class="value">
                    {{ $event->starts_at->format('F j, Y') }}
                    @if (! $event->is_all_day)
                        · {{ $project->formatTimeForDisplay($event->starts_at) }}
                    @endif
                </div>
            </td>
            <td>
                <div class="label">End</div>
                <div class="value">
                    {{ ($event->ends_at ?: $event->starts_at)->format('F j, Y') }}
                    @if (! $event->is_all_day)
                        · {{ $project->formatTimeForDisplay($event->ends_at ?: $event->starts_at) }}
                    @endif
                </div>
            </td>
            <td>
                <div class="label">Timing</div>
                <div class="value">{{ $event->is_all_day ? 'All day' : 'Timed event' }}</div>
            </td>
        </tr>
    </table>

    <section class="section">
        <div class="program">{!! $event->program_html !!}</div>
    </section>

</body>
</html>
