<?php

use App\Models\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('checklists')->whereIn('title', ['After the Wedding', 'After Wedding'])->get() as $checklist) {
                $options = json_decode($checklist->options ?? '[]', true, 512, JSON_THROW_ON_ERROR) ?? [];
                $updatedOptions = $options;

                foreach ($updatedOptions as &$option) {
                    if ($timing = $this->legacyTiming($option['anticipation'] ?? null)) {
                        $option['anticipation'] = $timing.' after';
                    }
                }
                unset($option);

                if ($updatedOptions !== $options) {
                    DB::table('checklists')->where('id', $checklist->id)
                        ->update(['options' => json_encode($updatedOptions, JSON_THROW_ON_ERROR)]);
                }

                DB::table('project_checklist_options as items')
                    ->join('projects', 'projects.id', '=', 'items.project_id')
                    ->where('items.checkbox_id', $checklist->id)
                    ->whereNotNull('items.anticipation')
                    ->select('items.id', 'items.anticipation', 'items.due_date', 'projects.event_date', 'projects.event_end_date')
                    ->chunkById(200, function ($items): void {
                        foreach ($items as $item) {
                            $timing = $this->legacyTiming($item->anticipation);
                            if (! $timing) {
                                continue;
                            }

                            $eventDate = $item->event_date ? Carbon::parse($item->event_date) : null;
                            $eventEnd = $item->event_end_date ? Carbon::parse($item->event_end_date) : null;
                            if ($item->due_date !== Project::calculateChecklistDueDate($eventDate, $timing)?->toDateString()) {
                                continue;
                            }

                            $timing .= ' after';
                            DB::table('project_checklist_options')->where('id', $item->id)
                                ->where('anticipation', $item->anticipation)->where('due_date', $item->due_date)
                                ->update([
                                    'anticipation' => $timing,
                                    'due_date' => Project::calculateChecklistDueDate($eventDate, $timing, $eventEnd)?->toDateString(),
                                ]);
                        }
                    }, 'items.id', 'id');
            }
        });
    }

    public function down(): void
    {
        // Keep corrected dates and any subsequent scheduling choices.
    }

    private function legacyTiming(?string $timing): ?string
    {
        $timing = trim((string) $timing);

        return preg_match('/^\+?[1-9]\d*\s+(days?|weeks?|months?)$/i', $timing) ? $timing : null;
    }
};
