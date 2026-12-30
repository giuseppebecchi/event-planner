<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Support\ActiveOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

trait BelongsToOrganization
{
    protected static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query): void {
            if ($id = app(ActiveOrganization::class)->organization?->id) {
                $query->where($query->qualifyColumn('organization_id'), $id);
            }
        });

        static::deleting(function (Model $record): void {
            $active = app(ActiveOrganization::class)->organization;
            abort_if($active && (int) $record->organization_id !== $active->id, 404);
        });

        static::saving(function (Model $record): void {
            $activeId = app(ActiveOrganization::class)->organization?->id;
            $references = OrganizationReferences::for($record->getTable());
            if (! $record->exists) {
                $record->organization_id ??= $activeId ?? OrganizationReferences::parentOrganization($record, $references)
                    ?? Organization::firstWorkspace()->id;
            }

            abort_if($record->exists && $record->isDirty('organization_id'), 403);
            abort_if($activeId && (int) $record->organization_id !== $activeId && ! ($record instanceof \App\Models\Config && auth()->user()?->isSuperAdmin()), 404);

            foreach ($references as $column => $class) {
                if ($record->{$column} && $record->isDirty($column) && ! $class::withoutGlobalScopes()
                    ->whereKey($record->{$column})->where('organization_id', $record->organization_id)->exists()) {
                    throw ValidationException::withMessages([$column => __('The selected record does not belong to this organization.')]);
                }
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function newQueryForRestoration($ids)
    {
        return parent::newQueryForRestoration($ids)->when(app(ActiveOrganization::class)->organization,
            fn (Builder $query, Organization $organization) => $query->where($this->qualifyColumn('organization_id'), $organization->id));
    }
}
