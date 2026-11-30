<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $project->name }} - Event program</title>
    <style>
        @include('pdf.partials.company-program-styles')
        .event { margin-top:28px; }
        .event + .event { padding-top:22px; border-top:1px solid {{ $company['pdf_palette']['line'] }}; }
        .event-heading { page-break-inside: avoid; }
        .timing { margin:6px 0 12px; font-size:13px; color:{{ $company['pdf_palette']['primary'] }}; }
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
        <div class="meta">Event program from {{ $startsAt->format('F j, Y') }} to {{ $endsAt->format('F j, Y') }}</div>
        @if ($project->coupleNames())
            <div class="meta">{{ $project->coupleNames() }}</div>
        @endif
        <div class="journey-rule"></div>
    </header>

    @foreach ($events as $event)
        <section class="event">
            <div class="event-heading">
                <h2>{{ $event->title }}</h2>
                <div class="timing">
                    {{ $event->starts_at->format('l, F j, Y') }}
                    @if (! $event->starts_at->isSameDay($event->ends_at ?: $event->starts_at))
                        - {{ ($event->ends_at ?: $event->starts_at)->format('l, F j, Y') }}
                    @endif
                    · {{ $event->is_all_day ? 'All day' : $project->formatTimeForDisplay($event->starts_at) . ' - ' . $project->formatTimeForDisplay($event->ends_at ?: $event->starts_at) }}
                </div>
            </div>
            @if (filled($event->description))
                <div class="notes-label">Notes</div>
                <div class="notes">{!! nl2br(e($event->description)) !!}</div>
            @endif
            @if (filled($event->program_html))
                <div class="program">{!! $event->program_html !!}</div>
            @endif
        </section>
    @endforeach

</body>
</html>
