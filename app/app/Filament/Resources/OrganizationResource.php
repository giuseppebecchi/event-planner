<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrganizationResource\Pages;
use App\Filament\Resources\OrganizationResource\RelationManagers\SubscriptionsRelationManager;
use App\Models\Organization;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class OrganizationResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Organization::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Admin Area';

    protected static ?string $navigationLabel = 'Companies';

    protected static ?string $modelLabel = 'Company';

    protected static ?string $pluralModelLabel = 'Companies';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Company'))
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label(__('Brand name'))->required()->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set, string $operation): void {
                            if ($operation === 'create' && blank($get('slug'))) {
                                $set('slug', Str::slug($state ?? ''));
                            }
                        }),
                    TextInput::make('slug')->required()->maxLength(255)
                        ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->unique(ignoreRecord: true)
                        ->disabledOn('edit'),
                    TextInput::make('website')->url()->rules(['starts_with:https://,http://'])->maxLength(255),
                ]),
            Section::make(__('Company details'))
                ->visibleOn('edit')
                ->columns(2)
                ->schema([
                    TextInput::make('profile.legal_name')->label(__('Legal name'))->maxLength(255),
                    TextInput::make('profile.representative')->label(__('Representative'))->maxLength(255),
                    TextInput::make('profile.vat_number')->label(__('VAT number'))->maxLength(60),
                    TextInput::make('profile.email')->label(__('Email'))->email()->maxLength(255),
                    TextInput::make('profile.phone')->label(__('Phone'))->tel()->maxLength(60),
                    TextInput::make('profile.whatsapp')->label('WhatsApp')->tel()->maxLength(60),
                    Textarea::make('profile.address')->label(__('Address'))->rows(2)->maxLength(500)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('activeSubscription.plan'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Brand name'))->searchable()->sortable(),
                TextColumn::make('slug')->searchable(),
                TextColumn::make('website')->placeholder('—'),
                TextColumn::make('subscription_status')
                    ->label(__('Subscription'))
                    ->state(fn (Organization $record): string => match (true) {
                        $record->activeSubscription?->isTrial() => 'Trial',
                        $record->activeSubscription !== null => 'Active',
                        default => 'No active subscription',
                    })
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __($state))
                    ->color(fn (string $state): string => match ($state) {
                        'Active' => 'success',
                        'Trial' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('activeSubscription.plan.name')->label(__('Plan'))->placeholder('—'),
                TextColumn::make('activeSubscription.ends_on')->label(__('Active until'))->date('d/m/Y')->placeholder('—'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrganizations::route('/'),
            'create' => Pages\CreateOrganization::route('/create'),
            'edit' => Pages\EditOrganization::route('/{record}/edit'),
        ];
    }

    public static function getRelations(): array
    {
        return [SubscriptionsRelationManager::class];
    }
}
