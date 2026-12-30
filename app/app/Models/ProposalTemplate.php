<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class ProposalTemplate extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['name', 'slug', 'language', 'is_active', 'configuration'];

    protected $casts = ['configuration' => 'array', 'is_active' => 'boolean'];
}
