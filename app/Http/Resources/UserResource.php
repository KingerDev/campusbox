<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'university' => $this->university,
            'delivery_address' => $this->delivery_address,
            'student' => [
                'verified' => $this->isVerifiedStudent(),
                'method' => $this->student_method,
                'until' => $this->student_verified_until?->toDateString(),
            ],
            'notifications' => [
                'nearby' => $this->notify_nearby,
                'favorites' => $this->notify_favorites,
                'reminder' => $this->notify_reminder,
            ],
        ];
    }
}
