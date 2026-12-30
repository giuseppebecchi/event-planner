<?php

namespace App\Filament\Resources\LeadResource\RelationManagers;

use App\Models\LeadFollowUp;
use Filament\Forms\Components;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FollowUpsRelationManager extends RelationManager
{
    protected static string $relationship = 'followUps';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-clock';

    public static function getTitle(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): string
    {
        return __('Follow-ups');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Components\TextInput::make('subject')
                ->required()
                ->maxLength(255),
            Components\Select::make('follow_up_type')
                ->label(__('Type'))
                ->options(array_map('__', LeadFollowUp::TYPE_OPTIONS))
                ->default('generic')
                ->required(),
            Components\Select::make('status')
                ->options(array_map('__', LeadFollowUp::STATUS_OPTIONS))
                ->default('pending')
                ->required(),
            Components\Select::make('priority')
                ->options(array_map('__', LeadFollowUp::PRIORITY_OPTIONS))
                ->default('normal')
                ->required(),
            Components\DateTimePicker::make('due_at')
                ->label(__('Due at')),
            Components\DateTimePicker::make('remind_at')
                ->label(__('Remind at')),
            Components\DateTimePicker::make('completed_at')
                ->label(__('Completed at')),
            Components\Select::make('outcome')
                ->options(array_map('__', LeadFollowUp::OUTCOME_OPTIONS)),
            Components\Textarea::make('notes')
                ->rows(5)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('subject')
            ->columns([
                TextColumn::make('subject')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('follow_up_type')
                    ->label(__('Type'))
                    ->badge(),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('priority')
                    ->badge(),
                TextColumn::make('due_at')
                    ->label(__('Due'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('outcome')
                    ->badge(),
            ])
            ->headerActions([
                \Filament\Actions\CreateAction::make(),
            ])
            ->recordActions([
                \Filament\Actions\EditAction::make(),
                \Filament\Actions\DeleteAction::make(),
            ])
            ->toolbarActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }
}
