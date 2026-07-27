<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'description', 'min_price'])]
class Service extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'min_price' => 'decimal:2',
        ];
    }
}
