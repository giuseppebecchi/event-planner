<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationDefaults;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => bcrypt('password')]
        );

        $this->call([
            ChecklistSeeder::class,
            ConfigSeeder::class,
            CompanyProfileSeeder::class,
            TemplateSeeder::class,
            ItalianWorkspaceTemplatesSeeder::class,
        ]);

        if ($template = Organization::where('slug', Organization::TEMPLATE_SLUG)->first()) {
            app(OrganizationDefaults::class)->copy(Organization::firstWorkspace(), $template, onlyMissing: true);
        }
    }
}
