<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceSubtitle('<p>[MONTH] [YYYY]</p>', '<p>[DATE]</p>');
    }

    public function down(): void
    {
        $this->replaceSubtitle('<p>[DATE]</p>', '<p>[MONTH] [YYYY]</p>');
    }

    private function replaceSubtitle(string $from, string $to): void
    {
        DB::table('proposal_templates')
            ->where('configuration->proposal_subtitle', $from)
            ->update(['configuration->proposal_subtitle' => $to]);

        DB::table('leads')->whereNull('proposal_sent_at')
            ->where('proposal_layout->proposal_subtitle', $from)
            ->update(['proposal_layout->proposal_subtitle' => $to]);
    }
};
