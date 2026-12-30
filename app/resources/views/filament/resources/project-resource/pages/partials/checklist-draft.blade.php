<form class="{{ $checklistRowClass }} is-expanded" wire:submit="saveNewChecklistItem" wire:key="checklist-draft-{{ $newChecklistSection }}" style="margin-bottom: 1rem;">
    <span aria-hidden="true" style="width: 2rem;"></span>
    <div class="wm-checklist-main">
        <div class="wm-checklist-editor">
            <label class="wm-checklist-supplier-field">
                <span class="wm-checklist-supplier-label">{{ __('Task description') }}</span>
                <input type="text" class="wm-checklist-title-input" wire:model="newChecklistForm.title" required>
            </label>

            <label class="wm-checklist-supplier-field">
                <span class="wm-checklist-supplier-label">{{ __('Details') }}</span>
                <textarea class="wm-checklist-details-input" rows="3" wire:model="newChecklistForm.details"></textarea>
            </label>

            <label class="wm-checklist-fill-toggle">
                <input type="checkbox" wire:model="newChecklistForm.to_be_filled">
                <span>{{ __('Requires response') }}</span>
            </label>
            <label class="wm-checklist-fill-toggle">
                <input type="checkbox" wire:model="newChecklistForm.insert_into_recap">
                <span>{{ __('Insert into recap') }}</span>
            </label>

            <label class="wm-checklist-supplier-field">
                <span class="wm-checklist-supplier-label">{{ __('Supplier') }}</span>
                <select class="wm-checklist-supplier-select" wire:model="newChecklistForm.supplier_id">
                    <option value="">{{ __('No supplier') }}</option>
                    @foreach ($supplierOptions as $supplierId => $supplierName)
                        <option value="{{ $supplierId }}">{{ $supplierName }}</option>
                    @endforeach
                </select>
            </label>

            <div class="wm-checklist-schedule" x-data="{ mode: $wire.entangle('newChecklistForm.due_date_mode') }">
                <label class="wm-checklist-supplier-field">
                    <span class="wm-checklist-supplier-label">{{ __('Due date') }}</span>
                    <select class="wm-checklist-schedule-select" x-model="mode">
                        <option value="exact">Exact date (optional)</option>
                        <option value="relative">{{ __('Relative to the wedding') }}</option>
                    </select>
                </label>
                <div class="wm-checklist-schedule-date" x-show="mode === 'exact'" x-cloak>
                    <input type="date" class="wm-checklist-schedule-input" aria-label="{{ __('Exact due date') }}" wire:model="newChecklistForm.exact_due_date">
                </div>
                <div class="wm-checklist-schedule-grid" x-show="mode === 'relative'" x-cloak>
                    <input type="number" min="1" class="wm-checklist-schedule-input" aria-label="{{ __('Duration') }}" wire:model="newChecklistForm.anticipation_value">
                    <select class="wm-checklist-schedule-select" aria-label="{{ __('Duration unit') }}" wire:model="newChecklistForm.anticipation_unit">
                        <option value="days">{{ __('Days') }}</option>
                        <option value="weeks">{{ __('Weeks') }}</option>
                        <option value="months">{{ __('Months') }}</option>
                    </select>
                    <select class="wm-checklist-schedule-select wm-checklist-schedule-direction" aria-label="{{ __('Before or after the wedding') }}" wire:model="newChecklistForm.anticipation_direction">
                        <option value="before">{{ __('Before the wedding') }}</option>
                        <option value="after">{{ __('After the event ends') }}</option>
                    </select>
                </div>
            </div>

            @foreach ($errors->get('newChecklistForm.*') as $messages)
                @foreach ($messages as $message)
                    <p class="text-sm text-danger-600" role="alert">{{ $message }}</p>
                @endforeach
            @endforeach
        </div>
    </div>

    <div class="wm-checklist-side">
        <div class="wm-checklist-actions">
            <button type="submit" class="wm-checklist-action is-save" aria-label="{{ __('Save new task') }}" title="{{ __('Save new task') }}"
                wire:loading.attr="disabled" wire:target="saveNewChecklistItem">
                <x-heroicon-o-check width="16" height="16" />
            </button>
            <button type="button" class="wm-checklist-action is-delete" aria-label="{{ __('Discard draft') }}" title="{{ __('Discard draft') }}"
                wire:click="cancelNewChecklistItem" wire:loading.attr="disabled" wire:target="saveNewChecklistItem">
                <x-heroicon-o-trash />
            </button>
        </div>
    </div>
</form>
