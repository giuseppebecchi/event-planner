<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Language;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    use BelongsToOrganization;

    public const TYPE_HTML = 'html';
    public const TYPE_TEXT_PLAIN = 'text_plain';

    public static function forOrganization(?int $organizationId): \Illuminate\Database\Eloquent\Builder
    {
        return static::withoutGlobalScope('organization')
            ->where('organization_id', $organizationId ?? Organization::firstWorkspace()->id);
    }

    public static function localized(?int $organizationId, string $slug, Language $language, bool $fallback = false): Builder
    {
        $query = self::forOrganization($organizationId)->where('slug', $slug);

        return $fallback && $language !== Language::English
            ? $query->whereIn('language', [$language->value, Language::English->value])
                ->orderByRaw('case when language = ? then 0 else 1 end', [$language->value])
            : $query->where('language', $language->value);
    }

    protected $fillable = [
        'title',
        'subject',
        'slug',
        'language',
        'type',
        'content',
    ];
}
