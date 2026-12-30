<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $project->name }} - Event program</title>
    <style>
        @include('pdf.partials.company-program-styles')
        .event { margin-top:28px; }
        .event + .event { padding-top:22px; border-top:1px solid {{ $company['pdf_palette']['line'] }}; }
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
        <div class="meta">{{ __('Event program from :start to :end', [
            'start' => $project->materialLanguage()->date($startsAt),
            'end' => $project->materialLanguage()->date($endsAt),
        ]) }}</div>
        @if ($project->coupleNames())
            <div class="meta">{{ $project->coupleNames() }}</div>
        @endif
        <div class="journey-rule"></div>
    </header>

    @foreach ($events as $event)
        <section class="event">
            @include('pdf.partials.appointment-heading')
            @if (filled($event->description))
                <div class="notes-label">{{ __('Notes') }}</div>
                <div class="notes">{!! nl2br(e($event->description)) !!}</div>
            @endif
            @if (filled($event->program_html))
                <div class="program">{!! $event->program_html !!}</div>
            @endif
        </section>
    @endforeach

</body>
</html>
