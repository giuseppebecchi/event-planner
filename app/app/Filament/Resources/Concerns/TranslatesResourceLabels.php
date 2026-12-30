<?php

namespace App\Filament\Resources\Concerns;

use App\Support\Language;
use Illuminate\Support\Str;

trait TranslatesResourceLabels
{
    public static function getNavigationLabel(): string
    {
        return __(parent::getNavigationLabel());
    }

    public static function getNavigationParentItem(): ?string
    {
        $parentItem = parent::getNavigationParentItem();

        return $parentItem === null ? null : __($parentItem);
    }

    public static function getModelLabel(): string
    {
        return __(parent::getModelLabel());
    }

    public static function getPluralModelLabel(): string
    {
        if (Language::current() === Language::English) {
            return parent::getPluralModelLabel();
        }

        return __(static::$pluralModelLabel ?? static::getPluralLabel() ?? Str::plural(parent::getModelLabel()));
    }
}
