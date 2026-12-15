<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\RayoflowNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Pedidos para la sección Pedidos de RayoFlow (solo lectura).
 *
 * RayoFlow los pide con el mismo secreto que usa para recibir los avisos (X-Rayoflow-Secret):
 * - after_id: trae todos los pedidos, de 100 en 100, para copiar el historial.
 * - updated_since: solo los pedidos o pagos que cambiaron desde esa fecha (por si se perdió un aviso).
 */
class RayoflowOrderFeedController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = trim((string) config('services.rayoflow.secret'));
        $incoming = trim((string) $request->header('X-Rayoflow-Secret', ''));
        if ($secret === '' || $incoming === '' || ! hash_equals($secret, $incoming)) {
            return response()->json(['message' => 'No autorizado'], 401);
        }

        $limit = min(max((int) $request->query('limit', 100), 1), 200);
        $afterId = max((int) $request->query('after_id', 0), 0);

        $query = Order::query()
            ->with(['customer', 'branch', 'orderItems.product', 'orderItems.combo', 'orderItems.extra', 'payments'])
            ->where('order_id', '>', $afterId)
            ->orderBy('order_id')
            ->limit($limit);

        $since = trim((string) $request->query('updated_since', ''));
        if ($since !== '') {
            try {
                $date = Carbon::parse($since);
            } catch (\Throwable $e) {
                return response()->json(['message' => 'updated_since no es una fecha válida'], 422);
            }
            $query->where(function ($where) use ($date) {
                $where->where('updated_at', '>=', $date)
                    ->orWhere('created_at', '>=', $date)
                    ->orWhereHas('payments', fn ($payment) => $payment->where('updated_at', '>=', $date));
            });
        }

        $orders = $query->get();

        return response()->json([
            'data' => $orders->map(fn (Order $order) => RayoflowNotifier::syncPayload($order))->values(),
            'next_after_id' => $orders->count() === $limit ? $orders->last()->order_id : null,
        ]);
    }
}
