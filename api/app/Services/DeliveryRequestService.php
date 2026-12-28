<?php

namespace App\Services;

use App\Models\User;
use App\Support\Delivery\DeliveryQuote;
use App\Support\Delivery\DeliveryTables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Valoración: la sede le pone precio al delivery de un carrito y el cliente decide si lo acepta.
 * El precio vale solo para esa solicitud; nunca cambia el tabulador ni las zonas.
 */
class DeliveryRequestService
{
    public const PENDING = 'pending';

    public const REVIEW = 'review';

    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    /** Estados en los que el caso sigue vivo para ese carrito. */
    private const OPEN = [self::PENDING, self::REVIEW, self::SENT, self::ACCEPTED];

    /** Tiempo que tiene el cliente para aceptar el precio. */
    private const OFFER_MINUTES = 15;

    /** Tiempo para pagar después de aceptar: quien ya hizo la transferencia no puede perder el precio. */
    private const PAY_MINUTES = 120;

    /** Desde aquí la solicitud sin atender sale como atrasada. */
    private const LATE_MINUTES = 5;

    public function __construct(private readonly DeliveryZoneService $zones)
    {
        DeliveryTables::ensure();
    }

    /** @param  array<string, mixed>  $data */
    public function open(array $data): object
    {
        $lat = round((float) $data['latitude'], 7);
        $lng = round((float) $data['longitude'], 7);
        $branchId = (int) $data['branch_id'];
        $quote = $this->zones->quote($lat, $lng, $branchId);
        if ($quote['status'] === DeliveryQuote::BLOCKED) {
            throw new HttpException(422, 'No entregamos en esa ubicación. Cambia la dirección o elige retiro en la sede.');
        }
        if ($quote['status'] === DeliveryQuote::AVAILABLE) {
            throw new HttpException(422, 'Esa ubicación ya tiene precio. Vuelve a elegirla en el mapa.');
        }

        $key = $data['cart_key'];
        // Dos toques seguidos o un reintento no pueden crear dos casos.
        return $this->locked($key, function () use ($data, $key, $branchId, $lat, $lng, $quote) {
            $current = DB::table('delivery_requests')->where('cart_key', $key)->whereIn('status', self::OPEN)->whereNull('order_id')->orderByDesc('id')->first();
            if ($current && (int) $current->branch_id === $branchId && self::samePoint($current, $lat, $lng) && ! self::expired($current)) {
                return $current;
            }
            $this->closeOpen($key);
            $id = DB::table('delivery_requests')->insertGetId([
                'token' => Str::random(48),
                'cart_key' => $key,
                'branch_id' => $branchId,
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_km' => round($quote['distance_km'], 2),
                'reason' => $quote['reason'],
                'reference' => $data['reference'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'subtotal' => $data['subtotal'] ?? null,
                'status' => self::PENDING,
                'created_at' => now(),
            ]);

            return DB::table('delivery_requests')->find($id);
        });
    }

    private function locked(string $key, callable $work): object
    {
        if (DB::getDriverName() !== 'mysql') {
            return $work();
        }
        $lock = 'delivery-'.substr(hash('sha256', $key), 0, 40);
        DB::selectOne('SELECT GET_LOCK(?, 5) AS ok', [$lock]);
        try {
            return $work();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS ok', [$lock]);
        }
    }

    public function byToken(string $token): object
    {
        return DB::table('delivery_requests')->where('token', $token)->first()
            ?? throw new HttpException(404, 'Esa solicitud no existe.');
    }

    /** Decisión del comprador: accept, reject o cancel. */
    public function decide(string $token, string $decision): object
    {
        return DB::transaction(function () use ($token, $decision) {
            $row = DB::table('delivery_requests')->where('token', $token)->lockForUpdate()->first()
                ?? throw new HttpException(404, 'Esa solicitud no existe.');
            if ($decision === 'accept') {
                if ($row->status === self::ACCEPTED) {
                    return $row;
                }
                if ($row->status !== self::SENT || self::expired($row)) {
                    throw new HttpException(422, 'Ese precio ya no está vigente. Solicita la valoración otra vez.');
                }
                $quote = $this->zones->quote((float) $row->latitude, (float) $row->longitude, (int) $row->branch_id);
                if ($quote['status'] === DeliveryQuote::BLOCKED) {
                    throw new HttpException(422, 'La sede ya no entrega en esa ubicación. Cambia la dirección o elige retiro.');
                }

                return $this->change($row, ['status' => self::ACCEPTED, 'expires_at' => now()->addMinutes(self::PAY_MINUTES)], null, 'request_accepted');
            }
            if ($row->order_id || ! in_array($row->status, self::OPEN, true)) {
                return $row;
            }

            return $this->change($row, ['status' => $decision === 'reject' ? 'rejected' : 'cancelled', 'closed_at' => now()], null, 'request_'.$decision);
        });
    }

    /** @param  list<string>  $actions */
    public function listing(int $branchId, string $scope, array $actions): array
    {
        $query = DB::table('delivery_requests')->where('branch_id', $branchId);
        if ($scope === 'open') {
            $query->whereIn('status', [self::PENDING, self::REVIEW])->orderBy('id');
        } elseif ($scope === 'sent') {
            $query->where('status', self::SENT)->orderByDesc('id');
        } else {
            abort_unless(in_array('view_history', $actions, true), 403, 'Te falta permiso para: Ver el historial.');
            $query->orderByDesc('id');
        }

        return $query->limit(100)->get()->map(fn ($row) => $this->forPanel($row))->all();
    }

    /** Solicitudes por atender en las sedes de las que la persona recibe avisos. */
    public function inbox(User $user): array
    {
        $names = [];
        foreach ($this->zones->branchesFor($user) as $branch) {
            if (array_diff(['view_requests', 'receive_alerts'], $branch['actions']) === []) {
                $names[$branch['branch_id']] = $branch['name'];
            }
        }
        if ($names === []) {
            return [];
        }

        return DB::table('delivery_requests')->whereIn('branch_id', array_keys($names))->where('status', self::PENDING)->orderBy('id')->limit(50)->get()
            ->map(fn ($row) => $this->forPanel($row) + ['branch' => $names[$row->branch_id]])->all();
    }

    /**
     * Acciones del equipo: take, offer, no_coverage y refer.
     *
     * @param  list<string>  $actions
     */
    public function attend(int $branchId, int $id, string $step, ?float $price, User $user, array $actions): array
    {
        $needs = ['take' => 'take_request', 'offer' => 'send_offer', 'no_coverage' => 'decline_coverage', 'refer' => 'refer_request'][$step];
        foreach (['view_requests', 'take_request', $needs] as $action) {
            if (! in_array($action, $actions, true)) {
                throw new HttpException(403, 'Te falta permiso para: '.\App\Support\Delivery\DeliveryActions::label($action).'. Pídeselo al superadmin.');
            }
        }

        return DB::transaction(function () use ($branchId, $id, $step, $price, $user, $actions) {
            $row = DB::table('delivery_requests')->where('id', $id)->where('branch_id', $branchId)->lockForUpdate()->first()
                ?? throw new HttpException(404, 'Esa solicitud no existe.');

            if ($step === 'take') {
                return $this->forPanel($this->take($row, $user, $actions));
            }
            if ($row->status !== self::REVIEW || (int) $row->assigned_to !== (int) $user->user_id) {
                throw new HttpException(409, $row->status === self::REVIEW
                    ? 'La está atendiendo '.$row->assigned_name.'.'
                    : 'Esa solicitud ya cambió. Recarga para ver su estado.');
            }
            if ($step === 'refer') {
                return $this->forPanel($this->change($row, [
                    'status' => self::PENDING, 'referred' => true, 'assigned_to' => null, 'assigned_name' => null, 'taken_at' => null,
                ], $user, 'request_refer'));
            }
            if ($step === 'no_coverage') {
                return $this->forPanel($this->change($row, ['status' => 'no_coverage', 'closed_at' => now()], $user, 'request_no_coverage'));
            }

            if ($price === null || $price < 0 || $price > 500 || floor($price) !== $price) {
                // Xetux solo tiene productos de delivery en dólares enteros.
                throw new HttpException(422, 'Escribe un precio entre 0 y 500, sin centavos.');
            }
            if ($price == 0.0 && ! in_array('offer_free', $actions, true)) {
                throw new HttpException(403, 'Te falta permiso para: Ofrecer un envío gratis.');
            }
            $quote = $this->zones->quote((float) $row->latitude, (float) $row->longitude, $branchId);
            if ($quote['status'] === DeliveryQuote::BLOCKED) {
                throw new HttpException(422, 'Esa ubicación está marcada sin cobertura. No se puede ofrecer delivery.');
            }

            return $this->forPanel($this->change($row, [
                'status' => self::SENT,
                'price' => round($price, 2),
                'offered_at' => now(),
                'expires_at' => now()->addMinutes(self::OFFER_MINUTES),
            ], $user, 'request_offer'));
        });
    }

    /** @param  list<string>  $actions */
    private function take(object $row, User $user, array $actions): object
    {
        if ($row->status === self::REVIEW && (int) $row->assigned_to === (int) $user->user_id) {
            return $row;
        }
        if ($row->status === self::REVIEW) {
            // Si a quien la tomó le quitaron el permiso, el caso no se queda trancado.
            $owner = User::with('role')->find($row->assigned_to);
            if ($owner && in_array('send_offer', $this->zones->actions($owner, (int) $row->branch_id), true)) {
                throw new HttpException(409, 'La está atendiendo '.$row->assigned_name.'.');
            }
        } elseif ($row->status !== self::PENDING) {
            throw new HttpException(409, 'Esa solicitud ya cambió. Recarga para ver su estado.');
        }
        if ($row->referred && ! in_array('decline_coverage', $actions, true)) {
            throw new HttpException(403, 'Esta solicitud se derivó al encargado.');
        }

        return $this->change($row, [
            'status' => self::REVIEW,
            'assigned_to' => $user->user_id,
            'assigned_name' => $user->name,
            'taken_at' => now(),
        ], $user, 'request_take');
    }

    /**
     * Revisa en el servidor el costo que manda el pedido. Devuelve la solicitud usada, si hubo una.
     *
     * @param  array<string, mixed>  $data
     */
    public function checkOrder(array $data): ?object
    {
        if (($data['delivery_type'] ?? '') !== 'delivery' || ! isset($data['delivery_latitude'], $data['delivery_longitude'])) {
            return null;
        }
        $lat = round((float) $data['delivery_latitude'], 7);
        $lng = round((float) $data['delivery_longitude'], 7);
        $sent = round((float) ($data['shipping_cost'] ?? 0), 2);
        $branchId = (int) $data['branch_id'];

        $token = (string) ($data['delivery_request_token'] ?? '');
        if ($token !== '') {
            $row = DB::table('delivery_requests')->where('token', $token)->lockForUpdate()->first();
            if (! $row || $row->status !== self::ACCEPTED || $row->order_id || self::expired($row)
                || (int) $row->branch_id !== $branchId || ! self::samePoint($row, $lat, $lng) || round((float) $row->price, 2) !== $sent) {
                throw new HttpException(422, 'El precio del delivery ya no está vigente. Solicita la valoración otra vez.');
            }

            return $row;
        }

        // Sin sede, el chatbot cotiza con la más cercana. Y el pedido puede llegar unos minutos después de cotizar.
        $now = DeliveryZoneService::minutesNow();
        $quote = null;
        foreach ([$branchId, null] as $branch) {
            foreach ([$now, max(0, $now - 20)] as $minutes) {
                try {
                    $option = $this->zones->quote($lat, $lng, $branch, $minutes);
                } catch (HttpException) {
                    // Una sede sin zonas configuradas sigue como antes.
                    return null;
                }
                if ($option['status'] === DeliveryQuote::AVAILABLE && round((float) $option['price'], 2) === $sent) {
                    return null;
                }
                $quote ??= $option;
            }
        }

        throw new HttpException(422, match ($quote['status']) {
            DeliveryQuote::AVAILABLE => 'El costo del delivery es $'.number_format((float) $quote['price'], 2).'. Vuelve a elegir tu ubicación en el mapa para confirmarlo.',
            DeliveryQuote::EVALUATE => 'La sede tiene que confirmar el costo del delivery a esa ubicación antes de pagar.',
            default => 'No entregamos en esa ubicación. Cambia la dirección o elige retiro en la sede.',
        });
    }

    public function attachOrder(object $row, int $orderId): void
    {
        DB::table('delivery_requests')->where('id', $row->id)->update(['order_id' => $orderId, 'closed_at' => now()]);
    }

    public function forCustomer(object $row): array
    {
        $expired = self::expired($row);

        return [
            'code' => self::code($row),
            'token' => $row->token,
            'status' => $expired ? 'expired' : $row->status,
            'price' => ! $expired && in_array($row->status, [self::SENT, self::ACCEPTED], true) ? (float) $row->price : null,
            'latitude' => (float) $row->latitude,
            'longitude' => (float) $row->longitude,
            'branch_id' => (int) $row->branch_id,
            'expires_in' => $row->expires_at && ! $expired ? max(0, (int) now()->diffInSeconds($row->expires_at)) : null,
        ];
    }

    private function forPanel(object $row): array
    {
        $waiting = (int) abs(now()->diffInMinutes($row->created_at));

        return [
            'id' => (int) $row->id,
            'code' => self::code($row),
            'status' => self::expired($row) && ! $row->order_id ? 'expired' : $row->status,
            'latitude' => (float) $row->latitude,
            'longitude' => (float) $row->longitude,
            'distance_km' => (float) $row->distance_km,
            'reason' => $row->reason,
            'reference' => $row->reference,
            'customer_name' => $row->customer_name,
            'customer_phone' => $row->customer_phone,
            'subtotal' => $row->subtotal === null ? null : (float) $row->subtotal,
            'price' => $row->price === null ? null : (float) $row->price,
            'referred' => (bool) $row->referred,
            'assigned_to' => $row->assigned_to === null ? null : (int) $row->assigned_to,
            'assigned_name' => $row->assigned_name,
            'order_id' => $row->order_id === null ? null : (int) $row->order_id,
            'branch_id' => (int) $row->branch_id,
            'waiting_minutes' => $waiting,
            'late' => $row->status === self::PENDING && $waiting >= self::LATE_MINUTES,
            'created_at' => \Illuminate\Support\Carbon::parse($row->created_at)->toIso8601String(),
        ];
    }

    private function closeOpen(string $key): void
    {
        DB::table('delivery_requests')->where('cart_key', $key)->whereIn('status', self::OPEN)->whereNull('order_id')
            ->update(['status' => 'changed', 'closed_at' => now()]);
    }

    private function change(object $row, array $values, ?User $user, string $action): object
    {
        DB::table('delivery_requests')->where('id', $row->id)->update($values);
        $this->zones->log((int) $row->branch_id, $user, $action, [
            'code' => self::code($row),
            'before' => $row->status,
            'after' => $values['status'],
            'price' => $values['price'] ?? $row->price,
        ]);

        return DB::table('delivery_requests')->find($row->id);
    }

    private static function code(object $row): string
    {
        return 'VL-'.str_pad((string) $row->id, 3, '0', STR_PAD_LEFT);
    }

    private static function expired(object $row): bool
    {
        return in_array($row->status, [self::SENT, self::ACCEPTED], true) && $row->expires_at !== null && now()->greaterThan($row->expires_at);
    }

    /** Un metro de diferencia: los decimales se redondean al viajar entre páginas. */
    private static function samePoint(object $row, float $lat, float $lng): bool
    {
        return abs((float) $row->latitude - $lat) < 1e-5 && abs((float) $row->longitude - $lng) < 1e-5;
    }
}
