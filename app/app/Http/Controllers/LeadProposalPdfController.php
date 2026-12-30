<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Template;
use App\Support\CompanyProfile;
use App\Support\Language;
use App\Support\ProposalConfiguration;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LeadProposalPdfController extends Controller
{
    protected const PROPOSAL_TEMPLATE_TUSCANY = 'tuscany';
    protected const PROPOSAL_TEMPLATE_LAKE_COMO = 'lake_como';

    public function __invoke(Lead $lead)
    {
        if ($lead->proposal_layout) {
            return app(VisualProposalPdfController::class)->download($lead);
        }

        abort_if($lead->proposalLanguage() === Language::Italian && blank($lead->proposal_content) && blank($lead->proposal_wedding_planning_service),
            422, __('Create a new draft in the couple’s language before sending.'));

        $lead->loadMissing('project.venueRecord', 'venueRecord');

        $profile = CompanyProfile::forRecord($lead);
        $pdf = Pdf::loadView('pdf.lead-proposal', [
            'company' => $profile->settings(),
            'lead' => $lead,
            'data' => $this->buildData($lead),
            'images' => $this->proposalImages($lead),
            'fonts' => $this->proposalFonts(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download($this->filename($lead));
    }

    protected function buildData(Lead $lead): array
    {
        $project = $lead->project;
        $defaults = CompanyProfile::forRecord($lead)->legacyProposalDefaults();
        $region = $project?->region ?: $lead->desired_region ?: ($defaults['region'] ?? '');
        $period = $lead->wedding_period
            ?: $this->formatFullDate($lead->wedding_date)
            ?: $this->formatDate($project?->event_start_date)
            ?: ($defaults['period'] ?? 'Date to be confirmed');
        $venueName = $this->venueName($lead);
        $guestText = $this->guestText($lead, $defaults['guest_text'] ?? '');
        $plannerRows = $this->normalizedRows($lead->budget_wedding_planner);
        $extraServices = $this->normalizedRows($lead->budget_wedding_planner_extra_services, onlyPositive: true);
        $extraRows = [
            ...($extraServices ?: ($defaults['extras'] ?? [])),
            ...$this->normalizedRows($lead->budget_wedding_planner_special_packages, onlyPositive: true),
        ];
        $mainOffer = $plannerRows[0] ?? null;
        $mainFee = $this->money($mainOffer['amount'] ?? null);
        $planningRows = $this->planningRows($lead, [...($defaults['planning_left'] ?? []), ...($defaults['planning_right'] ?? [])]);
        $proposalConditions = $this->proposalConditionSections($lead);

        return [
            'couple_name' => $lead->couple_name ?: ($project?->coupleNames() ?: ''),
            'proposal_title' => $this->proposalTitle($lead, $region, $period, $venueName),
            'offer_title' => Str::upper($this->mainOfferLabel($mainOffer, $guestText, $defaults['offer_title'] ?? 'Wedding planning service')),
            'main_fee' => $mainFee ?: $this->money($project?->budget_amount ?? $lead->budget_amount) ?: ($defaults['fee'][$this->proposalTemplate($lead)] ?? ''),
            'planning_rows_left' => $planningRows->get(0, []),
            'planning_rows_right' => $planningRows->get(1, []),
            'extra_rows' => $extraRows,
            'confirmation_rows' => $proposalConditions['confirmation'] ?: ($defaults['confirmation'] ?? []),
            'offer_validity_rows' => $proposalConditions['offer_validity'] ?: array_map(
                fn (string $row): string => str_replace('[VALID_UNTIL]', now()->addDays(30)->format('F jS Y'), $row),
                $defaults['validity'] ?? [],
            ),
        ];
    }

    protected function mainOfferLabel(?array $row, string $guestText, string $fallback): string
    {
        $label = trim((string) ($row['label'] ?? ''));

        if ($label !== '') {
            return wordwrap($label, 28, "\n", false);
        }

        return trim($fallback."\n".$guestText);
    }

    protected function planningRows(Lead $lead, array $fallback): \Illuminate\Support\Collection
    {
        $rows = $this->proposalWeddingPlanningServiceRows($lead);

        if ($rows->isEmpty()) {
            $rows = collect($fallback);
        }

        return $rows
            ->values()
            ->chunk((int) ceil(max(1, $rows->count()) / 2))
            ->values();
    }

    protected function proposalWeddingPlanningServiceRows(Lead $lead): \Illuminate\Support\Collection
    {
        $content = trim((string) ($lead->proposal_wedding_planning_service ?: Template::localized(
            $lead->organization_id ?? CompanyProfile::forRecord($lead)->organization->id,
            'proposal-wedding-planning-service',
            $lead->proposalLanguage(),
        )->value('content')));

        if ($content === '') {
            return collect();
        }

        preg_match_all('/<(?:p|li)[^>]*>(.*?)<\/(?:p|li)>/is', $content, $matches);

        $rows = collect($matches[1] ?? [])
            ->map(fn (string $row): string => trim(html_entity_decode(strip_tags($row))))
            ->filter();

        if ($rows->isNotEmpty()) {
            return $rows->values();
        }

        return collect(preg_split('/\r\n|\r|\n/', strip_tags($content)) ?: [])
            ->map(fn (string $row): string => trim(html_entity_decode($row)))
            ->filter()
            ->values();
    }

    /**
     * @return array{confirmation: array<int, string>, offer_validity: array<int, string>}
     */
    protected function proposalConditionSections(Lead $lead): array
    {
        $content = trim((string) $lead->proposal_content);

        if ($content === '') {
            return [
                'confirmation' => [],
                'offer_validity' => [],
            ];
        }

        $sections = preg_split(
            '/<h[1-6][^>]*>\s*Offer\s+validity\s*<\/h[1-6]>/is',
            $content,
            2,
        ) ?: [$content];

        return [
            'confirmation' => $this->proposalHtmlRows($sections[0], preferListItems: true),
            'offer_validity' => isset($sections[1])
                ? $this->proposalHtmlRows($sections[1])
                : [],
        ];
    }

    /** @return array<int, string> */
    protected function proposalHtmlRows(string $content, bool $preferListItems = false): array
    {
        if ($preferListItems) {
            preg_match_all('/<li[^>]*>(.*?)<\/li>/is', $content, $listMatches);

            $listRows = collect($listMatches[1] ?? [])
                ->map(fn (string $row): string => $this->proposalPlainText($row))
                ->filter()
                ->values()
                ->all();

            if ($listRows !== []) {
                return $listRows;
            }
        }

        preg_match_all('/<(?:p|li)[^>]*>(.*?)<\/(?:p|li)>/is', $content, $matches);

        $rows = collect($matches[1] ?? [])
            ->map(fn (string $row): string => $this->proposalPlainText($row))
            ->filter()
            ->values()
            ->all();

        if ($rows !== []) {
            return $rows;
        }

        return collect(preg_split('/\r\n|\r|\n/', strip_tags($content)) ?: [])
            ->map(fn (string $row): string => $this->proposalPlainText($row))
            ->filter()
            ->values()
            ->all();
    }

    protected function proposalPlainText(string $content): string
    {
        $content = preg_replace('/<br\s*\/?\s*>/i', ' ', $content) ?? $content;

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($content))) ?? '');
    }

    protected function normalizedRows(mixed $rows, bool $onlyPositive = false): array
    {
        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)
            ->map(fn (array $row): array => [
                'label' => trim((string) ($row['label'] ?? '')),
                'amount' => $this->numericAmount($row['amount'] ?? null),
            ])
            ->filter(fn (array $row): bool => $row['label'] !== '' || $row['amount'] > 0)
            ->when($onlyPositive, fn ($rows) => $rows->filter(fn (array $row): bool => $this->numericAmount($row['amount'] ?? null) > 0))
            ->values()
            ->all();
    }

    protected function numericAmount(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '.', (string) $value);
    }

    protected function guestText(Lead $lead, string $fallback): string
    {
        $count = $lead->project?->estimated_guest_count ?? $lead->estimated_guest_count;

        if (! $count) {
            return $fallback;
        }

        return sprintf('For up to %s guests', $count);
    }

    protected function money(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $amount = (float) $value;

        if ($amount <= 0) {
            return null;
        }

        return number_format($amount, 0, ',', '.').' euros';
    }

    protected function formatDate(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)->format('F Y');
    }

    protected function formatFullDate(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)->format('F j, Y');
    }

    protected function proposalTitle(Lead $lead, string $region, string $period, ?string $venueName = null): string
    {
        $lines = [];

        if ($this->proposalTemplate($lead) === self::PROPOSAL_TEMPLATE_LAKE_COMO) {
            $lines[] = 'Wedding Lake Como';
        } else {
            $lines[] = sprintf('Wedding in %s', $region);
        }

        if (filled($venueName)) {
            $lines[] = $venueName;
        }

        $lines[] = $period;

        return Str::upper(implode("\n", $lines));
    }

    protected function venueName(Lead $lead): ?string
    {
        $project = $lead->project;

        return $project?->venueRecord?->name
            ?: $project?->venue
            ?: $lead->venueDisplayName();
    }

    protected function proposalImages(Lead $lead): array
    {
        $profile = CompanyProfile::forRecord($lead);
        $defaults = $profile->proposalImages($this->proposalTemplate($lead));
        $photoRatios = [
            'cover_bride' => 82 / 200.5,
            'cover_venue' => 82 / 171,
            'table_cypress' => 82 / 118.5,
            'ceremony_hills' => 82 / 119,
            'ceremony_view' => 75 / 104,
            'dinner_garden' => 75 / 84,
            'ceremony_altar' => 82 / 90,
            'table_white' => 82 / 91,
            'table_strip' => 90 / 66.15,
            'wedding_ceremony' => 85 / 75,
            'olive_ceremony' => 85 / 115,
            'table_film' => 87 / 94,
            'table_rustic' => 87 / 93,
        ];

        $config = is_array($lead->proposal_images_json_config) ? $lead->proposal_images_json_config : [];

        return [
            'logo' => $profile->imageDataUri($profile->image('company-logo')),
            'social_block' => $profile->imageDataUri($profile->image('company-proposal-social-block')),
            ...collect($photoRatios)->mapWithKeys(function (float $ratio, string $key) use ($config, $profile, $defaults): array {
                $path = $this->customProposalImagePath($config[$key] ?? null)
                    ?: ProposalConfiguration::imagePath($defaults[$key] ?? null, $profile->organization);

                return [$key => $path ? $this->centerCroppedImageDataUri($path, $ratio) : null];
            })->all(),
        ];
    }

    protected function centerCroppedImageDataUri(string $path, float $targetRatio): string
    {
        if (! extension_loaded('gd') || ! is_file($path)) {
            return $path;
        }

        $contents = file_get_contents($path);
        $source = $contents !== false ? @imagecreatefromstring($contents) : false;

        if (! $source) {
            return $path;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $sourceRatio = $sourceWidth / max(1, $sourceHeight);

        if ($sourceRatio > $targetRatio) {
            $cropHeight = $sourceHeight;
            $cropWidth = max(1, (int) round($sourceHeight * $targetRatio));
            $cropX = max(0, (int) round(($sourceWidth - $cropWidth) / 2));
            $cropY = 0;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = max(1, (int) round($sourceWidth / $targetRatio));
            $cropX = 0;
            $cropY = max(0, (int) round(($sourceHeight - $cropHeight) / 2));
        }

        $cropped = imagecreatetruecolor($cropWidth, $cropHeight);
        imagecopy($cropped, $source, 0, 0, $cropX, $cropY, $cropWidth, $cropHeight);

        ob_start();
        imagejpeg($cropped, null, 90);
        $jpeg = ob_get_clean();

        imagedestroy($source);
        imagedestroy($cropped);

        return is_string($jpeg) && $jpeg !== ''
            ? 'data:image/jpeg;base64,'.base64_encode($jpeg)
            : $path;
    }

    protected function proposalTemplate(Lead $lead): string
    {
        $config = is_array($lead->proposal_images_json_config) ? $lead->proposal_images_json_config : [];
        $template = (string) ($config['template'] ?? self::PROPOSAL_TEMPLATE_TUSCANY);

        return in_array($template, [self::PROPOSAL_TEMPLATE_TUSCANY, self::PROPOSAL_TEMPLATE_LAKE_COMO], true)
            ? $template
            : self::PROPOSAL_TEMPLATE_TUSCANY;
    }

    protected function customProposalImagePath(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = collect($value)->filter()->first();
        }

        if (blank($value)) {
            return null;
        }

        $path = (string) $value;

        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        return Storage::disk('public')->path($path);
    }

    protected function proposalFonts(): array
    {
        return [
            'title' => public_path('fonts/proposal/Montserrat-Regular.ttf'),
        ];
    }

    protected function filename(Lead $lead): string
    {
        $name = Str::slug($lead->couple_name ?: 'proposal');

        return sprintf('%s-%s-proposal.pdf', $name, CompanyProfile::forRecord($lead)->organization->slug);
    }
}
