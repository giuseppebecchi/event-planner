<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moodboard_studios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->json('brief')->nullable();
            $table->timestamps();
        });

        Schema::create('moodboard_visuals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('moodboard_studio_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('moodboard_visuals')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('title', 120);
            $table->string('status', 20)->default('ready');
            $table->string('image_path')->nullable();
            $table->text('instruction')->nullable();
            $table->json('input')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('moodboard_catalog_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('category', 24);
            $table->string('name', 100);
            $table->string('color', 7)->nullable();
            $table->string('supplier', 100)->nullable();
            $table->string('code', 60)->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->string('image_path')->nullable();
            $table->text('description')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moodboard_catalog_items');
        Schema::dropIfExists('moodboard_visuals');
        Schema::dropIfExists('moodboard_studios');
    }
};
