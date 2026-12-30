<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CategoryResource\Pages;
use App\Models\Category;
use Filament\Schemas\Components\Utilities\Get;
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
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CategoryResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationLabel = 'Categories';

    protected static ?string $pluralModelLabel = 'Categories';

    protected static ?string $modelLabel = 'Category';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Config';

    protected static ?int $navigationSort = 80;

    public static function canViewAny(): bool
    {
        return ! auth()->user()?->isCustomer() && (auth()->user()?->canAccessNavigationModule('config') ?? true);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Category'))
                ->columns(2)
                ->schema([
                    Components\TextInput::make('label')
                        ->label(__('Label'))
                        ->required()
                        ->maxLength(255),
                    Components\TextInput::make('label_it')
                        ->label(__('Italian label'))
                        ->required()
                        ->maxLength(255),
                    Components\TextInput::make('order')
                        ->label(__('Order'))
                        ->numeric()
                        ->required()
                        ->minValue(1),
                    Components\Toggle::make('main')
                        ->label(__('Main'))
                        ->default(true),
                ]),
            Section::make(__('Default supplier'))
                ->description(__('Applies only when this category is added to a new project budget item. Existing budgets are not changed. No messages are sent automatically.'))
                ->schema([
                    Components\Select::make('default_supplier_id')
                        ->label(__('Default supplier'))
                        ->relationship('defaultSupplier', 'name')
                        ->searchable()
                        ->preload(),
                    Components\Toggle::make('auto_confirm_default_supplier')
                        ->label(__('Automatically confirm the default supplier'))
                        ->helperText(__('Lead imports confirm the amount entered in the lead budget. Items added directly to a project keep the amount to be defined.'))
                        ->rules([fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                            if ($value && ! $get('default_supplier_id')) {
                                $fail('Select a default supplier before enabling automatic confirmation.');
                            }
                        }]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('order')
            ->columns([
                TextColumn::make('order')
                    ->label(__('Order'))
                    ->sortable(),
                TextColumn::make('label')
                    ->label(__('Label'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('label_it')
                    ->label(__('Italian label'))
                    ->searchable()
                    ->sortable(),
                IconColumn::make('main')
                    ->label(__('Main'))
                    ->boolean(),
            ])
            ->filters([
                TrashedFilter::make(),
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

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
