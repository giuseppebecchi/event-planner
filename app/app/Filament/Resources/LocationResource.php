<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LocationResource\Pages;
use App\Models\Category;
use App\Models\PaymentMode;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class LocationResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?string $navigationLabel = 'Venues';

    protected static ?string $pluralModelLabel = 'Venues';

    protected static ?string $modelLabel = 'Venue';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Directory';

    protected static ?int $navigationSort = 84;

    public static function canViewAny(): bool
    {
        return ! auth()->user()?->isCustomer() && (auth()->user()?->canAccessNavigationModule('suppliers') ?? true);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ])
            ->where('category_id', Supplier::locationCategoryId());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make('Venue tabs')
                    ->contained(false)
                    ->columnSpanFull()
                    ->tabs([
                    Tab::make(__('Overview'))
                        ->icon('heroicon-o-building-office')
                        ->schema([
                            Section::make(__('Main information'))
                                ->columns(3)
                                ->schema([
                                    Components\Select::make('category_id')
                                        ->label(__('Main category'))
                                        ->options(fn (): array => Category::query()
                                            ->where('id', Supplier::locationCategoryId())
                                            ->pluck('label', 'id')
                                            ->all())
                                        ->default(Supplier::locationCategoryId())
                                        ->disabled()
                                        ->dehydrated(),
                                    Components\Select::make('other_category_ids')
                                        ->label(__('Other categories'))
                                        ->options(fn (): array => Category::query()
                                        ->where('id', '!=', Supplier::locationCategoryId())
                                            ->pluck('label', 'id')
                                            ->all())
                                        ->multiple()
                                        ->searchable()
                                        ->preload(),
                                    Components\TextInput::make('name')
                                        ->label(__('Venue name'))
                                        ->required()
                                        ->maxLength(255),
                                    Components\TextInput::make('loc_locality')
                                        ->label(__('Locality'))
                                        ->maxLength(255),
                                    Components\Select::make('loc_structure_type')
                                        ->label(__('Structure type'))
                                        ->options(Supplier::LOCATION_STRUCTURE_TYPES)
                                        ->searchable(),
                                    Components\Select::make('loc_style')
                                        ->label(__('Venue style'))
                                        ->options(Supplier::LOCATION_STYLE_TYPES)
                                        ->searchable(),
                                    Components\TextInput::make('loc_website')
                                        ->label(__('Official website'))
                                        ->url()
                                        ->maxLength(255),
                                    Components\TextInput::make('contact_person')
                                        ->label(__('Event contact'))
                                        ->maxLength(255),
                                    Components\TextInput::make('email')
                                        ->label(__('Email'))
                                        ->email()
                                        ->maxLength(255),
                                    Components\TextInput::make('phone')
                                        ->label(__('Phone'))
                                        ->tel()
                                        ->maxLength(50),
                                    Components\Textarea::make('loc_overview')
                                        ->label(__('General description'))
                                        ->rows(5)
                                        ->columnSpanFull(),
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
                        ]),
                    Tab::make(__('Address'))
                        ->icon('heroicon-o-map-pin')
                        ->schema([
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
                                    Components\Select::make('loc_geo_area')
                                        ->label(__('Geographic area'))
                                        ->options([
                                            'Toscana' => 'Toscana',
                                            'Lago di Como' => 'Lago di Como',
                                            'Umbria' => 'Umbria',
                                        ])
                                        ->searchable(),
                                    Components\TextInput::make('loc_latitude')
                                        ->label(__('Latitude'))
                                        ->numeric()
                                        ->step('0.0000001'),
                                    Components\TextInput::make('loc_longitude')
                                        ->label(__('Longitude'))
                                        ->numeric()
                                        ->step('0.0000001'),
                                    Components\TextInput::make('loc_airport_distance_km')
                                        ->label(__('Nearest airport distance (km)'))
                                        ->numeric()
                                        ->step('0.01'),
                                ]),
                        ]),
                    Tab::make(__('Capacity'))
                        ->icon('heroicon-o-user-group')
                        ->schema([
                            Section::make(__('Capacity and spaces'))
                                ->columns(4)
                                ->schema([
                                    Components\TextInput::make('loc_guest_max')
                                        ->label(__('Max guests'))
                                        ->numeric()
                                        ->minValue(0),
                                    Components\TextInput::make('loc_guest_indoor_max')
                                        ->label(__('Indoor max guests'))
                                        ->numeric()
                                        ->minValue(0),
                                    Components\TextInput::make('loc_guest_outdoor_max')
                                        ->label(__('Outdoor max guests'))
                                        ->numeric()
                                        ->minValue(0),
                                    Components\TextInput::make('loc_guest_min')
                                        ->label(__('Min guests'))
                                        ->numeric()
                                        ->minValue(0),
                                    Components\Toggle::make('loc_has_garden')
                                        ->label(__('Garden / outdoor spaces')),
                                    Components\Toggle::make('loc_has_indoor_hall')
                                        ->label(__('Indoor hall / rain plan')),
                                    Components\Toggle::make('loc_has_ceremony_space')
                                        ->label(__('Dedicated ceremony spaces')),
                                    Components\Textarea::make('loc_event_spaces')
                                        ->label(__('Event and reception spaces'))
                                        ->rows(4)
                                        ->columnSpan(2),
                                    Components\Textarea::make('loc_other_event_areas')
                                        ->label(__('Other event areas'))
                                        ->rows(4)
                                        ->columnSpan(2),
                                ]),
                        ]),
                    Tab::make(__('Hospitality'))
                        ->icon('heroicon-o-home')
                        ->schema([
                            Section::make(__('Rooms and accommodation'))
                                ->columns(4)
                                ->schema([
                                    Components\Toggle::make('loc_has_rooms')
                                        ->label(__('Rooms available')),
                                    Components\TextInput::make('loc_room_count')
                                        ->label(__('Room count'))
                                        ->numeric()
                                        ->minValue(0),
                                    Components\TextInput::make('loc_stay_guest_max')
                                        ->label(__('Max overnight guests'))
                                        ->numeric()
                                        ->minValue(0),
                                    Components\Toggle::make('loc_exclusive_use')
                                        ->label(__('Exclusive use available')),
                                    Components\TextInput::make('loc_min_nights')
                                        ->label(__('Minimum nights'))
                                        ->numeric()
                                        ->minValue(0),
                                    Components\Textarea::make('loc_room_setup')
                                        ->label(__('Room setup'))
                                        ->rows(4)
                                        ->columnSpan(2),
                                    Components\Textarea::make('loc_stay_notes')
                                        ->label(__('Stay notes'))
                                        ->rows(4)
                                        ->columnSpan(2),
                                ]),
                        ]),
                    Tab::make('Catering')
                        ->icon('heroicon-o-cake')
                        ->schema([
                            Section::make('Catering')
                                ->columns(3)
                                ->schema([
                                    Components\Select::make('loc_catering_type')
                                        ->label(__('Catering type'))
                                        ->options(Supplier::LOCATION_CATERING_TYPES)
                                        ->searchable(),
                                    Components\Toggle::make('loc_has_inhouse_catering')
                                        ->label(__('In-house catering')),
                                    Components\Toggle::make('loc_allows_external_catering')
                                        ->label(__('External catering allowed')),
                                    Components\Textarea::make('loc_exclusive_caterers')
                                        ->label(__('Exclusive caterers'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_external_catering_rules')
                                        ->label(__('External catering conditions'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_catering_notes')
                                        ->label(__('Operational catering notes'))
                                        ->rows(4),
                                ]),
                        ]),
                    Tab::make(__('Ceremonies'))
                        ->icon('heroicon-o-heart')
                        ->schema([
                            Section::make(__('Ceremonies'))
                                ->columns(3)
                                ->schema([
                                    Components\Select::make('loc_ceremony_types')
                                        ->label(__('Ceremony types'))
                                        ->multiple()
                                        ->options(Supplier::LOCATION_CEREMONY_TYPES)
                                        ->searchable(),
                                    Components\Toggle::make('loc_allows_ceremony_on_site')
                                        ->label(__('Ceremony on site')),
                                    Components\Textarea::make('loc_ceremony_spaces')
                                        ->label(__('Ceremony spaces'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_ceremony_rules')
                                        ->label(__('Ceremony limits and conditions'))
                                        ->rows(4)
                                        ->columnSpan(2),
                                ]),
                        ]),
                    Tab::make(__('Operations'))
                        ->icon('heroicon-o-speaker-wave')
                        ->schema([
                            Section::make(__('Music and sound'))
                                ->columns(3)
                                ->schema([
                                    Components\TimePicker::make('loc_music_end_time')
                                        ->label(__('Music end time'))
                                        ->seconds(false),
                                    Components\Toggle::make('loc_music_extension')
                                        ->label(__('Music extension possible')),
                                    Components\Textarea::make('loc_sound_limits')
                                        ->label(__('Sound limits'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_music_rules')
                                        ->label(__('DJ / live music conditions'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_music_notes')
                                        ->label(__('Music notes'))
                                        ->rows(4),
                                ]),
                            Section::make(__('Fireworks'))
                                ->columns(3)
                                ->schema([
                                    Components\Toggle::make('loc_allows_fireworks')
                                        ->label(__('Fireworks allowed')),
                                    Components\TextInput::make('loc_fireworks_area')
                                        ->label(__('Dedicated fireworks area'))
                                        ->maxLength(255),
                                    Components\Textarea::make('loc_fireworks_rules')
                                        ->label(__('Fireworks restrictions'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_fireworks_permits')
                                        ->label(__('Permits and authorizations'))
                                        ->rows(4)
                                        ->columnSpan(2),
                                ]),
                            Section::make(__('Logistics and operational limits'))
                                ->columns(3)
                                ->schema([
                                    Components\Textarea::make('loc_supplier_access')
                                        ->label(__('Supplier and technical access'))
                                        ->rows(4),
                                    Components\Toggle::make('loc_has_parking')
                                        ->label(__('Parking available')),
                                    Components\Toggle::make('loc_accessible')
                                        ->label(__('Accessible for reduced mobility')),
                                    Components\Textarea::make('loc_protected_areas')
                                        ->label(__('Protected / non-walkable areas'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_setup_limits')
                                        ->label(__('Setup limitations'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_setup_time_limits')
                                        ->label(__('Setup / teardown time limits'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_other_limits')
                                        ->label(__('Other operational restrictions'))
                                        ->rows(4)
                                        ->columnSpanFull(),
                                ]),
                        ]),
                    Tab::make(__('Costs'))
                        ->icon('heroicon-o-banknotes')
                        ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                        ->schema([
                            Section::make(__('Indicative costs'))
                                ->columns(3)
                                ->schema([
                                    Components\TextInput::make('loc_rental_fee')
                                        ->label(__('Indicative rental fee'))
                                        ->numeric()
                                        ->prefix('EUR')
                                        ->step('0.01'),
                                    Components\Select::make('loc_rental_mode')
                                        ->label(__('Rental mode'))
                                        ->options(Supplier::LOCATION_RENTAL_MODES),
                                    Components\TextInput::make('loc_booking_deposit')
                                        ->label(__('Booking deposit'))
                                        ->numeric()
                                        ->prefix('EUR')
                                        ->step('0.01'),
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
                                    Components\Textarea::make('loc_extra_costs')
                                        ->label(__('Recurring extra costs'))
                                        ->rows(4),
                                    Components\Textarea::make('loc_payment_terms')
                                        ->label(__('Payment terms and timing'))
                                        ->rows(4)
                                        ->columnSpan(2),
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
                                ]),
                        ]),
                    Tab::make(__('Admin'))
                        ->icon('heroicon-o-document-text')
                        ->schema([
                            Section::make(__('Billing and planner notes'))
                                ->columns(3)
                                ->schema([
                                    Components\TextInput::make('vat_number')
                                        ->label(__('VAT number'))
                                        ->maxLength(50),
                                    Components\TextInput::make('tax_code')
                                        ->label(__('Tax code'))
                                        ->maxLength(50),
                                    Components\TextInput::make('sdi_code')
                                        ->label('SDI')
                                        ->maxLength(50),
                                    Components\Textarea::make('internal_notes')
                                        ->label(__('Wedding planner notes'))
                                        ->rows(6)
                                        ->columnSpanFull(),
                                ]),
                        ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Venue'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('loc_locality')
                    ->label(__('Locality'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('loc_geo_area')
                    ->label(__('Area'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('loc_structure_type')
                    ->label(__('Type'))
                    ->badge(),
                TextColumn::make('loc_guest_max')
                    ->label(__('Guests'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('loc_catering_type')
                    ->label('Catering')
                    ->badge(),
                IconColumn::make('loc_has_rooms')
                    ->label(__('Rooms'))
                    ->boolean(),
                IconColumn::make('loc_exclusive_use')
                    ->label(__('Exclusive'))
                    ->boolean(),
                IconColumn::make('loc_allows_ceremony_on_site')
                    ->label(__('Ceremony'))
                    ->boolean(),
            ])
            ->filters([
                TrashedFilter::make(),
                SelectFilter::make('loc_structure_type')
                    ->label(__('Structure type'))
                    ->options(Supplier::LOCATION_STRUCTURE_TYPES),
                SelectFilter::make('loc_geo_area')
                    ->label(__('Geographic area'))
                    ->options([
                        'Toscana' => 'Toscana',
                        'Lago di Como' => 'Lago di Como',
                        'Umbria' => 'Umbria',
                    ]),
                SelectFilter::make('loc_catering_type')
                    ->label(__('Catering type'))
                    ->options(Supplier::LOCATION_CATERING_TYPES),
                Filter::make('guest_capacity')
                    ->label(__('Min guests'))
                    ->form([
                        Components\TextInput::make('min_guests')
                            ->label(__('At least'))
                            ->numeric()
                            ->minValue(0),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when(
                            filled($data['min_guests'] ?? null),
                            fn (Builder $query): Builder => $query->where('loc_guest_max', '>=', (int) $data['min_guests'])
                        );
                    }),
                TernaryFilter::make('loc_has_rooms')
                    ->label(__('Rooms')),
                TernaryFilter::make('loc_exclusive_use')
                    ->label(__('Exclusive use')),
                TernaryFilter::make('loc_allows_external_catering')
                    ->label(__('External catering')),
                TernaryFilter::make('loc_allows_ceremony_on_site')
                    ->label(__('Ceremony on site')),
                TernaryFilter::make('loc_accessible')
                    ->label(__('Accessible')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ...SupplierResourceSupport::assetRelations(),
            \App\Filament\RelationManagers\VenueProposalDesignRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}
