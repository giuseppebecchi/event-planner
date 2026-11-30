<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

class PdfPalettes
{
    public const COLORS = [
        'olive' => ['primary' => '#59634C', 'accent' => '#B59A62', 'ink' => '#47453F', 'paper' => '#FFFDF8', 'line' => '#E3DCCB'],
        'rose' => ['primary' => '#8B6870', 'accent' => '#B39779', 'ink' => '#514347', 'paper' => '#FFFBF9', 'line' => '#EADBD6'],
        'coastal' => ['primary' => '#536E7A', 'accent' => '#B89D73', 'ink' => '#414E53', 'paper' => '#FCFDFC', 'line' => '#DCE4E2'],
        'terracotta' => ['primary' => '#914C32', 'accent' => '#C7834E', 'ink' => '#44312B', 'paper' => '#FFF8F0', 'line' => '#E4CDC0'],
        'plum' => ['primary' => '#573B61', 'accent' => '#9A7A9F', 'ink' => '#392C40', 'paper' => '#FCF8FD', 'line' => '#E2D3E8'],
    ];

    public const LABELS = [
        'olive' => 'Olive & champagne', 'rose' => 'Dusty rose', 'coastal' => 'Coastal blue',
        'terracotta' => 'Tuscan terracotta', 'plum' => 'Plum & lavender',
    ];

    public static function colors(?string $value): array
    {
        $data = json_decode($value ?? '', true);
        if (is_string($data)) {
            $data = self::COLORS[$data] ?? [];
        } elseif (! is_array($data)) {
            $data = self::COLORS[$value ?? ''] ?? [];
        }

        return array_filter(array_intersect_key($data, self::COLORS['olive']), fn ($color) => is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color));
    }

    public static function selected(?string $value): ?string
    {
        $colors = array_map('strtoupper', self::colors($value));
        foreach (self::COLORS as $key => $palette) {
            if ($colors == $palette) {
                return $key;
            }
        }

        return $colors ? '__current__' : null;
    }

    public static function options(?string $current = null): array
    {
        $options = [];
        foreach (self::COLORS as $key => $colors) {
            $options[$key] = new HtmlString(view('filament.configs.palette-card', ['name' => self::LABELS[$key], 'colors' => $colors])->render());
        }
        if (self::selected($current) === '__current__') {
            $options['__current__'] = new HtmlString(view('filament.configs.palette-card', ['name' => 'Current custom palette', 'colors' => self::colors($current)])->render());
        }

        return $options;
    }

    public static function formData(array $data, ?string $current = null): array
    {
        if (($data['type'] ?? '') === 'color') {
            $data['text'] = strtoupper($data['color_value']);
        } elseif (($data['type'] ?? '') === 'palette') {
            $selected = $data['palette_value'] ?? null;
            $data['text'] = $selected === '__current__' ? $current
                : json_encode(['preset' => $selected, ...self::COLORS[$selected]], JSON_THROW_ON_ERROR);
        }
        unset($data['color_value'], $data['palette_value']);

        return $data;
    }
}
