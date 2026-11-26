<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rating extends Model
{
    public const TAGS = ['Veľa jedla', 'Chutné', 'Rýchly výdaj', 'Milá obsluha', 'Malá porcia'];

    protected $fillable = ['order_id', 'user_id', 'business_id', 'stars', 'tags'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'stars' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
