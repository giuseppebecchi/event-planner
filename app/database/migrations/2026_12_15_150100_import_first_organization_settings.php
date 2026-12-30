<?php

use Database\Seeders\CompanyProfileSeeder;
use Database\Seeders\ConfigSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        app(CompanyProfileSeeder::class)->run();
        app(ConfigSeeder::class)->run();

        $contract = DB::table('templates')->where('slug', 'contract')->where('language', 'en')->first();
        if ($contract) {
            DB::table('templates')->where('id', $contract->id)->update([
                'content' => strtr((string) $contract->content, $this->contractPlaceholders()),
            ]);
        }
    }

    public function down(): void
    {
        // Profile data may have been edited after import. Keep those values on rollback.
    }

    private function contractPlaceholders(): array
    {
        return [
            'Fairytale Italy Weddings by Irene Cencetti' => '{{ company-legal-name }}',
            'Via Montefiano 15, 50014 Fiesole, Italy' => '{{ company-address }}',
            '07153950485' => '{{ company-vat-number }}',
            '0039 353 4171643' => '{{ company-phone }}',
            'hello@fairytaleitalyweddings.com' => '{{ company-email }}',
            'Irene Cencetti' => '{{ company-representative }}',
            'Fairytale Italy Weddings' => '{{ company-display-name }}',
        ];
    }
};
