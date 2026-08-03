<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'employee_id', 'date_from', 'date_to',
    'start_time', 'end_time', 'reason', 'is_active', 'created_by',
])]
class EmployeeBlock extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'date_from' => 'date',
            'date_to' => 'date',
            'is_active' => 'boolean',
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
     * A deactivated block imposes no constraint at all — it stays only as a
     * record of what was blocked and why.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCoveringDate(Builder $query, string $date): Builder
    {
        return $query->whereDate('date_from', '<=', $date)
            ->whereDate('date_to', '>=', $date);
    }

    /**
     * A block with no time window covers entire days. This is the distinction the
     * whole conflict predicate turns on, so it lives in one place.
     */
    public function isFullDay(): bool
    {
        return blank($this->start_time) || blank($this->end_time);
    }
}
