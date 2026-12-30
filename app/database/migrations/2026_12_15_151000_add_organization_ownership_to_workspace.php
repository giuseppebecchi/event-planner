<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'users', 'categories', 'suppliers', 'event_types', 'checklists', 'payment_modes', 'strategic_infos',
        'lead_documents', 'lead_follow_ups', 'category_budgets', 'category_budget_suppliers', 'guests', 'payments',
        'project_checklist_options', 'project_documents', 'project_events', 'project_images', 'project_layout_elements',
        'project_moodboards', 'project_seating_plans', 'project_strategic_infos', 'project_strategic_info_details',
        'project_supplier_communications', 'project_tables', 'project_timeline', 'supplier_documents', 'supplier_images',
    ];

    private const UNIQUE_KEYS = ['event_types' => ['slug'], 'checklists' => ['title'], 'payment_modes' => ['name']];

    public function up(): void
    {
        $primary = DB::table('organizations')->where('slug', 'fairytale-italy-weddings')->value('id');

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            });
            DB::table($name)->update(['organization_id' => $primary]);
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->unsignedBigInteger('organization_id')->nullable(false)->change();
                if (isset(self::UNIQUE_KEYS[$name])) {
                    $table->unique(['organization_id', ...self::UNIQUE_KEYS[$name]]);
                    $table->dropUnique(self::UNIQUE_KEYS[$name]);
                }
            });
        }
        $now = now();
        foreach (DB::table('organizations')->where('id', '!=', $primary)->pluck('id') as $id) {
            DB::table('categories')->insert(['organization_id' => $id, 'label' => 'Venue', 'label_it' => 'Venue',
                'main' => true, 'order' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $order = 0;
            foreach (['wedding' => 'Wedding', 'private-event' => 'Private event', 'elopement' => 'Elopement', 'proposal' => 'Proposal'] as $slug => $name) {
                DB::table('event_types')->insert(['organization_id' => $id, 'slug' => $slug, 'name' => $name,
                    'order' => ++$order, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        if (DB::table('organizations')->count() > 1) {
            throw new RuntimeException('Cannot remove organization ownership with multiple organizations.');
        }
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropForeign(['organization_id']);
                if (isset(self::UNIQUE_KEYS[$name])) {
                    $table->unique(self::UNIQUE_KEYS[$name]);
                    $table->dropUnique(['organization_id', ...self::UNIQUE_KEYS[$name]]);
                }
                $table->dropColumn('organization_id');
            });
        }
    }
};
