<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $business = $this->business;
        $regular = $this->items->sum(fn (OrderItem $i) => $i->quantity * (float) ($i->regular_price ?? $i->unit_price));
        $paid = $this->items->sum(fn (OrderItem $i) => $i->quantity * (float) $i->unit_price);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'kind' => $this->isMenu() ? 'menu' : 'zachrana',
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'active' => $this->status->isActive(),
            'reason' => $this->reason,
            'fulfilment' => $this->fulfilment,
            'delivery_address' => $this->delivery_address,
            'eta' => $this->eta,
            'pickup_date' => $this->pickup_date->toDateString(),
            'pickup_from' => $this->pickupFrom(),
            'pickup_to' => $this->pickupTo(),
            'pickup_at' => $this->pickupAt()->toIso8601String(),
            'ordered_at' => $this->ordered_at->toIso8601String(),
            'total_cents' => Money::cents($this->total),
            'delivery_fee_cents' => Money::cents($this->delivery_fee),
            'saved_cents' => Money::cents($regular - $paid),
            'refunded_cents' => $this->refunded_amount !== null ? Money::cents($this->refunded_amount) : null,
            'payment_method' => $this->payment_method,
            'items' => $this->items->map(fn (OrderItem $i) => [
                'name' => $i->name,
                'quantity' => $i->quantity,
                'options' => $i->optionsLabel() ?: null,
                'total_cents' => Money::cents($i->quantity * (float) $i->unit_price),
            ])->all(),
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
                'address' => $business->shortAddress(),
                'latitude' => $business->latitude,
                'longitude' => $business->longitude,
                'phone' => $business->phone,
                'pickup_instructions' => $business->pickup_instructions,
                'delivery_by' => $business->delivery_by,
            ],
            'can_cancel' => $this->canBeCancelledByStudent(),
            'cancel_deadline' => $this->cancelDeadline()->toIso8601String(),
            'auto_refund_at' => $this->autoRefundAt()->toIso8601String(),
            'can_report' => $this->report === null
                && ($this->status->isActive() || ($this->status === OrderStatus::Issued && $this->pickup_date->isToday())),
            'can_rate' => $this->status === OrderStatus::Issued && $this->rating === null,
            'rating' => $this->rating?->stars,
        ];
    }
}
