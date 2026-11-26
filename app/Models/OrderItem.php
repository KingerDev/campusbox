<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'commission_rate' => 'decimal:4',
            'regular_price' => 'decimal:2',
            'options' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Vybrané voľby jedným riadkom, napr. „Veľká · Parmezán navyše“. */
    public function optionsLabel(): string
    {
        return collect($this->options ?? [])->pluck('n')->join(' · ');
    }
}
