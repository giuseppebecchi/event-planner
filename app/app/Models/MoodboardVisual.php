<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MoodboardVisual extends Model
{
    public const KINDS = [
        'scene' => 'Ricevimento',
        'table' => 'Mise en place',
        'collage' => 'Collage',
        'reference' => 'Foto caricata',
    ];

    protected $fillable = ['kind', 'title', 'status', 'parent_id', 'image_path', 'instruction', 'input', 'approved_at'];

    protected $casts = [
        'input' => 'array',
        'approved_at' => 'datetime',
    ];

    public function studio(): BelongsTo
    {
        return $this->belongsTo(MoodboardStudio::class, 'moodboard_studio_id');
    }
}
