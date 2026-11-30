<?php

namespace Database\Seeders;

use App\Models\Config;
use App\Support\CompanyProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class CompanyProfileSeeder extends Seeder
{
    public function run(): void
    {
        $logo = 'configs/company-logo.png';
        if (! Storage::disk('public')->exists($logo)) {
            Storage::disk('public')->put($logo, file_get_contents(public_path('images/proposal/client-logo.png')));
        }
        $header = 'configs/events-header-watercolor.png';
        if (! Storage::disk('public')->exists($header)) {
            Storage::disk('public')->put($header, file_get_contents(public_path('images/pdf/events-header-watercolor.png')));
        }
        $defaults = [
            'legal_name' => 'Fairytale Italy Weddings by Irene Cencetti',
            'address' => 'Via Montefiano 15, 50014 Fiesole, Italy',
            'logo' => $logo,
            'email' => 'hello@fairytaleitalyweddings.com',
            'phone' => '0039 353 4171643',
            'whatsapp' => '0039 3534171643',
            'contact_notes' => 'While you are in Italy, please feel free to contact me on WhatsApp at [WHATSAPP] if you need any assistance.',
            'social_links' => '[]',
            'events_header' => $header,
            'events_heading' => 'Your time in Italy',
            'pdf_palette' => json_encode(['preset' => 'olive', ...CompanyProfile::PDF_PALETTES['olive']], JSON_THROW_ON_ERROR),
        ];
        foreach (CompanyProfile::FIELDS as $key => [$slug, $label]) {
            $isImage = in_array($key, CompanyProfile::IMAGE_FIELDS, true);
            Config::firstOrCreate(['slug' => $slug], ['label' => $label,
                'type' => $isImage ? Config::TYPE_IMAGE : ($key === 'pdf_palette' ? Config::TYPE_PALETTE : Config::TYPE_TEXT),
                'img' => $isImage ? $defaults[$key] : null,
                'text' => $isImage ? null : $defaults[$key]]);
        }
    }
}
