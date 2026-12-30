<?php

namespace App\Filament\Resources\OrganizationResource\Pages;

use App\Filament\Resources\OrganizationResource;
use App\Models\Organization;
use App\Support\CompanyProfile;
use App\Support\OrganizationDefaults;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

class EditOrganization extends EditRecord
{
    protected static string $resource = OrganizationResource::class;

    private const PROFILE_FIELDS = ['legal_name', 'representative', 'vat_number', 'email', 'phone', 'whatsapp', 'address'];

    #[Locked]
    public array $restoreResources = [];

    #[Locked]
    public ?array $restorePreview = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('restoreWorkspaceDefaults')
                ->label(__('Restore workspace defaults'))
                ->icon('heroicon-o-arrow-path')
                ->authorize('update')
                ->visible(fn (): bool => ! $this->getRecord()->isTemplate())
                ->modalDescription(__('Choose the resources to restore from Template.'))
                ->modalSubmitActionLabel(__('Continue'))
                ->schema([
                    CheckboxList::make('resources')
                        ->label(__('Resources to restore'))
                        ->options(array_map('__', OrganizationDefaults::RESOURCES))
                        ->descriptions(['strategic_infos' => 'Uses the company’s current categories. Select Categories to restore missing categories as well.'])
                        ->required()
                        ->minItems(1),
                ])
                ->action(function (array $data, OrganizationDefaults $defaults): void {
                    $this->restoreResources = $data['resources'];
                    $this->restorePreview = $defaults->previewReplacement($this->getRecord(), $this->restoreResources);

                    $this->replaceMountedAction('confirmRestoreWorkspaceDefaults');
                }),
        ];
    }

    public function confirmRestoreWorkspaceDefaultsAction(): Action
    {
        return Action::make('confirmRestoreWorkspaceDefaults')
            ->label(__('Confirm workspace reset'))
            ->color('danger')
            ->authorize('update')
            ->visible(fn (): bool => $this->restorePreview !== null && ! $this->getRecord()->isTemplate())
            ->requiresConfirmation()
            ->modalDescription(fn (): string => $this->restoreConfirmationMessage())
            ->modalSubmitActionLabel(__('Restore defaults'))
            ->action(function (Action $action, OrganizationDefaults $defaults): void {
                if (! $defaults->replace($this->getRecord(), $this->restoreResources, $this->restorePreview['fingerprint'])) {
                    $this->restorePreview = $defaults->previewReplacement($this->getRecord(), $this->restoreResources);
                    Notification::make()->title(__('Workspace changed'))->body(__('Review the updated counts before confirming.'))->warning()->send();
                    $action->halt();
                }

                $this->restoreResources = [];
                $this->restorePreview = null;

                Notification::make()->title(__('Workspace defaults restored'))->success()->send();
            });
    }

    private function restoreConfirmationMessage(): string
    {
        $count = $this->restorePreview['total'];
        $linked = $this->restorePreview['linked'];
        $message = $count === 0
            ? __('The selected resources will be restored from Template without deleting any existing resources.')
            : trans_choice(':count existing resource will be deleted and replaced with defaults from Template.|:count existing resources will be deleted and replaced with defaults from Template.', $count);

        if ($linked > 0) {
            $message .= ' '.trans_choice(':count linked resource will keep its existing ID to preserve references.|:count linked resources will keep their existing IDs to preserve references.', $linked);
        }

        return $message.' '.__('This operation cannot be undone.');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Organization $organization */
        $organization = $this->getRecord();
        $data['profile'] = Arr::only((new CompanyProfile($organization))->settings(), self::PROFILE_FIELDS);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Organization $record */
        (new CompanyProfile($record))->save([
            ...Arr::only($data['profile'] ?? [], self::PROFILE_FIELDS),
            'display_name' => $data['name'],
            'website' => $data['website'] ?? null,
        ]);

        return $record;
    }
}
