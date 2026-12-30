<?php

namespace App\Support\Moodboard;

use App\Models\MoodboardVisual;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ImageGenerator
{
    public function __construct(private StudioImages $images) {}

    public function generate(MoodboardVisual $visual): string
    {
        $parameters = [
            'model' => config('moodboard.image_model'),
            'size' => '1536x1024',
            'quality' => 'medium',
            'output_format' => 'jpeg',
            'n' => 1,
            'prompt' => $this->prompt($visual),
        ];
        $request = Http::baseUrl('https://api.openai.com/v1/images')
            ->withToken(config('moodboard.openai_key'))
            ->connectTimeout(10)
            ->timeout(150);

        $references = $visual->input['references'] ?? [];
        foreach ($references as $index => $reference) {
            $bytes = $this->images->normalize($this->images->read($reference['disk'], $reference['path']), 1400);
            $request->attach('image[]', $bytes, 'reference-'.($index + 1).'.jpg', ['Content-Type' => 'image/jpeg']);
        }

        $response = $request->post($references ? 'edits' : 'generations', $parameters);
        if (! $response->successful()) {
            throw new RuntimeException('Image generation returned HTTP '.$response->status());
        }

        $image = base64_decode((string) $response->json('data.0.b64_json'), true);
        if (! $image) {
            throw new RuntimeException('Image generation returned no image.');
        }

        return $this->images->normalize($image);
    }

    private function prompt(MoodboardVisual $visual): string
    {
        $input = $visual->input;
        $brief = $input['brief'] ?? [];
        $detail = $visual->kind === 'table';
        $prompt = match (true) {
            $visual->parent_id && $detail => 'Edit the first image as directed. Preserve the existing place setting and product finishes except for requested changes, and use the tabletop-only close-up framing below.',
            (bool) $visual->parent_id => 'Edit the first image as directed. Preserve the architecture, composition and all elements the planner did not ask to change.',
            $detail => 'Produce one photorealistic wedding editorial photograph focused on a single place setting. Make the exact materials, finishes and details of the selected tabletop items easy to see.',
            default => 'Produce one wide editorial photograph of a wedding reception concept with a convincing venue and table layout, based on the visual direction and the brief.',
        };

        $paletteLabel = ($input['palette_suggested'] ?? false)
            ? 'Suggested palette, adapt to the requested colors and floral preferences' : 'Palette';
        $context = array_filter([
            'Venue' => $detail ? null : ($brief['venue'] ?? null),
            'Wedding style' => $brief['style'] ?? null,
            $paletteLabel => implode(', ', $brief['palette'] ?? []),
            'Number of guests to plan for' => $detail ? null : ($brief['guests'] ?? null),
            'Reception format' => $brief['reception'] ?? null,
            'Planner notes' => $brief['notes'] ?? null,
            'Visual direction' => $input['direction'] ?? null,
            'Requested edit' => $visual->instruction,
        ]);
        foreach ($context as $label => $value) {
            $prompt .= "\n{$label}: {$value}";
        }
        foreach ($input['questionnaire'] ?? [] as $label => $value) {
            $prompt .= "\nCouple’s questionnaire — {$label}: {$value}";
        }
        $prompt .= "\nUse the questionnaire as creative context. Follow the planner’s current brief for the final direction.";
        foreach ($detail ? [] : ($input['venue_details'] ?? []) as $label => $value) {
            $prompt .= "\nKnown venue detail — {$label}: {$value}";
        }

        foreach ($input['items'] ?? [] as $item) {
            if ($detail && $item['category'] === 'chair') {
                continue;
            }

            $role = match (true) {
                $detail && $item['category'] === 'table' => 'Use this selected item (table) for the photographed tabletop surface and material',
                $item['category'] === 'inspiration' => 'Use this complete tablescape for styling inspiration, following the event brief and the individual product selections',
                default => 'Use this selected item ('.$item['category'].')',
            };
            $prompt .= "\n{$role}: {$item['name']} {$item['description']}";
        }
        foreach ($input['references'] ?? [] as $index => $reference) {
            $prompt .= "\nImage ".($index + 1)." is {$reference['label']}.";
        }

        if ($detail) {
            $prompt .= "\nTABLETOP-ONLY CLOSE-UP: photograph from just above a single place setting at approximately 45 degrees. The tabletop or linen fills the frame from edge to edge. Make the plate, flatware, glass and napkin the main subjects, with nearby tabletop flowers or candles as accents. A neighboring setting may appear only as a cropped detail. Keep the table legs, chairs, people, floor, walls, landscape, other tables and the venue out of frame. Use any wider references only for materials, light and styling, with this tight framing throughout. Show a single photograph.";
        } else {
            $prompt .= "\nRespect the architectural features of any venue references.";
        }

        return $prompt."\nRespect the silhouettes, materials and finishes of any selected product references. Use believable scale. No lettering, watermarks or branding.";
    }
}
