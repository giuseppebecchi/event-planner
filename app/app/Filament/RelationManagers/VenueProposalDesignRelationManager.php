<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\LocationResource;
use App\Http\Controllers\ProjectBudgetProposalPdfController;
use App\Services\VenueProposalDesign;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VenueProposalDesignRelationManager extends RelationManager
{
    protected static string $relationship = 'images';

    protected static ?string $title = 'Proposal Design';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-squares-2x2';

    protected string $view = 'filament.relation-managers.venue-proposal-design';

    public string $layout = 'three_landscape';

    public array $photoIds = [null, null, null, null];

    public array $fitModes = ['cover', 'cover', 'cover', 'cover'];

    public ?int $backgroundId = null;

    public ?string $lastSavedAt = null;

    public function mount(): void
    {
        parent::mount();
        $this->loadDesign();
    }

    public function loadDesign(): void
    {
        $this->authorizeDesign();
        $this->ownerRecord->refresh()->load('images');
        $state = app(VenueProposalDesign::class)->initialState($this->ownerRecord);
        $this->layout = $state['layout'];
        $this->photoIds = $state['photo_ids'];
        $this->fitModes = $state['fit_modes'];
        $this->backgroundId = $state['background_id'];
        $this->resetValidation();
    }

    public function assignPhoto(int $slot, ?int $imageId): void
    {
        $this->authorizeDesign();
        abort_unless(isset(app(VenueProposalDesign::class)->slots($this->layout)[$slot]), 422);
        if ($imageId !== null) {
            abort_unless($this->ownerRecord->images()->whereKey($imageId)->exists(), 422);
        }
        $previous = $this->photoIds[$slot] ?? null;
        if ($imageId !== null) {
            foreach ($this->photoIds as $index => $id) {
                if ($index !== $slot && (int) $id === $imageId) {
                    $this->photoIds[$index] = $previous;
                }
            }
        }
        $this->photoIds[$slot] = $imageId;
        $this->saveDesign();
    }

    public function updatedLayout(): void
    {
        $this->saveDesign();
    }

    public function setFitMode(int $slot, string $mode): void
    {
        $this->authorizeDesign();
        abort_unless(isset(app(VenueProposalDesign::class)->slots($this->layout)[$slot]) && in_array($mode, ['fit', 'cover'], true), 422);
        $this->fitModes[$slot] = $mode;
        $this->saveDesign();
    }

    public function setBackground(?int $imageId): void
    {
        $this->authorizeDesign();
        if ($imageId !== null) {
            abort_unless($this->ownerRecord->images()->whereKey($imageId)->exists(), 422);
        }
        $this->backgroundId = $imageId;
        $this->saveDesign();
    }

    public function saveDesign(): void
    {
        $this->authorizeDesign();
        $this->validate([
            'layout' => ['required', Rule::in(array_keys(VenueProposalDesign::LAYOUTS))],
            'photoIds' => ['array', 'max:4'],
            'photoIds.*' => ['nullable', 'integer', Rule::exists('supplier_images', 'id')->where('supplier_id', $this->ownerRecord->id)],
            'fitModes' => ['required', 'array', 'size:4'],
            'fitModes.*' => ['required', Rule::in(['fit', 'cover'])],
            'backgroundId' => ['nullable', 'integer', Rule::exists('supplier_images', 'id')->where('supplier_id', $this->ownerRecord->id)],
        ]);
        $ids = array_slice(array_pad(array_values($this->photoIds), 4, null), 0, 4);
        $filled = array_filter($ids, fn ($id) => $id !== null);
        if (count($filled) !== count(array_unique($filled))) {
            throw ValidationException::withMessages(['photoIds' => 'Each photo can be assigned to only one frame.']);
        }
        $this->ownerRecord->update(['loc_proposal_design' => [
            'version' => 2, 'layout' => $this->layout,
            'photo_ids' => array_map(fn ($id) => $id === null ? null : (int) $id, $ids),
            'fit_modes' => array_values($this->fitModes), 'background_id' => $this->backgroundId,
        ]]);
        $this->lastSavedAt = now()->format('H:i:s');
        $this->dispatch('venue-design-saved');
    }

    protected function authorizeDesign(): void
    {
        abort_unless(auth()->check() && LocationResource::canViewAny() && LocationResource::canEdit($this->ownerRecord), 403);
    }

    protected function getViewData(): array
    {
        $this->authorizeDesign();
        $supplier = clone $this->ownerRecord;
        $supplier->load('images');
        $supplier->loc_proposal_design = ['layout' => $this->layout, 'photo_ids' => $this->photoIds,
            'fit_modes' => $this->fitModes, 'background_id' => $this->backgroundId];

        return [
            'layouts' => VenueProposalDesign::LAYOUTS,
            'photoSlots' => app(VenueProposalDesign::class)->slots($this->layout),
            'photos' => $supplier->images,
            'previewHtml' => app(ProjectBudgetProposalPdfController::class)->previewHtml($supplier),
        ];
    }
}
