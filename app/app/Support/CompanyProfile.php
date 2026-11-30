<?php

namespace App\Support;

use App\Models\Config;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CompanyProfile
{
    public const FIELDS = [
        'legal_name' => ['company-legal-name', 'Company — Business / legal name'],
        'address' => ['company-address', 'Company — Address'],
        'logo' => ['company-logo', 'Company — Logo'],
        'email' => ['company-email', 'Company — Email'],
        'phone' => ['company-phone', 'Company — Phone'],
        'whatsapp' => ['company-whatsapp', 'Company — WhatsApp'],
        'contact_notes' => ['company-contact-notes', 'Company — Contact notes'],
        'social_links' => ['company-social-links', 'Company — Social channels'],
        'pdf_palette' => ['company-pdf-palette', 'Company — PDF colour palette'],
        'events_header' => ['company-events-header', 'Company — Events PDF header'],
        'events_heading' => ['company-events-heading', 'Company — Events PDF greeting'],
    ];

    public const IMAGE_FIELDS = ['logo', 'events_header'];

    public const PDF_PALETTES = [
        'olive' => ['primary' => '#59634C', 'accent' => '#B59A62', 'ink' => '#47453F', 'paper' => '#FFFDF8', 'line' => '#E3DCCB'],
        'rose' => ['primary' => '#8B6870', 'accent' => '#B39779', 'ink' => '#514347', 'paper' => '#FFFBF9', 'line' => '#EADBD6'],
        'coastal' => ['primary' => '#536E7A', 'accent' => '#B89D73', 'ink' => '#414E53', 'paper' => '#FCFDFC', 'line' => '#DCE4E2'],
    ];

    public function settings(): array
    {
        $records = Config::whereIn('slug', array_column(self::FIELDS, 0))->get()->keyBy('slug');
        $data = [];
        foreach (self::FIELDS as $key => [$slug]) {
            $record = $records->get($slug);
            $data[$key] = in_array($key, self::IMAGE_FIELDS, true) ? $record?->img : $record?->text;
        }
        $data['social_links'] = $this->socialLinks(json_decode($data['social_links'] ?? '[]', true) ?? []);
        $data['pdf_palette'] = $this->palette(json_decode($data['pdf_palette'] ?? '[]', true));

        return $data;
    }

    public function save(array $data): void
    {
        DB::transaction(function () use ($data): void {
            foreach (self::FIELDS as $key => [$slug, $label]) {
                $value = $data[$key] ?? null;
                if ($key === 'social_links') {
                    $value = json_encode($this->socialLinks($value ?? []), JSON_THROW_ON_ERROR);
                } elseif ($key === 'pdf_palette') {
                    $value = json_encode($this->palette($value), JSON_THROW_ON_ERROR);
                }
                $isImage = in_array($key, self::IMAGE_FIELDS, true);
                Config::updateOrCreate(['slug' => $slug], ['label' => $label,
                    'type' => $isImage ? Config::TYPE_IMAGE : Config::TYPE_TEXT,
                    'img' => $isImage ? $value : null, 'text' => $isImage ? null : $value]);
            }
        });
    }

    /** Resolve branding in project context; future company assignment belongs here. */
    public function forProject(Project $project): array
    {
        $data = $this->settings();
        $data['logo_data_uri'] = $this->imageDataUri($data['logo']);
        $data['events_header_data_uri'] = $this->imageDataUri($data['events_header']);
        $data['pdf_fonts'] = [
            'heading' => public_path('fonts/pdf/Cinzel-Regular.ttf'),
            'script' => public_path('fonts/pdf/GreatVibes-Regular.ttf'),
            'body' => public_path('fonts/pdf/Halant-Regular.ttf'),
            'body_bold' => public_path('fonts/pdf/Halant-Bold.ttf'),
        ];
        $digits = preg_replace('/\D/', '', $data['whatsapp'] ?? '');
        $digits = preg_replace('/^00/', '', $digits);
        $data['whatsapp_url'] = $digits !== '' ? 'https://wa.me/'.$digits : null;
        $data['contact_notes'] = str_replace('[WHATSAPP]', $data['whatsapp'] ?? '', $data['contact_notes'] ?? '');

        return $data;
    }

    private function imageDataUri(?string $path): ?string
    {
        if (! $path || ! str_starts_with($path, 'configs/') || str_contains($path, '..') || str_contains($path, '\\')
            || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $mime = Storage::disk('public')->mimeType($path);
        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));
    }

    private function palette(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $preset = in_array($value['preset'] ?? '', [...array_keys(self::PDF_PALETTES), 'custom'], true) ? $value['preset'] : 'olive';
        $defaults = self::PDF_PALETTES[$preset] ?? self::PDF_PALETTES['olive'];
        $colors = [];
        foreach ($defaults as $key => $fallback) {
            $colors[$key] = is_string($value[$key] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $value[$key]) ? $value[$key] : $fallback;
        }

        return ['preset' => $preset, ...$colors];
    }

    private function socialLinks(mixed $links): array
    {
        if (! is_array($links)) {
            return [];
        }

        return array_values(array_filter($links, fn ($link) => is_array($link)
            && is_string($link['label'] ?? null) && filled($link['label']) && is_string($link['url'] ?? null)
            && filter_var($link['url'], FILTER_VALIDATE_URL)
            && in_array(strtolower(parse_url($link['url'], PHP_URL_SCHEME) ?? ''), ['http', 'https'], true)));
    }
}
