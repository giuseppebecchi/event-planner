<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Traits\Localizable;

enum Language: string
{
    use Localizable;

    case English = 'en';
    case Italian = 'it';

    public static function resolve(?string $value): self
    {
        return match (strtolower(trim($value ?? ''))) {
            'it', 'italian', 'italiano' => self::Italian,
            default => self::English,
        };
    }

    public static function current(): self
    {
        return self::resolve(app()->getLocale());
    }

    public static function options(): array
    {
        return ['en' => 'English', 'it' => 'Italiano'];
    }

    public function run(callable $callback): mixed
    {
        return $this->withLocale($this->value, $callback);
    }

    public function date(?CarbonInterface $date, string $english = 'F j, Y', string $italian = 'j F Y'): ?string
    {
        return $date?->copy()->locale($this->value)->translatedFormat($this === self::Italian ? $italian : $english);
    }

    public function money(float $amount): string
    {
        return $this === self::Italian
            ? '€ '.number_format($amount, 2, ',', '.')
            : '€ '.number_format($amount, 2, '.', ',');
    }
}
