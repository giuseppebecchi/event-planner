<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\ActiveOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MoodboardStudio extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['project_id', 'lead_id', 'brief'];

    protected $casts = ['brief' => 'array'];

    public static function allowsAccess(Project|Lead|null $owner = null): bool
    {
        $user = auth()->user();
        $organization = app(ActiveOrganization::class)->organization ?? $user?->organization;

        return config('moodboard.enabled') && $user
            && ($user->isAdmin() || $user->isSuperAdmin() || $user->isCollaborator())
            && $user->canAccessProjectModule('moodboard-studio')
            && (! ($owner instanceof Lead) || $user->canAccessNavigationModule('leads'))
            && ($owner === null || (! $owner->trashed() && (int) $owner->organization_id === $organization?->id));
    }

    public static function ownerKey(Project|Lead $owner): array
    {
        return [$owner instanceof Project ? 'project_id' : 'lead_id' => $owner->getKey()];
    }

    public function owner(): ?Model
    {
        return $this->project_id ? $this->project : $this->lead;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function visuals(): HasMany
    {
        return $this->hasMany(MoodboardVisual::class);
    }
}
