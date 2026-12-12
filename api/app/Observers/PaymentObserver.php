<?php

namespace App\Observers;

use App\Models\Payment;
use App\Services\FirebaseRealtimeNotifier;
use App\Services\RayoflowNotifier;

class PaymentObserver
{
    public function created(Payment $payment): void
    {
        // Chatbot y API: theadmin /payments escucha Firebase RTDB.
        FirebaseRealtimeNotifier::notifyNewPayment($payment);
    }

    public function updated(Payment $payment): void
    {
        // Cada rechazo avisa, también si el cliente reenvió el comprobante y se vuelve a rechazar.
        if (
            $payment->wasChanged('payment_status')
            && strtolower((string) $payment->payment_status) === 'failed'
            && $payment->order_id
            && $payment->order
        ) {
            RayoflowNotifier::paymentRejected($payment->order, $payment);
        }
    }
}
