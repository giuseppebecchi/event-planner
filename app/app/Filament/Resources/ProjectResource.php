<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\HasVenueFormFields;
use App\Filament\Resources\ProjectResource\Pages;
use App\Models\EventType;
use App\Models\Lead;
use App\Models\Project;
use App\Support\Language;
use App\Support\ProjectCapacityExceeded;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;

class ProjectResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    use HasVenueFormFields;

    protected static ?string $model = Project::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static ?string $navigationLabel = 'Projects';

    protected static ?string $pluralModelLabel = 'Projects';

    protected static ?string $modelLabel = 'Project';

    protected static ?int $navigationSort = 2;

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        if (! auth()->user()?->isCustomer()) {
            foreach ($items as $item) {
                $item->group('Projects')->label(__('Lists'));
            }
        }

        return $items;
    }

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        if (! $user?->isCustomer()) {
            return $user?->canAccessNavigationModule('projects') ?? true;
        }

        return $user->customerProjectsCount() !== 1;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user?->isCustomer()) {
            return $query->whereHas('users', fn (Builder $query): Builder => $query->whereKey($user->id));
        }

        return $query->withoutGlobalScopes([
            SoftDeletingScope::class,
        ]);
    }

    public static function canCreate(): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public static function canEdit(Model $record): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public static function canDelete(Model $record): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public static function canDeleteAny(): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public static function canRestore(Model $record): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public static function canRestoreAny(): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public static function canForceDelete(Model $record): bool
    {
        return ! auth()->user()?->isCustomer();
    }

    public static function canForceDeleteAny(): bool
    {
        return ! auth()->user()?->isCustomer();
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
                    Group::make()
                        ->columnSpan([
                            'default' => 1,
                            'xl' => 1,
                        ])
                        ->schema([
                            Section::make(__('Event info'))
                                ->columns(4)
                                ->schema([
                                    Components\TextInput::make('name')
                                        ->label(__('Event name'))
                                        ->required()
                                        ->maxLength(255),
                                    Components\Select::make('status')
                                        ->label(__('Event status'))
                                        ->options(array_map('__', Project::STATUS_OPTIONS))
                                        ->default('proposal')
                                        ->required(),
                                    Components\Select::make('event_type_id')
                                        ->label(__('Event type'))
                                        ->relationship('eventType', 'name', fn (Builder $query): Builder => $query->orderBy('order'))
                                        ->default(fn (): ?int => EventType::weddingId())
                                        ->searchable()
                                        ->preload()
                                        ->required(),
                                    Components\Select::make('preferred_language')
                                        ->label(__('Couple communications and materials'))
                                        ->options(fn (?Project $record): array => Language::options() + (
                                            $record?->preferred_language === 'fr' ? ['fr' => __('French (English fallback)')] : []
                                        ))
                                        ->placeholder(__('Use lead language or English'))
                                        ->selectablePlaceholder(fn (string $operation): bool => $operation === 'create')
                                        ->searchable(),
                                    Components\Select::make('lead_id')
                                        ->label(__('Related lead'))
                                        ->visible(fn (): bool => auth()->user()?->canAccessNavigationModule('leads') ?? true)
                                        ->relationship('lead', 'couple_name')
                                        ->searchable()
                                        ->preload(),
                                    Grid::make(4)
                                        ->schema([
                                            Components\DatePicker::make('event_date')
                                                ->label(__('Event date'))
                                                ->native(false),
                                            Components\Select::make('time_format')
                                                ->label(__('Time format'))
                                                ->options(array_map('__', Project::TIME_FORMAT_OPTIONS))
                                                ->default('12h')
                                                ->required(),
                                            Components\TextInput::make('wedding_period')
                                                ->label(__('Wedding period or month'))
                                                ->maxLength(255),
                                            Components\Checkbox::make('event_spans_multiple_days')
                                                ->label(__('Event spans multiple days'))
                                                ->live(),
                                            Components\DatePicker::make('event_start_date')
                                                ->label(__('Start date'))
                                                ->visible(fn (callable $get): bool => (bool) $get('event_spans_multiple_days'))
                                                ->required(fn (callable $get): bool => (bool) $get('event_spans_multiple_days'))
                                                ->live()
                                                ->native(false),
                                            Components\DatePicker::make('event_end_date')
                                                ->label(__('End date'))
                                                ->visible(fn (callable $get): bool => (bool) $get('event_spans_multiple_days'))
                                                ->required(fn (callable $get): bool => (bool) $get('event_spans_multiple_days'))
                                                ->afterOrEqual('event_start_date')
                                                ->minDate(fn (callable $get): ?string => filled($get('event_start_date')) ? (string) $get('event_start_date') : null)
                                                ->defaultFocusedDate(fn (callable $get): ?string => filled($get('event_start_date')) ? Carbon::parse($get('event_start_date'))->addDay()->toDateString() : null)
                                                ->native(false),
                                        ])
                                        ->columnSpanFull(),
                                    Components\TextInput::make('region')
                                        ->label(__('Region'))
                                        ->maxLength(255),
                                    Components\TextInput::make('locality')
                                        ->label(__('Locality'))
                                        ->maxLength(255),
                                    Components\TextInput::make('estimated_guest_count')
                                        ->label(__('Estimated guests'))
                                        ->visible(fn (): bool => auth()->user()?->canAccessProjectModule('guests') ?? true)
                                        ->numeric()
                                        ->minValue(0),
                                    Components\TextInput::make('final_guest_count')
                                        ->label(__('Final guest count'))
                                        ->visible(fn (): bool => auth()->user()?->canAccessProjectModule('guests') ?? true)
                                        ->numeric()
                                        ->minValue(0),
                                    Components\TextInput::make('budget_amount')
                                        ->label(__('Couple budget'))
                                        ->visible(fn (): bool => (auth()->user()?->canAccessProjectModule('budget') ?? true)
                                            && (auth()->user()?->canViewAmounts() ?? true))
                                        ->numeric()
                                        ->prefix('EUR')
                                        ->step('0.01')
                                        ->minValue(0),
                                    Components\Toggle::make('venue_included_in_budget')
                                        ->label(__('Venue included in budget'))
                                        ->visible(fn (): bool => auth()->user()?->canAccessProjectModule('budget') ?? true),
                                    Components\TextInput::make('logistics_notes')
                                        ->label(__('Logistics notes'))
                                        ->columnSpan(2),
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
                        ]),

                    Group::make()
                        ->columnSpan([
                            'default' => 1,
                            'xl' => 1,
                        ])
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
                                        ->required()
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
                            View::make('filament.resources.project-resource.pages.partials.customer-credentials')
                                ->visible(fn (string $operation): bool => $operation === 'edit'),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('Event'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('eventType.name')
                    ->label(__('Event type'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('lead.couple_name')
                    ->label(__('Lead'))
                    ->visible(fn (): bool => auth()->user()?->canAccessNavigationModule('leads') ?? true)
                    ->searchable(),
                TextColumn::make('last_name')
                    ->label(__('Partner 1'))
                    ->state(fn (Project $record): string => $record->mainContactName())
                    ->searchable(),
                TextColumn::make('secondary_last_name')
                    ->label(__('Partner 2'))
                    ->state(fn (Project $record): string => $record->secondaryContactName())
                    ->searchable(),
                TextColumn::make('region')
                    ->label(__('Region'))
                    ->searchable(),
                TextColumn::make('event_date')
                    ->label(__('Date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('estimated_guest_count')
                    ->label(__('Estimated guests'))
                    ->visible(fn (): bool => auth()->user()?->canAccessProjectModule('guests') ?? true)
                    ->numeric(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge(),
            ])
            ->filters([
                TrashedFilter::make(),
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(array_map('__', Project::STATUS_OPTIONS)),
                SelectFilter::make('event_type_id')
                    ->label(__('Event type'))
                    ->relationship('eventType', 'name'),
                SelectFilter::make('lead_id')
                    ->label(__('Lead'))
                    ->visible(fn (): bool => auth()->user()?->canAccessNavigationModule('leads') ?? true)
                    ->options(fn (): array => Lead::query()->orderBy('couple_name')->pluck('couple_name', 'id')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (): bool => ! auth()->user()?->isCustomer()),
                RestoreAction::make()->using(function (Project $record): bool {
                    try {
                        return $record->restore();
                    } catch (ProjectCapacityExceeded $exception) {
                        Notification::make()->title(__('Project could not be restored'))->body($exception->getMessage())->warning()->send();

                        return false;
                    }
                })->failureNotification(null),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ])->visible(fn (): bool => ! auth()->user()?->isCustomer()),
            ])
            ->defaultSort('event_date', 'asc');
    }

    public static function normalizeEventDateFormData(array $data): array
    {
        $eventDate = $data['event_date'] ?? null;
        $spansMultipleDays = (bool) ($data['event_spans_multiple_days'] ?? false);

        if ($spansMultipleDays) {
            $data['event_start_date'] = filled($data['event_start_date'] ?? null) ? $data['event_start_date'] : $eventDate;
            $data['event_end_date'] = filled($data['event_end_date'] ?? null) ? $data['event_end_date'] : $data['event_start_date'];
        } else {
            $data['event_start_date'] = $eventDate;
            $data['event_end_date'] = $eventDate;
        }

        unset($data['event_spans_multiple_days']);

        return $data;
    }

    public static function eventSpansMultipleDaysFromFormData(array $data): bool
    {
        if (blank($data['event_start_date'] ?? null) || blank($data['event_end_date'] ?? null)) {
            return false;
        }

        return ! Carbon::parse($data['event_start_date'])->isSameDay(Carbon::parse($data['event_end_date']));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'view' => Pages\ViewProject::route('/{record}'),
            'checklist' => Pages\ViewProjectChecklist::route('/{record}/checklist'),
            'calendar' => Pages\ViewProjectCalendar::route('/{record}/calendar'),
            'timeline' => Pages\ViewProjectTimeline::route('/{record}/timeline'),
            'recap' => Pages\ViewProjectRecap::route('/{record}/recap'),
            'layouts' => Pages\ViewProjectLayouts::route('/{record}/layouts'),
            'website' => Pages\ManageProjectWebsite::route('/{record}/website'),
            'layout-edit' => Pages\EditProjectLayout::route('/{record}/layouts/{seatingPlan}'),
            'layout-assign' => Pages\AssignProjectLayout::route('/{record}/layouts/{seatingPlan}/assign'),
            'moodboard' => Pages\ViewProjectMoodboard::route('/{record}/moodboard'),
            'moodboard-studio' => Pages\ProjectMoodboardStudio::route('/{record}/moodboard-studio'),
            'guests' => Pages\ViewProjectGuests::route('/{record}/guests'),
            'guests-rsvp-configuration' => Pages\ManageProjectRsvpConfiguration::route('/{record}/guests/rsvp-configuration'),
            'guests-rsvp-responses' => Pages\ViewProjectRsvpResponses::route('/{record}/guests/rsvp-responses'),
            'budget' => Pages\ViewProjectBudget::route('/{record}/budget'),
            'budget-scouting' => Pages\ManageProjectBudgetCategory::route('/{record}/budget/{categoryBudget}'),
            'suppliers' => Pages\ViewProjectSuppliers::route('/{record}/suppliers'),
            'documents' => Pages\ViewProjectDocuments::route('/{record}/documents'),
            'supplier-manage' => Pages\ManageProjectSupplier::route('/{record}/suppliers/{proposal}/manage'),
            'budget-manage' => Pages\ManageProjectConfirmedSupplier::route('/{record}/budget/{categoryBudget}/manage'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
