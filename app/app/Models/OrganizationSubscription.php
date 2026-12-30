<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class OrganizationSubscription extends Model
{
    public const TRIAL = 'trial';

    public const DEFAULT_TRIAL_DAYS = 10;

    public const BILLING_CYCLES = ['monthly' => 'Monthly', 'annual' => 'Annual', self::TRIAL => 'Trial'];

    public const PAYMENT_STATUSES = [
        'pending' => 'Pending',
        'paid' => 'Paid',
        'waived' => 'Waived',
        'refunded' => 'Refunded',
    ];

    private const ACTIVE_PAYMENT_STATUSES = ['paid', 'waived'];

    protected $fillable = [
        'subscription_plan_id', 'billing_cycle', 'starts_on', 'ends_on', 'amount',
        'payment_status', 'paid_on', 'payment_reference', 'cancelled_at', 'notes',
        'trial_project_id', 'discount_code_id',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'paid_on' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function trialProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'trial_project_id')->withoutGlobalScopes(['organization', 'trialProject'])->withTrashed();
    }

    public function isTrial(): bool
    {
        return $this->billing_cycle === self::TRIAL;
    }

    public static function activateTrial(Organization $organization, int $days, ?int $projectId = null): self
    {
        if ($days < 1 || $days > 365) {
            throw ValidationException::withMessages(['trial_days' => __('Enter a trial duration between 1 and 365 days.')]);
        }

        $today = today();

        return $organization->subscriptions()->create([
            'billing_cycle' => self::TRIAL,
            'starts_on' => $today,
            'ends_on' => $today->copy()->addDays($days - 1),
            'trial_project_id' => $projectId,
        ]);
    }

    public function amountAfterDiscount(DiscountCode $discount): string
    {
        $price = $this->plan->priceFor($this->billing_cycle);
        $cents = (int) round((float) $price * 100);

        return number_format(($cents - $discount->discountInCents($cents)) / 100, 2, '.', '');
    }

    public function scopeActive(Builder $query, ?string $date = null): Builder
    {
        $date ??= today()->toDateString();

        return $query->whereNull('cancelled_at')
            ->where('starts_on', '<=', $date)
            ->where('ends_on', '>=', $date)
            ->whereIn('payment_status', self::ACTIVE_PAYMENT_STATUSES);
    }

    public function scopeAwaitingActivationEmail(Builder $query): Builder
    {
        return $query->active()->where('billing_cycle', '!=', self::TRIAL)
            ->whereNotNull('activation_email_requested_at')->whereNull('activation_email_sent_at');
    }

    public function status(): string
    {
        $today = today();

        return match (true) {
            $this->cancelled_at !== null => 'Cancelled',
            $this->ends_on->lt($today) => 'Expired',
            $this->starts_on->gt($today) => 'Scheduled',
            ! in_array($this->payment_status, self::ACTIVE_PAYMENT_STATUSES, true) => 'Awaiting payment',
            default => 'Active',
        };
    }

    public function save(array $options = [])
    {
        return $this->getConnection()->transaction(function () use ($options): bool {
            $organization = Organization::query()->lockForUpdate()->findOrFail($this->organization_id);

            if ($this->ends_on->lt($this->starts_on)) {
                throw ValidationException::withMessages(['ends_on' => __('The end date must be on or after the start date.')]);
            }

            if ($this->isTrial()) {
                $this->prepareTrial($organization);
            } else {
                if ($this->plan === null) {
                    throw ValidationException::withMessages(['subscription_plan_id' => __('Select a subscription plan.')]);
                }
                if (! $this->exists && $this->discount_code_id !== null) {
                    $this->applyDiscount();
                }
            }

            if (! $this->cancelled_at && self::query()
                ->where('organization_id', $this->organization_id)
                ->when($this->exists, fn ($query) => $query->whereKeyNot($this->getKey()))
                ->whereNull('cancelled_at')
                ->where('starts_on', '<=', $this->ends_on->toDateString())
                ->where('ends_on', '>=', $this->starts_on->toDateString())
                ->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['starts_on' => __('This period overlaps another subscription for the company.')]);
            }

            if (! $this->isTrial() && ! $this->cancelled_at && $this->ends_on->gte(today())
                && in_array($this->payment_status, self::ACTIVE_PAYMENT_STATUSES, true)
                && (! $this->exists || $this->isDirty(['payment_status', 'subscription_plan_id', 'starts_on', 'ends_on']))) {
                $limit = $this->plan->max_admin_users;
                if ($limit !== null && $organization->adminUsers()->limit($limit + 1)->lockForUpdate()->pluck('users.id')->count() > $limit) {
                    throw ValidationException::withMessages(['payment_status' => __('This plan allows at most :limit Admin users. Reduce the number before activating the subscription.', ['limit' => $limit])]);
                }
            }

            if (! $this->isTrial() && $this->activation_email_requested_at === null
                && (! $this->exists || $this->isDirty(['payment_status', 'starts_on', 'ends_on']))) {
                $this->activation_email_requested_at = now();
            }

            return parent::save($options);
        });
    }

    private function prepareTrial(Organization $organization): void
    {
        if ($this->exists && $this->getRawOriginal('trial_project_id') !== null && $this->isDirty('trial_project_id')) {
            throw ValidationException::withMessages(['trial_project_id' => __('The trial project is already assigned.')]);
        }

        $projects = Project::withoutGlobalScopes(['organization', 'trialProject'])->where('organization_id', $organization->id);
        if ($this->trial_project_id !== null && $this->isDirty('trial_project_id') && ! (clone $projects)->whereKey($this->trial_project_id)->exists()) {
            throw ValidationException::withMessages(['trial_project_id' => __('Select a project belonging to this company.')]);
        }
        if (! $this->exists && $this->trial_project_id === null && $projects->exists()) {
            throw ValidationException::withMessages(['trial_project_id' => __('Select the project to include in the trial.')]);
        }

        $this->forceFill([
            'subscription_plan_id' => null,
            'discount_code_id' => null,
            'amount' => 0,
            'payment_status' => 'waived',
        ]);
    }

    private function applyDiscount(): void
    {
        $discount = DiscountCode::query()->available()->lockForUpdate()->find($this->discount_code_id);
        if (! $discount) {
            throw ValidationException::withMessages(['discount_code_id' => __('This discount code is not available.')]);
        }

        $price = (float) $this->plan->priceFor($this->billing_cycle);
        $amount = $this->amountAfterDiscount($discount);
        $this->forceFill([
            'amount' => $amount,
            'applied_discount_code' => $discount->code,
            'discount_amount' => round($price - (float) $amount, 2),
        ]);

        if ((float) $amount === 0.0 && $this->payment_status === 'pending') {
            $this->payment_status = 'waived';
        }
    }
}
