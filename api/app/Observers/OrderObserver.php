<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\RayoflowNotifier;

class OrderObserver
{
    public function updated(Order $order): void
    {
        // Incluye el pago aprobado: PaymentController pasa la orden a payment_verified.
        // El pago rechazado lo avisa PaymentObserver.
        if ($order->wasChanged('order_status')) {
            RayoflowNotifier::orderStatusChanged($order);
        }
    }
}
