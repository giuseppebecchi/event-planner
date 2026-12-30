<?php

use Database\Seeders\ItalianWorkspaceTemplatesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::connection()->pretending()) {
            DB::transaction(fn () => app(ItalianWorkspaceTemplatesSeeder::class)->run());
        }
    }

    public function down(): void
    {
        // Organizations can customize these templates and link them to existing documents.
    }
};
