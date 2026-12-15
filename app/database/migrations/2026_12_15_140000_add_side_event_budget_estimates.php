<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['leads', 'projects'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('welcome_event_included_in_budget')->default(false);
                $table->boolean('farewell_event_included_in_budget')->default(false);
                $table->decimal('welcome_event_estimate', 12, 2)->nullable();
                $table->decimal('farewell_event_estimate', 12, 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['projects', 'leads'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['welcome_event_included_in_budget', 'farewell_event_included_in_budget', 'welcome_event_estimate', 'farewell_event_estimate']);
            });
        }
    }
};
