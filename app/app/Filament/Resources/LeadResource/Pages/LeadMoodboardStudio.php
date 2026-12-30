<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\Concerns\MoodboardStudioPage;
use App\Filament\Resources\LeadResource;

class LeadMoodboardStudio extends MoodboardStudioPage
{
    protected static string $resource = LeadResource::class;

    protected function backUrl(): string
    {
        return LeadResource::getUrl('proposal', ['record' => $this->getRecord()]);
    }
}
