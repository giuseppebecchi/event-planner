<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DiscountCode extends Model
{
    public const TYPES = [
        'percentage' => 'Percentage',
        'promotion' => 'Promotion (fixed amount)',
        'free' => 'Free subscription',
    ];

    protected $fillable = ['code', 'type', 'value', 'starts_on', 'ends_on', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = [
        'value' => 'decimal:2',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $discount): void {
            $discount->code = Str::upper(trim((string) $discount->code));
            if (! preg_match('/^[A-Z0-9_-]{1,64}$/', $discount->code)) {
                throw ValidationException::withMessages(['code' => __('Enter a valid discount code.')]);
            }
            if (! array_key_exists($discount->type, self::TYPES)) {
                throw ValidationException::withMessages(['type' => __('Choose a discount type.')]);
            }
            if ($discount->starts_on && $discount->ends_on?->lt($discount->starts_on)) {
                throw ValidationException::withMessages(['ends_on' => __('The end date must be on or after the start date.')]);
            }

            if ($discount->type === 'free') {
                $discount->value = null;
            } elseif (! is_numeric($discount->value) || $discount->value <= 0
                || ($discount->type === 'percentage' && $discount->value > 100)) {
                throw ValidationException::withMessages(['value' => __('Enter a valid discount value.')]);
            }
        });
    }

    public function scopeAvailable(Builder $query): Builder
    {
        $today = today()->toDateString();

        return $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    public function discountInCents(int $priceInCents): int
    {
        return match ($this->type) {
            'percentage' => (int) round($priceInCents * (float) $this->value / 100),
            'promotion' => min($priceInCents, (int) round((float) $this->value * 100)),
            'free' => $priceInCents,
        };
    }
}
