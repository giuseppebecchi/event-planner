<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\Supplier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class OrganizationDefaults
{
    public const RESOURCES = [
        'categories' => 'Categories',
        'event_types' => 'Event types',
        'checklists' => 'Checklists',
        'strategic_infos' => 'Strategic information',
        'payment_modes' => 'Payment methods',
        'templates' => 'Email and document templates',
        'configs' => 'Workspace configuration',
        'proposal_templates' => 'Proposal templates',
    ];

    private const TABLE_KEYS = [
        'categories' => ['label'],
        'event_types' => ['slug'],
        'checklists' => ['title'],
        'strategic_infos' => ['category_id', 'title'],
        'payment_modes' => ['name'],
        'templates' => ['slug', 'language'],
        'configs' => ['slug'],
        'proposal_templates' => ['slug', 'language'],
    ];

    private const COMPANY_CONFIGS = [
        'contract-signature', 'company-legal-name', 'company-representative', 'company-vat-number',
        'company-address', 'company-email', 'company-phone', 'company-whatsapp', 'company-social-links',
        'company-logo', 'company-credit-logo', 'company-proposal-social-block', 'company-proposal-cover-title',
        'company-questionnaire-discovery', 'company-legacy-proposal', 'company-default-wedding-supplier',
    ];

    private const RESOURCE_REFERENCES = [
        'categories' => [
            'category_budgets' => 'category_id',
            'category_budget_suppliers' => 'category_id',
            'category_supplier' => 'category_id',
            'checklists' => 'category_id',
            'project_strategic_infos' => 'category_id',
            'strategic_infos' => 'category_id',
            'suppliers' => 'category_id',
        ],
        'event_types' => ['leads' => 'event_type_id', 'projects' => 'event_type_id'],
        'checklists' => ['project_checklist_options' => 'checkbox_id'],
        'strategic_infos' => ['project_strategic_infos' => 'strategic_info_id'],
        'payment_modes' => ['payments' => 'payment_mode_id'],
        'proposal_templates' => ['leads' => 'proposal_template_id'],
    ];

    public function restore(Organization $organization): void
    {
        $this->copy($this->template(), $organization);
    }

    public function previewReplacement(Organization $organization, array $resources): array
    {
        return Arr::except($this->replacementPlan($organization, $resources), ['deletions']);
    }

    public function replace(Organization $organization, array $resources, string $fingerprint): bool
    {
        return DB::transaction(function () use ($organization, $resources, $fingerprint): bool {
            $target = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $plan = $this->replacementPlan($target, $resources, lock: true);

            if ($plan['deletions'] === [] || ! hash_equals($plan['fingerprint'], $fingerprint)) {
                return false;
            }

            foreach ($plan['deletions'] as $table => $ids) {
                $this->records($table, $target)->whereIn('id', $ids)->delete();
            }

            $this->copy($this->template(), $target, resources: array_keys($plan['deletions']));

            return true;
        });
    }

    private function replacementPlan(Organization $target, array $resources, bool $lock = false): array
    {
        $deletions = [];
        $linked = 0;

        if (! $target->isTemplate()) {
            foreach (array_reverse(array_keys(self::RESOURCES)) as $table) {
                if (! in_array($table, $resources, true)) {
                    continue;
                }

                $records = $this->records($table, $target);
                if ($table === 'configs') {
                    $records->whereNotIn('slug', self::COMPANY_CONFIGS);
                } elseif ($table === 'templates') {
                    $records->where('slug', '!=', 'mail-signature');
                }

                $ids = $records->orderBy('id')->when($lock, fn (Builder $query) => $query->lockForUpdate())
                    ->pluck('id')->map(fn ($id): int => (int) $id);
                $linkedIds = $this->linkedIds($target, $table, $ids, $deletions);
                $deletions[$table] = $ids->diff($linkedIds)->values()->all();
                $linked += $ids->count() - count($deletions[$table]);
            }
        }

        return [
            'deletions' => $deletions,
            'total' => array_sum(array_map('count', $deletions)),
            'linked' => $linked,
            'fingerprint' => hash('sha256', json_encode([$target->id, $deletions, $linked], JSON_THROW_ON_ERROR)),
        ];
    }

    private function linkedIds(Organization $target, string $table, Collection $ids, array $deletions): Collection
    {
        $linked = collect();
        if ($ids->isEmpty()) {
            return $linked;
        }

        foreach (self::RESOURCE_REFERENCES[$table] ?? [] as $dependent => $column) {
            $used = DB::table($dependent)->whereIn($column, $ids->all())
                ->when(filled($deletions[$dependent] ?? []), fn (Builder $query) => $query->whereNotIn('id', $deletions[$dependent]))
                ->distinct()->pluck($column);
            $linked = $linked->merge($used);
        }

        if ($table === 'categories') {
            if ($target->slug === Organization::FIRST_SLUG) {
                $linked->push(Supplier::LOCATION_CATEGORY_ID);
            }

            foreach ($this->records('leads', $target)->whereNotNull('budget_vendors')->select('id', 'budget_vendors')->lazyById() as $lead) {
                $rows = json_decode($lead->budget_vendors, true);
                if (is_array($rows)) {
                    $linked = $linked->merge(Arr::pluck($rows, 'category_id'));
                }
            }
        } elseif ($table === 'payment_modes') {
            $suppliers = Supplier::withoutGlobalScope('organization')->withTrashed()
                ->where('organization_id', $target->id)->whereNotNull('accepted_payment_mode_ids')
                ->select('id', 'accepted_payment_mode_ids')->lazyById();
            foreach ($suppliers as $supplier) {
                $linked = $linked->merge($supplier->acceptedPaymentModeIds());
            }
        }

        return $linked;
    }

    private function template(): Organization
    {
        return Organization::query()->where('slug', Organization::TEMPLATE_SLUG)->firstOrFail();
    }

    public function copy(Organization $source, Organization $target, bool $onlyMissing = false, ?array $resources = null): void
    {
        if ($source->is($target)) {
            return;
        }

        DB::transaction(function () use ($source, $target, $onlyMissing, $resources): void {
            $target = Organization::query()->lockForUpdate()->findOrFail($target->id);
            $previous = $target->default_record_ids ?? [];
            $copied = $previous;

            foreach (self::TABLE_KEYS as $table => $keys) {
                if ($resources !== null && ! in_array($table, $resources, true)) {
                    if ($table === 'categories' && array_intersect(['checklists', 'strategic_infos'], $resources)) {
                        $copied['categories'] = $this->existingCategoryMap($source, $target, $previous['categories'] ?? []);
                    }

                    continue;
                }

                if ($resources !== null) {
                    $copied[$table] = [];
                }

                $rows = $this->records($table, $source);
                if (in_array($table, ['categories', 'event_types', 'strategic_infos'], true)) {
                    $rows->whereNull('deleted_at');
                }

                foreach ($rows->orderBy('id')->get() as $row) {
                    $data = $this->copyableData($table, (array) $row, $copied['categories'] ?? [], $source, $target);
                    if ($data === null) {
                        continue;
                    }

                    $records = $this->records($table, $target);
                    $rememberedId = $previous[$table][$row->id] ?? null;
                    $matchingId = (clone $records)->where(Arr::only($data, $keys))->orderBy('id')->value('id');
                    $existingId = $matchingId ?? ($rememberedId
                        ? (clone $records)->where('id', $rememberedId)->value('id')
                        : null);

                    if ($existingId && ($onlyMissing || ($table === 'templates' && $data['slug'] === 'mail-signature' && ! $target->isTemplate()))) {
                        $copied[$table][$row->id] = $existingId;

                        continue;
                    }

                    $data['updated_at'] = now();
                    if ($existingId) {
                        $records->where('id', $existingId)->update($data);
                    } else {
                        $existingId = DB::table($table)->insertGetId([
                            ...$data, 'organization_id' => $target->id, 'created_at' => $data['updated_at'],
                        ]);
                    }
                    $copied[$table][$row->id] = $existingId;
                }
            }

            $target->forceFill(['default_record_ids' => $copied])->save();
        });
    }

    private function existingCategoryMap(Organization $source, Organization $target, array $previous): array
    {
        $current = $this->records('categories', $target)->whereNull('deleted_at')->orderBy('id')->get()->keyBy('id');
        $categories = [];

        foreach ($this->records('categories', $source)->whereNull('deleted_at')->get(['id', 'label']) as $row) {
            $category = $current->get($previous[$row->id] ?? null) ?? $current->firstWhere('label', $row->label);
            if ($category) {
                $categories[$row->id] = $category->id;
            }
        }

        return $categories;
    }

    private function records(string $table, Organization $organization): Builder
    {
        return DB::table($table)->where('organization_id', $organization->id);
    }

    private function copyableData(string $table, array $row, array $categories, Organization $source, Organization $target): ?array
    {
        $data = Arr::except($row, ['id', 'organization_id', 'created_at', 'updated_at']);

        if ($table === 'categories') {
            unset($data['default_supplier_id'], $data['auto_confirm_default_supplier']);
        }

        if (array_key_exists('category_id', $data)) {
            $data['category_id'] = $categories[$data['category_id']] ?? null;

            if ($table === 'strategic_infos' && $data['category_id'] === null) {
                return null;
            }
        }

        if ($table === 'configs') {
            if (! $target->isTemplate() && in_array($data['slug'], self::COMPANY_CONFIGS, true)) {
                return null;
            }

            if ($data['slug'] === 'company-default-wedding-supplier') {
                $data['text'] = null;
            }

            $data['img'] = $this->copyImage($data['img'], $source, $target, $data['slug'] === 'contract-signature');
        }

        if ($table === 'templates' && $data['slug'] === 'mail-signature' && ! $target->isTemplate()) {
            $data['content'] = '<p>'.e($target->name).'</p>';
        }

        if ($table === 'proposal_templates') {
            $configuration = json_decode($data['configuration'], true, flags: JSON_THROW_ON_ERROR);
            if (! $target->isTemplate()) {
                unset($configuration['images']['logo'], $configuration['images']['social_block'], $configuration['contact']);
                $configuration['cover_title'] = $target->name;
            }

            foreach ($configuration['images'] ?? [] as $key => $path) {
                if (is_string($path) && ! str_starts_with($path, 'images/proposal/')) {
                    $configuration['images'][$key] = $this->copyImage($path, $source, $target);
                }
            }

            $data['configuration'] = json_encode($configuration, JSON_THROW_ON_ERROR);
        }

        return $data;
    }

    private function copyImage(?string $path, Organization $source, Organization $target, bool $private = false): ?string
    {
        if (! $path || str_contains($path, '..') || str_contains($path, '\\')) {
            return null;
        }

        $directory = $private ? 'private-configs' : 'configs';
        $disk = Storage::disk($private ? 'local' : 'public');
        $sourceDisk = $disk;

        if (! str_starts_with($path, "organizations/{$source->id}/{$directory}/")) {
            if (str_starts_with($path, 'configs/') && $source->slug === Organization::FIRST_SLUG) {
                $sourceDisk = Storage::disk('public');
            } elseif ($private || ! str_starts_with($path, 'proposal-templates/')) {
                return null;
            }
        }

        if (! $sourceDisk->exists($path)) {
            return null;
        }

        $contents = $sourceDisk->get($path);
        $filename = hash('sha256', $contents).'-'.Str::limit(basename($path), 100, '');
        $destination = "organizations/{$target->id}/{$directory}/{$filename}";

        if (! $disk->exists($destination) && ! $disk->put($destination, $contents)) {
            throw new RuntimeException('Unable to copy the default workspace image.');
        }

        return $destination;
    }
}
