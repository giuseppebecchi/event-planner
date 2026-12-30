<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class Config extends Model
{
    use BelongsToOrganization;

    public const TYPE_TEXT = 'text';

    public const TYPE_IMAGE = 'image';

    public const TYPE_COLOR = 'color';

    public const TYPE_PALETTE = 'palette';

    public const TYPE_OPTIONS = [
        self::TYPE_TEXT => 'Text',
        self::TYPE_IMAGE => 'Image',
        self::TYPE_COLOR => 'Color',
        self::TYPE_PALETTE => 'Palette',
    ];

    protected $fillable = [
        'organization_id',
        'slug',
        'label',
        'type',
        'text',
        'img',
    ];
}
