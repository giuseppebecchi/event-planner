<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HidesAmountsFromCollaborators;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HidesAmountsFromCollaborators;
    use BelongsToOrganization;

    public const STATUS_PAID = 'paid';
    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_OPTIONS = [
        self::STATUS_PAID => 'Paid',
        self::STATUS_UNPAID => 'Unpaid',
    ];

    private const RESTRICTED_AMOUNT_FIELDS = [
        'amount',
    ];

    protected $fillable = [
        'project_id',
        'supplier_id',
        'category_budget_supplier_id',
        'payment_mode_id',
        'reason',
        'amount',
        'due_date',
        'payment_status',
        'paid_at',
        'payment_reminder_sent_at',
        'invoice_reference',
        'payment_receipt_document_id',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'due_date' => 'date',
        'paid_at' => 'date',
        'payment_reminder_sent_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function categoryBudgetSupplier(): BelongsTo
    {
        return $this->belongsTo(CategoryBudgetSupplier::class);
    }

    public function paymentMode(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class);
    }

    public function paymentReceiptDocument(): BelongsTo
    {
        return $this->belongsTo(ProjectDocument::class, 'payment_receipt_document_id');
    }
}
