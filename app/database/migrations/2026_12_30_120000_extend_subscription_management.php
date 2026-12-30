<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->unsignedInteger('max_admin_users')->nullable();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->json('allowed_project_modules')->nullable();
        });
        Schema::create('discount_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('type', 16);
            $table->decimal('value', 10, 2)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('organization_subscriptions', function (Blueprint $table): void {
            $table->unsignedBigInteger('subscription_plan_id')->nullable()->change();
            $table->foreignId('trial_project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->foreignId('discount_code_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('applied_discount_code', 64)->nullable();
            $table->decimal('discount_amount', 10, 2)->nullable();
        });

        DB::table('subscription_plans')->update(['project_modules' => json_encode([
            'budget', 'suppliers', 'documents', 'checklist', 'calendar', 'timeline',
            'moodboard', 'moodboard-studio', 'guests', 'layouts', 'website', 'recap',
        ], JSON_THROW_ON_ERROR)]);

        foreach ([['Starter', 10, 49, 1], ['Studio', 20, 69, null], ['Agency', 50, 109, null]] as [$name, $projects, $price, $admins]) {
            DB::table('subscription_plans')->where('name', $name)->update([
                'max_active_projects' => $projects,
                'max_admin_users' => $admins,
                'monthly_price' => $price,
                'annual_price' => $price * 10,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (DB::table('organization_subscriptions')->whereNull('subscription_plan_id')->exists()) {
            throw new \RuntimeException('Trial subscriptions must be preserved before rolling back their schema.');
        }

        Schema::table('organization_subscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('trial_project_id');
            $table->dropConstrainedForeignId('discount_code_id');
            $table->dropColumn(['applied_discount_code', 'discount_amount']);
            $table->unsignedBigInteger('subscription_plan_id')->nullable(false)->change();
        });
        Schema::dropIfExists('discount_codes');
        Schema::table('subscription_plans', fn (Blueprint $table) => $table->dropColumn('max_admin_users'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('allowed_project_modules'));
    }
};
