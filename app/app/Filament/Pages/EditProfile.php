<?php

namespace App\Filament\Pages;

use App\Support\Language;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;

class EditProfile extends BaseEditProfile
{
    protected Width | string | null $maxWidth = Width::ThreeExtraLarge;

    public function form(Schema $schema): Schema
    {
        parent::form($schema);

        return $schema->components([
            ...$schema->getComponents(),
            Select::make('interface_locale')
                ->label(__('Interface language'))
                ->options(Language::options())
                ->default(Language::English->value)
                ->required(),
        ]);
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getUrl();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return parent::defaultForm($schema)
            ->inlineLabel(false);
    }

    public function getFormContentComponent(): Component
    {
        /** @var Form $form */
        $form = parent::getFormContentComponent();

        return $form->extraAttributes([
            'style' => 'width: 100%; max-width: 56rem; margin-inline: auto;',
        ], merge: true);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->readOnly()
            ->dehydrated(false);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->label(__('New password'))
            ->required(fn (Get $get): bool => filled($get('passwordConfirmation')) || filled($get('currentPassword')));
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return parent::getPasswordConfirmationFormComponent()
            ->label(__('Confirm new password'))
            ->visible()
            ->required(fn (Get $get): bool => filled($get('password')));
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        return parent::getCurrentPasswordFormComponent()
            ->label(__('Current password'))
            ->visible()
            ->required(fn (Get $get): bool => filled($get('password')));
    }
}
