<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('max_active_projects')->nullable();
            $table->decimal('monthly_price', 10, 2);
            $table->decimal('annual_price', 10, 2);
            $table->json('project_modules');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('organization_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->string('billing_cycle', 16);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('amount', 10, 2);
            $table->string('payment_status', 16);
            $table->date('paid_on')->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'starts_on', 'ends_on'], 'organization_subscriptions_period_index');
        });

        $starter = ['budget', 'suppliers', 'documents', 'checklist', 'calendar', 'timeline'];
        $studio = [...$starter, 'moodboard', 'guests', 'layouts', 'website', 'recap'];
        $now = now();

        foreach ([
            ['Starter', 5, 29, 290, $starter],
            ['Studio', 15, 59, 590, $studio],
            ['Agency', 30, 99, 990, [...$studio, 'moodboard-studio']],
        ] as [$name, $limit, $monthly, $annual, $modules]) {
            DB::table('subscription_plans')->insert([
                'name' => $name,
                'max_active_projects' => $limit,
                'monthly_price' => $monthly,
                'annual_price' => $annual,
                'project_modules' => json_encode($modules, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
