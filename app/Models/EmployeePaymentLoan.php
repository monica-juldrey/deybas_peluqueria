<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of one settlement went against one loan.
 *
 * The admin types a single amount against the employee's consolidated debt and
 * the settlement spreads it across the open loans, oldest first. These rows are
 * that breakdown, and they are what EmployeeLoan::balance reads.
 */
#[Fillable(['employee_payment_id', 'employee_loan_id', 'amount'])]
class EmployeePaymentLoan extends Model
{
    use HasFactory;

    protected $table = 'employee_payment_loan';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(EmployeePayment::class, 'employee_payment_id');
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(EmployeeLoan::class, 'employee_loan_id');
    }
}
