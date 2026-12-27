<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCheckoutOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Combo;
use App\Models\Customer;
use App\Models\Extra;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\BcvExchangeRateService;
use App\Services\DeliveryRequestService;
use App\Services\RayoflowNotifier;
use App\Services\XetuxOrderService;
use App\Support\PaymentMethods;
use App\Support\PaymentStatusLink;
use App\Support\PublicStorageUrl;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class CheckoutOrderController extends Controller
{
    /**
     * Vista previa del JSON que se enviará a Xetux (sin guardar ni enviar).
     */
    public function previewXetux(StoreCheckoutOrderRequest $request, XetuxOrderService $xetuxOrders)
    {
        try {
            $payload = $this->buildXetuxPayload($request->validated(), $xetuxOrders);

            return response()->json([
                'xetux_send_url' => config('xetux.send_url'),
                'xetux_payload' => $payload,
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function store(StoreCheckoutOrderRequest $request, XetuxOrderService $xetuxOrders, DeliveryRequestService $deliveryRequests)
    {
        $data = $request->validated();

        try {
            $this->ensureOrderContactColumns();
            $this->ensureOrderInvoiceColumns();
            $this->ensureOrderShippingColumn();
            $this->ensureOrderDeliveryColumns();
            $this->ensurePaymentCashColumn();
            $this->ensurePaymentRateColumns();
            [$order, $payment] = DB::transaction(function () use ($data, $request, $xetuxOrders, $deliveryRequests) {
                // El costo del delivery lo decide el servidor, no el navegador.
                $deliveryRequest = $deliveryRequests->checkOrder($data);
                $customer = $this->resolveCustomer($data);
                // Linkea combos/extras por xetux_product_id (pedidos WhatsApp/RayoFlow).
                $cartLines = $xetuxOrders->resolveCartLines($this->linkCatalogLines($data['cart_lines']));

                do {
                    $trackingToken = Str::random(32);
                } while (Order::where('tracking_token', $trackingToken)->exists());

                $order = Order::create([
                    'customer_id' => $customer->customer_id,
                    'branch_id' => $data['branch_id'],
                    'order_date' => now(),
                    'total_amount' => $data['total_amount'],
                    'payment_status' => 'pending',
                    'delivery_type' => $data['delivery_type'],
                    'order_status' => 'pending_payment',
                    'tracking_token' => $trackingToken,
                    'notes' => $data['notes'] ?? null,
                    'customer_phone' => trim((string) ($data['customer']['phone'] ?? '')) ?: null,
                    'customer_cedula' => preg_replace('/\D+/', '', (string) ($data['customer']['cedula'] ?? '')) ?: null,
                    'shipping_cost' => round((float) ($data['shipping_cost'] ?? 0), 2),
                ] + $this->invoiceFields($data) + $this->deliveryLocation($data));

                if ($deliveryRequest) {
                    $deliveryRequests->attachOrder($deliveryRequest, (int) $order->order_id);
                }

                foreach ($cartLines as $line) {
                    $this->createOrderItem($order->order_id, $line);
                }

                // No envía a Xetux aquí: queda pendiente hasta aprobar el pago en el admin.
                $payment = $this->storeCheckoutPayment($order, $data, $request);

                return [$order->fresh(), $payment];
            });

            $order->load(['customer', 'orderItems.combo', 'orderItems.extra', 'orderItems.product', 'payments']);
            $statusUrl = $payment ? PaymentStatusLink::forPayment($payment, (float) $order->total_amount) : null;

            // RayoFlow muestra el pedido desde que se crea, con el pago por verificar.
            try {
                RayoflowNotifier::orderSynced($order);
            } catch (\Throwable $e) {
                report($e);
            }

            return response()->json([
                'message' => 'Orden creada. Queda pendiente hasta que se apruebe el pago.',
                'order_id' => $order->order_id,
                'payment_id' => $payment?->payment_id,
                'status_url' => $statusUrl,
                'data' => new OrderResource($order),
            ], 201);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Error al procesar el pedido: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function buildXetuxPayload(array $data, XetuxOrderService $xetuxOrders): array
    {
        $customer = $this->customerForPreview($data);
        $cartLines = $xetuxOrders->resolveCartLines($this->linkCatalogLines($data['cart_lines']));

        $previewOrderId = ((int) Order::max('order_id')) + 1;
        $order = new Order([
            'total_amount' => $data['total_amount'],
            'notes' => $data['notes'] ?? null,
        ]);
        // order_id no es asignable en masa; sin esto la vista previa revienta al armar el id de Xetux.
        $order->order_id = $previewOrderId;

        return $xetuxOrders->buildPayload($order, $customer, $cartLines, $this->checkoutMeta($data));
    }

    protected function ensureOrderContactColumns(): void
    {
        if (Schema::hasColumn('orders', 'customer_cedula')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->string('customer_phone', 30)->nullable();
            $table->string('customer_cedula', 20)->nullable();
        });
    }

    protected function ensureOrderInvoiceColumns(): void
    {
        if (Schema::hasColumn('orders', 'invoice_requested')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('invoice_requested')->default(false);
            $table->string('invoice_rif', 30)->nullable();
            $table->string('invoice_name', 150)->nullable();
            $table->string('invoice_phone', 30)->nullable();
        });
    }

    /**
     * Datos de la factura personalizada; solo se guardan si el cliente la pidió.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function invoiceFields(array $data): array
    {
        $invoice = $data['invoice'] ?? [];
        if (empty($invoice['requested'])) {
            return ['invoice_requested' => false];
        }

        return [
            'invoice_requested' => true,
            'invoice_rif' => strtoupper(trim((string) ($invoice['rif'] ?? ''))) ?: null,
            'invoice_name' => trim((string) ($invoice['name'] ?? '')) ?: null,
            'invoice_phone' => trim((string) ($invoice['phone'] ?? '')) ?: null,
        ];
    }

    protected function ensureOrderDeliveryColumns(): void
    {
        if (Schema::hasColumn('orders', 'delivery_longitude')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'delivery_address')) {
                $table->string('delivery_address', 500)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_reference')) {
                $table->string('delivery_reference', 500)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_latitude')) {
                $table->decimal('delivery_latitude', 10, 7)->nullable();
            }
            $table->decimal('delivery_longitude', 10, 7)->nullable();
        });
    }

    /**
     * Tasa (euro BCV) del día del pago y el monto en bolívares en ese momento, para el reporte diario.
     */
    protected function ensurePaymentRateColumns(): void
    {
        if (Schema::hasColumn('payments', 'exchange_rate')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->decimal('amount_bs', 16, 2)->nullable();
        });
    }

    /**
     * @return array{exchange_rate: float, amount_bs: float}|array{}
     */
    protected function paymentRateFields(float $amount): array
    {
        try {
            $rate = (float) (app(BcvExchangeRateService::class)->fetch()['eur_value'] ?? 0);
        } catch (\Throwable $e) {
            return [];
        }
        if ($rate <= 0) {
            return [];
        }

        return ['exchange_rate' => $rate, 'amount_bs' => round($amount * $rate, 2)];
    }

    protected function ensurePaymentCashColumn(): void
    {
        if (Schema::hasColumn('payments', 'cash_amount')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('cash_amount', 40)->nullable();
        });
    }

    /**
     * Solo los pedidos delivery guardan dirección y punto del mapa.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function deliveryLocation(array $data): array
    {
        if (($data['delivery_type'] ?? '') !== 'delivery') {
            return [];
        }

        $latitude = $data['delivery_latitude'] ?? null;
        $longitude = $data['delivery_longitude'] ?? null;
        $hasPoint = is_numeric($latitude) && is_numeric($longitude);

        return [
            'delivery_address' => trim((string) ($data['delivery_address'] ?? '')) ?: null,
            'delivery_reference' => trim((string) ($data['reference_point'] ?? '')) ?: null,
            'delivery_latitude' => $hasPoint ? round((float) $latitude, 7) : null,
            'delivery_longitude' => $hasPoint ? round((float) $longitude, 7) : null,
        ];
    }

    protected function ensureOrderShippingColumn(): void
    {
        if (Schema::hasColumn('orders', 'shipping_cost')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('shipping_cost', 8, 2)->nullable()->default(0);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function checkoutMeta(array $data): array
    {
        return [
            'phone' => $data['customer']['phone'] ?? '',
            'cedula' => $data['customer']['cedula'] ?? '',
            'notes' => $data['notes'] ?? '',
            'delivery_type' => $data['delivery_type'] ?? 'pickup',
            'shipping_cost' => $data['shipping_cost'] ?? 0,
            'delivery_address' => $data['delivery_address'] ?? '',
            'reference_point' => $data['reference_point'] ?? '',
        ];
    }

    /**
     * Cliente para vista previa (sin crear ni actualizar en BD).
     *
     * @param  array<string, mixed>  $data
     */
    protected function customerForPreview(array $data): Customer
    {
        $email = strtolower(trim($data['customer']['email']));
        $existing = Customer::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existing) {
            return $existing;
        }

        $customer = new Customer;
        $customer->customer_id = 0;
        $customer->name = $data['customer']['name'];
        $customer->email = $email;

        return $customer;
    }

    protected function resolveCustomer(array $data): Customer
    {
        $email = strtolower(trim($data['customer']['email']));
        $customer = Customer::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($customer) {
            $customer->update([
                'name' => $data['customer']['name'],
                'branch_id' => $data['branch_id'],
            ]);

            return $customer->fresh();
        }

        return Customer::create([
            'email' => $email,
            'name' => $data['customer']['name'],
            'branch_id' => $data['branch_id'],
            'signup_date' => now()->toDateString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $line
     */
    protected function createOrderItem(int $orderId, array $line): void
    {
        $type = $line['type'] ?? '';
        $item = [
            'order_id' => $orderId,
            'quantity' => (int) ($line['quantity'] ?? 1),
            'product_id' => null,
            'combo_id' => null,
            'extra_id' => null,
            'combinaciones' => null,
        ];

        if ($type === 'combo') {
            $comboId = (int) ($line['combo_id'] ?? 0);
            // Sin combo_id real no inventar FK=0: guardar snapshot WhatsApp con IDs Xetux.
            if ($comboId <= 0) {
                $item['combinaciones'] = [$this->whatsappSnapshot($line)];
            } else {
                $item['combo_id'] = $comboId;
                $rows = is_array($line['combinaciones'] ?? null) ? $line['combinaciones'] : [];
                $preferences = ['kind' => 'roll_preferences'];
                $hasPreferences = false;
                foreach ([
                    'rollsConSesamo',
                    'rollsConQuesoCrema',
                    'rollsConCebollin',
                    'rollsConQuesoCremaCebollin',
                ] as $preferenceKey) {
                    if (array_key_exists($preferenceKey, $line)) {
                        $preferences[$preferenceKey] = $line[$preferenceKey];
                        $hasPreferences = true;
                    }
                }
                if ($hasPreferences) {
                    $rows[] = $preferences;
                }
                if ($rows !== []) {
                    $item['combinaciones'] = $rows;
                }
            }
        } elseif ($type === 'extra') {
            $extraId = (int) ($line['extra_id'] ?? 0);
            if ($extraId <= 0) {
                $item['combinaciones'] = [$this->whatsappSnapshot($line)];
            } else {
                $item['extra_id'] = $extraId;
                if (! empty($line['flavor']) && is_array($line['flavor'])) {
                    $item['combinaciones'] = [$line['flavor']];
                }
            }
        } elseif ($type === 'product') {
            $item['product_id'] = (int) ($line['product_id'] ?? 0) ?: null;
            if (! $item['product_id']) {
                $item['combinaciones'] = [$this->whatsappSnapshot($line)];
            }
        } else {
            $item['combinaciones'] = [$this->whatsappSnapshot($line)];
        }

        OrderItem::create($item);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function linkCatalogLines(array $lines): array
    {
        return array_map(function ($line) {
            if (! is_array($line)) {
                return $line;
            }
            $xetuxId = (int) ($line['xetux_product_id'] ?? 0);
            $xetuxItemId = (int) ($line['xetux_item_id'] ?? 0);
            $hasLocal = ! empty($line['combo_id']) || ! empty($line['extra_id']) || ! empty($line['product_id']);
            if ($hasLocal) {
                return $line;
            }
            $combo = $this->findCatalogCombo($xetuxId, $xetuxItemId, (string) ($line['name'] ?? ''));
            if ($combo) {
                $line['type'] = 'combo';
                $line['combo_id'] = $combo->combo_id;
                if (empty($line['xetux_product_id']) && $combo->xetux_product_id) {
                    $line['xetux_product_id'] = (int) $combo->xetux_product_id;
                }

                return $line;
            }
            $extra = $this->findCatalogExtra($xetuxId, $xetuxItemId, (string) ($line['name'] ?? ''));
            if ($extra) {
                $line['type'] = 'extra';
                $line['extra_id'] = $extra->extra_id;
                if (empty($line['xetux_product_id']) && $extra->xetux_product_id) {
                    $line['xetux_product_id'] = (int) $extra->xetux_product_id;
                }

                return $line;
            }
            // WhatsApp/RayoFlow: sin id local, guardar como product + snapshot con xetux_*.
            if ($xetuxId > 0 || $xetuxItemId > 0) {
                $line['type'] = 'product';
            }

            return $line;
        }, $lines);
    }

    protected function findCatalogCombo(int $xetuxId, int $xetuxItemId = 0, string $name = ''): ?Combo
    {
        if ($xetuxId > 0) {
            $combo = Combo::query()->where('xetux_product_id', $xetuxId)->first()
                ?? Combo::query()->where('xetux_item_id', $xetuxId)->first();
            if ($combo) {
                return $combo;
            }
        }
        if ($xetuxItemId > 0 && $xetuxItemId !== $xetuxId) {
            $combo = Combo::query()->where('xetux_product_id', $xetuxItemId)->first()
                ?? Combo::query()->where('xetux_item_id', $xetuxItemId)->first();
            if ($combo) {
                return $combo;
            }
        }

        return $this->findComboByNormalizedName($name);
    }

    protected function findCatalogExtra(int $xetuxId, int $xetuxItemId = 0, string $name = ''): ?Extra
    {
        if ($xetuxId > 0) {
            $extra = Extra::query()->where('xetux_product_id', $xetuxId)->first()
                ?? Extra::query()->where('xetux_item_id', $xetuxId)->first();
            if ($extra) {
                return $extra;
            }
        }
        if ($xetuxItemId > 0 && $xetuxItemId !== $xetuxId) {
            $extra = Extra::query()->where('xetux_product_id', $xetuxItemId)->first()
                ?? Extra::query()->where('xetux_item_id', $xetuxItemId)->first();
            if ($extra) {
                return $extra;
            }
        }

        return $this->findExtraByNormalizedName($name);
    }

    protected function normalizeCatalogName(string $name): string
    {
        $value = strtoupper(trim($name));
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return $value;
    }

    protected function findComboByNormalizedName(string $name): ?Combo
    {
        $needle = $this->normalizeCatalogName($name);
        if ($needle === '') {
            return null;
        }

        return Combo::query()
            ->get(['combo_id', 'name', 'xetux_product_id', 'xetux_item_id'])
            ->first(function (Combo $combo) use ($needle) {
                return $this->normalizeCatalogName((string) $combo->name) === $needle;
            });
    }

    protected function findExtraByNormalizedName(string $name): ?Extra
    {
        $needle = $this->normalizeCatalogName($name);
        if ($needle === '') {
            return null;
        }

        return Extra::query()
            ->get(['extra_id', 'title', 'xetux_product_id', 'xetux_item_id'])
            ->first(function (Extra $extra) use ($needle) {
                return $this->normalizeCatalogName((string) ($extra->title ?? '')) === $needle;
            });
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    protected function whatsappSnapshot(array $line): array
    {
        $drink = is_array($line['included_drink'] ?? null) ? $line['included_drink'] : [];
        $sauces = array_values(array_filter(
            is_array($line['included_sauces'] ?? null) ? $line['included_sauces'] : [],
            'is_array'
        ));

        $snapshot = [
            'kind' => 'whatsapp_item',
            'product_name' => (string) ($line['name'] ?? 'Producto'),
            'xetux_product_id' => (int) ($line['xetux_product_id'] ?? 0) ?: null,
            'xetux_item_id' => (int) ($line['xetux_item_id'] ?? 0) ?: null,
            'sku' => (string) ($line['sku'] ?? ''),
            'unit_price' => round((float) ($line['unit_price'] ?? 0), 2),
            'combinaciones' => array_values(array_filter($line['combinaciones'] ?? [], 'is_array')),
            'bebida' => (string) ($drink['product_name'] ?? ''),
            'topping' => (string) ($line['topping'] ?? ''),
        ];
        if ($sauces !== []) {
            $snapshot['included_sauces'] = $sauces;
        }
        if ($drink !== []) {
            $snapshot['included_drink'] = $drink;
        }
        foreach ([
            'rollsConSesamo',
            'rollsConQuesoCrema',
            'rollsConCebollin',
            'rollsConQuesoCremaCebollin',
        ] as $preferenceKey) {
            if (array_key_exists($preferenceKey, $line)) {
                $snapshot[$preferenceKey] = $line[$preferenceKey];
            }
        }

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function storeCheckoutPayment(Order $order, array $data, StoreCheckoutOrderRequest $request): ?Payment
    {
        $method = $data['payment_method'] ?? null;
        if (! is_string($method) || $method === '') {
            return null;
        }

        $proofUrl = null;
        $remoteUrl = isset($data['proof_image_url']) ? trim((string) $data['proof_image_url']) : '';
        if ($remoteUrl !== '') {
            $proofUrl = $remoteUrl;
        } elseif ($request->hasFile('proof_image')) {
            $imagePath = $request->file('proof_image')->store('payments', 'public');
            $proofUrl = PublicStorageUrl::absoluteUrl($imagePath);
        }

        $reference = isset($data['reference_number']) ? trim((string) $data['reference_number']) : '';
        // Efectivo: lo que el cliente dice que entrega (para el vuelto). No toca total_amount.
        $cash = $method === PaymentMethods::CASH && isset($data['cash_amount'])
            ? mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $data['cash_amount'])), 0, 40)
            : '';

        return Payment::create([
            'order_id' => $order->order_id,
            'branch_id' => $data['branch_id'],
            'payment_method' => $method,
            'payment_status' => 'pending',
            'payment_date' => now(),
            'proof_image_url' => $proofUrl,
            'payment_reference_number' => $method === 'mobile_payment' && $reference !== '' ? $reference : null,
            'reported_amount' => $data['total_amount'],
        ] + ($cash !== '' ? ['cash_amount' => $cash] : []) + $this->paymentRateFields((float) $data['total_amount']));
    }
}
