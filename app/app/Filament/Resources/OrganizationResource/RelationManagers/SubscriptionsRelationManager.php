<?php

namespace App\Filament\Resources\OrganizationResource\RelationManagers;

use App\Models\DiscountCode;
use App\Models\OrganizationSubscription;
use App\Models\Project;
use App\Models\SubscriptionPlan;
use App\Support\SubscriptionActivationDelivery;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SubscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptions';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ! $ownerRecord->isTemplate() && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('subscription_plan_id')->label(__('Plan'))
                ->options(fn (?OrganizationSubscription $record) => SubscriptionPlan::where(function ($query) use ($record) {
                    $query->where('is_active', true)->orWhere('id', $record?->subscription_plan_id);
                })->orderBy('name')->pluck('name', 'id'))
                ->required()->disabledOn('edit')
                ->rules(fn (string $operation): array => $operation === 'create'
                    ? [Rule::exists('subscription_plans', 'id')->where('is_active', true)] : [])
                ->live()->afterStateUpdated(fn (Get $get, Set $set) => $this->suggestPeriodAndAmount($get, $set)),
            Select::make('billing_cycle')
                ->options(array_map('__', array_diff_key(OrganizationSubscription::BILLING_CYCLES, [OrganizationSubscription::TRIAL => true])))
                ->default('monthly')->required()->disabledOn('edit')
                ->live()->afterStateUpdated(fn (Get $get, Set $set) => $this->suggestPeriodAndAmount($get, $set)),
            DatePicker::make('starts_on')->label(__('Start date'))->default(fn () => today())->required()
                ->live()->afterStateUpdated(function (string $operation, Get $get, Set $set): void {
                    if ($operation === 'create') {
                        $this->suggestPeriodAndAmount($get, $set, updateAmount: false);
                    }
                }),
            DatePicker::make('ends_on')->label(__('Expiry date'))->default(fn () => today()->addMonthNoOverflow()->subDay())
                ->required()->afterOrEqual('starts_on')->helperText(__('The last day covered by this subscription.')),
            Select::make('discount_code_id')->label(__('Discount code'))->visibleOn('create')
                ->options(fn () => DiscountCode::query()->available()->orderBy('code')->pluck('code', 'id'))
                ->searchable()->live()->afterStateUpdated(fn (Get $get, Set $set) => $this->suggestPeriodAndAmount($get, $set, updatePeriod: false)),
            TextInput::make('amount')->label(__('Agreed amount'))->prefix('€')
                ->readOnly(fn (Get $get, ?OrganizationSubscription $record): bool => filled($get('discount_code_id')) || $record?->discount_code_id !== null)
                ->required()->numeric()->minValue(0)->maxValue(99999999.99)->step('0.01')->rules(['decimal:0,2']),
            Select::make('payment_status')->options(array_map('__', OrganizationSubscription::PAYMENT_STATUSES))
                ->required()->default('pending'),
            DatePicker::make('paid_on')->label(__('Payment date')),
            TextInput::make('payment_reference')->maxLength(255),
            Textarea::make('notes')->columnSpanFull()->rows(3)->maxLength(5000),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->emptyStateHeading(__('No subscriptions'))
            ->columns([
                TextColumn::make('plan.name')->label(__('Plan')),
                TextColumn::make('billing_cycle')->formatStateUsing(fn (string $state): string => __(OrganizationSubscription::BILLING_CYCLES[$state])),
                TextColumn::make('trialProject.name')->label(__('Trial project'))
                    ->placeholder(fn (OrganizationSubscription $record): string => $record->isTrial() ? __('First project created') : '—'),
                TextColumn::make('starts_on')->label(__('Start date'))->date('d/m/Y')->sortable(),
                TextColumn::make('ends_on')->label(__('Expiry date'))->date('d/m/Y')->sortable(),
                TextColumn::make('duration')->label(__('Duration'))
                    ->state(fn (OrganizationSubscription $record): string => ((int) $record->starts_on->diffInDays($record->ends_on) + 1).' days'),
                TextColumn::make('status')->state(fn (OrganizationSubscription $record): string => $record->status())
                    ->formatStateUsing(fn (string $state): string => __($state))
                    ->badge()->color(fn (string $state) => match ($state) {
                        'Active' => 'success',
                        'Scheduled' => 'info',
                        'Awaiting payment' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('payment_status')->badge()
                    ->formatStateUsing(fn (string $state): string => __(OrganizationSubscription::PAYMENT_STATUSES[$state])),
                TextColumn::make('amount')->money('EUR'),
                TextColumn::make('applied_discount_code')->label(__('Discount code'))
                    ->description(fn (OrganizationSubscription $record): ?string => $record->discount_amount === null
                        ? null : Number::currency($record->discount_amount, 'EUR')),
                TextColumn::make('paid_on')->label(__('Payment date'))->date('d/m/Y')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_reference')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                CreateAction::make()->label(__('Assign subscription'))->createAnother(false)
                    ->after(fn (OrganizationSubscription $record) => app(SubscriptionActivationDelivery::class)->notify($record))
                    ->using(function (array $data): OrganizationSubscription {
                        try {
                            return $this->getOwnerRecord()->subscriptions()->create($data);
                        } catch (ValidationException $exception) {
                            $this->showPeriodError($exception);
                        }
                    }),
                Action::make('activateTrial')->label(__('Activate trial'))->icon('heroicon-o-clock')
                    ->authorize(fn (): bool => auth()->user()?->isSuperAdmin() ?? false)
                    ->schema([
                        TextInput::make('trial_days')->label(__('Trial duration (days)'))
                            ->default(OrganizationSubscription::DEFAULT_TRIAL_DAYS)->required()->integer()->minValue(1)->maxValue(365),
                        Select::make('trial_project_id')->label(__('Trial project'))->searchable()
                            ->options(fn () => $this->trialProjectOptions())
                            ->required(fn (): bool => $this->trialProjectOptions() !== [])
                            ->helperText(__('If the company has no projects yet, the trial is assigned to the first one it creates.')),
                    ])
                    ->action(function (array $data): void {
                        try {
                            OrganizationSubscription::activateTrial($this->getOwnerRecord(), (int) $data['trial_days'],
                                filled($data['trial_project_id'] ?? null) ? (int) $data['trial_project_id'] : null);
                        } catch (ValidationException $exception) {
                            $errors = $exception->errors();
                            if (isset($errors['starts_on'])) {
                                $errors['trial_days'] = $errors['starts_on'];
                                unset($errors['starts_on']);
                            }
                            $this->showPeriodError(ValidationException::withMessages($errors));
                        }
                    }),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (OrganizationSubscription $record): bool => ! $record->isTrial())
                    ->after(fn (OrganizationSubscription $record) => app(SubscriptionActivationDelivery::class)->notify($record))
                    ->using(function (OrganizationSubscription $record, array $data): OrganizationSubscription {
                        try {
                            if ($record->discount_code_id !== null) {
                                unset($data['amount']);
                            }
                            $record->update($data);

                            return $record;
                        } catch (ValidationException $exception) {
                            $this->showPeriodError($exception);
                        }
                    }),
                Action::make('cancelSubscription')->label(__('Cancel subscription'))->color('danger')
                    ->authorize('update')
                    ->visible(fn (OrganizationSubscription $record): bool => ! $record->cancelled_at && $record->ends_on->gte(today()))
                    ->requiresConfirmation()
                    ->action(fn (OrganizationSubscription $record) => $record->update(['cancelled_at' => now()])),
            ]);
    }

    private function trialProjectOptions(): array
    {
        return Project::withoutGlobalScopes(['organization', 'trialProject'])->where('organization_id', $this->getOwnerRecord()->getKey())
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    private function suggestPeriodAndAmount(Get $get, Set $set, bool $updateAmount = true, bool $updatePeriod = true): void
    {
        $cycle = $get('billing_cycle');
        if ($updatePeriod && ($start = $get('starts_on'))) {
            $date = Carbon::parse($start);
            $next = $cycle === 'annual' ? $date->addYearNoOverflow() : $date->addMonthNoOverflow();
            $set('ends_on', $next->subDay()->toDateString());
        }

        if ($updateAmount && ($plan = SubscriptionPlan::find($get('subscription_plan_id')))) {
            $subscription = new OrganizationSubscription(['billing_cycle' => $cycle ?? 'monthly']);
            $subscription->setRelation('plan', $plan);
            $discount = DiscountCode::query()->available()->find($get('discount_code_id'));
            $set('amount', $discount ? $subscription->amountAfterDiscount($discount) : $plan->priceFor($subscription->billing_cycle));
        }
    }

    private function showPeriodError(ValidationException $exception): never
    {
        $path = $this->getMountedActionSchema()->getStatePath();
        $errors = [];
        foreach ($exception->errors() as $field => $messages) {
            $errors[$path.'.'.$field] = $messages;
        }

        throw ValidationException::withMessages($errors);
    }
}
