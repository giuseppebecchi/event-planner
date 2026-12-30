<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\Concerns\MoodboardStudioPage;
use App\Filament\Resources\ProjectResource;

class ProjectMoodboardStudio extends MoodboardStudioPage
{
    protected static string $resource = ProjectResource::class;

    protected function backUrl(): string
    {
        return ProjectResource::getUrl('moodboard', ['record' => $this->getRecord()]);
    }
}
