<?php

namespace App\Filament\Resources\ContactInquiryResource\Pages;

use App\Filament\Resources\ContactInquiryResource;
use App\Models\OrganizationSubscription;
use App\Support\ApproveTrialInquiry;
use App\Support\ContactInquiryDelivery;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewContactInquiry extends ViewRecord
{
    protected static string $resource = ContactInquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approveTrial')->label(__('Approve and activate trial'))
                ->icon('heroicon-o-check')->authorize('approveTrial')
                ->visible(fn (): bool => $this->getRecord()->isTrial() && $this->getRecord()->approved_at === null)
                ->modalDescription(__('Confirmation creates the company and its Admin account, starts the trial for one project and sends a password setup link.'))
                ->modalSubmitActionLabel(__('Confirm activation'))
                ->schema([
                    TextInput::make('trial_days')->label(__('Trial duration (days)'))
                        ->integer()->minValue(1)->maxValue(365)->required()->default(OrganizationSubscription::DEFAULT_TRIAL_DAYS),
                ])
                ->action(function (array $data, ApproveTrialInquiry $approval, ContactInquiryDelivery $delivery): void {
                    try {
                        $inquiry = $approval->approve($this->getRecord(), auth()->user(), (int) $data['trial_days']);
                    } catch (ValidationException $exception) {
                        $statePath = $this->getMountedActionSchema()->getStatePath();

                        throw ValidationException::withMessages([$statePath.'.trial_days' => $exception->errors()['trial_days']]);
                    }

                    $sent = $delivery->inviteAdmin($inquiry);
                    $this->record = $inquiry->fresh();
                    Notification::make()->title($sent ? __('Trial activated and invitation sent') : __('Trial activated. Invitation pending delivery.'))
                        ->status($sent ? 'success' : 'warning')->send();
                }),
        ];
    }
}
