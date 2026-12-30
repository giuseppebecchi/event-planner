<?php

use App\Models\Organization;
use App\Support\OrganizationDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->json('default_record_ids')->nullable();
        });

        if (DB::connection()->pretending()) {
            return;
        }

        DB::transaction(function (): void {
            $source = Organization::firstWorkspace();
            $template = Organization::withoutEvents(fn () => Organization::query()->firstOrCreate(
                ['slug' => Organization::TEMPLATE_SLUG],
                ['name' => 'Template', 'website' => $source->website],
            ));

            if ($template->wasRecentlyCreated) {
                app(OrganizationDefaults::class)->copy($source, $template);
            }
        });
    }

    public function down(): void
    {
        // The Template may now contain edited setup or other workspace data. Keep it on rollback.
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('default_record_ids');
        });
    }
};
