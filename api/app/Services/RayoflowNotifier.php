<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Support\OrderStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Avisa a Rayoflow cuando cambia el estado de un pedido (WhatsApp al cliente
 * + CRM del verificador) y cuando un pago queda aprobado (pickup o delivery).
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

    /**
     * Registra el pedido aprobado (pickup o delivery) en el CRM del verificador.
     */
    public static function paymentApproved(Order $order, Payment $payment, ?string $tracking = null): void
    {
        $url = trim((string) config('services.rayoflow.delivery_approved_url'));
        $secret = trim((string) config('services.rayoflow.secret'));
        if ($url === '' || $secret === '') {
            return;
        }

        $order->loadMissing(['customer', 'branch', 'orderItems.product', 'orderItems.combo', 'orderItems.extra']);
        $payload = self::crmPayload($order, $payment, $tracking, 'aprobado');

        self::dispatch($url, $secret, $payload, 'pago aprobado');
    }

    private static function notify(Order $order, string $status, $paymentId = null): void
    {
        $url = trim((string) config('services.rayoflow.order_status_url'));
        $secret = trim((string) config('services.rayoflow.secret'));
        if ($url === '' || $secret === '') {
            return;
        }

        $phone = trim((string) ($order->customer_phone ?: ($order->customer?->phone ?? '')));
        if ($phone === '') {
            Log::info('Rayoflow: pedido sin teléfono, no se avisa el estado', ['order_id' => $order->order_id, 'status' => $status]);

            return;
        }

        $order->loadMissing(['customer', 'branch', 'orderItems.product', 'orderItems.combo', 'orderItems.extra']);
        $payment = null;
        if ($paymentId) {
            $payment = Payment::query()->find($paymentId);
        }
        if (! $payment) {
            $payment = $order->payments()->latest('payment_id')->first();
        }

        $payload = self::crmPayload($order, $payment, $order->xetux_tracking_number, $status);
        $payload['order_id'] = $order->order_id;
        $payload['order_status'] = $status;
        $payload['customer_label'] = self::customerText($status, $order->delivery_type);
        $payload['phone'] = $phone;
        $payload['xetux_tracking_number'] = $order->xetux_tracking_number;
        $payload['payment_id'] = $paymentId ?: ($payment?->payment_id);
        $payload['tracking_link'] = $order->tracking_token
            ? rtrim((string) config('app.frontend_url', 'http://localhost:3000'), '/').'/order-tracking/'.$order->tracking_token
            : null;
        $payload['changed_at'] = now()->toIso8601String();

        self::dispatch($url, $secret, $payload, 'estado');
    }

    /**
     * @return array<string, mixed>
     */
    private static function crmPayload(Order $order, ?Payment $payment, ?string $tracking, string $status): array
    {
        $deliveryType = strtolower((string) ($order->delivery_type ?? ''));
        if ($deliveryType !== 'delivery' && $deliveryType !== 'pickup') {
            $deliveryType = $deliveryType ?: 'pickup';
        }

        $lines = $order->orderItems
            ->map(function ($item) {
                $name = $item->product?->name
                    ?? $item->combo?->name
                    ?? $item->extra?->name
                    ?? 'Item';

                return trim($name.' x'.(int) ($item->quantity ?? 1));
            })
            ->filter()
            ->values()
            ->all();

        $address = collect([
            $order->notes,
            $order->customer?->address ?? null,
        ])->filter()->implode('. ');

        return [
            'company_email' => (string) config('services.rayoflow.company_email', 'user@chefmargaro.com'),
            'external_order_id' => (string) $order->order_id,
            'order_id' => (string) $order->order_id,
            'payment_id' => $payment ? (string) $payment->payment_id : null,
            'branch_name' => $order->branch?->name,
            'sede' => $order->branch?->name,
            'fulfillment' => $deliveryType,
            'delivery_type' => $deliveryType,
            'customer_name' => $order->customer?->name,
            'phone' => $order->customer_phone ?: ($order->customer?->phone ?? null),
            'amount' => (string) $order->total_amount,
            'detail' => implode(', ', $lines),
            'delivery_address' => $address,
            'xetux_tracking' => $tracking ?: $order->xetux_tracking_number,
            'status' => $status,
            'order_status' => $status,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function dispatch(string $url, string $secret, array $payload, string $label): void
    {
        $send = function () use ($url, $secret, $payload, $label) {
            try {
                $response = Http::timeout(12)
                    ->acceptJson()
                    ->withHeaders(['X-Rayoflow-Secret' => $secret])
                    ->post($url, $payload);

                if ($response->failed()) {
                    Log::warning('Rayoflow no procesó el aviso de '.$label, [
                        'order_id' => $payload['order_id'] ?? $payload['external_order_id'] ?? null,
                        'status' => $payload['order_status'] ?? $payload['status'] ?? null,
                        'http' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 500),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('No se pudo conectar con Rayoflow ('.$label.')', [
                    'order_id' => $payload['order_id'] ?? $payload['external_order_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        if (app()->runningInConsole()) {
            $send();
        } else {
            app()->terminating($send);
        }
    }
}
