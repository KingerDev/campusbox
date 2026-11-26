<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'pickup_date' => 'date',
            'status' => OrderStatus::class,
            'total' => 'decimal:2',
            'commission' => 'decimal:2',
            'ordered_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'ready_at' => 'datetime',
            'issued_at' => 'datetime',
            'closed_at' => 'datetime',
            'delivery_fee' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rating(): HasOne
    {
        return $this->hasOne(Rating::class);
    }

    public function report(): HasOne
    {
        return $this->hasOne(OrderReport::class);
    }

    public function isMenu(): bool
    {
        return $this->items->contains('type', 'menu');
    }

    /** Začiatok okna výdaja (len študentské menu; záchrana sa vydáva priebežne až do konca). */
    public function pickupFrom(): ?string
    {
        return $this->pickup_from ?: ($this->isMenu() ? trim(explode('–', $this->business->menu_slot)[0] ?? '') ?: null : null);
    }

    /** Koniec výdaja: uložený pri objednávke, pri starších objednávkach podľa aktuálneho nastavenia podniku. */
    public function pickupTo(): string
    {
        return $this->pickup_to ?: ($this->isMenu()
            ? (trim(explode('–', $this->business->menu_slot)[1] ?? '') ?: '23:59')
            : $this->business->rescueUntil());
    }

    public function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($this->pickup_date->toDateString().' '.$time);
    }

    /** Kedy má študent prísť: čas od podniku (eta), inak začiatok okna, inak koniec výdaja. */
    public function pickupAt(): CarbonImmutable
    {
        return $this->at($this->eta ?: ($this->pickupFrom() ?: $this->pickupTo()));
    }

    /** Dokedy sa dá potvrdená objednávka zadarmo zrušiť (30 min pred výdajom). */
    public function cancelDeadline(): CarbonImmutable
    {
        return $this->pickupAt()->subMinutes((int) config('campusbox.cancel_minutes_before'));
    }

    /** Ak podnik jedlo dovtedy nevydá, peniaze sa vrátia automaticky. */
    public function autoRefundAt(): CarbonImmutable
    {
        return $this->at($this->pickupTo())->addMinutes((int) config('campusbox.auto_refund_minutes_after'));
    }

    public function canBeCancelledByStudent(): bool
    {
        return $this->status === OrderStatus::New
            || ($this->status === OrderStatus::Preparing && now()->lessThan($this->cancelDeadline()));
    }

    public function scopeToday(Builder $query): void
    {
        $query->whereDate('pickup_date', today());
    }

    public function isDelivery(): bool
    {
        return $this->fulfilment === 'delivery';
    }

    /** Krátky popis obsahu, napr. „1× Polievka, 2× Balíček prekvapenie“. */
    public function itemsLabel(): string
    {
        return $this->items->map(fn (OrderItem $i) => $i->quantity.'× '.($i->type === 'menu' ? 'Menu · ' : '').$i->name.($i->optionsLabel() ? ' ('.$i->optionsLabel().')' : ''))->join(', ');
    }

    public function quantity(): int
    {
        return (int) $this->items->sum('quantity');
    }

    /** Vygeneruje kód KV‑xxxx, ktorý je v daný deň v podniku unikátny. */
    public static function generateCode(int $businessId, string $date): string
    {
        do {
            $code = 'KV-'.str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (self::where('business_id', $businessId)->whereDate('pickup_date', $date)->where('code', $code)->exists());

        return $code;
    }
}
