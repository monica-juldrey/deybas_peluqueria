<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'client_id', 'scheduled_date', 'scheduled_time', 'scheduled_end_time',
    'status', 'estimated_total', 'final_total', 'notes',
    'cancelled_reason', 'cancelled_by_user_id', 'cancelled_at',
])]
class Attention extends Model
{
    use HasFactory;

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'scheduled_end_time' => 'datetime:H:i',
            'estimated_total' => 'decimal:2',
            'final_total' => 'decimal:2',
            'closed_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Fix A (centralized invariant): no transition to a payable status
     * (closed/paid) is allowed while scheduled_date is NULL — otherwise the
     * payroll eligibility predicate (NULL BETWEEN is false in MySQL) could
     * silently drop the service. Legacy date-less rows are repaired by the
     * rollout-gate backfill; until then, close is a 422 and cancel is the
     * documented cleanup exit.
     */
    protected static function booted(): void
    {
        static::saving(function (Attention $attention) {
            if (
                is_null($attention->scheduled_date)
                && in_array($attention->status, [self::STATUS_CLOSED, self::STATUS_PAID], true)
            ) {
                abort(422, 'Debe establecer una fecha programada antes de cerrar la atención.');
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(AttentionService::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function getTotalPaidAttribute(): float
    {
        return (float) $this->payments->sum('amount');
    }

    public function getBalanceAttribute(): float
    {
        return (float) $this->final_total - $this->total_paid;
    }
}
