<?php

namespace App\Filament\Resources;

use App\Filament\RelationManagers\SupplierDocumentsRelationManager;
use App\Filament\RelationManagers\SupplierImagesRelationManager;
use App\Models\Category;
use App\Models\PaymentMode;
use App\Models\Supplier;
use Filament\Actions\Action;
use Filament\Forms\Components;
use Filament\Schemas\Components\Section;

class SupplierResourceSupport
{
    public static function assetRelations(): array
    {
        return [
            SupplierImagesRelationManager::class,
            SupplierDocumentsRelationManager::class,
        ];
    }

    public static function baseSections(bool $excludeLocationCategory = true): array
    {
        return [
            ...static::mainAndAddressSections($excludeLocationCategory),

            static::billingSection(),

            Section::make(__('Default commissions'))
                ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                ->columns(3)
                ->schema([
                    Components\Toggle::make('default_commission_enabled')
                        ->label(__('Default commission enabled'))
                        ->live(),
                    Components\TextInput::make('default_commission_percentage')
                        ->label(__('Default commission percentage'))
                        ->numeric()
                        ->step('0.01')
                        ->minValue(0)
                        ->maxValue(100)
                        ->suffix('%')
                        ->visible(fn (callable $get): bool => (bool) $get('default_commission_enabled')),
                ]),

            Section::make(__('Notes'))
                ->schema([
                    Components\Textarea::make('internal_notes')
                        ->label(__('Internal notes'))
                        ->rows(6),
                ]),
        ];
    }

    public static function billingSection(): Section
    {
        return Section::make(__('Billing'))
            ->columns(3)
            ->schema([
                Components\TextInput::make('company_name')
                    ->label(__('Company name (billing)'))
                    ->helperText(__('Legal company name, if different from the supplier denomination.'))
                    ->maxLength(255)
                    ->columnSpanFull(),
                Components\TextInput::make('vat_number')
                    ->label(__('VAT number'))
                    ->maxLength(50),
                Components\TextInput::make('tax_code')
                    ->label(__('Tax code'))
                    ->maxLength(50),
                Components\TextInput::make('sdi_code')
                    ->label('SDI')
                    ->maxLength(50),
                Components\Select::make('accepted_payment_mode_ids')
                    ->label(__('Accepted payment modes'))
                    ->options(fn (): array => PaymentMode::query()
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->multiple()
                    ->preload()
                    ->helperText(__('Leave empty if every payment mode is accepted.'))
                    ->formatStateUsing(fn ($state): array => collect(is_array($state) ? $state : explode(',', (string) $state))
                        ->map(fn (string $id): int => (int) trim($id))
                        ->filter()
                        ->values()
                        ->all())
                    ->dehydrateStateUsing(fn ($state): ?string => collect($state ?? [])
                        ->filter()
                        ->map(fn ($id): int => (int) $id)
                        ->implode(',') ?: null)
                    ->columnSpanFull(),
            ]);
    }

    public static function mainAndAddressSections(bool $excludeLocationCategory = true, bool $includeCategoryField = true): array
    {
        $mainInformationFields = [
            Components\TextInput::make('name')
                ->label(__('Denomination'))
                ->required()
                ->maxLength(255),
        ];

        if ($includeCategoryField) {
            $mainInformationFields[] = Components\Select::make('category_id')
                ->label(__('Main category'))
                ->options(fn (): array => Category::query()
                    ->when(
                        $excludeLocationCategory,
                        fn ($query) => $query->where('id', '!=', Supplier::locationCategoryId())
                    )
                    ->pluck('label', 'id')
                    ->all())
                ->searchable()
                ->preload();

            $mainInformationFields[] = Components\Select::make('other_category_ids')
                ->label(__('Other categories'))
                ->options(fn (callable $get): array => Category::query()
                    ->when(
                        $excludeLocationCategory,
                        fn ($query) => $query->where('id', '!=', Supplier::locationCategoryId())
                    )
                    ->when(
                        filled($get('category_id')),
                        fn ($query) => $query->where('id', '!=', (int) $get('category_id'))
                    )
                    ->pluck('label', 'id')
                    ->all())
                ->multiple()
                ->searchable()
                ->preload();
        }

        $mainInformationFields = [
            ...$mainInformationFields,
            Components\TextInput::make('service_area')
                ->label(__('Service area'))
                ->maxLength(255),
            Components\TextInput::make('location')
                ->label(__('Location'))
                ->maxLength(255),
            Components\TextInput::make('website')
                ->label(__('Website'))
                ->url()
                ->rules(['url:http,https'])
                ->placeholder('https://www.example.com')
                ->maxLength(255),
            Components\TextInput::make('price_range')
                ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                ->label(__('Price range'))
                ->maxLength(255),
            Components\Select::make('lang_comunication')
                ->label(__('Communication language'))
                ->options([
                    'it' => 'Italian',
                    'en' => 'English',
                ])
                ->default('it')
                ->required(),
            Components\TextInput::make('style_description')
                ->label(__('Description / style'))
                ->maxLength(255)
                ->columnSpan(2),
        ];

        return [
            Section::make(__('Main information'))
                ->columns(3)
                ->schema($mainInformationFields),

            Section::make(__('Contacts'))
                ->schema([
                    Section::make(__('Contact 1 (default)'))
                        ->description(__('Main contact for supplier communications.'))
                        ->columns(3)
                        ->schema([
                            Components\TextInput::make('contact_person')
                                ->label(__('Contact person'))
                                ->maxLength(255),
                            Components\TextInput::make('phone')
                                ->label(__('Phone / mobile'))
                                ->tel()
                                ->maxLength(50),
                            Components\TextInput::make('email')
                                ->label(__('Email'))
                                ->email()
                                ->maxLength(255),
                        ]),
                    Components\Repeater::make('additional_contacts')
                        ->label(__('Additional contacts'))
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->columns(3)
                        ->schema([
                            Components\TextInput::make('name')
                                ->label(__('Contact person'))
                                ->required()
                                ->maxLength(255),
                            Components\TextInput::make('phone')
                                ->label(__('Phone / mobile'))
                                ->tel()
                                ->maxLength(50),
                            Components\TextInput::make('email')
                                ->label(__('Email'))
                                ->email()
                                ->maxLength(255),
                        ])
                        ->itemLabel(fn (string $key, Components\Repeater $component): string => 'Contact ' . (
                            array_search($key, array_map('strval', array_keys($component->getRawState() ?? [])), true) + 2
                        ))
                        ->addActionLabel('Add contact')
                        ->addAction(fn (Action $action): Action => $action->icon('heroicon-o-plus')),
                ]),

            Section::make('Social')
                ->columns(2)
                ->schema([
                    Components\TextInput::make('instagram_profile')
                        ->label(__('Instagram profile'))
                        ->maxLength(255),
                    Components\TextInput::make('instagram_hashtag')
                        ->label(__('Instagram hashtag'))
                        ->maxLength(255),
                ]),

            Section::make(__('Address'))
                ->columns(3)
                ->schema([
                    Components\TextInput::make('address_line_1')
                        ->label(__('Address line 1'))
                        ->maxLength(255)
                        ->columnSpan(2),
                    Components\TextInput::make('address_line_2')
                        ->label(__('Address line 2'))
                        ->maxLength(255),
                    Components\TextInput::make('postal_code')
                        ->label(__('Postal code'))
                        ->maxLength(20),
                    Components\TextInput::make('city')
                        ->label(__('City'))
                        ->maxLength(100),
                    Components\TextInput::make('province')
                        ->label(__('Province'))
                        ->maxLength(100),
                    Components\TextInput::make('region')
                        ->label(__('Region'))
                        ->maxLength(100),
                    Components\TextInput::make('country')
                        ->label(__('Country'))
                        ->maxLength(100),
                ]),
        ];
    }
}
