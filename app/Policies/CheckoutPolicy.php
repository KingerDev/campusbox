<?php

namespace App\Policies;

use App\Models\Checkout;
use App\Models\User;

class CheckoutPolicy
{
    public function update(User $user, Checkout $checkout): bool
    {
        return $checkout->user_id === $user->id;
    }
}
