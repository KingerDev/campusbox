<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jednorazový kód: obnova hesla (reset) alebo overenie univerzitného e‑mailu (student, aj s odkazom). */
class LoginCode extends Model
{
    public const MAX_ATTEMPTS = 5;

    protected $fillable = ['purpose', 'email', 'user_id', 'code_hash', 'token_hash', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        return $this->consumed_at === null && $this->expires_at->isFuture() && $this->attempts < self::MAX_ATTEMPTS;
    }
}
