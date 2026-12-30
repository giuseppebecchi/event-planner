<?php

namespace Tests\Feature;

use App\Filament\Resources\LeadResource\Pages\LeadMoodboardStudio;
use App\Filament\Resources\ProjectResource\Pages\ProjectMoodboardStudio;
use App\Jobs\GenerateMoodboardVisual;
use App\Models\Category;
use App\Models\CategoryBudgetSupplier;
use App\Models\Lead;
use App\Models\MoodboardCatalogItem;
use App\Models\MoodboardStudio;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MoodboardStudioTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['moodboard.enabled' => true, 'moodboard.openai_key' => null]);
        Storage::fake('local');
    }

    public function test_a_planner_can_build_an_offline_moodboard_and_export_selected_visuals(): void
    {
        $this->actingAs($this->user());
        $project = Project::create(['last_name' => 'Client', 'name' => 'Wedding in the garden', 'style_description' => '<p>Romantic</p>', 'estimated_guest_count' => 100]);
        $this->get('/admin/projects/'.$project->id.'/moodboard-studio')->assertOk()->assertSee('Moodboard')->assertSee('Wedding in the garden');

        $page = Livewire::test(ProjectMoodboardStudio::class, ['record' => $project->id])
            ->assertSet('brief.style', 'Romantic')
            ->assertSet('brief.guests', 100)
            ->set('brief.reception', 'Garden dinner')
            ->set('photos', [UploadedFile::fake()->image('location.jpg'), UploadedFile::fake()->image('flowers.jpg')])
            ->call('uploadPhotos')
            ->assertHasNoErrors();

        $studio = MoodboardStudio::where('project_id', $project->id)->firstOrFail();
        $references = $studio->visuals()->where('kind', 'reference')->get();
        $this->assertCount(2, $references);
        foreach ($references as $reference) {
            $page->call('toggleReference', 'upload-'.$reference->id);
        }

        $page->call('composeCollage')->assertHasNoErrors();
        $collage = $studio->visuals()->where('kind', 'collage')->firstOrFail();
        Storage::disk('local')->assertExists($collage->image_path);

        $page->call('rotatePhoto', $collage->id)->assertHasNoErrors();
        $version = $studio->visuals()->where('parent_id', $collage->id)->firstOrFail();
        $page->call('selectVisual', $version->id)->set('visualTitle', 'Garden concept')->call('renameVisual', $version->id)
            ->call('toggleApproval', $version->id)->assertHasNoErrors()->assertSee('Garden concept');
        $this->assertNotNull($version->fresh()->approved_at);
        $this->assertNull($collage->fresh()->approved_at);
        $this->assertSame('Garden dinner', $studio->fresh()->brief['fields']['reception']);

        $this->get(route('admin.moodboard.visual', $version))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $pdf = $this->get(route('admin.moodboard.pdf', $studio))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $page->call('toggleApproval', $version->id)->assertHasNoErrors();
        $this->get(route('admin.moodboard.pdf', $studio))->assertNotFound();
    }

    public function test_generation_uses_the_brief_and_selected_product_and_creates_non_destructive_variants(): void
    {
        config(['moodboard.openai_key' => 'test-only-key']);
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::response(['data' => [[
            'b64_json' => base64_encode(file_get_contents(public_path('images/moodboard-studio/table-inspiration.jpg'))),
        ]]])]);

        $this->actingAs($this->user());
        $project = Project::create(['last_name' => 'Client', 'name' => 'Wedding', 'style_description' => 'Romantic tuscan']);
        $page = Livewire::test(ProjectMoodboardStudio::class, ['record' => $project->id])->set('proposalCount', 2)
            ->call('generateScenes')->assertHasNoErrors();

        $studio = MoodboardStudio::where('project_id', $project->id)->firstOrFail();
        $scenes = $studio->visuals()->where('kind', 'scene')->get();
        $this->assertCount(2, $scenes);
        $this->assertNotSame($scenes[0]->input['direction'], $scenes[1]->input['direction']);
        $page->call('generateScenes')->assertHasErrors('ai');

        foreach ($scenes as $scene) {
            app()->call([(new GenerateMoodboardVisual($scene->id)), 'handle']);
        }
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/images/generations'
            && str_contains($request['prompt'], 'Romantic tuscan'));

        $page->set('catalogForm.name', 'Handmade gold cutlery')->set('catalogForm.category', 'cutlery')
            ->set('catalogForm.supplier', 'Rental Studio')->set('catalogPhoto', UploadedFile::fake()->image('cutlery.jpg'))
            ->call('saveCatalogItem')->assertHasNoErrors();
        $item = MoodboardCatalogItem::where('name', 'Handmade gold cutlery')->firstOrFail();
        $diningTable = MoodboardCatalogItem::create([
            'name' => 'Rectangular oak table', 'category' => 'table', 'image_path' => $item->image_path,
        ]);
        $inspiration = MoodboardCatalogItem::create([
            'name' => 'Garden table inspiration', 'category' => 'inspiration', 'image_path' => $item->image_path,
        ]);
        $page->call('chooseItem', 'starter-chair-0', 'chair')
            ->call('chooseItem', 'item-'.$item->id, 'cutlery')
            ->call('chooseItem', 'item-'.$diningTable->id, 'table')
            ->call('chooseItem', 'item-'.$inspiration->id, 'inspiration')
            ->call('generateTable')->assertHasNoErrors();

        $this->get(route('admin.moodboard.item', $diningTable))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $table = $studio->visuals()->where('kind', 'table')->firstOrFail();
        $this->assertEqualsCanonicalizing(['chair', 'table', 'cutlery', 'inspiration'], array_column($table->input['items'], 'category'));
        $this->assertCount(3, $table->input['references']);
        app()->call([(new GenerateMoodboardVisual($table->id)), 'handle']);
        Http::assertSent(function (Request $request): bool {
            $prompt = collect($request->data())->firstWhere('name', 'prompt')['contents'] ?? '';

            return $request->url() === 'https://api.openai.com/v1/images/edits'
                && $request->hasFile('image[]', filename: 'reference-3.jpg')
                && str_contains($prompt, 'tabletop surface and material: Rectangular oak table')
                && str_contains($prompt, 'tabletop or linen fills the frame from edge to edge')
                && str_contains($prompt, 'Keep the table legs, chairs, people')
                && ! str_contains($prompt, 'Crossback in rovere')
                && str_contains($prompt, 'styling inspiration from a full tablescape photograph called Garden table inspiration');
        });

        $page->call('selectVisual', $table->id)->set('instruction', 'Più candele')->call('createVariation', $table->id)->assertHasNoErrors();
        $variation = $studio->visuals()->where('parent_id', $table->id)->firstOrFail();
        $this->assertSame('Più candele', $variation->instruction);
        $this->assertSame($table->fresh()->image_path, $variation->input['references'][0]['path']);
        Queue::assertPushed(GenerateMoodboardVisual::class, 4);
    }

    public function test_event_studio_uses_confirmed_venue_photos_and_selectable_lead_answers(): void
    {
        config(['moodboard.openai_key' => 'test-only-key']);
        Queue::fake();
        Storage::fake('public');
        $this->actingAs($this->user());

        $bytes = UploadedFile::fake()->image('reference.jpg')->get();
        $category = Category::where('organization_id', auth()->user()->organization_id)->where('label', 'Venue')->firstOrFail();
        $venue = Supplier::create([
            'name' => 'Villa dei cipressi', 'category_id' => $category->id,
            'loc_style' => 'historic', 'loc_event_spaces' => 'Loggia affacciata sul giardino',
        ]);
        $path = 'locations/loggia.jpg';
        Storage::disk('public')->put($path, $bytes);
        $photo = $venue->images()->create(['title' => 'Loggia della villa', 'image_type' => 'venue_spaces', 'image_path' => $path]);
        $lead = Lead::create(['couple_name' => 'Test vision', 'estimated_guest_count' => 80]);
        $inspiration = 'leads/'.$lead->id.'/questionnaire-inspirations/table.jpg';
        Storage::disk('public')->put($inspiration, $bytes);
        Storage::disk('public')->put('leads/0/questionnaire-inspirations/foreign.jpg', $bytes);
        $lead->update(['form_payload' => [
            'wedding_vision' => '<p>Romantic garden dinner</p><p>Warm candlelight</p>',
            'table_setup' => 'Serpentine tables',
            'flower_palette' => 'Green and white colour palette',
            'additional_notes' => 'Small local ceramics',
            'about_yourselves' => 'Private biography',
            'pinterest_board' => 'https://www.pinterest.com/example/wedding/',
            'visual_inspirations' => [$inspiration, 'leads/0/questionnaire-inspirations/foreign.jpg'],
        ]]);
        $project = Project::create(['name' => 'Garden wedding', 'last_name' => 'Client', 'lead_id' => $lead->id, 'final_guest_count' => 92]);
        $budget = $project->categoryBudgets()->create(['category_id' => $category->id]);
        CategoryBudgetSupplier::create([
            'category_budget_id' => $budget->id, 'supplier_id' => $venue->id,
            'proposal_status' => CategoryBudgetSupplier::STATUS_CONFIRMED, 'confirmed_at' => now(),
        ]);

        $venueKey = 'venue-'.$photo->id;
        $inspirationKey = 'questionnaire-'.hash('sha256', $inspiration);
        $page = Livewire::test(ProjectMoodboardStudio::class, ['record' => $project->id])
            ->assertSet('brief.venue', 'Villa dei cipressi')
            ->assertSet('brief.style', 'Romantic garden dinner Warm candlelight')
            ->assertSet('brief.reception', 'Serpentine tables')
            ->assertSet('brief.guests', 92)
            ->assertSet('referenceKeys', [$venueKey, $inspirationKey])
            ->assertSet('leadAnswerKeys', ['wedding_vision', 'table_setup', 'flower_palette'])
            ->assertSee('Location · Villa dei cipressi')
            ->assertSee('Loggia della villa')
            ->assertSee('Questionario degli sposi')
            ->assertSee('Apri la bacheca Pinterest')
            ->assertDontSee('Private biography')
            ->assertDontSee('foreign.jpg');

        $page->set('brief.style', 'Planner’s updated direction')
            ->set('leadAnswerKeys', ['wedding_vision', 'additional_notes'])
            ->set('proposalCount', 2)
            ->call('generateScenes')->assertHasNoErrors();

        $studio = MoodboardStudio::where('project_id', $project->id)->firstOrFail();
        $scene = $studio->visuals()->where('kind', 'scene')->firstOrFail();
        $this->assertSame([$path, $inspiration], array_column($scene->input['references'], 'path'));
        $this->assertSame('Loggia affacciata sul giardino', $scene->input['venue_details']['Reception spaces']);
        $this->assertSame([
            'Wedding vision' => 'Romantic garden dinner Warm candlelight',
            'Additional notes from the couple' => 'Small local ceramics',
        ], $scene->input['questionnaire']);

        $studio->visuals()->update(['status' => 'failed']);
        $lead->update(['form_payload' => [...$lead->form_payload, 'wedding_period' => 'September']]);
        Livewire::test(ProjectMoodboardStudio::class, ['record' => $project->id])
            ->assertSet('brief.style', 'Planner’s updated direction')
            ->assertSet('leadAnswerKeys', ['wedding_vision', 'additional_notes', 'wedding_period'])
            ->call('chooseItem', 'starter-linen-0', 'linen')
            ->call('generateTable')->assertHasNoErrors();

        $detail = $studio->visuals()->where('kind', 'table')->firstOrFail();
        $this->assertSame([$inspiration], array_column($detail->input['references'], 'path'));
        $this->assertSame([], $detail->input['venue_details']);
    }

    public function test_the_lead_entry_is_optional_and_access_is_scoped_to_workspace_staff(): void
    {
        $staff = $this->user();
        $this->actingAs($staff);
        $lead = Lead::create(['couple_name' => 'Studio launch', 'style_description' => 'Classic']);
        $this->get('/admin/leads/'.$lead->id.'/proposal')->assertOk()->assertSee('Moodboard AI');
        $this->get('/admin/leads/'.$lead->id.'/moodboard-studio')->assertOk();

        $page = Livewire::test(LeadMoodboardStudio::class, ['record' => $lead->id])->assertSet('proposalCount', 1);
        $this->assertFalse(MoodboardStudio::where('lead_id', $lead->id)->exists());
        $page->set('photos', [UploadedFile::fake()->image('venue.jpg')])->call('uploadPhotos')->assertHasNoErrors();
        $studio = MoodboardStudio::where('lead_id', $lead->id)->firstOrFail();
        $visual = $studio->visuals()->firstOrFail();
        $page->call('toggleApproval', $visual->id)->assertHasNoErrors();

        $project = Project::create(['name' => 'Confirmed event', 'last_name' => 'Client', 'lead_id' => $lead->id]);
        Livewire::test(ProjectMoodboardStudio::class, ['record' => $project->id])
            ->assertSee('Proposta iniziale')
            ->call('openReference', 'lead-'.$visual->id)->assertHasNoErrors()
            ->call('openReference', 'lead-'.$visual->id)->assertHasNoErrors();
        $this->assertSame(1, MoodboardStudio::where('project_id', $project->id)->firstOrFail()->visuals()->count());

        $this->actingAs($this->user(Role::CUSTOMER));
        $this->get(route('admin.moodboard.visual', $visual))->assertNotFound();
        $other = Organization::create(['name' => 'Other Moodboard Workspace', 'slug' => 'other-moodboard-workspace']);
        $this->actingAs($this->user(organization: $other));
        $this->get(route('admin.moodboard.visual', $visual))->assertNotFound();
        $this->get('/admin/leads/'.$lead->id.'/moodboard-studio')->assertNotFound();
        $this->get(route('admin.moodboard.pdf', $studio))->assertNotFound();

        $this->actingAs($staff);
        config(['moodboard.enabled' => false]);
        $this->get('/admin/leads/'.$lead->id.'/moodboard-studio')->assertForbidden();
    }

    private function user(string $role = Role::ADMIN, ?Organization $organization = null): User
    {
        return User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
            'organization_id' => ($organization ?? Organization::firstWorkspace())->id,
        ]);
    }
}
