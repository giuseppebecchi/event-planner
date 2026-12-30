<?php

namespace App\Models;

use App\Support\Language;
use Illuminate\Contracts\Translation\HasLocalePreference;
use App\Support\ActiveOrganization;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, HasLocalePreference
{
    public const NAVIGATION_MODULES = [
        'leads' => 'Leads',
        'lead-stats' => 'Lead statistics',
        'projects' => 'Projects',
        'commissions' => 'Commissions',
        'calendar' => 'Calendar',
        'suppliers' => 'Suppliers (Setup)',
        'config' => 'Config (Setup)',
    ];

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'customer_portal_welcomed_at',
        'notification_enabled',
        'interface_locale',
        'allowed_project_modules',
        'allowed_navigation_modules',
        'can_view_amounts',
        'can_send_lead_proposal',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'customer_portal_welcomed_at' => 'datetime',
            'notification_enabled' => 'boolean',
            'allowed_project_modules' => 'array',
            'allowed_navigation_modules' => 'array',
            'can_view_amounts' => 'boolean',
            'can_send_lead_proposal' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function preferredLocale(): string
    {
        return Language::resolve($this->interface_locale)->value;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function save(array $options = [])
    {
        if (! $this->exists) {
            $this->organization_id ??= app(ActiveOrganization::class)->organization?->id
                ?? auth()->user()?->organization_id ?? Organization::firstWorkspace()->id;
        }

        if ($this->exists && ! $this->isDirty([
            'role_id', 'organization_id', 'allowed_project_modules', 'allowed_navigation_modules',
            'can_view_amounts', 'can_send_lead_proposal',
        ])) {
            return parent::save($options);
        }

        $role = Role::find($this->role_id)?->name;
        if ($role !== Role::COLLABORATOR) {
            $this->allowed_project_modules = null;
            $this->allowed_navigation_modules = null;
            $this->can_view_amounts = true;
            $this->can_send_lead_proposal = true;
        }

        if ($role !== Role::ADMIN || ($this->exists && ! $this->isDirty(['role_id', 'organization_id']))) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options): bool {
            $organization = Organization::query()->lockForUpdate()->findOrFail($this->organization_id);
            $limit = $organization->subscriptions()->active()->with('plan')->lockForUpdate()->first()?->plan?->max_admin_users;
            if ($limit !== null && $organization->adminUsers()->limit($limit)->lockForUpdate()->pluck('users.id')->count() >= $limit) {
                throw ValidationException::withMessages(['role_id' => __('This plan allows at most :limit Admin users.', ['limit' => $limit])]);
            }

            return parent::save($options);
        });
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')->from('users')
                    ->whereColumn('users.id', 'project_user.user_id')
                    ->whereColumn('users.organization_id', 'projects.organization_id');
            })
            ->withTimestamps();
    }

    public function roleName(): ?string
    {
        return $this->role?->name;
    }

    public function isSuperAdmin(): bool
    {
        return $this->roleName() === Role::SUPER_ADMIN;
    }

    public function isAdmin(): bool
    {
        return $this->roleName() === Role::ADMIN;
    }

    public function isCollaborator(): bool
    {
        return $this->roleName() === Role::COLLABORATOR;
    }

    public function isCustomer(): bool
    {
        return $this->roleName() === Role::CUSTOMER;
    }

    public function canManageUsers(): bool
    {
        return $this->isSuperAdmin() || $this->isAdmin();
    }

    public function canAccessProjectModule(string $module): bool
    {
        return ! $this->isCollaborator() || $this->allowed_project_modules === null
            || in_array($module, $this->allowed_project_modules, true);
    }

    public function canAccessNavigationModule(string $module): bool
    {
        return ! $this->isCollaborator() || $this->allowed_navigation_modules === null
            || in_array($module, $this->allowed_navigation_modules, true);
    }

    public function canViewAmounts(): bool
    {
        return ! $this->isCollaborator() || ($this->can_view_amounts ?? true);
    }

    public function canSendLeadProposal(): bool
    {
        return ! $this->isCollaborator() || ($this->can_send_lead_proposal ?? true);
    }

    public function canManageProjectSupplierDetails(): bool
    {
        return $this->canViewAmounts() && $this->canAccessProjectModule('budget') && $this->canAccessProjectModule('suppliers')
            && $this->canAccessProjectModule('documents') && $this->canAccessProjectModule('checklist');
    }

    public function canOperateUnderPlan(Organization $organization): bool
    {
        if (! $this->isAdmin()) {
            return true;
        }

        $limit = $organization->activeSubscription?->plan?->max_admin_users;

        return $limit === null || $organization->adminUsers()->where('users.id', '<=', $this->id)->count() <= $limit;
    }

    public function customerProjectsCount(): int
    {
        return $this->projects()->count();
    }
}
