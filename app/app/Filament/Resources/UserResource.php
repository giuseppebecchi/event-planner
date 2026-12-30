<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Project;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\ActiveOrganization;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class UserResource extends Resource
{
    use \App\Filament\Resources\Concerns\TranslatesResourceLabels;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $pluralModelLabel = 'Users';

    protected static ?string $modelLabel = 'User';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Config';

    protected static ?int $navigationSort = 10;

    public static function canViewAny(): bool
    {
        return static::activeOrganizationId() !== null && (auth()->user()?->canManageUsers() ?? false);
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny() && (int) $record->organization_id === static::activeOrganizationId()
            && (! $record->isSuperAdmin() || auth()->user()?->isSuperAdmin());
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record) && ! $record->isSuperAdmin() && $record->getKey() !== auth()->id();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('users.organization_id', static::activeOrganizationId());
    }

    public static function activeOrganizationId(): ?int
    {
        return app(ActiveOrganization::class)->organization?->id ?? auth()->user()?->organization_id;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('User'))
                ->columns(2)
                ->schema([
                    Components\TextInput::make('name')
                        ->required()
                        ->maxLength(255),
                    Components\TextInput::make('email')
                        ->email()
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                    Components\Select::make('role_id')
                        ->label(__('Role'))
                        ->options(fn (): array => Role::query()->when(! auth()->user()?->isSuperAdmin(),
                            fn (Builder $query) => $query->where('name', '!=', Role::SUPER_ADMIN))->orderBy('id')->pluck('name', 'id')->all())
                        ->rule(fn () => Rule::exists('roles', 'id')->when(! auth()->user()?->isSuperAdmin(),
                            fn ($rule) => $rule->whereNot('name', Role::SUPER_ADMIN)))
                        ->disabled(fn (?User $record): bool => $record?->isSuperAdmin() ?? false)
                        ->required()->live(),
                    Components\TextInput::make('password')
                        ->password()
                        ->revealable()
                        ->dehydrated(fn ($state): bool => filled($state))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->maxLength(255),
                    Components\Toggle::make('notification_enabled')
                        ->label(__('Notifications enabled'))
                        ->helperText(__('Receive operational notifications from the portal.'))
                        ->default(false),
                    Components\Select::make('projects')
                        ->label(__('Assigned projects'))
                        ->relationship('projects', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('projects.organization_id', static::activeOrganizationId()))
                        ->rules(['array'])
                        ->nestedRecursiveRules([Rule::exists('projects', 'id')->where('organization_id', static::activeOrganizationId())])
                        ->multiple()
                        ->preload()
                        ->searchable()
                        ->options(fn (): array => Project::query()->where('organization_id', static::activeOrganizationId())->orderBy('name')->pluck('name', 'id')->all())
                        ->columnSpanFull(),
                ]),
            Section::make(__('Menu modules'))
                ->visible(fn (Get $get): bool => static::collaboratorRoleSelected($get('role_id')))
                ->schema([
                    Components\Select::make('navigation_module_access')->label(__('Menu module access'))
                        ->options(['all' => __('All modules'), 'selected' => __('Selected modules only')])
                        ->default('all')->required()->live(),
                    Components\CheckboxList::make('allowed_navigation_modules')->label(__('Allowed menu modules'))
                        ->options(array_map('__', User::NAVIGATION_MODULES))->columns(3)
                        ->nestedRecursiveRules([Rule::in(array_keys(User::NAVIGATION_MODULES))])
                        ->visible(fn (Get $get): bool => $get('navigation_module_access') === 'selected'),
                ]),
            Section::make(__('Project sections'))
                ->visible(fn (Get $get): bool => static::collaboratorRoleSelected($get('role_id')))
                ->schema([
                    Components\Select::make('project_module_access')->label(__('Project module access'))
                        ->options(['all' => __('All modules'), 'selected' => __('Selected modules only')])
                        ->default('all')->required()->live(),
                    Components\CheckboxList::make('allowed_project_modules')->label(__('Allowed project modules'))
                        ->options(array_map('__', SubscriptionPlan::PROJECT_MODULES))->columns(3)
                        ->nestedRecursiveRules([Rule::in(array_keys(SubscriptionPlan::PROJECT_MODULES))])
                        ->visible(fn (Get $get): bool => $get('project_module_access') === 'selected'),
                ]),
            Section::make(__('Operational permissions'))
                ->visible(fn (Get $get): bool => static::collaboratorRoleSelected($get('role_id')))
                ->columns(2)
                ->schema([
                    Components\Toggle::make('can_view_amounts')->label(__('View amounts'))
                        ->helperText(__('Controls financial fields and access to budgets and documents generated with prices.'))
                        ->default(true),
                    Components\Toggle::make('can_send_lead_proposal')->label(__('Send lead proposals and quotes'))
                        ->helperText(__('Allows downloading client PDFs and marking a lead proposal as sent.'))
                        ->default(true),
                ]),
        ]);
    }

    protected static function collaboratorRoleSelected(mixed $roleId): bool
    {
        return $roleId !== null && Role::find($roleId)?->name === Role::COLLABORATOR;
    }

    public static function prepareUserData(array $data): array
    {
        $data['allowed_project_modules'] = ($data['project_module_access'] ?? 'all') === 'selected'
            ? array_values(array_intersect(array_keys(SubscriptionPlan::PROJECT_MODULES), $data['allowed_project_modules'] ?? []))
            : null;
        $data['allowed_navigation_modules'] = ($data['navigation_module_access'] ?? 'all') === 'selected'
            ? array_values(array_intersect(array_keys(User::NAVIGATION_MODULES), $data['allowed_navigation_modules'] ?? []))
            : null;
        unset($data['project_module_access'], $data['navigation_module_access'], $data['organization_id']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('role.name')->label(__('Role'))->badge()->sortable(),
                IconColumn::make('notification_enabled')
                    ->label(__('Notifications'))
                    ->boolean()
                    ->sortable(),
                TextColumn::make('projects.name')->label(__('Projects'))->listWithLineBreaks()->limitList(3),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
