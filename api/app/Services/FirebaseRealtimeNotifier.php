<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Avisa al panel (admin) por Firebase RTDB cuando hay un pago nuevo o cuando una orden
 * se crea o cambia, para que /payments y /orders se refresquen sin F5.
 * Equivale a notifyNewPayment() de theweb, para que el chatbot también avise.
 */
class FirebaseRealtimeNotifier
{
    public static function notifyNewPayment(Payment $payment): void
    {
        $paymentId = (int) ($payment->payment_id ?? 0);
        if ($paymentId <= 0) {
            return;
        }

        $payload = [
            'payment_id' => $paymentId,
            'created_at' => (int) round(microtime(true) * 1000),
        ];
        $orderId = (int) ($payment->order_id ?? 0);
        if ($orderId > 0) {
            $payload['order_id'] = $orderId;
        }

        self::push('payments', $payload, ['payment_id' => $paymentId]);
    }

    /** Orden nueva o con cambios (estado, pago, delivery...): /orders la vuelve a pedir y la actualiza. */
    public static function notifyOrderChanged(Order $order): void
    {
        $orderId = (int) ($order->order_id ?? 0);
        if ($orderId <= 0) {
            return;
        }

        self::push('orders', [
            'order_id' => $orderId,
            'created_at' => (int) round(microtime(true) * 1000),
        ], ['order_id' => $orderId]);
    }

    /** @param  array<string, int>  $context */
    private static function push(string $node, array $payload, array $context): void
    {
        if (! (bool) config('services.firebase.enabled', true)) {
            return;
        }

        $databaseUrl = rtrim((string) config('services.firebase.database_url'), '/');
        if ($databaseUrl === '') {
            return;
        }

        $url = $databaseUrl.'/'.$node.'.json';
        $auth = trim((string) config('services.firebase.auth_token'));
        if ($auth !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?').'auth='.urlencode($auth);
        }

        $send = function () use ($url, $payload, $node, $context) {
            try {
                $response = Http::timeout(5)
                    ->acceptJson()
                    ->asJson()
                    ->post($url, $payload);

                if ($response->failed()) {
                    Log::warning('Firebase no recibió el aviso de '.$node, $context + [
                        'http' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 300),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('No se pudo conectar con Firebase para '.$node, $context + [
                    'error' => $e->getMessage(),
                ]);
            }
        };

        // No atrasa la respuesta del checkout (WhatsApp / web).
        if (app()->runningInConsole()) {
            $send();
        } else {
            app()->terminating($send);
        }
    }
}
