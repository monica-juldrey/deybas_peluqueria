<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['attention_service_id', 'discount_id', 'amount', 'reason'])]
class AttentionServiceDiscount extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function attentionService()
    {
        return $this->belongsTo(AttentionService::class);
    }

    public function discount()
    {
        return $this->belongsTo(Discount::class);
    }
}
