<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EventType extends Model
{
    use BelongsToOrganization;

    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'order',
    ];

    protected $casts = [
        'order' => 'integer',
    ];

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public static function weddingId(?int $organizationId = null): ?int
    {
        return static::query()->where('organization_id', $organizationId ?? app(\App\Support\ActiveOrganization::class)->organization?->id ?? Organization::firstWorkspace()->id)
            ->where('slug', 'wedding')->value('id');
    }
}
