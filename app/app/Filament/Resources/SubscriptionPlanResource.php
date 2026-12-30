<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SubscriptionPlanResource\Pages;
use App\Models\SubscriptionPlan;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SubscriptionPlanResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    protected static ?string $model = SubscriptionPlan::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Admin Area';

    protected static ?string $navigationLabel = 'Subscriptions';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Plan'))
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required()->maxLength(255)->unique(ignoreRecord: true),
                    TextInput::make('max_active_projects')
                        ->label(__('Maximum active projects'))
                        ->integer()->minValue(0)->maxValue(2147483647)
                        ->helperText(__('Proposal and confirmed projects count toward the limit. Leave blank for unlimited.')),
                    TextInput::make('max_admin_users')->label(__('Maximum Admin users'))
                        ->integer()->minValue(1)->maxValue(2147483647)
                        ->helperText(__('Applies to the Admin role. Leave blank for unlimited.')),
                    TextInput::make('monthly_price')->required()->numeric()->minValue(0)->maxValue(99999999.99)
                        ->step('0.01')->rules(['decimal:0,2'])->prefix('€'),
                    TextInput::make('annual_price')->required()->numeric()->minValue(0)->maxValue(99999999.99)
                        ->step('0.01')->rules(['decimal:0,2'])->prefix('€'),
                    Toggle::make('is_active')->label(__('Available for new subscriptions'))->default(true),
                ])->description(__('All project modules are included in every plan.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('monthly_price')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('max_active_projects')->label(__('Active projects'))->placeholder(__('Unlimited'))->sortable(),
                TextColumn::make('max_admin_users')->label(__('Admin users'))->placeholder(__('Unlimited'))->sortable(),
                TextColumn::make('monthly_price')->money('EUR')->sortable(),
                TextColumn::make('annual_price')->money('EUR')->sortable(),
                IconColumn::make('is_active')->label(__('Available'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscriptionPlans::route('/'),
            'create' => Pages\CreateSubscriptionPlan::route('/create'),
            'edit' => Pages\EditSubscriptionPlan::route('/{record}/edit'),
        ];
    }
}
