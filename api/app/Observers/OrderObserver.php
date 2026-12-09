<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\RayoflowNotifier;

class OrderObserver
{
    public function updated(Order $order): void
    {
        if ($order->wasChanged('order_status')) {
            RayoflowNotifier::orderStatusChanged($order);
        }
    }
}
