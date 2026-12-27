<?php

namespace App\Support\Delivery;

/**
 * Precio del delivery para un punto. Es el único cálculo: lo usan el simulador, la web y el chatbot.
 *
 * Orden: sin cobertura, valoración, tarifa fija y, si nada aplica, el radio.
 */
final class DeliveryQuote
{
    public const AVAILABLE = 'available';

    public const EVALUATE = 'evaluate';

    public const BLOCKED = 'blocked';

    /** Tolerancia para contar el borde como parte de la zona (cerca de 1 cm). */
    private const EDGE = 1e-7;

    /**
     * @param  array<string, mixed>  $config
     * @param  int  $minutes  Hora de Venezuela en minutos desde la medianoche.
     * @return array<string, mixed>
     */
    public static function resolve(array $config, float $lat, float $lng, int $minutes): array
    {
        $km = self::distanceKm($config['origin']['lat'], $config['origin']['lng'], $lat, $lng);
        $base = ['distance_km' => $km, 'radius' => null, 'price' => null, 'base' => null, 'surcharge' => 0.0, 'zone' => null];

        $inside = [];
        $outsidePerimeter = false;
        foreach ($config['zones'] as $zone) {
            if (! $zone['active']) {
                continue;
            }
            $contains = self::contains($zone['coords'], $lat, $lng);
            if ($zone['rule'] === 'perimeter') {
                $outsidePerimeter = $outsidePerimeter || ! $contains;
            } elseif ($contains) {
                $inside[$zone['rule']][] = $zone;
            }
        }

        $closed = array_filter($inside['schedule'] ?? [], fn ($zone) => $minutes >= self::minutes($zone['until']));
        $blocked = ($inside['blocked'] ?? [])[0] ?? array_values($closed)[0] ?? null;
        if ($blocked) {
            return self::result(self::BLOCKED, $blocked['rule'] === 'schedule' ? 'schedule' : 'no_coverage', $base, $blocked);
        }

        // Otra ciudad: ni siquiera se pide valoración.
        if ($km > $config['max_km']) {
            return self::result(self::BLOCKED, 'too_far', $base);
        }
        if ($km >= $config['evaluate_from_km']) {
            return self::result(self::EVALUATE, 'distance', $base);
        }
        if ($outsidePerimeter) {
            return self::result(self::EVALUATE, 'outside_perimeter', $base);
        }
        if (! empty($inside['evaluate'])) {
            return self::result(self::EVALUATE, 'special_zone', $base, $inside['evaluate'][0]);
        }

        $fixed = $inside['fixed'] ?? [];
        if (count($fixed) > 1) {
            return self::result(self::EVALUATE, 'overlapping_zones', $base);
        }

        $radius = self::radius($config, $km);
        $base['radius'] = $radius['name'];
        if ($fixed) {
            $price = (float) $fixed[0]['price'];

            return self::result(self::AVAILABLE, 'fixed_zone', ['price' => $price, 'base' => $price] + $base, $fixed[0]);
        }

        // Una zona de recargo dibujada dos veces se cobra una sola vez.
        $extra = 0.0;
        $extraZone = null;
        foreach ($inside['surcharge'] ?? [] as $zone) {
            if ((float) $zone['price'] > $extra) {
                $extra = (float) $zone['price'];
                $extraZone = $zone;
            }
        }

        return self::result(self::AVAILABLE, 'radius', [
            'price' => round($radius['price'] + $extra, 2),
            'base' => (float) $radius['price'],
            'surcharge' => $extra,
        ] + $base, $extraZone);
    }

    public static function distanceKm(float $latA, float $lngA, float $latB, float $lngB): float
    {
        $dLat = deg2rad($latB - $latA);
        $dLng = deg2rad($lngB - $lngA);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($latA)) * cos(deg2rad($latB)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * asin(min(1.0, sqrt($h)));
    }

    /**
     * @param  list<array{0: float, 1: float}>  $coords  Esquinas [lng, lat]. El borde cuenta como dentro.
     */
    public static function contains(array $coords, float $lat, float $lng): bool
    {
        $inside = false;
        $count = count($coords);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $coords[$i];
            [$xj, $yj] = $coords[$j];
            if (self::onSegment($lng, $lat, $xi, $yi, $xj, $yj)) {
                return true;
            }
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    public static function minutes(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }

    private static function onSegment(float $px, float $py, float $ax, float $ay, float $bx, float $by): bool
    {
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $length = $dx * $dx + $dy * $dy;
        $t = $length > 0 ? max(0, min(1, (($px - $ax) * $dx + ($py - $ay) * $dy) / $length)) : 0;

        return hypot($px - ($ax + $t * $dx), $py - ($ay + $t * $dy)) <= self::EDGE;
    }

    /**
     * El límite exacto de un radio pertenece al más cercano: 3 km es R2 y 3,01 km es R3.
     *
     * @return array{name: string, max: float, price: float}
     */
    private static function radius(array $config, float $km): array
    {
        foreach ($config['radii'] as $radius) {
            // Un milímetro de tolerancia: el cálculo con decimales no puede subir de radio.
            if ($km <= $radius['max'] + 1e-6) {
                return $radius;
            }
        }

        return $config['radii'][count($config['radii']) - 1];
    }

    private static function result(string $status, string $reason, array $data, ?array $zone = null): array
    {
        return [
            'status' => $status,
            'reason' => $reason,
            'zone' => $zone ? ['id' => $zone['id'], 'name' => $zone['name']] : null,
        ] + $data;
    }
}
