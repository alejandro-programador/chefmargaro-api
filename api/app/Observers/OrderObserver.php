<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\FirebaseRealtimeNotifier;
use App\Services\RayoflowNotifier;
use Illuminate\Support\Facades\Log;

class OrderObserver
{
    public function created(Order $order): void
    {
        FirebaseRealtimeNotifier::notifyOrderChanged($order);
    }

    public function updated(Order $order): void
    {
        FirebaseRealtimeNotifier::notifyOrderChanged($order);

        // Incluye el pago aprobado: PaymentController pasa la orden a payment_verified.
        // El pago rechazado lo avisa PaymentObserver.
        if ($order->wasChanged('order_status')) {
            RayoflowNotifier::orderStatusChanged($order);

            // El aviso de arriba solo cubre unos estados (y clientes con teléfono): «completada», por ejemplo, no llegaba.
            // Pedidos de RayoFlow necesita el estado nuevo siempre, para que ambos paneles muestren lo mismo.
            try {
                RayoflowNotifier::orderSynced($order);
            } catch (\Throwable $e) {
                Log::warning('Rayoflow: no se pudo sincronizar el pedido', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            }
        }
    }
}
