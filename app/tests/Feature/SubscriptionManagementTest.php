<?php

namespace Tests\Feature;

use App\Filament\Resources\DiscountCodeResource\Pages\ManageDiscountCodes;
use App\Filament\Resources\OrganizationResource\Pages\EditOrganization;
use App\Filament\Resources\OrganizationResource\RelationManagers\SubscriptionsRelationManager;
use App\Filament\Resources\SubscriptionPlanResource\Pages\CreateSubscriptionPlan;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\DiscountCode;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\ProjectCapacityExceeded;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_create_a_plan_and_manage_a_company_subscription(): void
    {
        Storage::fake('public');
        $this->signInAs(Role::SUPER_ADMIN);

        $this->get(route('filament.admin.resources.subscription-plans.index'))->assertOk()
            ->assertSeeInOrder(['Directory', 'Config', 'Admin Area', 'Companies', 'Subscriptions'])
            ->assertDontSee('Clients');
        Livewire::test(CreateSubscriptionPlan::class)
            ->fillForm([
                'name' => 'Launch',
                'max_active_projects' => 3,
                'monthly_price' => '19.90',
                'annual_price' => '199.00',
            ])
            ->call('create')->assertHasNoFormErrors();
        $plan = SubscriptionPlan::where('name', 'Launch')->firstOrFail();
        $this->assertSame(array_keys(SubscriptionPlan::PROJECT_MODULES), $plan->project_modules);

        $company = Organization::create(['name' => 'Subscription Studio', 'slug' => 'subscription-studio']);
        $page = Livewire::test(SubscriptionsRelationManager::class, [
            'ownerRecord' => $company,
            'pageClass' => \App\Filament\Resources\OrganizationResource\Pages\EditOrganization::class,
        ]);
        $data = [
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDays(29)->toDateString(),
            'amount' => '19.90',
            'payment_status' => 'pending',
        ];
        $create = TestAction::make('create')->table();
        $page->mountAction($create)
            ->set('mountedActions.0.data.subscription_plan_id', $plan->id)
            ->assertSet('mountedActions.0.data.amount', '19.90')
            ->set('mountedActions.0.data.billing_cycle', 'annual')
            ->assertSet('mountedActions.0.data.amount', '199.00')
            ->assertSet('mountedActions.0.data.ends_on', today()->addYearNoOverflow()->subDay()->toDateString())
            ->call('unmountAction');
        $page->callAction($create, data: $data)->assertHasNoActionErrors();
        $subscription = $company->subscriptions()->firstOrFail();
        $this->assertSame('Awaiting payment', $subscription->status());

        $page->callAction(TestAction::make('edit')->table($subscription), data: [
            'payment_status' => 'paid',
            'paid_on' => today()->toDateString(),
            'payment_reference' => 'Invoice 100',
        ])->assertHasNoActionErrors();
        $this->assertSame('Active', $subscription->refresh()->status());

        $page->callAction($create, data: $data)->assertHasActionErrors(['starts_on']);
        $this->assertSame(1, $company->subscriptions()->count());
        $page->call('unmountAction')
            ->callAction(TestAction::make('cancelSubscription')->table($subscription))
            ->assertHasNoActionErrors();
        $this->assertSame('Cancelled', $subscription->refresh()->status());
        $page->callAction($create, data: $data)->assertHasNoActionErrors();
        $this->assertSame(2, $company->subscriptions()->count());
    }

    public function test_regular_admin_cannot_manage_plans(): void
    {
        $this->signInAs(Role::ADMIN);

        $this->get(route('filament.admin.resources.subscription-plans.index'))->assertForbidden();
        $this->get(route('filament.admin.resources.subscription-plans.create'))->assertForbidden();
        $this->get(route('filament.admin.resources.discount-codes.index'))->assertForbidden();
    }

    public function test_starter_limits_admins_without_counting_collaborators(): void
    {
        $company = Organization::create(['name' => 'Seat test', 'slug' => 'seat-test']);
        $plan = SubscriptionPlan::where('name', 'Starter')->firstOrFail();
        $this->assertSame(1, $plan->max_admin_users);
        $this->assertSame(10, $plan->max_active_projects);
        $this->assertSame('49.00', $plan->monthly_price);
        $company->subscriptions()->create($this->subscriptionData($plan));

        $admin = User::factory()->create(['organization_id' => $company->id, 'role_id' => Role::firstOrCreate(['name' => Role::ADMIN])->id]);
        $collaborator = User::factory()->create(['organization_id' => $company->id, 'role_id' => Role::firstOrCreate(['name' => Role::COLLABORATOR])->id]);
        $this->actingAs($admin);
        Livewire::test(CreateUser::class)->fillForm([
            'name' => 'Extra admin', 'email' => 'extra-admin@example.test', 'password' => 'test-only-password', 'role_id' => $admin->role_id,
        ])->call('create')->assertHasFormErrors(['role_id']);
        Livewire::test(EditUser::class, ['record' => $collaborator->id])->fillForm(['role_id' => $admin->role_id])
            ->call('save')->assertHasFormErrors(['role_id']);
        $this->assertTrue($collaborator->refresh()->isCollaborator());
        $this->assertSame(1, $company->adminUsers()->count());
    }

    public function test_discount_is_validated_and_the_applied_amount_is_snapshotted(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $this->get(route('filament.admin.resources.discount-codes.index'))->assertOk();
        $plan = SubscriptionPlan::where('name', 'Starter')->firstOrFail();
        foreach ([['percentage', 20, '39.20'], ['promotion', 10, '39.00'], ['free', null, '0.00']] as [$type, $value, $expected]) {
            $company = Organization::create(['name' => ucfirst($type), 'slug' => 'discount-'.$type]);
            Livewire::test(ManageDiscountCodes::class)->callAction('create', data: [
                'code' => 'test-'.$type, 'type' => $type, 'value' => $value, 'ends_on' => today()->toDateString(),
            ])->assertHasNoActionErrors();
            $discount = DiscountCode::where('code', strtoupper('test-'.$type))->firstOrFail();
            $page = Livewire::test(SubscriptionsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => EditOrganization::class]);
            $page->callAction(TestAction::make('create')->table(), data: [
                ...$this->subscriptionData($plan), 'discount_code_id' => $discount->id, 'payment_status' => 'pending',
            ])->assertHasNoActionErrors();
            $subscription = $company->subscriptions()->firstOrFail();
            $this->assertSame($expected, $subscription->amount);
            $this->assertSame($discount->code, $subscription->applied_discount_code);
            $this->assertSame($type === 'free' ? 'waived' : 'pending', $subscription->payment_status);
            $discount->update(['is_active' => false]);
            $subscription->update(['notes' => 'Still uses the original discount.']);
            $this->assertSame($expected, $subscription->refresh()->amount);
        }

        $company = Organization::create(['name' => 'Expired code', 'slug' => 'expired-code']);
        $expired = DiscountCode::create(['code' => 'expired', 'type' => 'free', 'ends_on' => today()->subDay()]);
        try {
            $company->subscriptions()->create([...$this->subscriptionData($plan), 'discount_code_id' => $expired->id]);
            $this->fail('An expired discount must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discount_code_id', $exception->errors());
        }
        $this->assertSame(0, $company->subscriptions()->count());
    }

    public function test_trial_is_activated_manually_and_claims_only_one_project(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $company = Organization::create(['name' => 'Trial studio', 'slug' => 'trial-studio']);
        $trialAction = TestAction::make('activateTrial')->table();
        $page = Livewire::test(SubscriptionsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => EditOrganization::class]);
        $page->mountAction($trialAction)->assertSet('mountedActions.0.data.trial_days', 10)->call('unmountAction');
        $page->callAction($trialAction, data: ['trial_days' => 3])->assertHasNoActionErrors();

        $trial = $company->subscriptions()->firstOrFail();
        $this->assertTrue($trial->isTrial());
        $this->assertSame(today()->addDays(2)->toDateString(), $trial->ends_on->toDateString());
        $project = new Project(['name' => 'First trial project', 'last_name' => 'Trial']);
        $project->organization()->associate($company)->save();
        $this->assertSame($project->id, $trial->refresh()->trial_project_id);
        $second = new Project(['name' => 'Second trial project', 'last_name' => 'Trial']);
        $second->organization()->associate($company);
        $this->assertProjectBlocked(fn () => $second->save(), 'The trial is limited to one project');

        $admin = User::factory()->create(['organization_id' => $company->id, 'role_id' => Role::firstOrCreate(['name' => Role::ADMIN])->id]);
        $this->actingAs($admin)->get('/admin/projects/'.$project->id)->assertOk();
        $this->travel(3)->days();
        $this->get('/admin/projects/'.$project->id)->assertNotFound();
        $this->travelBack();
    }

    public function test_collaborator_can_be_restricted_from_a_module_and_regain_access(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $project = Project::create(['name' => 'Collaborator modules', 'last_name' => 'Modules']);
        $role = Role::firstOrCreate(['name' => Role::COLLABORATOR]);
        Livewire::test(CreateUser::class)->fillForm([
            'name' => 'Limited collaborator', 'email' => 'limited-collaborator@example.test', 'password' => 'test-only-password',
            'role_id' => $role->id, 'project_module_access' => 'selected', 'allowed_project_modules' => ['checklist'],
        ])->call('create')->assertHasNoFormErrors();
        $collaborator = User::where('email', 'limited-collaborator@example.test')->firstOrFail();
        $this->assertSame(['checklist'], $collaborator->allowed_project_modules);
        $this->actingAs($collaborator);
        $this->get('/admin/projects/'.$project->id)->assertOk()->assertDontSee('Updated total budget');
        $checklist = $this->get('/admin/projects/'.$project->id.'/checklist')->assertOk();
        $this->get('/admin/projects/'.$project->id.'/budget')->assertForbidden();
        $this->get('/admin/projects/'.$project->id.'/payments.pdf')->assertForbidden();

        preg_match_all('/wire:snapshot="([^"]+)"/', $checklist->getContent(), $matches);
        $snapshot = collect($matches[1])->map(fn (string $value): string => html_entity_decode($value))
            ->first(fn (string $value): bool => data_get(json_decode($value, true), 'memo.path') === 'admin/projects/'.$project->id.'/checklist');
        $this->assertNotNull($snapshot);
        $collaborator->update(['allowed_project_modules' => []]);
        $this->postJson(app(\Livewire\Mechanisms\HandleRequests\HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
        ], ['X-Livewire' => 'true'])->assertForbidden();

        $this->signInAs(Role::SUPER_ADMIN);
        Livewire::test(EditUser::class, ['record' => $collaborator->id])->fillForm(['project_module_access' => 'all'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($collaborator->refresh()->allowed_project_modules);
        $this->actingAs($collaborator)->get('/admin/projects/'.$project->id.'/budget')->assertOk();
    }

    public function test_active_project_limit_applies_to_creation_and_reopening(): void
    {
        Storage::fake('public');
        $company = Organization::create(['name' => 'Limited Company', 'slug' => 'limited-company']);
        $plan = SubscriptionPlan::create([
            'name' => 'One project', 'max_active_projects' => 1,
            'monthly_price' => '15.00', 'annual_price' => '150.00', 'project_modules' => [],
        ]);
        $subscription = $company->subscriptions()->create([
            'subscription_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'amount' => $plan->monthly_price,
            'starts_on' => today(), 'ends_on' => today()->addDays(29), 'payment_status' => 'pending',
        ]);
        $project = new Project(['name' => 'Project one', 'last_name' => 'One']);
        $project->organization()->associate($company);
        $this->assertProjectBlocked(fn () => $project->save(), 'An active paid or waived subscription is required');

        $subscription->update(['payment_status' => 'paid']);
        $project->save();
        $second = new Project(['name' => 'Project two', 'last_name' => 'Two']);
        $second->organization()->associate($company);
        $this->assertProjectBlocked(fn () => $second->save(), 'allows up to 1 active project');

        $project->update(['status' => 'completed']);
        $second->save();
        $this->assertProjectBlocked(fn () => $project->update(['status' => 'confirmed']), 'allows up to 1 active project');
        $this->assertSame('completed', $project->refresh()->status);
    }

    private function assertProjectBlocked(callable $save, string $message): void
    {
        try {
            $save();
            $this->fail('The project write should be blocked.');
        } catch (ProjectCapacityExceeded $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function signInAs(string $roleName): void
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    }

    private function subscriptionData(SubscriptionPlan $plan): array
    {
        return [
            'subscription_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'amount' => $plan->monthly_price,
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addDays(29)->toDateString(), 'payment_status' => 'paid',
        ];
    }
}
