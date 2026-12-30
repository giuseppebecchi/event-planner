<?php

namespace App\Support\Moodboard;

use App\Models\Lead;
use App\Models\MoodboardStudio;
use App\Models\MoodboardVisual;
use App\Models\Project;
use App\Models\SupplierImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class References
{
    public static function for(Project|Lead $owner, ?MoodboardStudio $studio, EventDesignContext $context): Collection
    {
        $references = collect();
        $venue = $context->venue;
        $venueGroup = $venue ? 'Location · '.$venue->name : 'Location';
        $seenVenuePaths = [];

        foreach ($venue?->images()->get() ?? [] as $image) {
            $description = trim((string) $image->description);
            $title = $image->title ?: (SupplierImage::TYPE_OPTIONS[$image->image_type] ?? $venue->name);
            $label = 'a real photograph of the venue, '.$title.($description ? ' — '.mb_substr($description, 0, 300) : '');
            $references->put('venue-'.$image->id, self::publicImage($image->image_path, $title, $label, 'venue', $venueGroup));
            $seenVenuePaths[$image->image_path] = true;
        }

        $lead = $context->lead;
        $prefix = 'leads/'.$lead?->id.'/questionnaire-inspirations/';
        foreach (array_values((array) ($lead?->form_payload['visual_inspirations'] ?? [])) as $index => $path) {
            if (! is_string($path) || ! str_starts_with($path, $prefix)
                || ! preg_match('/^[a-z0-9._-]+\.(?:jpe?g|png|webp)$/i', substr($path, strlen($prefix)))
                || ! Storage::disk('public')->exists($path)) {
                continue;
            }

            $references->put('questionnaire-'.hash('sha256', $path), self::publicImage(
                $path, 'Ispirazione '.($index + 1), 'a style reference shared by the couple', 'questionnaire', 'Questionario degli sposi',
            ));
        }

        if ($owner instanceof Project) {
            if ($owner->cover_image_path) {
                $references->put('cover', self::publicImage($owner->cover_image_path, 'Copertina evento', 'the event cover photograph', 'cover', 'Moodboard dell’evento'));
            }
            foreach ($owner->projectImages()->latest()->get() as $image) {
                $isVenue = $venue && (int) $image->supplier_id === $venue->id;
                if ($isVenue && isset($seenVenuePaths[$image->image_path])) {
                    continue;
                }

                $references->put('project-'.$image->id, self::publicImage(
                    $image->image_path,
                    $image->description ?: ($isVenue ? $venue->name : 'Foto dalla moodboard'),
                    $isVenue ? 'a real photograph of the venue selected for this event' : 'an event moodboard reference',
                    $isVenue ? 'venue' : 'project',
                    $isVenue ? $venueGroup : 'Moodboard dell’evento',
                ));
            }

            if ($lead) {
                $leadStudio = MoodboardStudio::where(MoodboardStudio::ownerKey($lead))->first();
                foreach ($leadStudio?->visuals()->where('status', 'ready')->whereNotNull('approved_at')->latest()->get() ?? [] as $photo) {
                    $references->put('lead-'.$photo->id, self::studioImage($photo, $photo->title, 'a visual approved in the initial proposal', 'proposal', 'Proposta iniziale'));
                }
            }
        }

        foreach ($studio?->visuals()->where('kind', 'reference')->latest()->get() ?? [] as $photo) {
            $source = $photo->input['source'] ?? null;
            if ($source && ($original = $references->get($source))) {
                $references->put($source, [
                    ...self::studioImage($photo, $original['title'], $original['label'], $original['source'], $original['group']),
                    'visual_id' => $photo->id,
                ]);

                continue;
            }

            $references->put('upload-'.$photo->id, [
                ...self::studioImage($photo, $photo->title, 'a visual reference added by the planner', 'upload', 'Caricamenti Studio'),
                'visual_id' => $photo->id,
            ]);
        }

        return $references;
    }

    private static function studioImage(MoodboardVisual $visual, string $title, string $label, string $source, string $group): array
    {
        return [
            'disk' => 'local', 'path' => $visual->image_path, 'title' => $title,
            'url' => route('admin.moodboard.visual', $visual), 'label' => $label, 'source' => $source, 'group' => $group,
        ];
    }

    private static function publicImage(string $path, string $title, string $label, string $source, string $group): array
    {
        return [
            'disk' => 'public', 'path' => $path, 'title' => $title,
            'url' => Storage::disk('public')->url($path), 'label' => $label, 'source' => $source, 'group' => $group,
        ];
    }
}
