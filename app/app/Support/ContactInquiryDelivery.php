<?php

namespace App\Support;

use App\Filament\Resources\ContactInquiryResource;
use App\Models\ContactInquiry;
use App\Notifications\ContactInquiryReceived;
use App\Notifications\TrialAccountInvitation;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ContactInquiryDelivery
{
    public function notifyTeam(ContactInquiry $inquiry): bool
    {
        return $this->deliver($inquiry, 'notified_at', function (ContactInquiry $inquiry): void {
            $reviewUrl = ContactInquiryResource::getUrl('view', ['record' => $inquiry], panel: 'admin');
            Notification::route('mail', 'info@aurily.app')->notifyNow(new ContactInquiryReceived($inquiry, $reviewUrl));
        });
    }

    public function inviteAdmin(ContactInquiry $inquiry): bool
    {
        return $this->deliver($inquiry, 'invited_at', function (ContactInquiry $inquiry): void {
            $user = $inquiry->trialAdmin()->firstOrFail();
            $panel = Filament::getPanel('admin');
            $token = Password::broker($panel->getAuthPasswordBroker())->createToken($user);
            $url = $panel->getResetPasswordUrl($token, $user);

            $user->notifyNow(new TrialAccountInvitation($url));
        });
    }

    private function deliver(ContactInquiry $inquiry, string $sentField, callable $send): bool
    {
        try {
            return DB::transaction(function () use ($inquiry, $sentField, $send): bool {
                $stored = ContactInquiry::query()->lockForUpdate()->find($inquiry->getKey());
                if (! $stored || $stored->{$sentField} !== null) {
                    return true;
                }

                $send($stored);
                $stored->forceFill([$sentField => now()])->save();

                return true;
            });
        } catch (TransportExceptionInterface $exception) {
            Log::warning('Contact inquiry mail pending', ['inquiry' => $inquiry->getKey(), 'delivery' => $sentField, 'error_type' => $exception::class]);

            return false;
        }
    }
}
