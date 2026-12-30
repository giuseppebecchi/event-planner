<?php

namespace App\Support\Moodboard;

use App\Models\Lead;
use App\Models\Project;
use App\Models\Supplier;
use Illuminate\Support\Collection;

class EventDesignContext
{
    private const QUESTIONNAIRE_FIELDS = [
        'wedding_vision' => ['Visione del matrimonio', 'Wedding vision', true],
        'table_setup' => ['Allestimento dei tavoli', 'Preferred table layout', true],
        'flower_palette' => ['Palette floreale', 'Floral palette', true],
        'venue_types' => ['Tipo di location', 'Preferred venue types', true],
        'ceremony_type' => ['Tipo di cerimonia', 'Ceremony type', true],
        'wedding_period' => ['Periodo del matrimonio', 'Wedding season or period', true],
        'wedding_end_time' => ['Orario di fine', 'Expected end time', true],
        'priority_services' => ['Priorità degli sposi', 'Couple’s priorities', true],
        'additional_events' => ['Eventi collaterali', 'Side events for context', false],
        'planner_expectations' => ['Aspettative sul servizio', 'Expectations for the planner', false],
        'additional_notes' => ['Altre indicazioni', 'Additional notes from the couple', false],
    ];

    public readonly ?Lead $lead;

    public readonly ?Supplier $venue;

    public function __construct(private Lead|Project $owner)
    {
        $this->lead = $owner instanceof Lead ? $owner : $owner->lead;
        $this->venue = $this->resolveVenue();
    }

    public function briefDefaults(): array
    {
        $payload = $this->lead?->form_payload ?? [];
        $project = $this->owner instanceof Project ? $this->owner : null;
        $region = $project?->region ?: $this->lead?->desired_region ?: ($payload['desired_region'] ?? null);
        $venueName = $this->venue?->name ?: $this->owner->venue ?: $this->lead?->venue ?: $region;

        return [
            'venue' => mb_substr(self::text($venueName), 0, 255),
            'style' => mb_substr(self::text($this->owner->style_description) ?: self::text($this->lead?->style_description)
                ?: self::text($payload['wedding_vision'] ?? null), 0, 5000),
            'guests' => $project?->final_guest_count ?: $this->owner->estimated_guest_count ?: $this->lead?->estimated_guest_count,
            'reception' => mb_substr(self::text($payload['table_setup'] ?? null), 0, 200),
            'notes' => '',
        ];
    }

    public function questionnaire(): Collection
    {
        $payload = $this->lead?->form_payload ?? [];
        $answers = collect();
        foreach (self::QUESTIONNAIRE_FIELDS as $key => [$title, $label, $default]) {
            $value = self::text($payload[$key] ?? null);
            if ($value !== '') {
                $answers->put($key, compact('title', 'label', 'default', 'value'));
            }
        }

        return $answers;
    }

    public function pinterest(): ?string
    {
        $url = self::text($this->lead?->form_payload['pinterest_board'] ?? null);

        return filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            ? $url
            : null;
    }

    public function venueDetails(): array
    {
        $venue = $this->venue;

        return array_filter([
            'Locality' => self::text($venue?->loc_locality),
            'Architecture' => Supplier::LOCATION_STRUCTURE_TYPES[$venue?->loc_structure_type] ?? '',
            'Venue style' => Supplier::LOCATION_STYLE_TYPES[$venue?->loc_style] ?? '',
            'Reception spaces' => mb_substr(self::text($venue?->loc_event_spaces), 0, 800),
        ]);
    }

    private function resolveVenue(): ?Supplier
    {
        $confirmed = $this->owner instanceof Project ? $this->owner->confirmedVenueProposal()?->supplier : null;
        if ($venue = $confirmed ?? $this->owner->venueRecord) {
            return $venue;
        }

        if ($name = self::text($this->owner->venue)) {
            $matches = Supplier::where('organization_id', $this->owner->organization_id)
                ->where('category_id', Supplier::locationCategoryId())
                ->where('name', $name)->limit(2)->get();

            return $matches->count() === 1 ? $matches->first() : null;
        }

        return $this->lead?->venueRecord;
    }

    private static function text(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_filter(array_map(self::text(...), $value)));
        }

        if (! is_string($value)) {
            return '';
        }

        $text = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/<(?:br\s*\/?|\/(?:p|li|div))>/i', ' ', $text);

        return trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
    }
}
