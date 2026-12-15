<?php

namespace Tests\Feature;

use App\Filament\Resources\LocationResource;
use App\Filament\Resources\ProjectResource\Pages\ManageProjectBudgetCategory;
use App\Filament\Resources\SupplierResource\Pages\EditSupplier;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CategoryBudgetSupplier;
use App\Models\PaymentMode;
use App\Models\Project;
use App\Models\ProjectSupplierCommunication;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Template;
use App\Models\User;
use App\Notifications\SupplierCourtesyMessageNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ManageProjectBudgetCategoryTest extends TestCase
{
    use DatabaseTransactions;

    public static function requestCategoryTypes(): array
    {
        return ['supplier' => [false], 'venue' => [true]];
    }

    #[DataProvider('requestCategoryTypes')]
    public function test_request_sent_tracks_the_supplier_before_a_quote_exists(bool $venue): void
    {
        $role = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $category = $venue
            ? Category::query()->findOrFail(Supplier::LOCATION_CATEGORY_ID)
            : Category::query()->create(['label' => 'Quote request category', 'label_it' => 'Categoria richieste']);
        $project = Project::query()->create(['name' => 'Quote request test', 'last_name' => 'Client']);
        $budget = CategoryBudget::query()->create(['project_id' => $project->id, 'category_id' => $category->id]);
        $supplier = Supplier::query()->create(['name' => 'Waiting for quotation', 'category_id' => $category->id]);
        $arguments = ['record' => $project->id, 'categoryBudget' => $budget->id];

        Livewire::test(ManageProjectBudgetCategory::class, $arguments)
            ->set('supplierFilters.search', $supplier->name)
            ->assertSeeHtml('wire:click="markRequestSent('.$supplier->id.')"')
            ->call('markRequestSent', $supplier->id)
            ->assertHasNoErrors()
            ->assertSee('Awaiting quote')
            ->assertSee('Update request');

        $proposal = $budget->supplierProposals()->sole();
        $requestedAt = $proposal->requested_at;
        $this->assertNotNull($requestedAt);
        $this->assertSame(CategoryBudgetSupplier::STATUS_REQUESTED, $proposal->proposal_status);
        $this->assertSame('contacted', $proposal->scouting_status);
        $this->assertSame('pending', $proposal->availability_status);
        $this->assertNull($proposal->proposed_amount);
        $this->assertNull($proposal->request_text);
        $this->assertFalse($proposal->hasResponse());
        $this->assertNull($budget->fresh()->final_amount);
        $this->assertSame('quote_request', $proposal->communications()->sole()->communication_type);
        $this->assertNull($proposal->communications()->sole()->message);

        Livewire::test(ManageProjectBudgetCategory::class, $arguments)
            ->assertSee($supplier->name)
            ->assertSee('Awaiting quote')
            ->call('markRequestSent', $supplier->id)
            ->call('startSendRequest', $supplier->id)
            ->set('requestForm.planner_notes', 'Contacted by phone')
            ->call('saveSendRequest')
            ->assertHasNoErrors()
            ->call('openRecordResponseModal', $proposal->id)
            ->set('responseForm.availability_status', 'available')
            ->set('responseForm.proposed_amount', '725')
            ->call('saveRecordResponse')
            ->assertHasNoErrors()
            ->assertDontSee('Awaiting quote');

        $this->assertEquals($requestedAt->startOfMinute(), $proposal->refresh()->requested_at);
        $this->assertSame('725.00', $proposal->proposed_amount);
        $this->assertSame('Contacted by phone', $proposal->planner_notes);
        $this->assertSame(CategoryBudgetSupplier::STATUS_RECEIVED, $proposal->proposal_status);
        $this->assertSame(1, $budget->supplierProposals()->count());
        $this->assertSame(1, $proposal->communications()->where('communication_type', 'quote_request')->count());
    }

    public function test_supplier_created_from_budget_saves_billing_information_in_shared_supplier_record(): void
    {
        $role = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $category = Category::query()->create(['label' => 'Billing creation category', 'label_it' => 'Categoria fatturazione']);
        $project = Project::query()->create(['name' => 'Billing creation event', 'last_name' => 'Client', 'event_date' => '2027-06-10']);
        $budget = CategoryBudget::query()->create(['project_id' => $project->id, 'category_id' => $category->id]);
        $paymentMode = PaymentMode::query()->create(['name' => 'Billing test bank transfer', 'is_active' => true, 'sort_order' => 0]);
        $billing = [
            'company_name' => 'Supplier Legal Company S.r.l.',
            'vat_number' => 'IT12345678901',
            'tax_code' => '12345678901',
            'sdi_code' => 'ABC1234',
        ];

        Livewire::test(ManageProjectBudgetCategory::class, ['record' => $project->id, 'categoryBudget' => $budget->id])
            ->callAction('createSupplier', [
                'name' => 'Supplier created from budget with billing',
                'lang_comunication' => 'en',
                ...$billing,
                'accepted_payment_mode_ids' => [$paymentMode->id],
            ])
            ->assertHasNoActionErrors();

        $supplier = Supplier::query()->where('name', 'Supplier created from budget with billing')->firstOrFail();
        foreach ($billing as $field => $value) {
            $this->assertSame($value, $supplier->{$field});
        }
        $this->assertSame((string) $paymentMode->id, $supplier->accepted_payment_mode_ids);
        $this->assertSame($category->id, $supplier->category_id);
        $this->assertSame([$category->id], $supplier->categories()->pluck('categories.id')->all());

        Livewire::test(EditSupplier::class, ['record' => $supplier->id])
            ->assertFormSet([...$billing, 'accepted_payment_mode_ids' => [$paymentMode->id]]);
    }

    public function test_supplier_created_from_budget_can_leave_billing_information_empty(): void
    {
        $role = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $category = Category::query()->create(['label' => 'Optional billing category', 'label_it' => 'Fatturazione facoltativa']);
        $project = Project::query()->create(['name' => 'Optional billing event', 'last_name' => 'Client', 'event_date' => '2027-06-10']);
        $budget = CategoryBudget::query()->create(['project_id' => $project->id, 'category_id' => $category->id]);

        Livewire::test(ManageProjectBudgetCategory::class, ['record' => $project->id, 'categoryBudget' => $budget->id])
            ->callAction('createSupplier', ['name' => 'Supplier without billing information', 'lang_comunication' => 'en'])
            ->assertHasNoActionErrors();

        $supplier = Supplier::query()->where('name', 'Supplier without billing information')->firstOrFail();
        foreach (['company_name', 'vat_number', 'tax_code', 'sdi_code', 'accepted_payment_mode_ids'] as $field) {
            $this->assertNull($supplier->{$field});
        }
        $this->assertSame($category->id, $supplier->category_id);
    }

    public function test_quote_can_be_assigned_and_allocated_to_event_days(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id]));

        $category = Category::query()->firstOrCreate(
            ['label' => 'Event day category'],
            ['label_it' => 'Categoria giorni evento'],
        );
        $project = Project::query()->create([
            'name' => 'Multi-day event',
            'last_name' => 'Client',
            'event_date' => '2027-06-10',
            'event_start_date' => '2027-06-10',
            'event_end_date' => '2027-06-12',
        ]);
        $budget = CategoryBudget::query()->create([
            'project_id' => $project->id,
            'category_id' => $category->id,
        ]);
        $supplier = Supplier::query()->create([
            'name' => 'Multi-day supplier',
            'category_id' => $category->id,
        ]);
        $proposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $supplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'shortlist',
            'proposal_status' => CategoryBudgetSupplier::STATUS_RECEIVED,
            'proposed_amount' => 900,
        ]);

        Livewire::test(ManageProjectBudgetCategory::class, [
            'record' => $project->id,
            'categoryBudget' => $budget->id,
        ])
            ->call('openRecordResponseModal', $proposal->id)
            ->assertSeeInOrder(['Cost breakdown', 'Supplier event days'])
            ->set('responseForm.event_day_allocations.0.selected', true)
            ->set('responseForm.event_day_allocations.0.amount', '300')
            ->set('responseForm.event_day_allocations.1.selected', true)
            ->set('responseForm.event_day_allocations.1.amount', '600')
            ->call('saveRecordResponse')
            ->assertHasNoErrors();

        $this->assertSame([
            ['date' => '2027-06-10', 'amount' => 300],
            ['date' => '2027-06-11', 'amount' => 600],
        ], $proposal->refresh()->event_day_allocations);
    }

    public function test_daily_allocation_must_equal_quote_total_when_used(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id]));

        $category = Category::query()->firstOrCreate(
            ['label' => 'Allocation validation category'],
            ['label_it' => 'Categoria validazione ripartizione'],
        );
        $project = Project::query()->create([
            'name' => 'Allocation validation event',
            'last_name' => 'Client',
            'event_date' => '2027-07-01',
            'event_start_date' => '2027-07-01',
            'event_end_date' => '2027-07-02',
        ]);
        $budget = CategoryBudget::query()->create([
            'project_id' => $project->id,
            'category_id' => $category->id,
        ]);
        $supplier = Supplier::query()->create([
            'name' => 'Allocation validation supplier',
            'category_id' => $category->id,
        ]);
        $proposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $supplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'shortlist',
            'proposal_status' => CategoryBudgetSupplier::STATUS_RECEIVED,
            'proposed_amount' => 900,
        ]);

        Livewire::test(ManageProjectBudgetCategory::class, [
            'record' => $project->id,
            'categoryBudget' => $budget->id,
        ])
            ->call('openRecordResponseModal', $proposal->id)
            ->set('responseForm.event_day_allocations.0.selected', true)
            ->set('responseForm.event_day_allocations.0.amount', '100')
            ->call('saveRecordResponse')
            ->assertHasErrors(['responseForm.event_day_allocations']);

        $this->assertNull($proposal->refresh()->event_day_allocations);
    }

    public function test_location_proposal_shows_edit_link_in_a_new_window(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id]));

        DB::table('categories')->updateOrInsert(
            ['id' => Supplier::LOCATION_CATEGORY_ID],
            [
                'label' => 'Venue',
                'label_it' => 'Location',
                'main' => true,
                'order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
        );
        $project = Project::query()->create([
            'name' => 'Location scouting',
            'last_name' => 'Client',
        ]);
        $budget = CategoryBudget::query()->create([
            'project_id' => $project->id,
            'category_id' => Supplier::LOCATION_CATEGORY_ID,
        ]);
        $location = Supplier::query()->create([
            'name' => 'Villa Test',
            'category_id' => Supplier::LOCATION_CATEGORY_ID,
        ]);
        CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $location->id,
            'availability_status' => 'available',
            'scouting_status' => 'shortlist',
            'proposal_status' => CategoryBudgetSupplier::STATUS_RECEIVED,
        ]);
        $editUrl = LocationResource::getUrl('edit', ['record' => $location]);

        Livewire::test(ManageProjectBudgetCategory::class, [
            'record' => $project->id,
            'categoryBudget' => $budget->id,
        ])
            ->assertSee('EDIT')
            ->assertSeeHtml('href="'.$editUrl.'"')
            ->assertSeeHtml('target="_blank"')
            ->assertSeeHtml('rel="noopener noreferrer"');
    }

    public function test_chosen_quote_can_be_moved_back_to_another_scouting_status(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id]));

        $category = Category::query()->firstOrCreate([
            'label' => 'Test category',
            'label_it' => 'Categoria test',
        ]);
        $project = Project::query()->create([
            'name' => 'Test wedding',
            'last_name' => 'Partner one',
        ]);
        $budget = CategoryBudget::query()->create([
            'project_id' => $project->id,
            'category_id' => $category->id,
            'initial_estimated_amount' => 1000,
        ]);
        $supplier = Supplier::query()->create([
            'name' => 'Test supplier',
            'category_id' => $category->id,
        ]);
        $proposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $supplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'chosen',
            'proposal_status' => CategoryBudgetSupplier::STATUS_CONFIRMED,
            'proposed_amount' => 900,
            'confirmed_at' => now(),
        ]);

        Livewire::test(ManageProjectBudgetCategory::class, [
            'record' => $project->id,
            'categoryBudget' => $budget->id,
        ])
            ->call('openRecordResponseModal', $proposal->id)
            ->set('responseForm.scouting_status', 'shortlist')
            ->call('saveRecordResponse')
            ->assertHasNoErrors();

        $proposal->refresh();

        $this->assertSame('shortlist', $proposal->scouting_status);
        $this->assertSame(CategoryBudgetSupplier::STATUS_RECEIVED, $proposal->proposal_status);
        $this->assertNull($proposal->confirmed_at);
    }

    public function test_quote_comparison_total_uses_cost_item_sum_instead_of_proposed_amount(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id]));

        $category = Category::query()->firstOrCreate([
            'label' => 'Test category',
            'label_it' => 'Categoria test',
        ]);
        $project = Project::query()->create([
            'name' => 'Test wedding comparison',
            'last_name' => 'Partner one',
        ]);
        $budget = CategoryBudget::query()->create([
            'project_id' => $project->id,
            'category_id' => $category->id,
            'initial_estimated_amount' => 1000,
        ]);
        $supplier = Supplier::query()->create([
            'name' => 'Comparison supplier',
            'category_id' => $category->id,
        ]);
        $proposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $supplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'shortlist',
            'proposal_status' => CategoryBudgetSupplier::STATUS_RECEIVED,
            'proposed_amount' => 999,
            'cost_items_json' => [
                ['label' => 'Food', 'amount' => 100],
                ['label' => 'Service', 'amount' => 25.5],
            ],
        ]);

        $comparison = Livewire::test(ManageProjectBudgetCategory::class, [
            'record' => $project->id,
            'categoryBudget' => $budget->id,
        ])->instance()->getProposalComparison();

        $this->assertSame(125.5, $comparison['totals'][$proposal->id]);
    }

    public function test_courtesy_message_options_include_only_unselected_unsent_suppliers_with_email(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id]));

        [$project, $budget, $selectedProposal, $unselectedProposal, $alreadySentProposal, $noEmailProposal] = $this->makeCourtesyMessageScenario();

        ProjectSupplierCommunication::query()->create([
            'project_id' => $project->id,
            'category_budget_supplier_id' => $alreadySentProposal->id,
            'supplier_id' => $alreadySentProposal->supplier_id,
            'communication_type' => 'supplier_courtesy_not_selected',
            'direction' => 'outgoing',
            'communication_at' => now(),
        ]);

        $component = Livewire::test(ManageProjectBudgetCategory::class, [
            'record' => $project->id,
            'categoryBudget' => $budget->id,
        ])->instance();

        $options = $component->getUnselectedSupplierOptions();

        $this->assertArrayHasKey($unselectedProposal->id, $options);
        $this->assertArrayNotHasKey($selectedProposal->id, $options);
        $this->assertArrayNotHasKey($alreadySentProposal->id, $options);
        $this->assertArrayNotHasKey($noEmailProposal->id, $options);
        $this->assertTrue($component->canSendSupplierCourtesyMessages());
    }

    public function test_courtesy_message_sends_mail_and_marks_budget_category(): void
    {
        Notification::fake();

        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id]));

        Template::query()->updateOrCreate(
            ['slug' => 'supplier-courtesy-message', 'language' => 'it'],
            [
                'title' => 'Courtesy IT',
                'subject' => 'Feedback {{ supplier_name }}',
                'type' => Template::TYPE_HTML,
                'content' => '<p>Gentile {{ supplier_name }}</p>',
            ],
        );
        Template::query()->updateOrCreate(
            ['slug' => 'supplier-courtesy-message', 'language' => 'en'],
            [
                'title' => 'Courtesy EN',
                'subject' => 'Feedback {{ supplier_name }}',
                'type' => Template::TYPE_HTML,
                'content' => '<p>Dear {{ supplier_name }}</p>',
            ],
        );

        [$project, $budget, , $unselectedProposal] = $this->makeCourtesyMessageScenario();

        $sentCount = Livewire::test(ManageProjectBudgetCategory::class, [
            'record' => $project->id,
            'categoryBudget' => $budget->id,
        ])->instance()->sendSupplierCourtesyMessages([$unselectedProposal->id]);

        $this->assertSame(1, $sentCount);
        $this->assertTrue((bool) $budget->refresh()->ref_courtesy_messagge_sent_at);
        $this->assertDatabaseHas('project_supplier_communications', [
            'category_budget_supplier_id' => $unselectedProposal->id,
            'supplier_id' => $unselectedProposal->supplier_id,
            'communication_type' => 'supplier_courtesy_not_selected',
        ]);

        Notification::assertSentOnDemand(SupplierCourtesyMessageNotification::class);
    }

    private function makeCourtesyMessageScenario(): array
    {
        $category = Category::query()->firstOrCreate([
            'label' => 'Courtesy category',
            'label_it' => 'Categoria cortesia',
        ]);
        $project = Project::query()->create([
            'name' => 'Courtesy wedding',
            'first_name' => 'Anna',
            'last_name' => 'Rossi',
            'secondary_first_name' => 'Marco',
            'secondary_last_name' => 'Bianchi',
        ]);
        $budget = CategoryBudget::query()->create([
            'project_id' => $project->id,
            'category_id' => $category->id,
            'initial_estimated_amount' => 1000,
        ]);

        $selectedSupplier = Supplier::query()->create([
            'name' => 'Selected supplier',
            'category_id' => $category->id,
            'email' => 'selected@example.test',
        ]);
        $unselectedSupplier = Supplier::query()->create([
            'name' => 'Unselected supplier',
            'category_id' => $category->id,
            'email' => 'unselected@example.test',
            'lang_comunication' => 'en',
        ]);
        $alreadySentSupplier = Supplier::query()->create([
            'name' => 'Already sent supplier',
            'category_id' => $category->id,
            'email' => 'already-sent@example.test',
        ]);
        $noEmailSupplier = Supplier::query()->create([
            'name' => 'No email supplier',
            'category_id' => $category->id,
        ]);

        $selectedProposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $selectedSupplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'chosen',
            'proposal_status' => CategoryBudgetSupplier::STATUS_CONFIRMED,
            'proposed_amount' => 900,
            'confirmed_at' => now(),
        ]);
        $unselectedProposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $unselectedSupplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'shortlist',
            'proposal_status' => CategoryBudgetSupplier::STATUS_RECEIVED,
        ]);
        $alreadySentProposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $alreadySentSupplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'shortlist',
            'proposal_status' => CategoryBudgetSupplier::STATUS_RECEIVED,
        ]);
        $noEmailProposal = CategoryBudgetSupplier::query()->create([
            'category_budget_id' => $budget->id,
            'supplier_id' => $noEmailSupplier->id,
            'responded_at' => now(),
            'availability_status' => 'available',
            'scouting_status' => 'shortlist',
            'proposal_status' => CategoryBudgetSupplier::STATUS_RECEIVED,
        ]);

        return [$project, $budget, $selectedProposal, $unselectedProposal, $alreadySentProposal, $noEmailProposal];
    }
}
