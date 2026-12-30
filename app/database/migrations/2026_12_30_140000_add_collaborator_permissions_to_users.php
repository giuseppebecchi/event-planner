<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('allowed_navigation_modules')->nullable();
            $table->boolean('can_view_amounts')->default(true);
            $table->boolean('can_send_lead_proposal')->default(true);
        });

        DB::table('users')->whereNotNull('allowed_project_modules')
            ->select(['id', 'allowed_project_modules'])
            ->chunkById(100, function ($users): void {
                foreach ($users as $user) {
                    $projectModules = json_decode($user->allowed_project_modules, true) ?? [];
                    $menuModules = ['leads', 'lead-stats', 'projects', 'suppliers', 'config'];
                    if (in_array('budget', $projectModules, true)) {
                        $menuModules[] = 'commissions';
                    }
                    if (in_array('calendar', $projectModules, true)) {
                        $menuModules[] = 'calendar';
                    }
                    if (count($menuModules) !== 7) {
                        DB::table('users')->where('id', $user->id)->update([
                            'allowed_navigation_modules' => json_encode($menuModules),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['allowed_navigation_modules', 'can_view_amounts', 'can_send_lead_proposal']);
        });
    }
};
