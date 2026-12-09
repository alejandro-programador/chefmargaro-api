<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\RayoflowNotifier;

class OrderObserver
{
    public function updated(Order $order): void
    {
        // Pago aprobado: PaymentController pasa la orden a payment_verified.
        if ($order->wasChanged('order_status')) {
            RayoflowNotifier::orderStatusChanged($order);
        }

        // Pago rechazado: PaymentController copia payment_status = failed a la orden.
        if ($order->wasChanged('payment_status') && strtolower((string) $order->payment_status) === 'failed') {
            RayoflowNotifier::paymentRejected($order);
        }
    }
}
