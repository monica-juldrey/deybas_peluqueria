<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'document', 'email', 'phone', 'notes'])]
class Client extends Model
{
    use HasFactory;

    public function attentions(): HasMany
    {
        return $this->hasMany(Attention::class);
    }
}
