<?php

namespace Database\Seeders;

use App\Models\Config;
use App\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ConfigSeeder extends Seeder
{
    public function run(): void
    {
        $organization = Organization::firstWorkspace();
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $prefix = 'organizations/'.$organization->id.'/private-configs/';
        $bundledPath = 'configs/contract-signature.png';
        $archive = $prefix.'legacy-default-contract-signature.png';
        if ($public->exists($bundledPath)) {
            if (! $private->exists($archive) && ! $private->put($archive, $public->get($bundledPath))) {
                throw new RuntimeException('Unable to archive the previous public contract signature.');
            }
            $public->delete($bundledPath);
        }

        $record = Config::query()->firstOrNew([
            'organization_id' => $organization->id,
            'slug' => 'contract-signature',
        ], ['label' => 'Contract signature', 'type' => Config::TYPE_IMAGE]);

        if ($record->type !== Config::TYPE_IMAGE || ($record->exists && blank($record->img))) {
            return;
        }

        if (str_starts_with((string) $record->img, $prefix)) {
            return;
        }

        $legacy = (string) $record->img;
        $source = str_starts_with($legacy, 'configs/') && ! str_contains($legacy, '..') && $public->exists($legacy)
            ? $public->get($legacy)
            : (in_array($legacy, ['', 'configs/contract-signature.png'], true)
                ? ($private->exists($archive) ? $private->get($archive) : file_get_contents(database_path('data/fairytale-italy-weddings/contract-signature.png')))
                : null);

        if (! is_string($source) || $source === '') {
            // Preserve a missing custom signature reference for recovery without substituting a different image.
            return;
        }

        $target = $prefix.($legacy ? basename($legacy) : 'contract-signature.png');
        if (! $private->exists($target) && ! $private->put($target, $source)) {
            throw new RuntimeException('Unable to save the private contract signature.');
        }

        $record->img = $target;
        $record->save();

        if (str_starts_with($legacy, 'configs/') && ! str_contains($legacy, '..') && $public->exists($legacy)) {
            $public->delete($legacy);
        }
    }
}
