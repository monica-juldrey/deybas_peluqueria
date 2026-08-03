<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'attention_id', 'service_id', 'employee_id', 'employee_payment_id',
    'estimated_price', 'final_price', 'description',
    'commission_rate', 'commission_amount', 'duration_minutes',
])]
class AttentionService extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'estimated_price' => 'decimal:2',
            'final_price' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'duration_minutes' => 'integer',
        ];
    }

    public function attention(): BelongsTo
    {
        return $this->belongsTo(Attention::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    /**
     * The settlement that already paid this service, if any. A non-null stamp is
     * what excludes the service from every future payroll run.
     */
    public function employeePayment(): BelongsTo
    {
        return $this->belongsTo(EmployeePayment::class, 'employee_payment_id');
    }

    public function additives(): HasMany
    {
        return $this->hasMany(AttentionServiceAdditive::class);
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(AttentionServiceDiscount::class);
    }

    public function getTotalAdditivesAttribute(): float
    {
        return (float) $this->additives->sum('price');
    }

    public function getTotalDiscountsAttribute(): float
    {
        return (float) $this->discounts->sum('amount');
    }

    public function getSubtotalAttribute(): float
    {
        return (float) $this->final_price + $this->total_additives - $this->total_discounts;
    }
}
