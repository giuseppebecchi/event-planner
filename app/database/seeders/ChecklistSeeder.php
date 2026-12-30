<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Checklist;
use App\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class ChecklistSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/checklists.json');
        $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $organization = Organization::firstWorkspace();
        $categories = Category::query()->whereBelongsTo($organization)->get();

        foreach ($payload as $row) {
            $categoryLabel = $row['category'] ?? null;
            $categoryId = null;

            if ($categoryLabel) {
                $needle = mb_strtolower(trim((string) $categoryLabel));
                $categoryId = $categories
                    ->first(function (Category $category) use ($needle): bool {
                        return in_array($needle, [
                            mb_strtolower(trim((string) $category->label)),
                            mb_strtolower(trim((string) $category->label_it)),
                        ], true);
                    })?->id;
            }

            $options = collect($row['options'] ?? [])
                ->map(function (array $option): array {
                    return [
                        'order' => (int) ($option['order'] ?? 0),
                        'title' => (string) ($option['title'] ?? ''),
                        'default' => (bool) ($option['default'] ?? false),
                        'to_be_filled' => (bool) ($option['to_be_filled'] ?? false),
                        'insert_into_recap' => (bool) ($option['to_be_filled'] ?? false) && (bool) ($option['insert_into_recap'] ?? false),
                        'answer_template' => (bool) ($option['to_be_filled'] ?? false) && filled($option['answer_template'] ?? null)
                            ? (string) $option['answer_template']
                            : null,
                        'anticipation' => $option['default'] ? ($option['anticipation'] ?? null) : null,
                        'assigned_to' => Arr::get($option, 'assigned_to', 'none'),
                    ];
                })
                ->sortBy('order')
                ->values()
                ->all();

            Checklist::query()->whereBelongsTo($organization)->updateOrCreate(
                ['title' => (string) $row['title']],
                [
                    'category_id' => $categoryId,
                    'options' => $options,
                ]
            );
        }
    }
}
