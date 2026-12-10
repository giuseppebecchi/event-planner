<?php

namespace App\Services;

use App\Models\Supplier;
use Illuminate\Support\Facades\Storage;

class VenueProposalDesign
{
    public const LAYOUTS = [
        'three_landscape' => '3 landscape photos',
        'two_landscape' => '2 large landscape photos',
        'four_portrait' => '4 portrait photos — 2 × 2',
        'mixed' => '2 landscape + 2 portrait — staggered',
    ];

    /** Coordinates in millimetres, relative to the PDF gallery (118 × 168 mm). */
    public function slots(string $layout): array
    {
        return match ($layout) {
            'two_landscape' => [[0, 0, 118, 80], [0, 88, 118, 80]],
            'four_portrait' => [[0, 0, 56, 80], [62, 0, 56, 80], [0, 88, 56, 80], [62, 88, 56, 80]],
            'mixed' => [[0, 0, 56, 39], [62, 0, 56, 123], [0, 45, 56, 123], [62, 129, 56, 39]],
            default => [[0, 0, 118, 50], [0, 59, 118, 50], [0, 118, 118, 50]],
        };
    }

    public function initialState(Supplier $supplier): array
    {
        $images = $supplier->images;
        $hero = $images->firstWhere('image_type', 'hero') ?? $images->first();
        $saved = $supplier->loc_proposal_design;
        $layout = array_key_exists($saved['layout'] ?? '', self::LAYOUTS) ? $saved['layout'] : 'three_landscape';
        $ids = $saved['photo_ids'] ?? $images->reject(fn ($image) => $image->id === $hero?->id)->take(4)->pluck('id')->all();
        $owned = $images->pluck('id')->all();

        $backgroundId = (int) ($saved['background_id'] ?? $hero?->id);
        $modes = $saved['fit_modes'] ?? [];

        return ['layout' => $layout, 'background_id' => in_array($backgroundId, $owned, true) ? $backgroundId : $hero?->id,
            'fit_modes' => array_map(fn ($index) => ($modes[$index] ?? 'cover') === 'fit' ? 'fit' : 'cover', range(0, 3)),
            'photo_ids' => array_map(
                fn ($id) => $id && in_array((int) $id, $owned, true) ? (int) $id : null,
                array_slice(array_pad($ids, 4, null), 0, 4),
            )];
    }

    /** Shared by the browser preview and PDF: same slots, selection and image fitting. */
    public function photos(Supplier $supplier, callable $resolveImage): array
    {
        $design = $supplier->loc_proposal_design;
        if (! array_key_exists($design['layout'] ?? '', self::LAYOUTS)) {
            return [];
        }
        $images = $supplier->images->keyBy('id');
        $photos = [];
        foreach ($this->slots($design['layout']) as $index => [$x, $y, $width, $height]) {
            $image = $images->get($design['photo_ids'][$index] ?? null);
            if (! $image) {
                continue;
            }
            $path = Storage::disk('public')->path($image->image_path);
            $size = is_file($path) ? @getimagesize($path) : false;
            if (! $size) {
                continue;
            }
            $mode = ($design['fit_modes'][$index] ?? 'cover') === 'fit' ? 'fit' : 'cover';
            $cropWidth = $mode === 'cover' ? max(1, (int) round(($width - 3) / 25.4 * 180)) : null;
            $cropHeight = $mode === 'cover' ? max(1, (int) round(($height - 3) / 25.4 * 180)) : null;
            $src = $resolveImage($image->image_path, $cropWidth, $cropHeight);
            if (! $src) {
                continue;
            }
            $scale = min(($width - 3) / $size[0], ($height - 3) / $size[1]);
            $imageWidth = round($size[0] * $scale, 3);
            $imageHeight = round($size[1] * $scale, 3);
            if ($mode === 'cover') {
                $imageWidth = $width - 3;
                $imageHeight = $height - 3;
            }
            $photos[] = ['src' => $src, 'width' => $imageWidth, 'height' => $imageHeight,
                'left' => round($x + ($width - $imageWidth - 3) / 2, 3),
                'top' => round($y + ($height - $imageHeight - 3) / 2, 3), 'slot' => $index, 'mode' => $mode];
        }

        return $photos;
    }
}
