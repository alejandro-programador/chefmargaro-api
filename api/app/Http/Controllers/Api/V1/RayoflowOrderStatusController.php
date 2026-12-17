<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\RayoflowNotifier;
use App\Support\OrderStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estado del pedido desde RayoFlow (delivery y retiro: en cocina, en camino, entregado…).
 * Usa el mismo secreto que el resto de la conexión (X-Rayoflow-Secret).
 * El pago NO se cambia por aquí: se aprueba o rechaza solo en el panel de la tienda.
 *
 * Es el mismo cambio que hace el panel con PUT /orders/{id}: el observer avisa al cliente por
 * WhatsApp y vuelve a sincronizar el pedido en RayoFlow.
 */
class RayoflowOrderStatusController extends Controller
{
    private function authorized(Request $request): bool
    {
        $secret = trim((string) config('services.rayoflow.secret'));
        $incoming = trim((string) $request->header('X-Rayoflow-Secret', ''));

        return $secret !== '' && $incoming !== '' && hash_equals($secret, $incoming);
    }

    /** Las opciones que el panel ofrece, con su texto. */
    public function options(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'No autorizado'], 401);
        }

        $format = fn (string $type) => array_map(
            fn (array $option) => ['value' => $option['value'], 'label' => $option['admin_label']],
            OrderStatus::adminOptionsFor($type)
        );

        return response()->json(['delivery' => $format('delivery'), 'pickup' => $format('pickup')]);
    }

    public function update(Request $request, Order $order): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'No autorizado'], 401);
        }

        $status = strtolower(trim((string) $request->input('order_status', '')));
        $type = strtolower((string) ($order->delivery_type ?: 'pickup')) === 'delivery' ? 'delivery' : 'pickup';
        $allowed = array_column(OrderStatus::adminOptionsFor($type), 'value');
        if (! in_array($status, $allowed, true)) {
            return response()->json([
                'message' => 'El estado "'.$status.'" no se puede poner a un pedido de tipo "'.$type.'".',
            ], 422);
        }

        if ($order->order_status !== $status) {
            $order->update(['order_status' => $status]);
        }

        $order->refresh();

        return response()->json([
            'message' => 'Estado actualizado',
            'data' => RayoflowNotifier::syncPayload($order),
        ]);
    }

    /**
     * Quién lleva el pedido (lo asigna el verificador en RayoFlow). Solo se anota: no cambia el estado.
     * Las columnas se crean aquí si faltan, porque el deploy no corre migraciones.
     */
    public function assignDelivery(Request $request, Order $order): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'No autorizado'], 401);
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'delivery_agent_uid')) {
                $table->string('delivery_agent_uid', 191)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_agent_name')) {
                $table->string('delivery_agent_name', 255)->nullable();
            }
        });

        $uid = trim((string) $request->input('agent_uid', '')) ?: null;
        $name = trim((string) $request->input('agent_name', '')) ?: null;
        $order->forceFill(['delivery_agent_uid' => $uid, 'delivery_agent_name' => $uid ? $name : null])->save();

        return response()->json(['message' => $uid ? 'Delivery asignado' : 'Delivery quitado']);
    }
}
