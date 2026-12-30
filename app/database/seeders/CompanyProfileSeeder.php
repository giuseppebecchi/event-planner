<?php

namespace Database\Seeders;

use App\Models\Config;
use App\Models\Organization;
use App\Support\CompanyProfile;
use App\Support\ProposalConfiguration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CompanyProfileSeeder extends Seeder
{
    public function run(): void
    {
        $organization = Organization::firstWorkspace();
        $assets = [
            'logo' => 'images/proposal/client-logo.png',
            'events_header' => 'images/pdf/events-header-watercolor.png',
            'credit_logo' => 'images/FAIRYTALE-LOGO-positivo.png',
            'proposal_social_block' => 'images/proposal/social-block.png',
        ];
        $proposalImages = [];
        foreach (ProposalConfiguration::imageFields() as $key => [, , $filename]) {
            if (in_array($key, ['logo', 'social_block'], true)) {
                continue;
            }
            $base = 'images/proposal/'.$filename;
            $lake = 'images/proposal/lake-como/'.$filename;
            $proposalImages['tuscany'][$key] = $base;
            $proposalImages['lake_como'][$key] = is_file(public_path($lake)) ? $lake : $base;
        }
        $defaults = [
            'legal_name' => 'Fairytale Italy Weddings by Irene Cencetti',
            'address' => 'Via Montefiano 15, 50014 Fiesole, Italy',
            'email' => 'hello@fairytaleitalyweddings.com',
            'phone' => '0039 353 4171643',
            'whatsapp' => '0039 3534171643',
            'contact_notes' => 'While you are in Italy, please feel free to contact me on WhatsApp at [WHATSAPP] if you need any assistance.',
            'social_links' => '[]',
            'events_heading' => 'Your time in Italy',
            'pdf_palette' => json_encode(['preset' => 'olive', ...CompanyProfile::PDF_PALETTES['olive']], JSON_THROW_ON_ERROR),
            'representative' => 'Irene Cencetti',
            'vat_number' => '07153950485',
            'proposal_cover_title' => "Fairytale\nItaly\nWeddings",
            'proposal_tagline' => 'Where dreams come true',
            'proposal_locality' => 'Florence, Italy',
            'questionnaire_discovery' => 'Where did you find out about Irene and Fairytale Italy Weddings?',
            'questionnaire_footer' => 'crafted with care for your next chapter',
            'proposal_images' => json_encode($proposalImages, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'legacy_proposal' => json_encode(require database_path('data/fairytale-italy-weddings/legacy-proposal.php'), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            'default_wedding_supplier' => config('services.default_wedding_id') ?: null,
        ];

        foreach (CompanyProfile::FIELDS as $key => [$slug, $label]) {
            $profile = Config::query()->whereBelongsTo($organization);
            if ($profile->where('slug', $slug)->exists()) {
                continue;
            }

            $isImage = isset($assets[$key]);
            $path = null;
            if ($isImage) {
                $path = 'organizations/'.$organization->id.'/configs/'.basename($assets[$key]);
                $disk = Storage::disk('public');
                if (! $disk->exists($path) && ! $disk->put($path, file_get_contents(public_path($assets[$key])))) {
                    throw new RuntimeException('Unable to write the organization branding asset: '.$path);
                }
            }

            Config::query()->firstOrCreate(['organization_id' => $organization->id, 'slug' => $slug], [
                'label' => $label,
                'type' => $isImage ? Config::TYPE_IMAGE : ($key === 'pdf_palette' ? Config::TYPE_PALETTE : Config::TYPE_TEXT),
                'img' => $path,
                'text' => $isImage ? null : $defaults[$key],
            ]);
        }
    }
}
