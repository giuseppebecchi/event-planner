<?php

namespace App\Filament\Resources\LeadResource\Pages\Concerns;

trait TranslatesLeadBreadcrumb
{
    public function getBreadcrumb(): string
    {
        return static::$breadcrumb === null
            ? (string) parent::getBreadcrumb()
            : __(static::$breadcrumb);
    }
}
