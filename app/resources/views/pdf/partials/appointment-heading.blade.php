<div class="event-heading">
    <h2 class="appointment-title">{{ $event->title }}</h2>
    <table class="appointment-schedule">
        <tr>
            <td class="appointment-date-cell">
                <div class="schedule-label">{{ __('Date') }}</div>
                <div class="schedule-date">
                    {{ $event->starts_at->locale(app()->getLocale())->translatedFormat(app()->isLocale('it') ? 'l j F Y' : 'l, F j, Y') }}
                    @if (! $event->starts_at->isSameDay($event->ends_at ?: $event->starts_at))
                        <br><span class="schedule-until">to {{ ($event->ends_at ?: $event->starts_at)->locale(app()->getLocale())->translatedFormat(app()->isLocale('it') ? 'l j F Y' : 'l, F j, Y') }}</span>
                    @endif
                </div>
            </td>
            <td class="appointment-time-cell">
                <div class="schedule-label">{{ __('Time') }}</div>
                <div class="schedule-time">{{ $event->is_all_day ? 'All day' : $project->formatTimeForDisplay($event->starts_at) . ' - ' . $project->formatTimeForDisplay($event->ends_at ?: $event->starts_at) }}</div>
            </td>
        </tr>
    </table>
</div>
