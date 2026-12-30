<?php

namespace App\Notifications;

use App\Models\Project;
use App\Support\OrganizationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerCredentialsNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Project $project,
        protected string $email,
        protected string $password,
    ) {
        $this->locale($project->materialLanguage()->value);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->project->materialLanguage()->run(fn () => OrganizationMail::message($this->project->organization_id)
            ->subject(__('Your portal access is ready!'))
            ->greeting(__('Hello :name', ['name' => $notifiable->name ?? '']))
            ->line(__('Your customized portal for the wedding planning is all set and waiting!'))
            ->line(__('Here are your login details:'))
            ->line(__('Email: :email', ['email' => $this->email]))
            ->line(__('Password: :password', ['password' => $this->password]))
            ->action(__('Open Portal Link'), url('/admin'))
            ->line(__('For security reasons, we kindly ask you to change your password immediately after your first login.'))
            ->line(__('Enjoy!')));
    }
}
