<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\DiscountCodeResource\Pages\ManageDiscountCodes;
use App\Models\DiscountCode;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class DiscountCodeResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = DiscountCode::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Admin Area';

    protected static ?string $navigationLabel = 'Discount codes';

    protected static ?string $pluralModelLabel = 'Discount codes';

    protected static ?string $modelLabel = 'Discount code';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label(__('Code'))->required()->maxLength(64)
                ->regex('/^[A-Za-z0-9_-]+$/')->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (string $state): string => Str::upper($state)),
            Select::make('type')->label(__('Type'))->options(array_map('__', DiscountCode::TYPES))
                ->default('percentage')->required()->live(),
            TextInput::make('value')->label(fn (Get $get): string => $get('type') === 'percentage' ? __('Discount percentage') : __('Discount amount'))
                ->suffix(fn (Get $get): string => $get('type') === 'percentage' ? '%' : '€')
                ->visible(fn (Get $get): bool => $get('type') !== 'free')->required()->numeric()->minValue(0.01)
                ->maxValue(fn (Get $get): float => $get('type') === 'percentage' ? 100 : 99999999.99)
                ->step('0.01')->rules(['decimal:0,2']),
            DatePicker::make('starts_on')->label(__('Valid from')),
            DatePicker::make('ends_on')->label(__('Valid through'))
                ->afterOrEqual(fn (Get $get): ?string => $get('starts_on') ? 'starts_on' : null),
            Toggle::make('is_active')->label(__('Available'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('code')->columns([
            TextColumn::make('code')->searchable(),
            TextColumn::make('type')->formatStateUsing(fn (string $state): string => __(DiscountCode::TYPES[$state])),
            TextColumn::make('value')->formatStateUsing(fn (string $state, DiscountCode $record): string => $state.($record->type === 'percentage' ? '%' : ' €')),
            TextColumn::make('starts_on')->label(__('Valid from'))->date('d/m/Y'),
            TextColumn::make('ends_on')->label(__('Valid through'))->date('d/m/Y'),
            IconColumn::make('is_active')->label(__('Available'))->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDiscountCodes::route('/')];
    }
}
