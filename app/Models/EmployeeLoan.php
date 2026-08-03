<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_id', 'amount', 'loan_date', 'description', 'created_by'])]
class EmployeeLoan extends Model
{
    use HasFactory;

    /**
     * Balance and paid-off state are DERIVED, never stored.
     *
     * A stored balance column would be a second source of truth that drifts the
     * first time a deduction is written without updating it. The allocations in
     * employee_payment_loan are the record; the balance is a view of them.
     */
    protected $appends = ['balance', 'is_paid_off'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'loan_date' => 'date',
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

    public function allocations(): HasMany
    {
        return $this->hasMany(EmployeePaymentLoan::class);
    }

    public function getBalanceAttribute(): float
    {
        // relationLoaded keeps this cheap in listings that eager-load allocations,
        // and correct in isolation when they do not.
        $deducted = $this->relationLoaded('allocations')
            ? $this->allocations->sum('amount')
            : $this->allocations()->sum('amount');

        return round((float) $this->amount - (float) $deducted, 2);
    }

    public function getIsPaidOffAttribute(): bool
    {
        return $this->balance <= 0;
    }

    /**
     * Loans with something still owed. Expressed as a subquery rather than
     * filtering in PHP so it composes with pagination and further constraints.
     */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereRaw(
            'employee_loans.amount > COALESCE((
                select sum(amount) from employee_payment_loan
                where employee_payment_loan.employee_loan_id = employee_loans.id
            ), 0)'
        );
    }

    /**
     * Total still owed by an employee across every loan — the figure the payroll
     * screen shows so the admin knows what can be deducted.
     */
    public static function outstandingTotalFor(int $employeeId): float
    {
        return (float) static::query()
            ->outstanding()
            ->where('employee_id', $employeeId)
            ->get()
            ->sum(fn (self $loan) => $loan->balance);
    }
}
