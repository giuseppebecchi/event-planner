<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('configs')->where('slug', 'company-pdf-palette')->where('type', 'text')->update(['type' => 'palette']);
    }

    public function down(): void
    {
        DB::table('configs')->where('slug', 'company-pdf-palette')->where('type', 'palette')->update(['type' => 'text']);
    }
};
