<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $titles = [
            'aurily-contratto-abbonamento' => 'Contratto di abbonamento B2B',
            'aurily-condizioni-abbonamento' => 'Condizioni generali, rinnovi e disdette',
            'aurily-informativa-privacy' => 'Informativa privacy per sito e abbonamenti',
            'aurily-accordo-trattamento-dati' => 'Accordo sul trattamento dati (DPA)',
        ];
        $now = now();
        $documents = [];

        foreach ($titles as $slug => $title) {
            $content = file_get_contents(database_path("seeders/data/aurily-subscriptions/{$slug}.html"));
            if ($content === false) {
                throw new RuntimeException("Missing operational document {$slug}.");
            }

            $documents[] = [
                'slug' => $slug,
                'title' => $title,
                'version' => '0.2',
                'content' => $content,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Schema::create('operational_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('version', 32);
            $table->longText('content');
            $table->timestamps();
        });

        DB::table('operational_documents')->insert($documents);
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_documents');
    }
};
