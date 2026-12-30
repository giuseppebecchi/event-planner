<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactInquiry extends Model
{
    use HasUlids, Prunable;

    public const PURPOSES = [
        'info' => 'Information',
        'quote' => 'Quote request',
        'trial' => 'Trial activation request',
        'other' => 'Other',
    ];

    protected $fillable = ['purpose', 'contact_name', 'email', 'phone', 'company_name', 'vat_number', 'message', 'language'];

    protected $casts = ['notified_at' => 'datetime', 'approved_at' => 'datetime', 'invited_at' => 'datetime'];

    public function isTrial(): bool
    {
        return $this->purpose === 'trial';
    }

    public function trialAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trial_admin_id');
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90))
            ->whereNotNull('notified_at')
            ->where(fn (Builder $query) => $query->whereNull('approved_at')->orWhereNotNull('invited_at')->orWhereNull('trial_admin_id'));
    }
}
