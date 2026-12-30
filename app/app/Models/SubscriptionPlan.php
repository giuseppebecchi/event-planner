<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    public const AGENCY = 'Agency';

    public const PROJECT_MODULES = [
        'budget' => 'Budget',
        'suppliers' => 'Suppliers',
        'documents' => 'Documents',
        'checklist' => 'Checklist',
        'calendar' => 'Calendar',
        'timeline' => 'Timeline',
        'moodboard' => 'Moodboard',
        'moodboard-studio' => 'Moodboard AI',
        'guests' => 'Guests',
        'layouts' => 'Layout & Seating',
        'website' => 'Website',
        'recap' => 'Recap',
    ];

    protected $fillable = ['name', 'max_active_projects', 'max_admin_users', 'monthly_price', 'annual_price', 'project_modules', 'is_active'];

    protected $casts = [
        'max_active_projects' => 'integer',
        'max_admin_users' => 'integer',
        'monthly_price' => 'decimal:2',
        'annual_price' => 'decimal:2',
        'project_modules' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(fn (self $plan) => $plan->project_modules = array_keys(self::PROJECT_MODULES));
    }

    public function priceFor(string $cycle): string
    {
        return $cycle === 'annual' ? $this->annual_price : $this->monthly_price;
    }
}
