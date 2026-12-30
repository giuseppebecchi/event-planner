<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\ActiveOrganization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ActiveOrganizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_customer_project_assignments_respect_the_workspace_in_eager_loads_and_filters(): void
    {
        $first = Organization::firstWorkspace();
        $other = Organization::create(['name' => 'Separate workspace', 'slug' => 'separate-assignment-workspace']);
        $customer = $this->userIn($first, Role::CUSTOMER, 'Existing customer');
        $assigned = $this->projectIn($first, 'Assigned wedding');
        $foreign = $this->projectIn($other, 'Unrelated wedding');
        DB::table('project_user')->insert([
            ['project_id' => $assigned->id, 'user_id' => $customer->id],
            ['project_id' => $foreign->id, 'user_id' => $customer->id],
        ]);

        $this->assertSame([$assigned->id], User::with('projects')->findOrFail($customer->id)->projects->modelKeys());
        $this->assertTrue(User::whereKey($customer)->whereHas('projects', fn ($query) => $query->whereKey($assigned))->exists());
        $this->assertFalse(User::whereKey($customer)->whereHas('projects', fn ($query) => $query->whereKey($foreign))->exists());
    }

    public function test_admin_is_bound_to_their_organization_even_with_a_saved_selection(): void
    {
        $other = Organization::create(['name' => 'Second Studio', 'slug' => 'second-studio']);
        $admin = $this->userIn($other, Role::ADMIN, 'Second Admin');
        $first = Organization::firstWorkspace();
        $firstUser = $this->userIn($first, Role::ADMIN, 'First Admin from another organization');
        $lead = new Lead(['couple_name' => 'First company client']);
        $lead->organization()->associate($first);
        $lead->save();

        $this->actingAs($admin)->withSession([ActiveOrganization::SESSION_KEY => ['user_id' => $admin->id, 'organization_id' => $first->id]]);
        $this->get('/admin/users')->assertOk()->assertSee('Active company')->assertSee($other->name)
            ->assertSee($admin->name)->assertDontSee($firstUser->name)->assertDontSee('Switch company');
        $this->get('/admin/users/'.$firstUser->id.'/edit')->assertNotFound();
        $this->get(route('admin.leads.budget.pdf', $lead))->assertNotFound();
        $this->post(route('admin.organization.switch'), ['organization_id' => $first->id])->assertForbidden();
    }

    public function test_super_admin_switches_workspace_and_new_users_belong_to_it(): void
    {
        $first = Organization::firstWorkspace();
        $superAdmin = $this->userIn($first, Role::SUPER_ADMIN, 'Platform Operator');
        $other = Organization::create(['name' => 'Second Studio', 'slug' => 'second-studio']);
        $otherUser = $this->userIn($other, Role::COLLABORATOR, 'Second Studio Staff');
        $this->actingAs($superAdmin);

        $this->get('/admin/users')->assertOk()->assertSee($first->name)->assertDontSee($otherUser->name);
        $this->post(route('admin.organization.switch'), ['organization_id' => $other->id])->assertRedirect('/admin/leads')
            ->assertSessionHas(ActiveOrganization::SESSION_KEY.'.organization_id', $other->id);
        $this->get('/admin/users')->assertOk()->assertSee('Active company')->assertSee($otherUser->name);

        Livewire::test(CreateUser::class)->fillForm([
            'name' => 'New studio collaborator',
            'email' => 'new-collaborator@example.test',
            'password' => 'test-only-password',
            'role_id' => $otherUser->role_id,
        ])->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', ['email' => 'new-collaborator@example.test', 'organization_id' => $other->id]);
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id, 'organization_id' => $first->id]);
    }

    public function test_livewire_form_from_previous_organization_cannot_submit_after_switching(): void
    {
        $first = Organization::firstWorkspace();
        $superAdmin = $this->userIn($first, Role::SUPER_ADMIN, 'Platform Operator');
        $other = Organization::create(['name' => 'Second Studio', 'slug' => 'second-studio']);
        $this->actingAs($superAdmin);

        $html = $this->get('/admin/users/create')->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $snapshot = collect($matches[1])->map(fn (string $value) => html_entity_decode($value))
            ->first(fn (string $value) => data_get(json_decode($value, true), 'memo.aurily_organization') === $first->id);
        $this->assertNotNull($snapshot);
        $this->post(route('admin.organization.switch'), ['organization_id' => $other->id])->assertRedirect();
        $updateUrl = app(\Livewire\Mechanisms\HandleRequests\HandleRequests::class)->getUpdateUri();
        $this->postJson($updateUrl, ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]]],
            ['X-Livewire' => 'true'])->assertStatus(419);
    }

    private function userIn(Organization $organization, string $roleName, string $name): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->make(['name' => $name, 'role_id' => $role->id]);
        $user->organization()->associate($organization);
        $user->save();

        return $user;
    }

    private function projectIn(Organization $organization, string $name): Project
    {
        $project = new Project(['name' => $name, 'last_name' => 'Test']);
        $project->organization()->associate($organization)->save();

        return $project;
    }
}
