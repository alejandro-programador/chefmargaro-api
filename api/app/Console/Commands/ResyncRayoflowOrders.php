<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\RayoflowNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Reenvía los pedidos ya guardados a Pedidos de RayoFlow para que lleven la comanda completa.
 * Solo actualiza datos del pedido en RayoFlow: no avisa a los clientes ni cambia estados.
 */
class ResyncRayoflowOrders extends Command
{
    protected $signature = 'rayoflow:resync-orders
        {--order= : Solo ese número de pedido}
        {--limit= : Solo los N pedidos más recientes}
        {--dry-run : Muestra cuántos reenviaría, sin enviar nada}
        {--pause-ms=250 : Pausa entre pedidos}';

    protected $description = 'Reenvía los pedidos guardados a RayoFlow (para que tengan la comanda completa)';

    public function handle(): int
    {
        $url = trim((string) config('services.rayoflow.order_sync_url'));
        $secret = trim((string) config('services.rayoflow.secret'));
        if ($url === '' || $secret === '') {
            $this->error('Falta la dirección o la clave de RayoFlow en la configuración.');

            return self::FAILURE;
        }

        $query = Order::query()->orderByDesc('order_id');
        if ($this->option('order')) {
            $query->where('order_id', (int) $this->option('order'));
        }
        if ($this->option('limit')) {
            $query->limit(max(1, (int) $this->option('limit')));
        }

        $orders = $query->get();
        $this->info('Pedidos a reenviar: '.$orders->count().($this->option('dry-run') ? ' (prueba: no se envía nada)' : ''));
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $ok = 0;
        $failed = [];
        foreach ($orders as $order) {
            try {
                $payload = RayoflowNotifier::syncPayload($order);
                $payload['changed_at'] = now()->toIso8601String();
                $response = Http::timeout(15)->acceptJson()->withHeaders(['X-Rayoflow-Secret' => $secret])->post($url, $payload);
                if ($response->failed()) {
                    $failed[] = $order->order_id.' (HTTP '.$response->status().')';
                } else {
                    $ok++;
                }
            } catch (\Throwable $e) {
                $failed[] = $order->order_id.' ('.$e->getMessage().')';
            }
            usleep(max(0, (int) $this->option('pause-ms')) * 1000);
        }

        $this->info("Reenviados: $ok");
        if ($failed) {
            $this->warn('Fallaron: '.implode(', ', $failed));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
