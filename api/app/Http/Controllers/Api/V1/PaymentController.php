<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\PaymentMethods;
use App\Support\PaymentStatuses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePaymentRequest;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Services\XetuxOrderService;
use App\Support\BranchScope;
use App\Support\PublicStorageUrl;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    /**
     * Generates or retrieves a unique payment-status URL by reference number.
     * Public endpoint for bot integrations.
     * GET /api/v1/payments/generate-status-link?reference_number=ABC123&amount=25.50
     */
    public function generateStatusLink(Request $request)
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $payment = Payment::with('order')
            ->where('reference_number', $validated['reference_number'])
            ->latest('payment_id')
            ->first();

        if (! $payment) {
            $reference = trim($validated['reference_number']);

            $payment = Payment::create([
                'order_id' => null,
                'payment_method' => 'bank_transfer',
                'payment_status' => 'pending',
                'payment_date' => now(),
                'reference_number' => $reference,
                'reported_amount' => $validated['amount'],
            ]);
        } elseif ($payment->order_id === null) {
            $payment->update(['reported_amount' => $validated['amount']]);
        }

        if (! $payment->status_view_token) {
            do {
                $token = Str::random(48);
            } while (Payment::where('status_view_token', $token)->exists());

            $payment->update(['status_view_token' => $token]);
        }

        $payment->refresh();

        $publicBase = config('app.public_url') ?: config('app.url');
        $apiBase = rtrim((string) config('app.api_url'), '/');
        $statusPagePath = '/'.ltrim((string) config('app.payment_status_page_path', '/estado-pago'), '/');
        $displayAmount = $payment->order?->total_amount ?? $payment->reported_amount ?? $validated['amount'];
        $statusUrl = rtrim((string) $publicBase, '/').$statusPagePath
            .'?token='.$payment->status_view_token
            .'&api_base='.urlencode($apiBase)
            .'&amount='.urlencode((string) $displayAmount);

        return response()->json([
            'message' => 'URL de status de pago generada correctamente.',
            'reference_number' => $payment->reference_number,
            'payment_id' => $payment->payment_id,
            'status_view_token' => $payment->status_view_token,
            'status_url' => $statusUrl,
            'amount' => (float) $displayAmount,
        ]);
    }

    /**
     * Public endpoint to check payment status by status-view token.
     * GET /api/v1/payments/status-view/{token}
     */
    public function showByStatusViewToken(string $token)
    {
        $payment = Payment::with('order')
            ->where('status_view_token', $token)
            ->first();

        if (! $payment) {
            return response()->json([
                'message' => 'Enlace de estado no válido.',
            ], 404);
        }

        return response()->json([
            'payment_id' => $payment->payment_id,
            'order_id' => $payment->order_id,
            'reference_number' => $payment->reference_number,
            'payment_reference_number' => $payment->payment_reference_number,
            'payment_method' => $payment->payment_method,
            'payment_status' => $payment->payment_status,
            'payment_date' => $payment->payment_date,
            'amount' => $payment->order?->total_amount ?? $payment->reported_amount,
            'reported_amount' => $payment->reported_amount,
            'proof_image_url' => $payment->proof_image_url,
            'requires_payment_submission' => empty($payment->proof_image_url)
                && $payment->payment_method !== PaymentMethods::POINT_OF_SALE,
            'updated_at' => $payment->updated_at,
        ]);
    }

    /**
     * Public endpoint to upload payment proof by status-view token.
     * POST /api/v1/payments/status-view/{token}/submit-proof
     */
    public function submitProofByStatusViewToken(Request $request, string $token)
    {
        $payment = Payment::where('status_view_token', $token)->first();

        if (! $payment) {
            return response()->json([
                'message' => 'Enlace de pago no válido.',
            ], 404);
        }

        $validated = $request->validate([
            'proof_image' => ['required', 'image', 'max:5120'],
            'payment_method' => ['required', 'string', Rule::in(PaymentMethods::withProof())],
            'payment_reference_number' => [
                'nullable',
                'string',
                'regex:/^\d{1,12}$/',
            ],
        ]);

        if ($validated['payment_method'] === 'mobile_payment' && empty($validated['payment_reference_number'])) {
            return response()->json([
                'message' => 'El número de referencia es obligatorio para Pago Móvil.',
                'errors' => [
                    'payment_reference_number' => ['El número de referencia es obligatorio para Pago Móvil.'],
                ],
            ], 422);
        }

        if ($validated['payment_method'] !== 'mobile_payment') {
            $validated['payment_reference_number'] = null;
        }

        $imagePath = $request->file('proof_image')->store('payments', 'public');
        $updates = [
            'proof_image_url' => PublicStorageUrl::absoluteUrl($imagePath),
            'payment_date' => now(),
            'payment_status' => 'pending',
            'payment_method' => $validated['payment_method'],
            'payment_reference_number' => $validated['payment_reference_number'] ?? null,
        ];

        $payment->update($updates);
        $payment->refresh();

        // El pago vuelve a "por verificar" en RayoFlow, en la misma fila del pedido.
        if ($payment->order) {
            try {
                \App\Services\RayoflowNotifier::orderSynced($payment->order);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'message' => 'Comprobante recibido correctamente.',
            'payment_id' => $payment->payment_id,
            'reference_number' => $payment->reference_number,
            'payment_status' => $payment->payment_status,
            'proof_image_url' => $payment->proof_image_url,
            'requires_payment_submission' => false,
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Payment::with(['order.customer', 'order.branch', 'branch', 'verifications']);

        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null) {
            $query->where(function ($q) use ($branchId) {
                $q->where('branch_id', $branchId)
                    ->orWhere(function ($sub) {
                        // Pagos creados por referencia (bot) sin orden aún asociada
                        $sub->whereNull('order_id')->whereNotNull('reference_number');
                    })
                    ->orWhereHas('order', function ($orderQ) use ($branchId) {
                        $orderQ->where('branch_id', $branchId)
                            ->orWhereHas('customer', fn ($customerQ) => $customerQ->where('branch_id', $branchId));
                    });
            });
        }

        // Filter by order_id
        if ($request->has('order_id')) {
            $query->where('order_id', $request->get('order_id'));
        }

        // Filter by payment_status
        if ($request->has('payment_status')) {
            $query->where('payment_status', $request->get('payment_status'));
        }

        // Filter by payment_method
        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->get('payment_method'));
        }

        $sortBy = $request->get('sort', 'created_at');
        $sortOrder = strtolower((string) $request->get('order', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['created_at', 'payment_date', 'payment_id'];
        if (! in_array($sortBy, $allowedSort, true)) {
            $sortBy = 'created_at';
        }
        $query->orderBy($sortBy, $sortOrder);

        $perPage = $request->get('per_page', 15);
        $payments = $query->paginate($perPage);

        return PaymentResource::collection($payments);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePaymentRequest $request)
    {
        $data = $request->validated();
        $order = Order::with('customer')->find($data['order_id']);
        if ($order) {
            $data['branch_id'] = $order->branch_id ?? $order->customer->branch_id ?? null;
        }

        // Handle image upload
        if ($request->hasFile('proof_image')) {
            $image = $request->file('proof_image');
            $imagePath = $image->store('payments', 'public');
            $data['proof_image_url'] = PublicStorageUrl::absoluteUrl($imagePath);
        }

        // Handle reference number if provided
        if ($request->has('reference_number')) {
            $data['reference_number'] = $request->input('reference_number');
        }

        // Remove proof_image from data array if it exists (it's not a database column)
        unset($data['proof_image']);

        $payment = Payment::create($data);
        $payment->load(['order.customer', 'order.branch', 'branch', 'verifications']);

        return response()->json([
            'message' => 'Payment created successfully',
            'data' => new PaymentResource($payment),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Payment $payment)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && ! $this->paymentAccessibleForBranch($payment, $branchId)) {
            abort(404);
        }
        $payment->load(['order.customer', 'order.branch', 'branch', 'verifications']);
        return new PaymentResource($payment);
    }

    /**
     * Vista previa del JSON que se enviaría a Xetux (no aprueba ni envía).
     * GET /api/v1/payments/{payment}/xetux-preview
     */
    public function previewXetux(Request $request, Payment $payment, XetuxOrderService $xetuxOrders)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && ! $this->paymentAccessibleForBranch($payment, $branchId)) {
            abort(404);
        }

        if (! $payment->order_id) {
            return response()->json([
                'message' => 'Este pago no tiene una orden asociada.',
            ], 422);
        }

        $order = Order::with(['customer', 'orderItems.combo', 'orderItems.extra', 'orderItems.product'])
            ->find($payment->order_id);

        if (! $order) {
            return response()->json([
                'message' => 'No se encontró la orden asociada al pago.',
            ], 404);
        }

        try {
            $payload = $xetuxOrders->payloadForStoredOrder($order);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => $e->getMessage() ?: 'No se pudo armar el JSON de Xetux.',
            ], 422);
        }

        return response()->json([
            'xetux_send_url' => config('xetux.send_url'),
            'xetux_payload' => $payload,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Payment $payment, XetuxOrderService $xetuxOrders)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && ! $this->paymentAccessibleForBranch($payment, $branchId)) {
            abort(404);
        }
        $request->validate([
            'order_id' => ['sometimes', 'integer', 'exists:orders,order_id'],
            'payment_method' => ['sometimes', 'string', 'max:50'],
            'payment_status' => ['sometimes', 'string', Rule::in(PaymentStatuses::all())],
            'payment_date' => ['nullable', 'date'],
            'proof_image_url' => ['nullable', 'string', 'max:255', 'url'],
            'reported_amount' => ['nullable', 'numeric', 'min:0.01'],
        ]);

        $previousStatus = $payment->payment_status;

        if ($request->has('payment_status')) {
            $error = PaymentStatuses::transitionError(
                $previousStatus,
                (string) $request->input('payment_status'),
                (string) $request->input('payment_method', $payment->payment_method)
            );
            if ($error !== null) {
                return response()->json([
                    'message' => $error,
                    'errors' => ['payment_status' => [$error]],
                ], 422);
            }
        }

        // Vuelto que se le entrega al delivery: solo en efectivo, para cuadrar la caja.
        if ($request->filled('change_amount')) {
            $request->validate(['change_amount' => ['numeric', 'min:0', 'max:10000']]);
            if ($request->input('payment_method', $payment->payment_method) !== 'cash') {
                return response()->json(['message' => 'El vuelto solo aplica a pagos en efectivo.'], 422);
            }
            if (! Schema::hasColumn('payments', 'change_amount')) {
                return response()->json(['message' => 'Falta actualizar la base de datos para registrar vueltos.'], 422);
            }
        }

        $payment->update($request->only([
            'change_amount',
            'order_id',
            'payment_method',
            'payment_status',
            'payment_date',
            'proof_image_url',
            'reported_amount',
        ]));

        $payment->refresh();

        if ($previousStatus !== $payment->payment_status) {
            $this->syncOrderWithPaymentStatus($payment, $previousStatus);
        }

        $xetux = $this->xetuxPayloadForApprovedPayment($payment, $xetuxOrders);
        $payment->refresh();
        $payment->load(['order.customer', 'order.branch', 'order.orderItems.product', 'order.orderItems.combo', 'order.orderItems.extra', 'branch', 'verifications']);

        // Cualquier cambio del pago (aprobado, rechazado, reembolsado) se refleja en RayoFlow.
        if ($previousStatus !== $payment->payment_status && $payment->order) {
            try {
                \App\Services\RayoflowNotifier::orderSynced($payment->order);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // El efectivo pre-aprobado ya avisó al cliente y al CRM; la aprobación final no repite el aviso.
        $approving = ! PaymentStatuses::releasesOrder($previousStatus)
            && PaymentStatuses::releasesOrder($payment->payment_status);
        if ($approving && $payment->order) {
            try {
                \App\Services\RayoflowNotifier::paymentApproved(
                    $payment->order,
                    $payment,
                    $xetux['tracking'] ?? $payment->order->xetux_tracking_number
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'message' => 'Payment updated successfully',
            'data' => new PaymentResource($payment),
            'xetux_payload' => $xetux['payload_json'],
            'xetux_response' => $xetux['response'],
            // El pago ya quedó guardado: el panel avisa que la orden no llegó a Xetux.
            'xetux_error' => $xetux['response']['error'] ?? null,
            'xetux_tracking_number' => $xetux['tracking'],
        ]);
    }

    /**
     * Nota interna de la verificadora. Va aparte de update() para no aprobar, enviar a Xetux ni avisar a nadie.
     * PUT /api/v1/payments/{payment}/note
     */
    public function updateNote(Request $request, Payment $payment)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && ! $this->paymentAccessibleForBranch($payment, $branchId)) {
            abort(404);
        }

        $validated = $request->validate([
            'note' => ['present', 'nullable', 'string', 'max:1000'],
        ]);
        $note = trim((string) $validated['note']);
        $note = $note === '' ? null : $note;

        // El despliegue no corre migraciones: la columna se crea con la primera nota.
        if (! Schema::hasColumn('payments', 'admin_note')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->text('admin_note')->nullable();
            });
        }

        // Sin tocar updated_at: RayoFlow vuelve a sincronizar los pagos que cambian de fecha.
        Payment::whereKey($payment->getKey())->toBase()->update(['admin_note' => $note]);

        return response()->json([
            'message' => 'Nota guardada.',
            'data' => ['payment_id' => $payment->payment_id, 'admin_note' => $note],
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Payment $payment)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && ! $this->paymentAccessibleForBranch($payment, $branchId)) {
            abort(404);
        }
        $payment->delete();

        return response()->noContent();
    }

    /**
     * @return array{payload_json: string|null, response: array<string, mixed>|null, tracking: string|null}
     */
    private function xetuxPayloadForApprovedPayment(Payment $payment, XetuxOrderService $xetuxOrders): array
    {
        $empty = ['payload_json' => null, 'response' => null, 'tracking' => null];

        if (! PaymentStatuses::releasesOrder($payment->payment_status) || ! $payment->order_id) {
            return $empty;
        }

        $order = Order::with(['customer', 'orderItems.combo', 'orderItems.extra', 'orderItems.product'])
            ->find($payment->order_id);

        if (! $order) {
            return $empty;
        }

        if (! $payment->reference_number && $order->xetux_tracking_number) {
            $payment->reference_number = $order->xetux_tracking_number;
            $payment->save();
        }

        try {
            $payload = $xetuxOrders->payloadForStoredOrder($order);
        } catch (\Throwable $e) {
            report($e);

            return ['response' => ['error' => $e->getMessage()]] + $empty;
        }

        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! is_string($payloadJson)) {
            return $empty;
        }

        Log::info('Xetux JSON pago #'.$payment->payment_id.' '.$payloadJson);

        if ($order->xetux_order_id) {
            return [
                'payload_json' => $payloadJson,
                'response' => [
                    'already_sent' => true,
                    'ordersResponse' => [[
                        'xposOrderNumber' => $order->xetux_tracking_number,
                    ]],
                ],
                'tracking' => $order->xetux_tracking_number,
            ];
        }

        try {
            $sent = $xetuxOrders->send($payload);
            // Xetux puede contestar HTTP 200 y aun así no procesar la orden: queda su respuesta en el log.
            Log::info('Xetux respuesta pago #'.$payment->payment_id.' '.json_encode($sent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $xetuxOrder = $payload['orders'][0] ?? [];
            $order->update([
                'xetux_order_id' => $xetuxOrder['id'] ?? null,
                'xetux_tracking_number' => $xetuxOrder['trackingNumber'] ?? null,
            ]);

            return [
                'payload_json' => $payloadJson,
                'response' => $sent,
                'tracking' => $xetuxOrder['trackingNumber'] ?? null,
            ];
        } catch (\Throwable $e) {
            report($e);

            return [
                'payload_json' => $payloadJson,
                'response' => ['error' => $e->getMessage()],
                'tracking' => null,
            ];
        }
    }

    /**
     * El listado de órdenes muestra orders.payment_status. Aprobar el pago
     * tiene que sacar la orden de pending_payment. La pre-aprobación del
     * efectivo también la saca: el pedido sigue mientras llega el dinero.
     */
    private function syncOrderWithPaymentStatus(Payment $payment, ?string $previousStatus = null): void
    {
        if (! $payment->order_id) {
            return;
        }

        $order = Order::find($payment->order_id);
        if (! $order) {
            return;
        }

        if (PaymentStatuses::releasesOrder($payment->payment_status)) {
            $changes = ['payment_status' => $payment->payment_status];
            // Confirmar el efectivo pre-aprobado no regresa un pedido que la cocina ya avanzó.
            if (! PaymentStatuses::releasesOrder($previousStatus)) {
                // Pago aprobado: la orden entra directo a «iniciar preparación».
                $changes['order_status'] = \App\Support\OrderStatus::PREPARING;
            }
            $order->update($changes);

            return;
        }

        if (in_array($payment->payment_status, ['failed', 'refunded'], true)) {
            $order->update([
                'payment_status' => $payment->payment_status,
            ]);
        }
    }

    private function paymentAccessibleForBranch(Payment $payment, int $branchId): bool
    {
        if ((int) ($payment->branch_id ?? 0) === $branchId) {
            return true;
        }

        if ($payment->order_id === null && $payment->reference_number) {
            return true;
        }

        $payment->loadMissing('order.customer');

        return (int) ($payment->order?->branch_id ?? 0) === $branchId
            || (int) ($payment->order?->customer?->branch_id ?? 0) === $branchId;
    }
}
