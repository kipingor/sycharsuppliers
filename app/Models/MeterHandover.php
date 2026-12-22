<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A meter passing from one account holder to the next, on a sale or a change of tenant.
 */
class MeterHandover extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'meter_id',
        'from_account_id',
        'to_account_id',
        'handover_date',
        'meter_reading_id',
        'final_billing_period',
        'final_billing_id',
        'transferred_amount',
        'transferred_billing_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'handover_date' => 'date',
        'transferred_amount' => 'decimal:2',
    ];

    public function meter(): BelongsTo
    {
        return $this->belongsTo(Meter::class);
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id')->withTrashed();
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id')->withTrashed();
    }

    public function reading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class, 'meter_reading_id');
    }

    public function finalBilling(): BelongsTo
    {
        return $this->belongsTo(Billing::class, 'final_billing_id');
    }

    public function transferredBilling(): BelongsTo
    {
        return $this->belongsTo(Billing::class, 'transferred_billing_id');
    }

    /** Handovers whose closing usage still has to go on this account's bill for the period. */
    public function scopeAwaitingFinalBill($query, int $accountId, string $period)
    {
        return $query->where('from_account_id', $accountId)
            ->where('final_billing_period', $period)
            ->whereNotNull('meter_reading_id')
            ->whereDoesntHave('finalBilling', fn ($q) => $q->where('status', '!=', 'voided'));
    }

    /** Debt taken over by this account that is not on one of its bills yet. */
    public function scopeAwaitingTransferredDebt($query, int $accountId)
    {
        return $query->where('to_account_id', $accountId)
            ->where('transferred_amount', '>', 0)
            ->whereDoesntHave('transferredBilling', fn ($q) => $q->where('status', '!=', 'voided'));
    }
}
