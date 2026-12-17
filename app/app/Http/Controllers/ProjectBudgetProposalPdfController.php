<?php

namespace App\Http\Controllers;

use App\Models\CategoryBudget;
use App\Models\CategoryBudgetSupplier;
use App\Models\Project;
use App\Models\Supplier;
use App\Services\VenueProposalDesign;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectBudgetProposalPdfController extends Controller
{
    public function __invoke(Project $project, CategoryBudget $categoryBudget)
    {
        abort_if((int) $categoryBudget->project_id !== (int) $project->id, 404);

        $categoryBudget->loadMissing([
            'category',
            'supplierProposals.supplier.images',
            'supplierProposals.projectDocuments',
        ]);

        $shortlisted = $this->shortlistedProposals($categoryBudget);
        $proposals = $shortlisted->isNotEmpty()
            ? $shortlisted
            : $this->receivedProposals($categoryBudget);

        abort_if($proposals->isEmpty(), 404);

        $pdf = Pdf::loadView('pdf.project-budget-proposals', $this->viewData($project, $categoryBudget, $proposals, $shortlisted->isEmpty()))
            ->setPaper('a4', 'landscape');

        return $pdf->download($this->filename($project, $categoryBudget));
    }

    protected function viewData(Project $project, CategoryBudget $categoryBudget, Collection $proposals, bool $usesFallback): array
    {
        $isVenue = (int) $categoryBudget->category_id === Supplier::LOCATION_CATEGORY_ID;

        return [
            'previewOnly' => false,
            'project' => $project,
            'budget' => $categoryBudget,
            'proposals' => $proposals,
            'usesFallback' => $usesFallback,
            'dateRange' => $this->projectDateRangeLabel($project),
            'isVenue' => $isVenue,
            'venueGallery' => fn (Collection $images): array => $this->venueGallery($images),
            'configuredGallery' => fn (Supplier $supplier): array => app(VenueProposalDesign::class)->photos($supplier, fn ($path, $width, $height) => $width && $height ? $this->croppedStorageImageDataUri($path, $width, $height) : $this->storageImageDataUri($path)),
            'backgroundImageResolver' => fn ($path) => $this->croppedStorageImageDataUri($path, 1684, 1191),
            'venueConditions' => fn (?Supplier $supplier): array => $this->venueConditions($supplier),
            'instagramUrl' => fn (?string $profile): ?string => $this->instagramUrl($profile),
            'partners' => $project->coupleNames(),
            'coverBackground' => $this->publicImageDataUri($isVenue ? 'images/venue-proposal-cover.jpg' : 'images/bg.jpg'),
            'logo' => $this->publicImageDataUri('images/logo-positive.png'),
            'imageResolver' => fn (?string $path): ?string => $this->storageImageDataUri($path),
            'galleryImageResolver' => fn (?string $path): ?string => $this->croppedStorageImageDataUri($path, 1200, 494),
            'money' => fn ($amount): string => $amount !== null ? 'EUR '.number_format((float) $amount, 2, ',', '.') : '-',
        ];
    }

    public function previewHtml(Supplier $supplier): string
    {
        $project = new Project(['name' => 'Venue proposal preview']);
        $budget = new CategoryBudget(['category_id' => Supplier::LOCATION_CATEGORY_ID]);
        $budget->setRelation('category', $supplier->category);
        $proposal = new CategoryBudgetSupplier;
        $proposal->setRelation('supplier', $supplier);
        $data = $this->viewData($project, $budget, collect([$proposal]), false);
        $data['previewOnly'] = true;
        $data['imageResolver'] = fn ($path) => $path ? Storage::disk('public')->url($path) : null;
        $data['backgroundImageResolver'] = $data['imageResolver'];
        $data['configuredGallery'] = fn (Supplier $venue) => app(VenueProposalDesign::class)->photos($venue, fn ($path) => Storage::disk('public')->url($path));

        return view('pdf.project-budget-proposals', $data)->render();
    }

    protected function shortlistedProposals(CategoryBudget $budget): Collection
    {
        return $budget->supplierProposals
            ->filter(fn (CategoryBudgetSupplier $proposal): bool => $proposal->scouting_status === 'shortlist')
            ->values();
    }

    protected function receivedProposals(CategoryBudget $budget): Collection
    {
        return $budget->supplierProposals
            ->filter(fn (CategoryBudgetSupplier $proposal): bool => $proposal->hasResponse())
            ->values();
    }

    protected function publicImageDataUri(string $path): ?string
    {
        $fullPath = public_path($path);

        return $this->fileToDataUri($fullPath);
    }

    protected function storageImageDataUri(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return $this->fileToDataUri(Storage::disk('public')->path($path));
    }

    protected function croppedStorageImageDataUri(?string $path, int $targetWidth, int $targetHeight): ?string
    {
        if (! $path) {
            return null;
        }

        $fullPath = Storage::disk('public')->path($path);

        if (! is_file($fullPath) || ! extension_loaded('gd')) {
            return $this->fileToDataUri($fullPath);
        }

        $source = @imagecreatefromstring((string) file_get_contents($fullPath));

        if (! $source) {
            return $this->fileToDataUri($fullPath);
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $sourceRatio = $sourceWidth / max(1, $sourceHeight);
        $targetRatio = $targetWidth / max(1, $targetHeight);

        if ($sourceRatio > $targetRatio) {
            $cropHeight = $sourceHeight;
            $cropWidth = (int) round($sourceHeight * $targetRatio);
            $cropX = (int) round(($sourceWidth - $cropWidth) / 2);
            $cropY = 0;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $targetRatio);
            $cropX = 0;
            $cropY = (int) round(($sourceHeight - $cropHeight) / 2);
        }

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($target, $source, 0, 0, $cropX, $cropY, $targetWidth, $targetHeight, $cropWidth, $cropHeight);

        ob_start();
        imagejpeg($target, null, 88);
        $content = ob_get_clean();

        imagedestroy($source);
        imagedestroy($target);

        return $content ? 'data:image/jpeg;base64,'.base64_encode($content) : $this->fileToDataUri($fullPath);
    }

    protected function fileToDataUri(string $fullPath): ?string
    {
        if (! is_file($fullPath)) {
            return null;
        }

        $mime = mime_content_type($fullPath) ?: 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($fullPath));
    }

    protected function filename(Project $project, CategoryBudget $budget): string
    {
        $parts = collect([
            $project->name,
            $budget->displayLabel($budget->category?->label_it ?? 'proposals'),
            'presentation',
        ])->filter()->implode(' ');

        return (Str::slug($parts) ?: 'proposal-presentation').'.pdf';
    }

    protected function projectDateRangeLabel(Project $project): string
    {
        if (! $project->event_start_date) {
            if ($project->event_date) {
                return $project->event_date->format('F j, Y');
            }

            return trim((string) $project->wedding_period)
                ?: trim((string) $project->lead?->wedding_period)
                ?: 'Date to be defined';
        }

        if (! $project->event_end_date || $project->event_end_date->isSameDay($project->event_start_date)) {
            return $project->event_start_date->format('F j, Y');
        }

        return sprintf(
            '%s - %s',
            $project->event_start_date->format('F j, Y'),
            $project->event_end_date->format('F j, Y'),
        );
    }

    protected function instagramUrl(?string $profile): ?string
    {
        $profile = trim((string) $profile);
        if ($profile === '') {
            return null;
        }

        if (preg_match('~^(?:https?://)?(?:www\.)?instagram\.com/([a-zA-Z0-9._]+)/*(?:\?.*)?$~i', $profile, $matches)) {
            return 'https://www.instagram.com/'.$matches[1].'/';
        }

        return preg_match('/^@?([a-zA-Z0-9._]+)$/', $profile, $matches)
            ? 'https://www.instagram.com/'.$matches[1].'/' : null;
    }

    /** Fit the existing gallery selection inside portrait/landscape slots without cropping. */
    protected function venueGallery(Collection $images): array
    {
        $photos = $images->map(function ($image): ?array {
            $path = Storage::disk('public')->path($image->image_path);
            $size = is_file($path) ? @getimagesize($path) : false;

            return $size ? ['src' => $this->fileToDataUri($path), 'width' => $size[0], 'height' => $size[1]] : null;
        })->filter()->values();

        $portrait = $photos->contains(fn (array $photo): bool => $photo['height'] > $photo['width']);
        $slots = match ($photos->count()) {
            1 => [[0, 0, 118, 168]],
            2 => $portrait ? [[0, 0, 56, 168], [62, 0, 56, 168]] : [[0, 0, 118, 80], [0, 88, 118, 80]],
            default => $portrait ? [[0, 0, 56, 100], [62, 0, 56, 100], [0, 107, 118, 61]] : [[0, 0, 118, 50], [0, 57, 118, 50], [0, 114, 118, 50]],
        };

        return $photos->map(function (array $photo, int $index) use ($slots): array {
            [$x, $y, $width, $height] = $slots[$index];
            $scale = min(($width - 3) / $photo['width'], ($height - 3) / $photo['height']);
            $imageWidth = round($photo['width'] * $scale, 3);
            $imageHeight = round($photo['height'] * $scale, 3);

            return [
                'src' => $photo['src'], 'width' => $imageWidth, 'height' => $imageHeight,
                'left' => round($x + ($width - $imageWidth - 3) / 2, 3),
                'top' => round($y + ($height - $imageHeight - 3) / 2, 3),
            ];
        })->all();
    }

    /** Paginate long conditions explicitly because the presentation uses fixed-size pages. */
    protected function venueConditions(?Supplier $supplier): array
    {
        $fields = [
            'loc_music_end_time' => 'Music end time',
            'loc_sound_limits' => 'Sound limits',
            'loc_music_rules' => 'DJ & live music conditions',
            'loc_music_notes' => 'Music notes',
            'loc_exclusive_caterers' => 'Exclusive caterers',
            'loc_external_catering_rules' => 'External catering rules',
            'loc_ceremony_rules' => 'Ceremony rules',
            'loc_fireworks_rules' => 'Fireworks conditions',
            'loc_fireworks_permits' => 'Fireworks permits',
            'loc_supplier_access' => 'Supplier access',
            'loc_protected_areas' => 'Protected areas',
            'loc_setup_limits' => 'Setup restrictions',
            'loc_setup_time_limits' => 'Setup time limits',
            'loc_other_limits' => 'Other restrictions',
        ];
        $pages = [];
        $page = [];
        $usedLines = 0;
        foreach ($fields as $field => $label) {
            $value = trim((string) $supplier?->{$field});
            if ($value === '') {
                continue;
            }
            if ($field === 'loc_music_end_time' && preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
                $value = substr($value, 0, 5);
            }
            $lines = [];
            foreach (preg_split('/\R/u', $value) as $line) {
                while (mb_strlen($line) > 100) {
                    $break = mb_strrpos(mb_substr($line, 0, 100), ' ');
                    $break = $break !== false && $break > 60 ? $break : 100;
                    $lines[] = mb_substr($line, 0, $break);
                    $line = ltrim(mb_substr($line, $break));
                }
                $lines[] = $line;
            }
            foreach (array_chunk($lines, 20) as $index => $chunk) {
                // Dompdf gives explicit line breaks more height than ordinary wrapped text.
                $cost = count($chunk) === 1 ? 4 : (int) ceil(count($chunk) * 1.35) + 3;
                if ($usedLines + $cost > 32 && $page !== []) {
                    $pages[] = $page;
                    $page = [];
                    $usedLines = 0;
                }
                $page[] = ['label' => $label.($index ? ' (continued)' : ''), 'text' => implode("\n", $chunk)];
                $usedLines += $cost;
            }
        }
        if ($page !== []) {
            $pages[] = $page;
        }

        return $pages;
    }
}
