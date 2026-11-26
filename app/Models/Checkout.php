<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rozpracovaná platba. Objednávka z nej vznikne až po úspešnej platbe. */
class Checkout extends Model
{
    // Sumu, stav ani väzbu na objednávku nikdy neberieme z požiadavky – nastavuje ich len server.
    protected $fillable = ['user_id', 'business_id', 'payload', 'amount', 'payment_method'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'amount' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
