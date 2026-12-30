<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MoodboardCatalogItem extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    public const CATEGORIES = [
        'chair' => 'Sedie',
        'table' => 'Tavoli',
        'linen' => 'Tovaglie',
        'cutlery' => 'Posate',
        'plate' => 'Piatti',
        'glass' => 'Bicchieri',
        'decor' => 'Decorazioni',
        'inspiration' => 'Allestimenti',
    ];

    protected $fillable = ['category', 'name', 'color', 'supplier', 'code', 'source_url', 'description', 'image_path'];
}
