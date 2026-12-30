<?php

namespace App\Filament\Resources;

use App\Support\Language;
use App\Filament\Resources\Concerns\HasVenueFormFields;
use App\Filament\Resources\LeadResource\Pages;
use App\Models\EventType;
use App\Models\Lead;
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
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;

class LeadResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    use HasVenueFormFields;

    protected static ?string $model = Lead::class;

    protected static ?string $recordTitleAttribute = 'couple_name';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $navigationLabel = 'Leads';

    protected static string|\UnitEnum|null $navigationGroup = 'Leads';

    protected static ?string $pluralModelLabel = 'Leads';

    protected static ?string $modelLabel = 'Lead';

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('List');
    }

    public static function canViewAny(): bool
    {
        return ! auth()->user()?->isCustomer() && (auth()->user()?->canAccessNavigationModule('leads') ?? true);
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
            Grid::make([
                'default' => 1,
                'xl' => 2,
            ])
                ->columnSpanFull()
                ->schema([
                    Section::make(__('Inquiry'))
                        ->description(__('Capture the first contact and qualification details.'))
                        ->icon('heroicon-o-sparkles')
                        ->columnSpan([
                            'default' => 1,
                            'xl' => 1,
                        ])
                        ->columns(3)
                        ->schema([
                            Components\DatePicker::make('requested_at')
                                ->label(__('Inquiry date'))
                                ->native(false),
                            Components\Select::make('source')
                                ->label(__('Source'))
                                ->options(array_map('__', Lead::SOURCE_OPTIONS))
                                ->searchable(),
                            Components\Select::make('event_type_id')
                                ->label(__('Event type'))
                                ->relationship('eventType', 'name', fn (Builder $query): Builder => $query->orderBy('order'))
                                ->default(fn (): ?int => EventType::weddingId())
                                ->searchable()
                                ->preload()
                                ->required(),
                            Components\TextInput::make('couple_name')
                                ->label(__('Couple name'))
                                ->required()
                                ->maxLength(255),
                            Components\Select::make('preferred_language')
                                ->label(__('Couple communications and materials'))
                                ->options(Language::options())
                                ->default(Language::English->value)
                                ->required(),
                            Components\TextInput::make('budget_amount')
                                ->label(__('Estimated budget'))
                                ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                                ->numeric()
                                ->prefix('EUR')
                                ->step(0.01)
                                ->minValue(0),
                            Components\Toggle::make('venue_included_in_budget')
                                ->label(__('Venue included in budget'))
                                ->helperText(__('If enabled, project totals include Venue; otherwise Venue is tracked separately.')),
                            Components\Toggle::make('welcome_event_included_in_budget')
                                ->label(__('Welcome event included in budget')),
                            Components\Toggle::make('farewell_event_included_in_budget')
                                ->label(__('Farewell event included in budget')),
                            Components\Select::make('status')
                                ->label(__('Lead status'))
                                ->options(array_map('__', Lead::STATUS_OPTIONS))
                                ->disableOptionWhen(fn (string $value, ?Lead $record): bool => $value === 'proposal_sent'
                                    && $record?->status !== 'proposal_sent'
                                    && auth()->user()?->canSendLeadProposal() === false)
                                ->default('new')
                                ->required(),
                            Components\Select::make('evaluation_outcome')
                                ->label(__('Evaluation outcome'))
                                ->options(array_map('__', Lead::EVALUATION_OUTCOME_OPTIONS))
                                ->default('maybe')
                                ->required(),
                            Components\TextInput::make('estimated_guest_count')
                                ->label(__('Estimated guests'))
                                ->numeric()
                                ->minValue(0),
                            Components\TextInput::make('desired_region')
                                ->label(__('Preferred region'))
                                ->maxLength(255),
                            Components\TextInput::make('wedding_period')
                                ->label(__('Dates, period or month'))
                                ->maxLength(255),
                            Components\DatePicker::make('wedding_date')
                                ->label(__('Date'))
                                ->native(false)
                                ->format('Y-m-d')
                                ->displayFormat('M d, Y'),
                            Components\Toggle::make('send_automatic_follow_up')
                                ->label(__('Send automatic follow up'))
                                ->helperText(__('Enable only for leads that should receive an automatic follow-up email.'))
                                ->default(false)
                                ->live()
                                ->columnSpan(2),
                            Components\TextInput::make('follow_up_days')
                                ->label(__('Follow up days'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(60)
                                ->default(7)
                                ->required(fn (callable $get): bool => (bool) $get('send_automatic_follow_up'))
                                ->visible(fn (callable $get): bool => (bool) $get('send_automatic_follow_up')),
                            Components\DateTimePicker::make('follow_up_sent_at')
                                ->label(__('Follow up sent at'))
                                ->native(false)
                                ->seconds(false)
                                ->disabled()
                                ->dehydrated(false)
                                ->visible(fn (?Lead $record): bool => filled($record?->follow_up_sent_at))
                                ->columnSpanFull(),
                        ]),

                    Group::make()
                        ->columnSpan(1)
                        ->schema([
                            Section::make(__('Main Contact'))
                                ->description(__('Primary communication details for the couple.'))
                                ->icon('heroicon-o-envelope')
                                ->columns(3)
                                ->schema([
                                    Components\TextInput::make('first_name')
                                        ->label(__('First name'))
                                        ->maxLength(255),
                                    Components\TextInput::make('last_name')
                                        ->label(__('Last name'))
                                        ->maxLength(255),
                                    Components\TextInput::make('email')
                                        ->label(__('Email'))
                                        ->email()
                                        ->maxLength(255),
                                    Components\TextInput::make('phone')
                                        ->label(__('Phone'))
                                        ->tel()
                                        ->maxLength(50),
                                    Components\TextInput::make('nationality')
                                        ->label(__('Nationality'))
                                        ->maxLength(100),
                                    Components\Placeholder::make('main_contact_spacer')
                                        ->hiddenLabel()
                                        ->content(''),
                                    Components\TextInput::make('address')
                                        ->label(__('Address')),
                                    Components\TextInput::make('city')
                                        ->label(__('City'))
                                        ->maxLength(255),
                                    Components\TextInput::make('country')
                                        ->label(__('Country'))
                                        ->maxLength(255),
                                ]),

                            Section::make(__('Partner Contact'))
                                ->description(__('Secondary communication details for the partner.'))
                                ->icon('heroicon-o-user-plus')
                                ->columns(3)
                                ->schema([
                                    Components\TextInput::make('secondary_first_name')
                                        ->label(__('First name'))
                                        ->maxLength(255),
                                    Components\TextInput::make('secondary_last_name')
                                        ->label(__('Last name'))
                                        ->maxLength(255),
                                    Components\TextInput::make('secondary_email')
                                        ->label(__('Email'))
                                        ->email()
                                        ->maxLength(255),
                                    Components\TextInput::make('secondary_phone')
                                        ->label(__('Phone'))
                                        ->tel()
                                        ->maxLength(50),
                                    Components\TextInput::make('secondary_nationality')
                                        ->label(__('Nationality'))
                                        ->maxLength(100),
                                ]),
                        ]),
                ]),

            static::venueSection(
                leadingFields: [
                    Components\Select::make('ceremony_type')
                        ->label(__('Ceremony type'))
                        ->options(array_map('__', Lead::CEREMONY_TYPE_OPTIONS)),
                    Components\Select::make('location_request_type')
                        ->label(__('Venue request'))
                        ->options(array_map('__', Lead::LOCATION_REQUEST_TYPE_OPTIONS)),
                ],
                trailingFields: [
                    Components\TextInput::make('estimated_timings')
                        ->label(__('Estimated timings'))
                        ->maxLength(255),
                    Components\TextInput::make('ceremony_location')
                        ->label(__('Ceremony location'))
                        ->maxLength(255),
                    Components\TextInput::make('ceremony_details')
                        ->label(__('Religious ceremony details / notes'))
                        ->maxLength(255),
                    Components\TextInput::make('additional_events')
                        ->label(__('Events before / after the wedding'))
                        ->maxLength(255),
                ],
            ),

            Section::make(__('Style and internal notes'))
                ->description(__('Moodboard direction, planner notes and internal context.'))
                ->icon('heroicon-o-swatch')
                ->columns(2)
                ->schema([
                    Components\TextInput::make('style_description')
                        ->label(__('Wedding style'))
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Components\Textarea::make('internal_notes')
                        ->label(__('Internal notes'))
                        ->rows(4)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount('followUps')
                ->withCount([
                    'followUps as pending_follow_ups_count' => fn (Builder $followUpQuery): Builder => $followUpQuery->where('status', 'pending'),
                ])
                ->withMin([
                    'followUps as next_pending_follow_up_due_at' => fn (Builder $followUpQuery): Builder => $followUpQuery
                        ->where('status', 'pending')
                        ->whereNotNull('due_at'),
                ], 'due_at'))
            ->recordAction(null)
            ->recordUrl(fn (Lead $record): string => static::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('requested_at')
                    ->label(__('Date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('couple_name')
                    ->label(__('Couple'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('first_name')
                    ->label(__('First name'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('last_name')
                    ->label(__('Last name'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('source')
                    ->label(__('Source'))
                    ->badge(),
                TextColumn::make('eventType.name')
                    ->label(__('Event type'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('desired_region')
                    ->label(__('Region'))
                    ->searchable(),
                TextColumn::make('wedding_date')
                    ->label(__('Date'))
                    ->date('M d, Y')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('estimated_guest_count')
                    ->label(__('Guests'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('budget_amount')
                    ->label(__('Budget'))
                    ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                    ->money('EUR')
                    ->sortable(),
                TextColumn::make('follow_up_summary')
                    ->label(__('Follow up'))
                    ->state(function (Lead $record): HtmlString {
                        if ($record->send_automatic_follow_up) {
                            $sentAt = Language::current()->date($record->follow_up_sent_at, 'd M Y H:i', 'd M Y H:i');
                            $status = $sentAt ? __('Automatic sent') : __('Automatic enabled');
                            $caption = $sentAt
                                ? __('Sent :date', ['date' => $sentAt])
                                : trans_choice('After :count days', (int) $record->follow_up_days);

                            return new HtmlString(
                                '<div style="display:flex;flex-direction:column;gap:4px;">'.
                                '<span style="font-weight:700;color:'.($sentAt ? '#617563' : '#8f6a2a').';">'.e($status).'</span>'.
                                '<span style="font-size:12px;color:#8c857e;">'.e($caption).'</span>'.
                                '</div>'
                            );
                        }

                        $total = (int) ($record->follow_ups_count ?? 0);
                        $pending = (int) ($record->pending_follow_ups_count ?? 0);
                        $nextDueRaw = $record->next_pending_follow_up_due_at ?? null;

                        if ($total === 0) {
                            return new HtmlString(
                                '<div style="display:flex;flex-direction:column;gap:4px;">'.
                                '<span style="font-weight:700;color:#8c857e;">'.e(__('No follow up')).'</span>'.
                                '<span style="font-size:12px;color:#a8a29e;">'.e(__('Nothing scheduled yet')).'</span>'.
                                '</div>'
                            );
                        }

                        $chips = [];
                        $chips[] = '<span style="display:inline-flex;align-items:center;border-radius:999px;padding:4px 8px;font-size:11px;font-weight:700;background:rgba(46,74,98,.10);color:#2E4A62;">'.e(__(':count total', ['count' => $total])).'</span>';
                        $chips[] = '<span style="display:inline-flex;align-items:center;border-radius:999px;padding:4px 8px;font-size:11px;font-weight:700;background:'.($pending > 0 ? 'rgba(122,143,123,.16);color:#617563;' : 'rgba(168,162,158,.16);color:#7b7570;').'">'.e(__(':count pending', ['count' => $pending])).'</span>';

                        $meta = '<span style="font-size:12px;color:#8c857e;">'.e(__('No due date planned')).'</span>';

                        if ($nextDueRaw) {
                            $nextDue = \Illuminate\Support\Carbon::parse($nextDueRaw);
                            $days = (int) now()->startOfDay()->diffInDays($nextDue->startOfDay(), false);

                            if ($days < 0) {
                                $tone = 'background:rgba(227,183,178,.28);color:#8f5954;';
                                $label = trans_choice('Overdue by :countd', abs($days));
                            } elseif ($days === 0) {
                                $tone = 'background:rgba(201,169,106,.20);color:#8f6a2a;';
                                $label = __('Due today');
                            } elseif ($days <= 3) {
                                $tone = 'background:rgba(201,169,106,.18);color:#9a7a39;';
                                $label = trans_choice('Due in :countd', $days);
                            } else {
                                $tone = 'background:rgba(46,74,98,.10);color:#2E4A62;';
                                $label = __('Next :date', ['date' => Language::current()->date($nextDue, 'd M', 'd M')]);
                            }

                            $meta = '<span style="display:inline-flex;align-items:center;border-radius:999px;padding:4px 8px;font-size:11px;font-weight:700;'.$tone.'">'.e($label).'</span>';
                        }

                        return new HtmlString(
                            '<div style="display:flex;flex-direction:column;gap:6px;min-width:180px;">'.
                            '<div style="display:flex;flex-wrap:wrap;gap:6px;">'.implode('', $chips).'</div>'.
                            '<div>'.$meta.'</div>'.
                            '</div>'
                        );
                    })
                    ->html(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge(),
                TextColumn::make('evaluation_outcome')
                    ->label(__('Match'))
                    ->badge(),
            ])
            ->filters([
                TrashedFilter::make(),
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(array_map('__', Lead::STATUS_OPTIONS)),
                SelectFilter::make('source')
                    ->label(__('Source'))
                    ->options(array_map('__', Lead::SOURCE_OPTIONS)),
                SelectFilter::make('event_type_id')
                    ->label(__('Event type'))
                    ->relationship('eventType', 'name'),
                SelectFilter::make('evaluation_outcome')
                    ->label(__('Match'))
                    ->options(array_map('__', Lead::EVALUATION_OUTCOME_OPTIONS)),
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
            ])
            ->defaultSort('requested_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Inquiry'))
                ->icon('heroicon-o-sparkles')
                ->columns(4)
                ->schema([
                    TextEntry::make('requested_at')
                        ->label(__('Inquiry date'))
                        ->date('d/m/Y'),
                    TextEntry::make('source')
                        ->formatStateUsing(fn (?string $state): ?string => $state ? __(Lead::SOURCE_OPTIONS[$state] ?? $state) : null)
                        ->badge(),
                    TextEntry::make('eventType.name')
                        ->label(__('Event type'))
                        ->badge(),
                    TextEntry::make('couple_name')
                        ->label(__('Couple')),
                    TextEntry::make('preferred_language')
                        ->label(__('Couple communications and materials'))
                        ->state(fn (Lead $record): string => Language::options()[$record->materialLanguage()->value]),
                    TextEntry::make('public_form_url')
                        ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                        ->label(__('Public form'))
                        ->copyable()
                        ->copyMessage(__('Public form link copied'))
                        ->url(fn (?string $state): ?string => $state, shouldOpenInNewTab: true)
                        ->columnSpanFull(),
                    TextEntry::make('budget_amount')
                        ->label(__('Budget'))
                        ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                        ->money('EUR'),
                    TextEntry::make('venue_included_in_budget')
                        ->label(__('Venue included in budget'))
                        ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No')
                        ->badge(),
                    TextEntry::make('status')
                        ->formatStateUsing(fn (?string $state): ?string => $state ? __(Lead::STATUS_OPTIONS[$state] ?? $state) : null)
                        ->badge(),
                    TextEntry::make('evaluation_outcome')
                        ->label(__('Match'))
                        ->formatStateUsing(fn (?string $state): ?string => $state ? __(Lead::EVALUATION_OUTCOME_OPTIONS[$state] ?? $state) : null)
                        ->badge(),
                    TextEntry::make('estimated_guest_count')
                        ->label(__('Guests')),
                    TextEntry::make('desired_region')
                        ->label(__('Region')),
                ]),
            Section::make(__('Main Contact'))
                ->icon('heroicon-o-envelope')
                ->columns(3)
                ->schema([
                    TextEntry::make('first_name')
                        ->label(__('First name')),
                    TextEntry::make('last_name')
                        ->label(__('Last name')),
                    TextEntry::make('email')
                        ->label(__('Email')),
                    TextEntry::make('phone')
                        ->label(__('Phone')),
                    TextEntry::make('nationality')
                        ->label(__('Nationality')),
                    TextEntry::make('main_contact_spacer')
                        ->hiddenLabel()
                        ->state(''),
                    TextEntry::make('address')
                        ->label(__('Address')),
                    TextEntry::make('city')
                        ->label(__('City')),
                    TextEntry::make('country')
                        ->label(__('Country')),
                    TextEntry::make('wedding_period')
                        ->label(__('Wedding period')),
                    TextEntry::make('wedding_date')
                        ->label(__('Date'))
                        ->date('M d, Y'),
                ]),
            Section::make(__('Partner Contact'))
                ->icon('heroicon-o-user-plus')
                ->columns(3)
                ->schema([
                    TextEntry::make('secondary_first_name')
                        ->label(__('First name')),
                    TextEntry::make('secondary_last_name')
                        ->label(__('Last name')),
                    TextEntry::make('secondary_email')
                        ->label(__('Email')),
                    TextEntry::make('secondary_phone')
                        ->label(__('Phone')),
                    TextEntry::make('secondary_nationality')
                        ->label(__('Nationality')),
                ]),
            Section::make(__('Ceremony and venue'))
                ->icon('heroicon-o-building-library')
                ->columns(3)
                ->schema([
                    TextEntry::make('ceremony_type')
                        ->label(__('Ceremony type'))
                        ->formatStateUsing(fn (?string $state): ?string => $state ? __(Lead::CEREMONY_TYPE_OPTIONS[$state] ?? $state) : null),
                    TextEntry::make('location_request_type')
                        ->label(__('Venue request'))
                        ->formatStateUsing(fn (?string $state): ?string => $state ? __(Lead::LOCATION_REQUEST_TYPE_OPTIONS[$state] ?? $state) : null),
                    TextEntry::make('venue')
                        ->label(__('Deprecated venue/reception'))
                        ->visible(fn (Lead $record): bool => filled($record->venue)),
                    TextEntry::make('venueRecord.name')
                        ->label(__('Venue/reception (already defined)')),
                    TextEntry::make('ceremony_location')
                        ->label(__('Ceremony location')),
                    TextEntry::make('estimated_timings')
                        ->label(__('Estimated timings')),
                    TextEntry::make('additional_events')
                        ->label(__('Additional events'))
                        ->columnSpanFull(),
                    TextEntry::make('ceremony_details')
                        ->label(__('Ceremony details'))
                        ->columnSpanFull(),
                ]),
            Section::make(__('Style and notes'))
                ->icon('heroicon-o-swatch')
                ->columns(2)
                ->schema([
                    TextEntry::make('style_description')
                        ->label(__('Wedding style'))
                        ->columnSpanFull(),
                    TextEntry::make('internal_notes')
                        ->label(__('Internal notes'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeads::route('/'),
            'create' => Pages\CreateLead::route('/create'),
            'view' => Pages\ViewLead::route('/{record}'),
            'edit' => Pages\EditLead::route('/{record}/edit'),
            'documents' => Pages\ManageLeadDocuments::route('/{record}/documents'),
            'follow-ups' => Pages\ManageLeadFollowUps::route('/{record}/follow-ups'),
            'proposal' => Pages\ViewLeadProposal::route('/{record}/proposal'),
            'moodboard-studio' => Pages\LeadMoodboardStudio::route('/{record}/moodboard-studio'),
            'contract' => Pages\ViewLeadContract::route('/{record}/contract'),
            'form-data' => Pages\ViewLeadFormData::route('/{record}/form-data'),
            'budget-composition' => Pages\ViewLeadBudgetComposition::route('/{record}/budget-composition'),
        ];
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return [
            NavigationItem::make('Details')
                ->icon('heroicon-o-pencil-square')
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.edit'))
                ->url(static::getUrl('edit', ['record' => $page->getRecord()])),
            NavigationItem::make('Documents')
                ->icon('heroicon-o-paper-clip')
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.documents'))
                ->url(static::getUrl('documents', ['record' => $page->getRecord()])),
            NavigationItem::make('Follow up')
                ->icon('heroicon-o-clock')
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.follow-ups'))
                ->url(static::getUrl('follow-ups', ['record' => $page->getRecord()])),
            NavigationItem::make('Questionnaire')
                ->icon('heroicon-o-document-text')
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.form-data'))
                ->url(static::getUrl('form-data', ['record' => $page->getRecord()])),
            NavigationItem::make('Budget composition')
                ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                ->icon('heroicon-o-banknotes')
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.budget-composition'))
                ->url(static::getUrl('budget-composition', ['record' => $page->getRecord()])),
            NavigationItem::make('Proposal')
                ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                ->icon('heroicon-o-document-check')
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.proposal'))
                ->url(static::getUrl('proposal', ['record' => $page->getRecord()])),
            NavigationItem::make('Contract')
                ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                ->icon('heroicon-o-document-text')
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.contract'))
                ->url(static::getUrl('contract', ['record' => $page->getRecord()])),
        ];
    }
}
