<?php

namespace App\Support;

use App\Models\Config;
use App\Models\Lead;
use App\Models\Organization;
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
        'representative' => ['company-representative', 'Company — Representative'],
        'vat_number' => ['company-vat-number', 'Company — VAT number'],
        'credit_logo' => ['company-credit-logo', 'Company — Credit logo'],
        'proposal_social_block' => ['company-proposal-social-block', 'Company — Proposal social image'],
        'proposal_cover_title' => ['company-proposal-cover-title', 'Company — Proposal cover title'],
        'proposal_tagline' => ['company-proposal-tagline', 'Company — Proposal tagline'],
        'proposal_locality' => ['company-proposal-locality', 'Company — Proposal city'],
        'questionnaire_discovery' => ['company-questionnaire-discovery', 'Company — Questionnaire referral question'],
        'questionnaire_footer' => ['company-questionnaire-footer', 'Company — Questionnaire footer'],
        'proposal_images' => ['company-proposal-images', 'Company — Proposal default image paths (JSON)'],
        'legacy_proposal' => ['company-legacy-proposal', 'Company — Legacy proposal defaults (JSON)'],
        'default_wedding_supplier' => ['company-default-wedding-supplier', 'Company — Default wedding planner supplier ID'],
    ];

    public const IMAGE_FIELDS = ['logo', 'events_header', 'credit_logo', 'proposal_social_block'];

    public const PDF_PALETTES = PdfPalettes::COLORS;

    public readonly Organization $organization;

    public function __construct(?Organization $organization = null)
    {
        $this->organization = $organization?->exists ? $organization : (app(ActiveOrganization::class)->organization ?? Organization::firstWorkspace());
    }

    public static function forRecord(Lead|Project $record): self
    {
        return new self($record->organization_id === null ? null : $record->organization()->firstOrFail());
    }

    public function configs(): \Illuminate\Database\Eloquent\Builder
    {
        return Config::withoutGlobalScope('organization')->whereBelongsTo($this->organization);
    }

    public function image(string $slug): ?string
    {
        return $this->configs()->where('slug', $slug)->where('type', Config::TYPE_IMAGE)->value('img');
    }

    public function text(string $slug): ?string
    {
        return $this->configs()->where('slug', $slug)->where('type', Config::TYPE_TEXT)->value('text');
    }

    public function brandingUrl(string $slug): ?string
    {
        $path = $this->image($slug);
        $prefix = 'organizations/'.$this->organization->id.'/configs/';
        if (! $path || ! str_starts_with($path, $prefix) || str_contains($path, '..') || str_contains($path, '\\')) {
            return null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($path) ? $disk->url($path) : null;
    }

    public function legacyProposalDefaults(): array
    {
        return $this->jsonConfig('company-legacy-proposal');
    }

    public function proposalImages(string $variant): array
    {
        $images = $this->jsonConfig('company-proposal-images')[$variant] ?? [];

        return is_array($images) ? $images : [];
    }

    private function jsonConfig(string $slug): array
    {
        $defaults = json_decode($this->text($slug) ?? '', true);

        return is_array($defaults) ? $defaults : [];
    }

    public function renderPlaceholder(string $slug): ?string
    {
        if ($slug === 'company-display-name') {
            return e($this->organization->name);
        }

        $config = $this->configs()->where('slug', $slug)->first();
        if ($config?->type === Config::TYPE_TEXT && filled($config->text)) {
            return e($config->text);
        }

        if ($config?->type === Config::TYPE_IMAGE && ($uri = $this->imageDataUri($config->img, $slug === 'contract-signature'))) {
            return sprintf('<img src="%s" alt="%s" style="width:45mm;height:auto;">', e($uri), e($config->label));
        }

        return null;
    }

    public function settings(): array
    {
        $records = $this->configs()->whereIn('slug', array_column(self::FIELDS, 0))->get()->keyBy('slug');
        $data = ['display_name' => $this->organization->name, 'website' => $this->organization->website];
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
            if (filled($data['display_name'] ?? null)) {
                $this->organization->name = $data['display_name'];
            }
            if (array_key_exists('website', $data)) {
                $this->organization->website = $data['website'];
            }
            if ($this->organization->isDirty()) {
                $this->organization->save();
            }

            foreach (self::FIELDS as $key => [$slug, $label]) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }

                $value = $data[$key];
                if ($key === 'social_links') {
                    $value = json_encode($this->socialLinks($value ?? []), JSON_THROW_ON_ERROR);
                } elseif ($key === 'pdf_palette') {
                    $value = json_encode($this->palette($value), JSON_THROW_ON_ERROR);
                }
                $isImage = in_array($key, self::IMAGE_FIELDS, true);
                $this->configs()->updateOrCreate(['organization_id' => $this->organization->id, 'slug' => $slug], ['label' => $label,
                    'type' => $isImage ? Config::TYPE_IMAGE : ($key === 'pdf_palette' ? Config::TYPE_PALETTE : Config::TYPE_TEXT),
                    'img' => $isImage ? $value : null, 'text' => $isImage ? null : $value]);
            }
        });
    }

    public function forProject(Project $project): array
    {
        $profile = self::forRecord($project);
        $data = $profile->settings();
        $data['logo_data_uri'] = $profile->imageDataUri($data['logo']);
        $data['events_header_data_uri'] = $profile->imageDataUri($data['events_header']);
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

    public function imageDataUri(?string $path, bool $private = false): ?string
    {
        if (! $path || str_contains($path, '..') || str_contains($path, '\\')) {
            return null;
        }

        $prefix = 'organizations/'.$this->organization->id.'/';
        if ($private && str_starts_with($path, $prefix.'private-configs/')) {
            $disk = Storage::disk('local');
        } elseif (! $private && (str_starts_with($path, $prefix.'configs/') ||
            ($this->organization->slug === Organization::FIRST_SLUG && str_starts_with($path, 'configs/')))) {
            $disk = Storage::disk('public');
        } else {
            return null;
        }

        if (! $disk->exists($path) || ! in_array($mime = $disk->mimeType($path), ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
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
