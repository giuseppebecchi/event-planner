<?php

namespace App\Notifications;

use App\Models\ContactInquiry;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContactInquiryReceived extends Notification
{
    public function __construct(public readonly ContactInquiry $inquiry, public readonly string $reviewUrl) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $purpose = __(ContactInquiry::PURPOSES[$this->inquiry->purpose], locale: 'it');

        return (new MailMessage)
            ->subject('Aurily · '.$purpose)
            ->replyTo($this->inquiry->email, $this->inquiry->contact_name)
            ->view('mail.contact-inquiry', ['inquiry' => $this->inquiry, 'purpose' => $purpose, 'reviewUrl' => $this->reviewUrl]);
    }
}
