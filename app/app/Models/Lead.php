<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HidesAmountsFromCollaborators;
use App\Support\Language;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Lead extends Model
{
    use HidesAmountsFromCollaborators;
    use BelongsToOrganization, SoftDeletes;

    public const SOURCE_OPTIONS = [
        'email' => 'Email',
        'whatsapp' => 'WhatsApp',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'wedding_portals' => 'Wedding portals',
        'la_lista_portal' => 'La Lista portal',
        'website_form' => 'Website form',
        'past_wedding_guest' => 'Guest from a past wedding',
        'word_of_mouth' => 'Word of mouth',
        'other' => 'Other',
    ];

    public const CEREMONY_TYPE_OPTIONS = [
        'religious' => 'Religious',
        'civil' => 'Civil',
        'symbolic' => 'Symbolic',
    ];

    public const LOCATION_REQUEST_TYPE_OPTIONS = [
        'stay_and_event' => 'Stay + event',
        'event_only' => 'Event only',
    ];

    public const STATUS_OPTIONS = [
        'new' => 'New',
        'under_review' => 'Under review',
        'proposal_sent' => 'Proposal sent',
        'call_scheduled' => 'Call scheduled',
        'confirmed' => 'Confirmed',
        'transferred' => 'Transferred',
        'rejected' => 'Rejected',
        'lost' => 'Lost',
    ];

    public const EVALUATION_OUTCOME_OPTIONS = [
        'yes' => 'Yes',
        'no' => 'No',
        'maybe' => 'Maybe',
    ];

    public const PROPOSAL_RESPONSE_OPTIONS = [
        'awaiting' => 'Awaiting reply',
        'changes_requested' => 'Changes requested',
        'accepted' => 'Accepted',
        'approved' => 'Approved',
    ];

    private const RESTRICTED_AMOUNT_FIELDS = [
        'budget_amount', 'welcome_event_estimate', 'farewell_event_estimate', 'form_payload', 'public_form_hash',
        'budget_vendors', 'budget_wedding_planner', 'budget_wedding_planner_extra_services',
        'budget_wedding_planner_special_packages', 'proposal_content', 'proposal_wedding_planning_service',
        'proposal_layout', 'proposal_notes_log', 'contract_content',
    ];

    protected $fillable = [
        'requested_at',
        'source',
        'event_type_id',
        'couple_name',
        'preferred_language',
        'proposal_language',
        'contract_language',
        'first_name',
        'last_name',
        'email',
        'phone',
        'nationality',
        'city',
        'country',
        'address',
        'secondary_first_name',
        'secondary_last_name',
        'secondary_email',
        'secondary_phone',
        'secondary_nationality',
        'estimated_guest_count',
        'wedding_period',
        'wedding_date',
        'desired_region',
        'ceremony_type',
        'ceremony_details',
        'location_request_type',
        'venue_id',
        'venue',
        'ceremony_location',
        'estimated_timings',
        'additional_events',
        'budget_amount',
        'venue_included_in_budget',
        'welcome_event_included_in_budget',
        'farewell_event_included_in_budget',
        'welcome_event_estimate',
        'farewell_event_estimate',
        'style_description',
        'status',
        'evaluation_outcome',
        'public_form_hash',
        'form_sent_at',
        'form_completed_at',
        'send_automatic_follow_up',
        'follow_up_days',
        'follow_up_sent_at',
        'form_payload',
        'budget_vendors',
        'budget_wedding_planner',
        'budget_wedding_planner_extra_services',
        'budget_wedding_planner_special_packages',
        'proposal_sent_at',
        'proposal_response_status',
        'proposal_response_at',
        'proposal_notes_log',
        'proposal_content',
        'proposal_wedding_planning_service',
        'proposal_images_json_config',
        'proposal_template_id',
        'proposal_layout',
        'contract_sent_at',
        'contract_received_at',
        'contract_content',
        'signed_contract_document_id',
        'internal_notes',
    ];

    protected $casts = [
        'requested_at' => 'date',
        'event_type_id' => 'integer',
        'venue_id' => 'integer',
        'budget_amount' => 'decimal:2',
        'venue_included_in_budget' => 'boolean',
        'welcome_event_included_in_budget' => 'boolean',
        'farewell_event_included_in_budget' => 'boolean',
        'welcome_event_estimate' => 'decimal:2',
        'farewell_event_estimate' => 'decimal:2',
        'form_sent_at' => 'datetime',
        'form_completed_at' => 'datetime',
        'send_automatic_follow_up' => 'boolean',
        'follow_up_days' => 'integer',
        'follow_up_sent_at' => 'datetime',
        'form_payload' => 'array',
        'budget_vendors' => 'array',
        'budget_wedding_planner' => 'array',
        'budget_wedding_planner_extra_services' => 'array',
        'budget_wedding_planner_special_packages' => 'array',
        'proposal_sent_at' => 'datetime',
        'proposal_response_at' => 'datetime',
        'proposal_notes_log' => 'array',
        'proposal_images_json_config' => 'array',
        'proposal_layout' => 'array',
        'contract_sent_at' => 'datetime',
        'contract_received_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Lead $lead): void {
            if (! $lead->event_type_id) {
                $lead->event_type_id = EventType::weddingId($lead->organization_id);
            }

            if (blank($lead->public_form_hash)) {
                $lead->public_form_hash = Str::lower(Str::random(32));
            }

            if ($lead->proposal_sent_at || filled($lead->proposal_content) || filled($lead->proposal_layout) || filled($lead->proposal_wedding_planning_service)) {
                $lead->proposal_language ??= $lead->materialLanguage()->value;
            }

            if ($lead->contract_sent_at || $lead->contract_received_at || filled($lead->contract_content)) {
                $lead->contract_language ??= $lead->materialLanguage()->value;
            }
        });
    }

    public function project(): HasOne
    {
        return $this->hasOne(Project::class);
    }

    public function materialLanguage(): Language
    {
        return Language::resolve($this->preferred_language);
    }

    public function proposalLanguage(): Language
    {
        return Language::resolve($this->proposal_language ?? $this->preferred_language);
    }

    public function contractLanguage(): Language
    {
        return Language::resolve($this->contract_language ?? $this->preferred_language);
    }

    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class)->withTrashed();
    }

    public function venueRecord(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'venue_id');
    }

    public function venueDisplayName(): ?string
    {
        return $this->venueRecord?->name ?: $this->venue;
    }

    public function venueDisplayLocality(): ?string
    {
        return $this->venueRecord?->loc_locality
            ?: $this->venueRecord?->city
            ?: $this->venueDisplayName();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(LeadDocument::class);
    }

    public function signedContractDocument(): BelongsTo
    {
        return $this->belongsTo(LeadDocument::class, 'signed_contract_document_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(LeadFollowUp::class);
    }

    protected function publicFormUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): string => route('public.lead-form.show', $this->public_form_hash),
        );
    }
}
