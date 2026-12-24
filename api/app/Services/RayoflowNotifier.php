<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Support\OrderComanda;
use App\Support\OrderStatus;
use App\Support\PaymentStatusLink;
use App\Support\PublicStorageUrl;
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

    /**
     * Copia el pedido completo en el listado de Pedidos de RayoFlow (solo CRM, sin WhatsApp).
     * Se llama al crear el pedido y en cada cambio del pago; RayoFlow actualiza la misma fila.
     */
    public static function orderSynced(Order $order): void
    {
        $url = trim((string) config('services.rayoflow.order_sync_url'));
        $secret = trim((string) config('services.rayoflow.secret'));
        if ($url === '' || $secret === '') {
            return;
        }

        $payload = self::syncPayload($order);
        $payload['changed_at'] = now()->toIso8601String();

        self::dispatch($url, $secret, $payload, 'pedido');
    }

    /**
     * El pedido tal como lo guarda RayoFlow en Pedidos. Lo usan el aviso y el listado que RayoFlow consulta.
     *
     * @return array<string, mixed>
     */
    public static function syncPayload(Order $order): array
    {
        $order->loadMissing(['customer', 'branch', 'orderItems.product', 'orderItems.combo', 'orderItems.extra']);
        $payment = $order->relationLoaded('payments')
            ? $order->payments->sortByDesc('payment_id')->first()
            : $order->payments()->latest('payment_id')->first();

        return self::crmPayload($order, $payment, $order->xetux_tracking_number, (string) $order->order_status);
    }

    /** Estado del pago más reciente; sin pagos, el que guarda la orden. */
    public static function paymentState(Order $order, ?Payment $payment): string
    {
        return strtolower(trim((string) ($payment?->payment_status ?: $order->payment_status ?: 'pending')));
    }

    /** Enlace de Google Maps: el punto del mapa si existe; si no, la dirección escrita. */
    public static function mapsUrl(?string $deliveryType, $latitude, $longitude, ?string $address): ?string
    {
        if (strtolower(trim((string) $deliveryType)) !== 'delivery') {
            return null;
        }
        if (is_numeric($latitude) && is_numeric($longitude) && ((float) $latitude !== 0.0 || (float) $longitude !== 0.0)) {
            return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(((float) $latitude).','.((float) $longitude));
        }
        $address = trim((string) $address);

        return $address === '' ? null : 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address);
    }

    public static function adminOrderUrl(Order $order): string
    {
        $base = rtrim((string) config('services.rayoflow.admin_url', 'https://admin.chefmargaro.com'), '/');

        return $base.'/orders?pedido='.$order->order_id;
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
                    ?? $item->extra?->title
                    ?? 'Item';

                return trim($name.' x'.(int) ($item->quantity ?? 1));
            })
            ->filter()
            ->values()
            ->all();

        $address = collect([
            $order->delivery_address ?? null,
            $order->delivery_reference ?? null,
            $order->notes,
            $order->customer?->address ?? null,
        ])->map(fn ($part) => trim((string) $part))->filter()->unique()->implode('. ');
        $trackingLink = $order->tracking_token
            ? rtrim((string) config('app.frontend_url', 'http://localhost:3000'), '/').'/order-tracking/'.$order->tracking_token
            : null;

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
            // Comanda completa (rolls, salsas, bebidas, preferencias) para el verificador.
            'comanda' => OrderComanda::text($order),
            'delivery_address' => $address,
            'xetux_tracking' => $tracking ?: $order->xetux_tracking_number,
            'status' => $status,
            'order_status' => $status,
            // Estados reales y por separado: RayoFlow los muestra en dos columnas.
            'order_state' => strtolower((string) ($order->order_status ?: 'pending_payment')),
            'payment_state' => self::paymentState($order, $payment),
            'ordered_at' => $order->order_date?->toIso8601String() ?? $order->created_at?->toIso8601String(),
            'tracking_link' => $trackingLink,
            'payment_link' => PaymentStatusLink::existing($payment, (float) $order->total_amount),
            'maps_url' => self::mapsUrl($deliveryType, $order->delivery_latitude ?? null, $order->delivery_longitude ?? null, $order->delivery_address ?? null),
            'admin_url' => self::adminOrderUrl($order),
            // Para copiar el pedido y descargar el comprobante (o la foto del billete) desde RayoFlow.
            'payment_method' => $payment?->payment_method,
            'payment_reference' => $payment?->payment_reference_number ?: ($payment?->reference_number ?: null),
            'proof_url' => PublicStorageUrl::normalize($payment?->proof_image_url),
            'cash_amount' => $payment?->payment_method === 'cash' ? ($payment->cash_amount ?? null) : null,
            // Vuelto que el delivery entrega al cliente: en dólares y en bolívares (tasa euro del pago).
            'change_amount' => $payment?->payment_method === 'cash' ? (float) ($payment->change_amount ?? 0) : null,
            'change_amount_bs' => self::changeInBs($payment),
        ];
    }

    private static function changeInBs(?Payment $payment): ?float
    {
        if (! $payment || $payment->payment_method !== 'cash') {
            return null;
        }
        $change = (float) ($payment->change_amount ?? 0);
        if ($change <= 0) {
            return null;
        }

        $rate = (float) ($payment->exchange_rate ?? 0);
        if ($rate <= 0) {
            try {
                $rate = (float) (app(BcvExchangeRateService::class)->fetch()['eur_value'] ?? 0);
            } catch (\Throwable $e) {
                return null;
            }
        }

        return $rate > 0 ? round($change * $rate, 2) : null;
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
