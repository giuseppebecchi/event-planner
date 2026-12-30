<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['configs', 'templates', 'proposal_templates', 'leads', 'projects'];

    private const KEYS = [
        'configs' => ['slug'],
        'templates' => ['slug', 'language'],
        'proposal_templates' => ['slug'],
    ];

    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('website')->nullable();
            $table->timestamps();
        });

        $id = DB::table('organizations')->insertGetId([
            'slug' => 'fairytale-italy-weddings',
            'name' => 'FAIRYTALE ITALY WEDDINGS',
            'website' => 'https://www.fairytaleitalyweddings.com/',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            });
            DB::table($name)->whereNull('organization_id')->update(['organization_id' => $id]);
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->unsignedBigInteger('organization_id')->nullable(false)->change();
                if (isset(self::KEYS[$name])) {
                    $table->unique(['organization_id', ...self::KEYS[$name]]);
                    $table->dropUnique(self::KEYS[$name]);
                }
            });
        }
    }

    public function down(): void
    {
        if (DB::table('organizations')->count() > 1) {
            throw new RuntimeException('Cannot roll back organization ownership with multiple organizations.');
        }

        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropForeign(['organization_id']);
                if (isset(self::KEYS[$name])) {
                    $table->unique(self::KEYS[$name]);
                    $table->dropUnique(['organization_id', ...self::KEYS[$name]]);
                }
                $table->dropColumn('organization_id');
            });
        }
        Schema::dropIfExists('organizations');
    }
};
