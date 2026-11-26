<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReport extends Model
{
    /** Dôvod => [text pre podnik, peniaze sa vracajú hneď]. */
    public const REASONS = [
        'nepripravene' => ['Balíček nebol pripravený', true],
        'zatvorene' => ['Podnik bol zatvorený', true],
        'obsah' => ['Obsah nesedel s ponukou', false],
        'ine' => ['Iný problém', false],
    ];

    protected $fillable = ['order_id', 'user_id', 'reason', 'note', 'refunded'];

    protected function casts(): array
    {
        return ['refunded' => 'boolean', 'resolved_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
