<?php

use App\Models\ContactInquiry;
use App\Models\OrganizationSubscription;
use App\Support\ContactInquiryDelivery;
use App\Support\SubscriptionActivationDelivery;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();*/

Schedule::command('payments:send-reminders')
    ->dailyAt('09:00')
    ->withoutOverlapping();

Schedule::command('payments:send-confirmations')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('leads:send-follow-ups')
    ->dailyAt('09:15')
    ->withoutOverlapping();

Schedule::command('rsvp:send-scheduled-invitations')
    ->everyMinute()
    ->withoutOverlapping();

Artisan::command('aurily:retry-contact-mail', function (ContactInquiryDelivery $delivery): void {
    ContactInquiry::whereNull('notified_at')->oldest()->limit(50)->get()
        ->each(function (ContactInquiry $inquiry) use ($delivery): void {
            $delivery->notifyTeam($inquiry);
        });
    ContactInquiry::whereNotNull('trial_admin_id')->whereNotNull('approved_at')->whereNull('invited_at')
        ->orderBy('approved_at')->limit(50)->get()
        ->each(function (ContactInquiry $inquiry) use ($delivery): void {
            $delivery->inviteAdmin($inquiry);
        });
})->purpose('Retry pending Aurily contact emails and trial invitations');

Schedule::command('aurily:retry-contact-mail')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('aurily:send-subscription-activations', function (SubscriptionActivationDelivery $delivery): void {
    OrganizationSubscription::query()->awaitingActivationEmail()->eachById([$delivery, 'notify']);
})->purpose('Send activation emails for subscriptions that have started');

Schedule::command('aurily:send-subscription-activations')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [ContactInquiry::class]])->daily()->withoutOverlapping();

if (config('backup.schedule_enabled')) {
    Schedule::command('backup:run')->dailyAt('02:15')->timezone('Europe/Rome')->withoutOverlapping(180);
    Schedule::command('backup:clean')->dailyAt('03:15')->timezone('Europe/Rome')->withoutOverlapping(180);
    Schedule::command('backup:monitor')->dailyAt('08:30')->timezone('Europe/Rome')->withoutOverlapping();
}
