<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Avisa al panel (theadmin) por Firebase RTDB cuando hay un pago nuevo.
 * Equivale a notifyNewPayment() de theweb, para que el chatbot también
 * refresque /payments sin F5.
 */
class FirebaseRealtimeNotifier
{
    public static function notifyNewPayment(Payment $payment): void
    {
        if (! (bool) config('services.firebase.enabled', true)) {
            return;
        }

        $databaseUrl = rtrim((string) config('services.firebase.database_url'), '/');
        if ($databaseUrl === '') {
            return;
        }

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

        $url = $databaseUrl.'/payments.json';
        $auth = trim((string) config('services.firebase.auth_token'));
        if ($auth !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?').'auth='.urlencode($auth);
        }

        $send = function () use ($url, $payload, $paymentId) {
            try {
                $response = Http::timeout(5)
                    ->acceptJson()
                    ->asJson()
                    ->post($url, $payload);

                if ($response->failed()) {
                    Log::warning('Firebase no avisó el pago nuevo', [
                        'payment_id' => $paymentId,
                        'http' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 300),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('No se pudo conectar con Firebase para el pago nuevo', [
                    'payment_id' => $paymentId,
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
