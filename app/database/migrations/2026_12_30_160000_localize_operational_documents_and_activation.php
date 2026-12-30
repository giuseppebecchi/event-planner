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
            'aurily-contratto-abbonamento' => 'B2B Subscription Agreement',
            'aurily-condizioni-abbonamento' => 'General Terms, Renewals and Cancellations',
            'aurily-informativa-privacy' => 'Website and Subscription Privacy Notice',
            'aurily-accordo-trattamento-dati' => 'Data Processing Agreement (DPA)',
        ];
        $now = now();
        $documents = [];
        foreach ($titles as $slug => $title) {
            $content = file_get_contents(database_path("seeders/data/aurily-subscriptions/en/{$slug}.html"));
            if ($content === false) {
                throw new RuntimeException("Missing English operational document {$slug}.");
            }
            $documents[] = [
                'slug' => $slug, 'language' => 'en', 'title' => $title, 'version' => '0.2',
                'content' => $content, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        Schema::table('operational_documents', function (Blueprint $table): void {
            $table->string('language', 2)->default('it');
            $table->dropUnique(['slug']);
            $table->unique(['slug', 'language']);
        });

        Schema::create('operational_document_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('slug');
            $table->string('language', 2);
            $table->string('title');
            $table->string('version', 32);
            $table->longText('content');
            $table->timestamps();
        });
        DB::table('operational_documents')->insert($documents);

        Schema::table('contact_inquiries', fn (Blueprint $table) => $table->string('language', 2)->default('it'));
        Schema::table('organization_subscriptions', function (Blueprint $table): void {
            $table->timestamp('activation_email_requested_at')->nullable();
            $table->timestamp('activation_email_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organization_subscriptions', fn (Blueprint $table) => $table
            ->dropColumn(['activation_email_requested_at', 'activation_email_sent_at']));
        Schema::table('contact_inquiries', fn (Blueprint $table) => $table->dropColumn('language'));
        Schema::dropIfExists('operational_document_snapshots');
        DB::table('operational_documents')->where('language', 'en')->delete();
        Schema::table('operational_documents', function (Blueprint $table): void {
            $table->dropUnique(['slug', 'language']);
            $table->dropColumn('language');
            $table->unique('slug');
        });
    }
};
