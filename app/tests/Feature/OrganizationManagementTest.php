<?php

namespace Tests\Feature;

use App\Filament\Resources\OrganizationResource\Pages\CreateOrganization;
use App\Filament\Resources\OrganizationResource\Pages\EditOrganization;
use App\Models\Category;
use App\Models\Checklist;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CompanyProfile;
use App\Support\OrganizationDefaults;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OrganizationManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_create_an_organization_and_update_its_details(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $firstProfile = new CompanyProfile(Organization::firstWorkspace());
        $originalEmail = $firstProfile->text('company-email');

        $this->get(route('filament.admin.resources.organizations.index'))->assertOk()->assertSee($firstProfile->organization->name);
        Livewire::test(CreateOrganization::class)
            ->fillForm(['name' => 'Studio Example', 'slug' => 'studio-example', 'website' => 'https://studio.example'])
            ->call('create')->assertHasNoFormErrors();

        $organization = Organization::where('slug', 'studio-example')->firstOrFail();
        Livewire::test(EditOrganization::class, ['record' => $organization->id])
            ->fillForm(['name' => 'Studio Example Events', 'profile.email' => 'hello@studio.example'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('Studio Example Events', $organization->fresh()->name);
        $this->assertSame('hello@studio.example', (new CompanyProfile($organization))->text('company-email'));
        $this->assertSame($originalEmail, $firstProfile->text('company-email'));
    }

    public function test_regular_admin_cannot_access_the_organization_pages(): void
    {
        $this->signInAs(Role::ADMIN);
        $organization = Organization::firstWorkspace();

        $this->get(route('filament.admin.resources.organizations.index'))->assertForbidden();
        $this->get(route('filament.admin.resources.organizations.create'))->assertForbidden();
        $this->get(route('filament.admin.resources.organizations.edit', $organization))->assertForbidden();
    }

    public function test_company_list_shows_the_current_plan_and_its_inclusive_expiry_date(): void
    {
        Storage::fake('public');
        $this->signInAs(Role::SUPER_ADMIN);

        $company = Organization::create(['name' => 'Subscribed Studio', 'slug' => 'subscribed-studio']);
        $unpaid = Organization::create(['name' => 'Unpaid Studio', 'slug' => 'unpaid-studio']);
        $plans = [];
        foreach (['Current Studio Plan', 'Other Studio Plan'] as $name) {
            $plans[] = SubscriptionPlan::create([
                'name' => $name, 'monthly_price' => 20, 'annual_price' => 200, 'project_modules' => [],
            ]);
        }
        [$currentPlan, $otherPlan] = $plans;
        $today = today();
        $paid = ['billing_cycle' => 'monthly', 'amount' => 20, 'payment_status' => 'paid'];

        $company->subscriptions()->create([
            ...$paid, 'subscription_plan_id' => $otherPlan->id,
            'starts_on' => $today->copy()->subDays(31), 'ends_on' => $today->copy()->subDays(2),
        ]);
        $company->subscriptions()->create([
            ...$paid, 'subscription_plan_id' => $currentPlan->id, 'payment_status' => 'waived',
            'starts_on' => $today->copy()->subDay(), 'ends_on' => $today,
        ]);
        $company->subscriptions()->create([
            ...$paid, 'subscription_plan_id' => $otherPlan->id,
            'starts_on' => $today->copy()->addDay(), 'ends_on' => $today->copy()->addDays(30),
        ]);
        $unpaid->subscriptions()->create([
            ...$paid, 'subscription_plan_id' => $otherPlan->id, 'payment_status' => 'pending',
            'starts_on' => $today, 'ends_on' => $today->copy()->addDays(30),
        ]);

        $this->get(route('filament.admin.resources.organizations.index'))->assertOk()
            ->assertSee('Active until')
            ->assertSee('Current Studio Plan')
            ->assertSee($today->format('d/m/Y'))
            ->assertSee('No active subscription')
            ->assertDontSee('Other Studio Plan');
    }

    public function test_company_defaults_are_copied_and_only_selected_resources_are_replaced_after_confirmation(): void
    {
        Storage::fake('public');
        $this->signInAs(Role::SUPER_ADMIN);
        $template = Organization::where('slug', Organization::TEMPLATE_SLUG)->firstOrFail();
        $this->assertSame('Template', $template->name);
        $source = new CompanyProfile($template);
        $this->assertSame((new CompanyProfile(Organization::firstWorkspace()))->text('company-email'), $source->text('company-email'));

        $category = new Category(['label' => 'Template only category', 'label_it' => 'Categoria modello']);
        $category->organization()->associate($template);
        $category->save();
        $checklist = new Checklist(['title' => 'Template checklist', 'options' => []]);
        $checklist->organization()->associate($template);
        $checklist->category()->associate($category);
        $checklist->save();
        $asset = "organizations/{$template->id}/configs/default-test.png";
        Storage::disk('public')->put($asset, 'example image');
        $source->configs()->create([
            'organization_id' => $template->id, 'slug' => 'template-test-image',
            'label' => 'Example image', 'type' => 'image', 'img' => $asset,
        ]);

        $company = Organization::create(['name' => 'Defaults Studio', 'slug' => 'defaults-studio']);
        $profile = new CompanyProfile($company);
        $this->assertNull($profile->text('company-email'));
        $profile->save(['email' => 'studio@example.test']);
        $inherited = Category::where('organization_id', $company->id)->where('label', $category->label)->firstOrFail();
        $this->assertNotSame($category->id, $inherited->id);
        $this->assertSame($inherited->id, Checklist::where('organization_id', $company->id)->where('title', $checklist->title)->value('category_id'));
        $path = $profile->image('template-test-image');
        $this->assertStringStartsWith("organizations/{$company->id}/configs/", $path);
        Storage::disk('public')->assertExists($path);

        $inherited->update(['label' => 'Edited label']);
        $extra = new Category(['label' => 'Custom category', 'label_it' => 'Categoria personalizzata']);
        $extra->organization()->associate($company);
        $extra->save();
        $originalConfigId = $profile->configs()->where('slug', 'template-test-image')->value('id');
        $selection = ['categories', 'configs'];
        $preview = app(OrganizationDefaults::class)->previewReplacement($company, $selection);

        $page = Livewire::test(EditOrganization::class, ['record' => $company->id])
            ->mountAction('restoreWorkspaceDefaults')->assertActionMounted('restoreWorkspaceDefaults');
        $this->assertSame('Continue', $page->instance()->getMountedAction()->getModalSubmitAction()->getLabel());
        $page->callMountedAction()->assertHasActionErrors(['resources'])
            ->setActionData(['resources' => $selection])->callMountedAction()
            ->assertActionMounted('confirmRestoreWorkspaceDefaults');
        $warning = $page->instance()->getMountedAction()->getModalDescription();
        $this->assertStringContainsString($preview['total'].' existing resources will be deleted', $warning);
        $this->assertStringContainsString('This operation cannot be undone.', $warning);
        $this->assertModelExists($extra);
        $this->assertSame('Edited label', $inherited->refresh()->label);
        $page->call('unmountAction');
        $this->assertModelExists($extra);

        $page->callAction('restoreWorkspaceDefaults', data: ['resources' => $selection])
            ->assertActionMounted('confirmRestoreWorkspaceDefaults')
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertModelMissing($extra);
        $this->assertSame($category->label, $inherited->refresh()->label);
        $this->assertSame($inherited->id, Checklist::where('organization_id', $company->id)->where('title', $checklist->title)->value('category_id'));
        $this->assertNotSame($originalConfigId, $profile->configs()->where('slug', 'template-test-image')->value('id'));
        $this->assertSame('studio@example.test', $profile->text('company-email'));
        $this->assertModelExists($category);
    }

    public function test_changes_after_preview_require_a_fresh_confirmation(): void
    {
        Storage::fake('public');
        $this->signInAs(Role::SUPER_ADMIN);
        $company = Organization::create(['name' => 'Review Studio', 'slug' => 'review-studio']);
        $page = Livewire::test(EditOrganization::class, ['record' => $company->id])
            ->callAction('restoreWorkspaceDefaults', data: ['resources' => ['configs']])
            ->assertActionMounted('confirmRestoreWorkspaceDefaults');

        $profile = new CompanyProfile($company);
        $profile->configs()->create([
            'organization_id' => $company->id, 'slug' => 'new-test-config',
            'label' => 'New setting', 'type' => 'text', 'text' => 'New value',
        ]);
        $page->callMountedAction()
            ->assertActionMounted('confirmRestoreWorkspaceDefaults')
            ->assertNotified('Workspace changed');
        $this->assertSame('New value', $profile->text('new-test-config'));

        $page->callMountedAction()->assertHasNoActionErrors();
        $this->assertNull($profile->text('new-test-config'));
    }

    private function signInAs(string $name): void
    {
        $role = Role::firstOrCreate(['name' => $name]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    }
}
