<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCheckoutOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\XetuxOrderService;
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

    public function store(StoreCheckoutOrderRequest $request, XetuxOrderService $xetuxOrders)
    {
        $data = $request->validated();

        try {
            $this->ensureOrderContactColumns();
            $this->ensureOrderShippingColumn();
            $order = DB::transaction(function () use ($data, $request, $xetuxOrders) {
                $customer = $this->resolveCustomer($data);
                $cartLines = $xetuxOrders->resolveCartLines($data['cart_lines']);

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
                ]);

                foreach ($cartLines as $line) {
                    $this->createOrderItem($order->order_id, $line);
                }

                $this->storeCheckoutPayment($order, $data, $request);

                return $order->fresh();
            });

            $order->load(['customer', 'orderItems.combo', 'orderItems.extra', 'orderItems.product', 'payments']);

            return response()->json([
                'message' => 'Orden creada. Queda pendiente hasta que se apruebe el pago.',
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
        $cartLines = $xetuxOrders->resolveCartLines($data['cart_lines']);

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
            'shipping_cost' => round((float) ($data['shipping_cost'] ?? 0), 2),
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
            $item['combo_id'] = (int) $line['combo_id'];
            $rows = is_array($line['combinaciones'] ?? null) ? $line['combinaciones'] : [];
            $preferences = ['kind' => 'roll_preferences'];
            $hasPreferences = false;
            if (array_key_exists('rollsConSesamo', $line)) {
                $preferences['rollsConSesamo'] = $line['rollsConSesamo'];
                $hasPreferences = true;
            }
            foreach (['rollsConQuesoCrema', 'rollsConCebollin', 'rollsConQuesoCremaCebollin'] as $preferenceKey) {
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
        } elseif ($type === 'extra') {
            $item['extra_id'] = (int) $line['extra_id'];
            $rows = [];
            if (! empty($line['flavor']) && is_array($line['flavor'])) {
                $rows[] = $line['flavor'];
            }
            foreach ($line['accompaniments'] ?? [] as $piece) {
                if (! is_array($piece) || (int) ($piece['quantity'] ?? 0) <= 0) {
                    continue;
                }
                $rows[] = [
                    'kind' => 'accompaniment',
                    'product_name' => (string) ($piece['product_name'] ?? ''),
                    'quantity' => (int) $piece['quantity'],
                    'xetux_product_id' => $piece['xetux_product_id'] ?? null,
                    'xetux_item_id' => $piece['xetux_item_id'] ?? null,
                    'sku' => $piece['sku'] ?? null,
                ];
            }
            if ($rows !== []) {
                $item['combinaciones'] = $rows;
            }
        } elseif ($type === 'product') {
            $item['product_id'] = (int) ($line['product_id'] ?? 0) ?: null;
        }

        OrderItem::create($item);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function storeCheckoutPayment(Order $order, array $data, StoreCheckoutOrderRequest $request): void
    {
        $method = $data['payment_method'] ?? null;
        if (! is_string($method) || $method === '') {
            return;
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

        Payment::create([
            'order_id' => $order->order_id,
            'branch_id' => $data['branch_id'],
            'payment_method' => $method,
            'payment_status' => 'pending',
            'payment_date' => now(),
            'proof_image_url' => $proofUrl,
            'payment_reference_number' => $method === 'mobile_payment' && $reference !== '' ? $reference : null,
            'reported_amount' => $data['total_amount'],
        ]);
    }
}
