<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Checklist extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'title',
        'category_id',
        'options',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'options' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function projectOptions(): HasMany
    {
        return $this->hasMany(ProjectChecklistOption::class, 'checkbox_id');
    }
}
