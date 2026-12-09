<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Support\OrderStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Avisa a Rayoflow cuando cambia el estado de un pedido, para que el chatbot
 * le escriba al cliente por WhatsApp. Si Rayoflow falla, solo queda en el log.
 */
class RayoflowNotifier
{
    /** Aviso de pago rechazado; no es un order_status, se dispara cuando payment_status pasa a failed. */
    public const PAYMENT_REJECTED = 'payment_rejected';

    /**
     * Estados que se le avisan al cliente: pago aprobado, los pasos de delivery y retiro, y cancelado.
     * Rayoflow decide cuáles van solo a clientes del chatbot.
     *
     * @return list<string>
     */
    public static function notifiableStatuses(): array
    {
        return array_values(array_unique(array_merge(
            [OrderStatus::PAYMENT_VERIFIED],
            array_column(OrderStatus::adminOptionsFor('delivery'), 'value'),
            array_column(OrderStatus::adminOptionsFor('pickup'), 'value'),
            [OrderStatus::CANCELLED],
        )));
    }

    public static function customerText(string $status, ?string $deliveryType): string
    {
        if ($status === OrderStatus::CANCELLED) {
            return '❌ Pedido cancelado';
        }
        if ($status === self::PAYMENT_REJECTED) {
            return '❌ Pago rechazado';
        }

        return OrderStatus::customerLabel($status, $deliveryType);
    }

    public static function orderStatusChanged(Order $order): void
    {
        $status = strtolower((string) $order->order_status);
        if (in_array($status, self::notifiableStatuses(), true)) {
            self::notify($order, $status);
        }
    }

    /** El payment_id permite que el chatbot reciba el nuevo comprobante para este mismo pago. */
    public static function paymentRejected(Order $order, Payment $payment): void
    {
        self::notify($order, self::PAYMENT_REJECTED, $payment->payment_id);
    }

    private static function notify(Order $order, string $status, $paymentId = null): void
    {
        $url = (string) config('services.rayoflow.order_status_url');
        $secret = (string) config('services.rayoflow.secret');
        if ($url === '' || $secret === '') {
            return;
        }

        $phone = trim((string) $order->customer_phone);
        if ($phone === '') {
            Log::info('Rayoflow: pedido sin teléfono, no se avisa el estado', ['order_id' => $order->order_id, 'status' => $status]);

            return;
        }

        $payload = [
            'company_email' => (string) config('services.rayoflow.company_email'),
            'order_id' => $order->order_id,
            'order_status' => $status,
            'delivery_type' => $order->delivery_type,
            'customer_label' => self::customerText($status, $order->delivery_type),
            'phone' => $phone,
            'xetux_tracking_number' => $order->xetux_tracking_number,
            'branch_name' => $order->branch?->name,
            'payment_id' => $paymentId,
            'tracking_link' => $order->tracking_token
                ? rtrim((string) config('app.frontend_url', 'http://localhost:3000'), '/').'/order-tracking/'.$order->tracking_token
                : null,
            'changed_at' => now()->toIso8601String(),
        ];

        $send = function () use ($url, $secret, $payload) {
            try {
                $response = Http::timeout(8)
                    ->acceptJson()
                    ->withHeaders(['X-Rayoflow-Secret' => $secret])
                    ->post($url, $payload);

                if ($response->failed() || $response->json('sent') === false) {
                    Log::warning('Rayoflow no avisó el estado del pedido', [
                        'order_id' => $payload['order_id'],
                        'status' => $payload['order_status'],
                        'http' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 500),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('No se pudo conectar con Rayoflow para avisar el estado', [
                    'order_id' => $payload['order_id'],
                    'error' => $e->getMessage(),
                ]);
            }
        };

        // Se envía después de responderle al panel, para que el cambio de estado no espere a WhatsApp.
        if (app()->runningInConsole()) {
            $send();
        } else {
            app()->terminating($send);
        }
    }
}
