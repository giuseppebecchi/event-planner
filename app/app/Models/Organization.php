<?php

namespace App\Models;

use App\Support\OrganizationDefaults;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Organization extends Model
{
    public const FIRST_SLUG = 'fairytale-italy-weddings';

    public const TEMPLATE_SLUG = 'template';

    protected $fillable = ['slug', 'name', 'website'];

    protected $casts = ['default_record_ids' => 'array'];

    protected static function booted(): void
    {
        static::created(function (Organization $organization): void {
            if (! $organization->isTemplate()) {
                app(OrganizationDefaults::class)->restore($organization);
            }
        });
    }

    public function save(array $options = [])
    {
        if ($this->exists) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(fn () => parent::save($options));
    }

    public function isTemplate(): bool
    {
        return $this->slug === self::TEMPLATE_SLUG;
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(OrganizationSubscription::class);
    }

    public function activeSubscription(): HasOne
    {
        return $this->subscriptions()->one()
            ->ofMany(['starts_on' => 'max', 'id' => 'max'], fn (Builder $query) => $query->active());
    }

    public function adminUsers(): HasMany
    {
        return $this->hasMany(User::class)->whereHas('role', fn (Builder $query) => $query->where('name', Role::ADMIN));
    }

    public function latestStartedTrial(): HasOne
    {
        return $this->subscriptions()->one()->ofMany(['starts_on' => 'max', 'id' => 'max'], fn (Builder $query) => $query
            ->where('billing_cycle', OrganizationSubscription::TRIAL)->where('starts_on', '<=', today()->toDateString()));
    }

    public function governingTrial(): ?OrganizationSubscription
    {
        $active = $this->activeSubscription;

        return $active === null ? $this->latestStartedTrial : ($active->isTrial() ? $active : null);
    }

    /** The initial workspace owns legacy records and defaults. */
    public static function firstWorkspace(): self
    {
        return static::query()->where('slug', self::FIRST_SLUG)->firstOrFail();
    }
}
