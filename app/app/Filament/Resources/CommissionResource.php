<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CommissionResource\Pages;
use App\Models\CategoryBudgetSupplier;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CommissionResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    protected static ?string $model = CategoryBudgetSupplier::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Commissions';

    protected static ?string $pluralModelLabel = 'Commissions';

    protected static ?string $modelLabel = 'Commission';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static ?int $navigationSort = 10;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return ! $user?->isCustomer() && ($user?->canAccessNavigationModule('commissions') ?? true);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'project',
                'supplier',
                'category',
                'categoryBudget.category',
            ])
            ->where('proposal_status', CategoryBudgetSupplier::STATUS_CONFIRMED)
            ->where('commission_mode', '!=', CategoryBudgetSupplier::COMMISSION_MODE_NONE)
            ->where('commission_amount', '>', 0)
            ->whereHas('project', fn (Builder $query): Builder => $query
                ->whereNotNull('event_date')
                ->whereDate('event_date', '<', today()));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('project.name')
                    ->label(__('Event'))
                    ->description(fn (CategoryBudgetSupplier $record): ?string => $record->project?->event_date?->format('d/m/Y'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('supplier.name')
                    ->label(__('Supplier'))
                    ->description(fn (CategoryBudgetSupplier $record): string => $record->categoryLabel())
                    ->searchable()
                    ->sortable(),
                TextColumn::make('commission_mode')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => __(CategoryBudgetSupplier::COMMISSION_MODE_OPTIONS[$state] ?? (string) $state)),
                TextColumn::make('commission_amount')
                    ->label(__('Commission'))
                    ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                    ->money('EUR')
                    ->sortable(),
                TextColumn::make('commission_total_amount_payed')
                    ->label(__('Paid'))
                    ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                    ->money('EUR')
                    ->sortable(),
                TextColumn::make('outstanding_commission')
                    ->label(__('Balance'))
                    ->state(fn (CategoryBudgetSupplier $record): float => $record->commissionOutstandingAmount())
                    ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                    ->money('EUR'),
                TextColumn::make('payment_status')
                    ->label(__('Status'))
                    ->state(fn (CategoryBudgetSupplier $record): string => $record->isCommissionPaid() ? 'Paid' : 'Unpaid')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Paid' ? 'success' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('payment_status')
                    ->label(__('Payment status'))
                    ->options([
                        'paid' => 'Paid',
                        'unpaid' => 'Unpaid',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'paid' => $query->whereColumn('commission_total_amount_payed', '>=', 'commission_amount'),
                            'unpaid' => $query->whereColumn('commission_total_amount_payed', '<', 'commission_amount'),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('markPaid')
                    ->label(__('Mark as paid'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(__('Mark commission as paid'))
                    ->modalDescription(fn (CategoryBudgetSupplier $record): string => sprintf(
                        'Register the outstanding balance of EUR %s as paid today?',
                        number_format($record->commissionOutstandingAmount(), 2, ',', '.'),
                    ))
                    ->visible(fn (CategoryBudgetSupplier $record): bool => ! $record->isCommissionPaid()
                        && (auth()->user()?->canViewAmounts() ?? true))
                    ->action(function (CategoryBudgetSupplier $record): void {
                        abort_if(auth()->user()?->canViewAmounts() === false, 403);
                        $record->markCommissionAsPaid();

                        Notification::make()
                            ->title(__('Commission marked as paid'))
                            ->success()
                            ->send();
                    }),
                Action::make('openSupplier')
                    ->label(__('Open supplier'))
                    ->visible(fn (): bool => auth()->user()?->canManageProjectSupplierDetails() ?? true)
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (CategoryBudgetSupplier $record): string => ProjectResource::getUrl('supplier-manage', [
                        'record' => $record->project_id,
                        'proposal' => $record->id,
                    ])),
            ])
            ->defaultSort('confirmed_at', 'desc')
            ->emptyStateHeading(__('No commissions for past events'))
            ->emptyStateDescription(__('Commissions will appear here once an event date has passed.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCommissions::route('/'),
        ];
    }
}
