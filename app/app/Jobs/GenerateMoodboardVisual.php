<?php

namespace App\Jobs;

use App\Models\MoodboardVisual;
use App\Support\Moodboard\ImageGenerator;
use App\Support\Moodboard\StudioImages;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class GenerateMoodboardVisual implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public bool $failOnTimeout = true;

    public function __construct(public int $visualId)
    {
        $this->onConnection('moodboard');
    }

    public function handle(ImageGenerator $generator, StudioImages $images): void
    {
        $visual = MoodboardVisual::find($this->visualId);
        $studio = $visual?->studio;

        if (! $studio || ! MoodboardVisual::whereKey($this->visualId)->where('status', 'queued')->update(['status' => 'processing'])) {
            return;
        }

        if (! config('moodboard.enabled') || ! filled(config('moodboard.openai_key')) || ! $studio->owner()) {
            throw new RuntimeException('Moodboard image generation is unavailable.');
        }

        $path = $images->store('moodboard-studios/'.$studio->id, $generator->generate($visual));
        try {
            $saved = MoodboardVisual::whereKey($this->visualId)->where('status', 'processing')
                ->update(['status' => 'ready', 'image_path' => $path]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if (! $saved) {
            Storage::disk('local')->delete($path);
        }
    }

    public function failed(?Throwable $exception): void
    {
        MoodboardVisual::whereKey($this->visualId)->whereIn('status', ['queued', 'processing'])->update(['status' => 'failed']);
    }
}
