<?php

namespace App\Filament\Auth;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;

class ResetPassword extends \Filament\Auth\Pages\PasswordReset\ResetPassword
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('Email address'))
            ->disabled()
            ->autofocus();
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->label(__('New password'));
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return parent::getPasswordConfirmationFormComponent()
            ->label(__('Confirm new password'));
    }

    public function getResetPasswordFormAction(): Action
    {
        return parent::getResetPasswordFormAction()
            ->label(__('Reset password'));
    }

    public function getTitle(): string | Htmlable
    {
        return __('Reset your password');
    }

    public function getHeading(): string | Htmlable | null
    {
        return __('Reset your password');
    }

    public function getSubheading(): string | Htmlable | null
    {
        return __('Choose a new password for your account.');
    }
}
