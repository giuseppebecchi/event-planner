<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('interface_locale', 8)->default('en');
        });
        Schema::table('leads', function (Blueprint $table): void {
            $table->string('preferred_language', 8)->default('en');
            $table->string('proposal_language', 8)->nullable();
            $table->string('contract_language', 8)->nullable();
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('rsvp_invitation_language', 8)->nullable();
        });
        Schema::table('proposal_templates', function (Blueprint $table): void {
            $table->string('language', 8)->default('en');
            $table->unique(['organization_id', 'slug', 'language'], 'proposal_templates_org_slug_language_unique');
            $table->dropUnique(['organization_id', 'slug']);
        });

        DB::table('projects')->where('preferred_language', 'English')->orWhereNull('preferred_language')->update(['preferred_language' => 'en']);
        DB::table('projects')->where('preferred_language', 'Italian')->update(['preferred_language' => 'it']);
        DB::table('projects')->where('preferred_language', 'French')->update(['preferred_language' => 'fr']);
        DB::table('projects')->whereNotNull('rsvp_invitation_email_subject')->orWhereNotNull('rsvp_invitation_email_html')
            ->update(['rsvp_invitation_language' => 'en']);
        DB::table('leads')->whereNotNull('proposal_sent_at')->orWhereNotNull('proposal_layout')
            ->orWhereNotNull('proposal_content')->orWhereNotNull('proposal_wedding_planning_service')
            ->update(['proposal_language' => 'en']);
        DB::table('leads')->whereNotNull('contract_sent_at')->orWhereNotNull('contract_received_at')
            ->orWhereNotNull('contract_content')->update(['contract_language' => 'en']);
    }

    public function down(): void
    {
        if (DB::table('proposal_templates')->where('language', '!=', 'en')->exists()) {
            throw new RuntimeException('Localized proposal templates must be retained with their language.');
        }

        Schema::table('proposal_templates', function (Blueprint $table): void {
            $table->unique(['organization_id', 'slug']);
            $table->dropUnique('proposal_templates_org_slug_language_unique');
            $table->dropColumn('language');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('rsvp_invitation_language');
        });
        foreach (['en' => 'English', 'it' => 'Italian', 'fr' => 'French'] as $code => $name) {
            DB::table('projects')->where('preferred_language', $code)->update(['preferred_language' => $name]);
        }
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropColumn(['preferred_language', 'proposal_language', 'contract_language']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('interface_locale');
        });
    }
};
