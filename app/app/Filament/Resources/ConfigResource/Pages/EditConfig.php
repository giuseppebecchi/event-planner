<?php

namespace App\Filament\Resources\ConfigResource\Pages;

use App\Filament\Resources\ConfigResource;
use App\Support\PdfPalettes;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditConfig extends EditRecord
{
    protected static string $resource = ConfigResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['color_value'] = $data['text'];
        $data['palette_value'] = PdfPalettes::selected($data['text']);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->getRecord()->slug === 'contract-signature') {
            $data['slug'] = 'contract-signature';
        }

        return PdfPalettes::formData($data, $this->getRecord()->text);
    }
}
