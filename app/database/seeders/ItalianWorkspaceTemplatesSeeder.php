<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Template;
use App\Support\Language;
use App\Support\ProposalConfiguration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ItalianWorkspaceTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $templates = require database_path('seeders/data/italian-templates.php');
        $contract = file_get_contents(database_path('seeders/data/italian-contract.html'));
        $templates['contract'] = ['Contratto', null, $contract];
        $now = now();

        Organization::query()->eachById(function (Organization $organization) use ($templates, $now): void {
            $defaults = $templates + ['mail-signature' => ['Firma email', null, '<p>'.e($organization->name).'</p>']];
            foreach ($defaults as $slug => [$title, $subject, $content]) {
                DB::table('templates')->upsert([[
                    'organization_id' => $organization->id, 'slug' => $slug, 'language' => Language::Italian->value,
                    'title' => $title, 'subject' => $subject, 'content' => $content, 'type' => Template::TYPE_HTML,
                    'created_at' => $now, 'updated_at' => $now,
                ]], ['organization_id', 'slug', 'language'], ['slug']);
            }

            foreach (['tuscany' => 'Toscana', 'lake_como' => 'Lago di Como'] as $slug => $name) {
                $configuration = ProposalConfiguration::defaults($slug, $organization, Language::Italian);
                DB::table('proposal_templates')->upsert([[
                    'organization_id' => $organization->id, 'slug' => $slug, 'language' => Language::Italian->value,
                    'name' => $name, 'is_active' => true, 'configuration' => json_encode($configuration, JSON_THROW_ON_ERROR),
                    'created_at' => $now, 'updated_at' => $now,
                ]], ['organization_id', 'slug', 'language'], ['slug']);
            }
        });
    }
}
