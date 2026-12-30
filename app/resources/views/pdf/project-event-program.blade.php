<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $project->name }} - {{ $event->title }} program</title>
    <style>
        @include('pdf.partials.company-program-styles')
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
                {{ $project->coupleNames() ? ' · ' : '' }}{{ __('Wedding date :date', ['date' => $project->materialLanguage()->date($project->event_start_date)]) }}
                @if ($project->event_end_date && ! $project->event_start_date->isSameDay($project->event_end_date))
                    - {{ $project->materialLanguage()->date($project->event_end_date) }}
                @endif
            @endif
            @if ($project->displayLocationLabel())
                {{ ($project->coupleNames() || $project->event_start_date) ? ' · ' : '' }}{{ $project->displayLocationLabel() }}
            @endif
        </div>
        <div class="journey-rule"></div>
    </header>

    <section class="section">
        @include('pdf.partials.appointment-heading')
        @if ($event->description)
            <p>{{ $event->description }}</p>
        @endif
    </section>

    <section class="section">
        <div class="program">{!! $event->program_html !!}</div>
    </section>

</body>
</html>
