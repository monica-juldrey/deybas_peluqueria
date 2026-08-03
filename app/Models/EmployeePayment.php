<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'employee_id', 'date_from', 'date_to',
    'total_invoiced', 'percentage', 'commission_amount',
    'loan_deduction', 'net_paid', 'paid_at', 'notes', 'created_by',
])]
class EmployeePayment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'date_from' => 'date',
            'date_to' => 'date',
            'total_invoiced' => 'decimal:2',
            'percentage' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'loan_deduction' => 'decimal:2',
            'net_paid' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The services this settlement paid for — the stamp is what makes them
     * ineligible for any future run.
     */
    public function attentionServices(): HasMany
    {
        return $this->hasMany(AttentionService::class, 'employee_payment_id');
    }

    public function loanAllocations(): HasMany
    {
        return $this->hasMany(EmployeePaymentLoan::class);
    }
}
