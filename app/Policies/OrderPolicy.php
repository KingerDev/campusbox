<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /** Študent vidí a mení len vlastné objednávky. */
    public function view(User $user, Order $order): bool
    {
        return $order->user_id !== null && $order->user_id === $user->id;
    }

    public function update(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }
}
