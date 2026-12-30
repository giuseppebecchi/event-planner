<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EventTypeResource\Pages;
use App\Models\EventType;
use App\Support\CompanyProfile;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class EventTypeResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    protected static ?string $model = EventType::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Event types';

    protected static ?string $pluralModelLabel = 'Event types';

    protected static ?string $modelLabel = 'Event type';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Config';

    protected static ?int $navigationSort = 83;

    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageUsers() ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny()
            && ! $record->leads()->withTrashed()->exists()
            && ! $record->projects()->withTrashed()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([
            SoftDeletingScope::class,
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Event type'))
                ->columns(2)
                ->schema([
                    Components\TextInput::make('name')
                        ->label(__('Name'))
                        ->required()
                        ->maxLength(255),
                    Components\TextInput::make('slug')
                        ->label(__('Slug'))
                        ->helperText(__('Stable internal identifier, for example private-event.'))
                        ->required()
                        ->alphaDash()
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('organization_id', app(CompanyProfile::class)->organization->id))
                        ->maxLength(255),
                    Components\TextInput::make('order')
                        ->label(__('Order'))
                        ->numeric()
                        ->required()
                        ->minValue(1)
                        ->default(1),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('order')
            ->columns([
                TextColumn::make('order')->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('slug')->searchable(),
                TextColumn::make('leads_count')
                    ->label(__('Leads'))
                    ->counts('leads'),
                TextColumn::make('projects_count')
                    ->label(__('Projects'))
                    ->counts('projects'),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (EventType $record): bool => static::canDelete($record)),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                RestoreBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEventTypes::route('/'),
            'create' => Pages\CreateEventType::route('/create'),
            'edit' => Pages\EditEventType::route('/{record}/edit'),
        ];
    }
}
