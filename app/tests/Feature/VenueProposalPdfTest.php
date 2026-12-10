<?php

namespace Tests\Feature;

use App\Http\Controllers\ProjectBudgetProposalPdfController;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CategoryBudgetSupplier;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplierImage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class VenueProposalPdfTest extends TestCase
{
    use DatabaseTransactions;

    public function test_venue_pdf_uses_period_instagram_and_conditions_without_changing_records(): void
    {
        [$project, $budget, $supplier] = $this->fixture();
        $before = $supplier->fresh()->getRawOriginal();
        $html = $this->render($project, $budget);

        $this->assertStringContainsString('Venue Proposal</h1>', $html);
        $this->assertStringContainsString('April 2028', $html);
        $this->assertStringNotContainsString('Date to be defined', $html);
        $this->assertStringNotContainsString('No proposal summary has been added yet.', $html);
        $this->assertStringNotContainsString('<p class="section-title">Proposal summary</p>', $html);
        $this->assertStringContainsString('https://www.instagram.com/venue_example/', $html);
        $this->assertStringNotContainsString('private@example.com', $html);
        $this->assertStringNotContainsString('+39 0123456789', $html);
        $this->assertStringContainsString('23:30', $html);
        $this->assertStringContainsString('Maximum 80 dB', $html);
        $this->assertStringContainsString('Only the approved caterers', $html);
        $this->assertStringContainsString('No drilling into historic walls', $html);
        $this->assertStringNotContainsString('INTERNAL PLANNER NOTE', $html);
        $this->assertSame($before, $supplier->fresh()->getRawOriginal());
    }

    public function test_exact_dates_take_precedence_and_lead_period_is_a_fallback(): void
    {
        [$project, $budget] = $this->fixture();
        $project->event_start_date = '2028-04-08';
        $project->event_end_date = '2028-04-10';
        $html = $this->render($project, $budget);
        $this->assertStringContainsString('April 8, 2028 - April 10, 2028', $html);

        $project->event_start_date = null;
        $project->event_end_date = null;
        $project->event_date = null;
        $project->wedding_period = null;
        $project->setRelation('lead', new Lead(['wedding_period' => 'May 2029']));
        $this->assertStringContainsString('May 2029', $this->render($project, $budget));
        $project->setRelation('lead', null);
        $this->assertStringContainsString('Date to be defined', $this->render($project, $budget));
    }

    public function test_other_supplier_presentations_retain_title_and_contacts(): void
    {
        [$project, $budget, $supplier] = $this->fixture();
        $category = Category::create(['label' => 'Music', 'label_it' => 'Music']);
        $budget->category_id = $category->id;
        $budget->setRelation('category', $category);
        $html = $this->render($project, $budget);
        $this->assertStringContainsString('Music proposals</h1>', $html);
        $this->assertStringContainsString($supplier->email, $html);
        $this->assertStringContainsString($supplier->phone, $html);
        $this->assertStringNotContainsString('Maximum 80 dB', $html);
    }

    public function test_long_restrictions_continue_on_additional_pages_without_losing_text(): void
    {
        [$project, $budget, $supplier] = $this->fixture();
        $supplier->loc_other_limits = implode("\n", array_map(fn ($n) => 'Restriction line '.$n, range(1, 90)));
        $supplier->save();
        $html = $this->render($project, $budget);
        $this->assertGreaterThanOrEqual(4, substr_count($html, '<section class="page conditions-page">'));
        foreach (range(1, 90) as $n) {
            $this->assertStringContainsString('Restriction line '.$n, $html);
        }
        $this->assertStringContainsString('Other restrictions (continued)', $html);
    }

    public function test_portrait_and_landscape_gallery_images_preserve_ratio_and_source_bytes(): void
    {
        Storage::fake('public');
        [$project, $budget, $supplier] = $this->fixture();
        $originals = [];
        foreach ([[900, 600], [400, 800], [900, 600], [500, 700]] as $i => [$width, $height]) {
            $image = imagecreatetruecolor($width, $height);
            ob_start();
            imagepng($image);
            $bytes = ob_get_clean();
            imagedestroy($image);
            $path = "venue-qa/$i.png";
            Storage::disk('public')->put($path, $bytes);
            $originals[$path] = $bytes;
            SupplierImage::create(['supplier_id' => $supplier->id, 'image_path' => $path,
                'image_type' => $i === 0 ? 'hero' : 'gallery', 'sort_order' => $i]);
        }
        $html = $this->render($project, $budget);
        preg_match_all('/<img src="data:image\/png;base64,([^"]+)" style="width: ([\d.]+)mm; height: ([\d.]+)mm; object-fit: contain;"/', $html, $matches, PREG_SET_ORDER);
        $this->assertCount(3, $matches);
        foreach ($matches as $match) {
            $size = getimagesizefromstring(base64_decode($match[1]));
            $this->assertEqualsWithDelta($size[0] / $size[1], (float) $match[2] / (float) $match[3], 0.001);
        }
        foreach ($originals as $path => $bytes) {
            $this->assertSame($bytes, Storage::disk('public')->get($path));
        }
    }

    public function test_instagram_values_are_escaped_and_unsafe_links_are_not_created(): void
    {
        [$project, $budget, $supplier] = $this->fixture();
        $supplier->update(['instagram_profile' => 'javascript:alert(1)']);
        $this->assertStringNotContainsString('href="javascript:', $this->render($project, $budget));
    }

    private function fixture(): array
    {
        DB::table('categories')->updateOrInsert(['id' => Supplier::LOCATION_CATEGORY_ID],
            ['label' => 'Venue', 'label_it' => 'Location', 'main' => true, 'order' => 1, 'deleted_at' => null]);
        $project = Project::create(['name' => 'Venue presentation QA', 'last_name' => 'Client', 'wedding_period' => 'April 2028']);
        $budget = CategoryBudget::create(['project_id' => $project->id, 'category_id' => Supplier::LOCATION_CATEGORY_ID]);
        $supplier = Supplier::create(['name' => 'Villa Example', 'category_id' => Supplier::LOCATION_CATEGORY_ID,
            'email' => 'private@example.com', 'phone' => '+39 0123456789', 'instagram_profile' => '@venue_example',
            'loc_music_end_time' => '23:30', 'loc_sound_limits' => 'Maximum 80 dB',
            'loc_exclusive_caterers' => 'Only the approved caterers', 'loc_setup_limits' => 'No drilling into historic walls']);
        CategoryBudgetSupplier::create(['category_budget_id' => $budget->id, 'supplier_id' => $supplier->id,
            'scouting_status' => 'shortlist', 'planner_notes' => 'INTERNAL PLANNER NOTE']);

        return [$project, $budget, $supplier];
    }

    private function render(Project $project, CategoryBudget $budget): string
    {
        $html = '';
        $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->andReturn(response('%PDF-test'));
        Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) use (&$html): bool {
            $html = view($view, $data)->render();

            return true;
        })->andReturn($pdf);
        $budget->unsetRelation('supplierProposals');
        app(ProjectBudgetProposalPdfController::class)($project, $budget);

        return $html;
    }
}
