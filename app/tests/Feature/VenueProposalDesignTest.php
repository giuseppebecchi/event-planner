<?php

namespace Tests\Feature;

use App\Filament\RelationManagers\VenueProposalDesignRelationManager;
use App\Filament\Resources\LocationResource;
use App\Filament\Resources\LocationResource\Pages\EditLocation;
use App\Http\Controllers\ProjectBudgetProposalPdfController;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierImage;
use App\Models\User;
use App\Services\VenueProposalDesign;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class VenueProposalDesignTest extends TestCase
{
    use DatabaseTransactions;

    private function venue(): Supplier
    {
        Storage::fake('public');
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $venue = Supplier::create(['name' => 'Venue design test', 'category_id' => Supplier::LOCATION_CATEGORY_ID]);
        foreach (range(0, 4) as $index) {
            $path = "design/$index.png";
            $image = imagecreatetruecolor($index % 2 ? 400 : 800, $index % 2 ? 800 : 400);
            ob_start();
            imagepng($image);
            $bytes = ob_get_clean();
            imagedestroy($image);
            Storage::disk('public')->put($path, $bytes);
            SupplierImage::create(['supplier_id' => $venue->id, 'image_path' => $path,
                'image_type' => $index === 0 ? 'hero' : 'gallery', 'sort_order' => $index]);
        }

        return $venue->load('images');
    }

    public function test_design_tab_can_swap_assign_and_save_without_changing_original_images(): void
    {
        $venue = $this->venue();
        $ids = $venue->images->skip(1)->pluck('id')->values()->all();
        $before = $venue->images->map->getRawOriginal()->all();
        $this->assertNull($venue->loc_proposal_design);
        $this->assertContains(VenueProposalDesignRelationManager::class, LocationResource::getRelations());

        Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class])
            ->assertSee('Photo layout')
            ->assertSee('Photo frame 1')
            ->assertSet('layout', 'three_landscape')
            ->set('layout', 'four_portrait')
            ->assertSee('Photo frame 4')
            ->call('assignPhoto', 0, $ids[1])
            ->assertSet('photoIds.0', $ids[1])
            ->assertSet('photoIds.1', $ids[0])
            ->assertHasNoErrors()
            ->assertDispatched('venue-design-saved');

        $this->assertEquals(['version' => 2, 'layout' => 'four_portrait', 'photo_ids' => [$ids[1], $ids[0], $ids[2], $ids[3]],
            'fit_modes' => ['cover', 'cover', 'cover', 'cover'], 'background_id' => $venue->images->first()->id], $venue->fresh()->loc_proposal_design);
        $this->assertSame($before, $venue->fresh()->images->map->getRawOriginal()->all());
    }

    public function test_layout_and_photo_changes_save_immediately_and_survive_reloading(): void
    {
        $venue = $this->venue();
        $ids = $venue->images->skip(1)->pluck('id')->values()->all();
        $venue->update(['loc_proposal_design' => ['version' => 1, 'layout' => 'two_landscape', 'photo_ids' => [$ids[2], $ids[0]]]]);
        Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class])
            ->assertSet('layout', 'two_landscape')
            ->set('layout', 'mixed')
            ->call('assignPhoto', 0, null)
            ->call('loadDesign')
            ->assertSet('layout', 'mixed')
            ->assertSet('photoIds.0', null);
        $this->assertSame('mixed', $venue->fresh()->loc_proposal_design['layout']);
        $this->assertNull($venue->fresh()->loc_proposal_design['photo_ids'][0]);
    }

    public function test_cannot_save_foreign_images_duplicates_or_unknown_layout(): void
    {
        $venue = $this->venue();
        $other = Supplier::create(['name' => 'Other venue', 'category_id' => Supplier::LOCATION_CATEGORY_ID]);
        $foreign = SupplierImage::create(['supplier_id' => $other->id, 'image_path' => 'other.png', 'image_type' => 'gallery']);
        $component = Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class]);
        $component->set('photoIds', [$foreign->id, null, null, null])->call('saveDesign')->assertHasErrors(['photoIds.0']);
        $id = $venue->images->first()->id;
        $component->set('photoIds', [$id, $id, null, null])->call('saveDesign')->assertHasErrors(['photoIds']);
        $component->set('layout', 'invalid')->assertHasErrors(['layout']);
        $this->assertNull($venue->fresh()->loc_proposal_design);
    }

    public function test_customer_cannot_open_the_design_editor(): void
    {
        $venue = $this->venue();
        $role = Role::firstOrCreate(['name' => Role::CUSTOMER]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class])->assertForbidden();
    }

    public function test_saving_the_main_venue_form_does_not_overwrite_a_design_saved_in_the_meantime(): void
    {
        $venue = $this->venue();
        $page = Livewire::test(EditLocation::class, ['record' => $venue->id]);
        $design = ['version' => 1, 'layout' => 'two_landscape', 'photo_ids' => $venue->images->skip(1)->take(2)->pluck('id')->all()];
        $venue->update(['loc_proposal_design' => $design]);

        $page->fillForm(['name' => 'Renamed venue'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Renamed venue', $venue->fresh()->name);
        $this->assertEquals($design, $venue->fresh()->loc_proposal_design);
    }

    public function test_all_four_layouts_keep_selected_order_ratios_and_fit_in_the_pdf_gallery(): void
    {
        $venue = $this->venue();
        $ids = $venue->images->reverse()->pluck('id')->take(4)->values()->all();
        $service = app(VenueProposalDesign::class);
        foreach (array_keys(VenueProposalDesign::LAYOUTS) as $layout) {
            $venue->loc_proposal_design = ['layout' => $layout, 'photo_ids' => $ids, 'fit_modes' => ['fit', 'fit', 'fit', 'fit']];
            $photos = $service->photos($venue, fn ($path) => $path);
            $this->assertCount(count($service->slots($layout)), $photos);
            foreach ($photos as $index => $photo) {
                $image = $venue->images->firstWhere('id', $ids[$index]);
                $this->assertSame($image->image_path, $photo['src']);
                $size = getimagesize(Storage::disk('public')->path($photo['src']));
                $this->assertEqualsWithDelta($size[0] / $size[1], $photo['width'] / $photo['height'], 0.001);
                $this->assertLessThanOrEqual(118.001, $photo['left'] + $photo['width'] + 3);
                $this->assertLessThanOrEqual(168.001, $photo['top'] + $photo['height'] + 3);
            }
            $preview = app(ProjectBudgetProposalPdfController::class)->previewHtml($venue);
            $this->assertSame(count($photos), substr_count($preview, '<div class="venue-photo"'));
            $this->assertStringNotContainsString('cover-panel">', $preview);
        }
    }

    public function test_removed_photos_leave_their_slot_empty_without_shifting_other_photos(): void
    {
        $venue = $this->venue();
        $ids = $venue->images->skip(1)->pluck('id')->values()->all();
        $venue->update(['loc_proposal_design' => ['layout' => 'four_portrait', 'photo_ids' => $ids]]);
        $venue->images()->whereKey($ids[1])->delete();
        $venue->load('images');
        $state = app(VenueProposalDesign::class)->initialState($venue);
        $this->assertSame([$ids[0], null, $ids[2], $ids[3]], $state['photo_ids']);
        $photos = app(VenueProposalDesign::class)->photos($venue, fn ($path) => $path);
        $this->assertSame([0, 2, 3], array_column($photos, 'slot'));
    }

    public function test_fit_modes_and_background_auto_save_without_changing_original_images(): void
    {
        $venue = $this->venue();
        $background = $venue->images->last();
        $before = Storage::disk('public')->get($background->image_path);
        Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class])
            ->assertSet('fitModes', ['cover', 'cover', 'cover', 'cover'])
            ->assertDontSee('Save design')
            ->assertDontSee('Discard changes')
            ->call('setFitMode', 0, 'fit')
            ->call('setBackground', $background->id)
            ->call('loadDesign')
            ->assertSet('fitModes.0', 'fit')
            ->assertSet('fitModes.1', 'cover')
            ->assertSet('backgroundId', $background->id)
            ->assertHasNoErrors();

        $design = $venue->fresh()->loc_proposal_design;
        $this->assertSame('fit', $design['fit_modes'][0]);
        $this->assertSame($background->id, $design['background_id']);
        $this->assertSame($before, Storage::disk('public')->get($background->image_path));
        $preview = app(ProjectBudgetProposalPdfController::class)->previewHtml($venue->fresh());
        $this->assertStringContainsString('class="hero-bg" src="'.Storage::disk('public')->url($background->image_path).'"', $preview);
    }

    public function test_cover_is_the_default_and_requests_a_crop_matching_each_frame(): void
    {
        $venue = $this->venue();
        $venue->loc_proposal_design = ['layout' => 'mixed', 'photo_ids' => $venue->images->skip(1)->pluck('id')->all()];
        $calls = [];
        $service = app(VenueProposalDesign::class);
        $photos = $service->photos($venue, function ($path, $width, $height) use (&$calls) {
            $calls[] = [$width, $height];

            return $path;
        });
        foreach ($service->slots('mixed') as $index => [$x, $y, $width, $height]) {
            $this->assertSame('cover', $photos[$index]['mode']);
            $this->assertEqualsWithDelta($width - 3, $photos[$index]['width'], 0.001);
            $this->assertEqualsWithDelta($height - 3, $photos[$index]['height'], 0.001);
            $this->assertEqualsWithDelta(($width - 3) / ($height - 3), $calls[$index][0] / $calls[$index][1], 0.01);
        }
    }

    public function test_switching_to_two_photos_and_back_preserves_hidden_photo_choices(): void
    {
        $venue = $this->venue();
        $ids = $venue->images->skip(1)->pluck('id')->all();
        Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class])
            ->set('layout', 'four_portrait')
            ->set('layout', 'two_landscape')
            ->call('loadDesign')
            ->set('layout', 'four_portrait')
            ->assertSet('photoIds', $ids);
        $this->assertSame($ids, $venue->fresh()->loc_proposal_design['photo_ids']);
    }

    public function test_background_selection_rejects_an_image_from_another_venue(): void
    {
        $venue = $this->venue();
        $other = Supplier::create(['name' => 'Other venue', 'category_id' => Supplier::LOCATION_CATEGORY_ID]);
        $foreign = SupplierImage::create(['supplier_id' => $other->id, 'image_path' => 'other.png', 'image_type' => 'gallery']);
        Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class])
            ->call('setBackground', $foreign->id)->assertStatus(422);
        $this->assertNull($venue->fresh()->loc_proposal_design);
    }

    public function test_one_gallery_photo_can_be_used_as_both_background_and_frame(): void
    {
        $venue = $this->venue();
        $photo = $venue->images->last();
        Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class])
            ->call('setBackground', $photo->id)
            ->call('assignPhoto', 0, $photo->id)
            ->assertHasNoErrors();

        $venue->refresh();
        $this->assertSame($photo->id, $venue->loc_proposal_design['background_id']);
        $this->assertSame($photo->id, $venue->loc_proposal_design['photo_ids'][0]);
        $preview = app(ProjectBudgetProposalPdfController::class)->previewHtml($venue);
        $this->assertSame(2, substr_count($preview, 'src="'.Storage::disk('public')->url($photo->image_path).'"'));
    }

    public function test_uploading_to_a_frame_adds_to_the_gallery_and_reuses_identical_uploads(): void
    {
        $venue = $this->venue();
        $file = UploadedFile::fake()->image('terrace.png', 650, 400);
        $component = Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class]);
        $component->set('frameUpload', $file)
            ->call('importFrameImage', 0, 'three_landscape')
            ->assertHasNoErrors()
            ->assertSee('terrace');

        $imported = $venue->images()->where('title', 'terrace')->sole();
        $this->assertFalse($imported->is_client_visible);
        $this->assertSame($file->get(), Storage::disk('public')->get($imported->image_path));
        $this->assertSame($imported->id, $venue->fresh()->loc_proposal_design['photo_ids'][0]);

        $component->set('frameUpload', $file)
            ->call('importFrameImage', 1, 'three_landscape')
            ->assertHasNoErrors();
        $this->assertSame(6, $venue->images()->count());
        $this->assertSame($imported->id, $venue->fresh()->loc_proposal_design['photo_ids'][1]);
    }

    public function test_invalid_image_or_stale_layout_does_not_create_a_gallery_entry(): void
    {
        $venue = $this->venue();
        $component = Livewire::test(VenueProposalDesignRelationManager::class, ['ownerRecord' => $venue, 'pageClass' => EditLocation::class]);
        $component->set('frameUpload', UploadedFile::fake()->createWithContent('wrong.png', 'not an image'))
            ->call('importFrameImage', 0, 'three_landscape')
            ->assertHasErrors(['frameUpload']);
        $component->set('frameUpload', UploadedFile::fake()->image('garden.png'))
            ->call('importFrameImage', 3, 'four_portrait')
            ->assertHasErrors(['frameUpload']);

        $this->assertSame(5, $venue->images()->count());
        $this->assertNull($venue->fresh()->loc_proposal_design);
    }
}
