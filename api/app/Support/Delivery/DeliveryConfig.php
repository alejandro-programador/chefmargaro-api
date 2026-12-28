<?php

namespace App\Support\Delivery;

use InvalidArgumentException;

/**
 * Forma y validación de la configuración de una sede (radios, tabulador y zonas).
 */
final class DeliveryConfig
{
    public const RULES = ['fixed', 'evaluate', 'blocked', 'schedule', 'surcharge', 'perimeter'];

    private const PRICED = ['fixed', 'surcharge'];

    private const MAX_PRICE = 500;

    /**
     * Devuelve la configuración limpia o lanza el primer error con un mensaje para la persona.
     *
     * @param  array<string, mixed>  $old  Lo ya guardado: los trazados viejos que no cambian no se vuelven a revisar.
     */
    public static function clean(array $input, array $old): array
    {
        $config = [
            'origin' => $old['origin'],
            'evaluate_from_km' => $old['evaluate_from_km'],
            'max_km' => $old['max_km'],
            'radii' => self::radii($input['radii'] ?? null, $old['radii']),
            'destinations' => self::destinations($input['destinations'] ?? null),
            'zones' => self::zones($input['zones'] ?? null, array_column($old['zones'], 'coords', 'id')),
        ];
        self::checkLinks($config);

        return $config;
    }

    private static function radii(mixed $input, array $old): array
    {
        if (! is_array($input) || count($input) !== count($old)) {
            self::fail('Los radios no están completos.');
        }
        foreach ($old as $index => $radius) {
            $row = $input[$index] ?? null;
            $old[$index]['price'] = self::tariff(is_array($row) ? ($row['price'] ?? null) : null, 'el radio '.$radius['name']);
        }

        return $old;
    }

    private static function destinations(mixed $input): array
    {
        if (! is_array($input) || count($input) > 1000) {
            self::fail('El tabulador no es válido.');
        }
        $ids = [];
        $names = [];
        $clean = [];
        foreach ($input as $row) {
            if (! is_array($row)) {
                self::fail('El tabulador tiene una fila que no es válida.');
            }
            $id = self::id($row['id'] ?? null, $ids);
            $name = self::text($row['name'] ?? null, 'El destino necesita un nombre.');
            $sector = self::text($row['sector'] ?? null, 'Falta el sector de '.$name.'.');
            $archived = (bool) ($row['archived'] ?? false);
            $key = mb_strtolower($sector.'|'.$name);
            if (! $archived && isset($names[$key])) {
                self::fail('Ya existe '.$name.' en '.$sector.'.');
            }
            if (! $archived) {
                $names[$key] = true;
            }
            $clean[] = [
                'id' => $id,
                'name' => $name,
                'sector' => $sector,
                'price' => self::tariff($row['price'] ?? null, $name),
                'pt' => isset($row['pt']) ? self::point($row['pt'], $name) : null,
                'archived' => $archived,
                'driver_pay' => self::optionalPrice($row['driver_pay'] ?? null, 'el repartidor en '.$name),
            ];
        }

        return $clean;
    }

    /** @param  array<string, mixed>  $known */
    private static function zones(mixed $input, array $known): array
    {
        if (! is_array($input) || count($input) > 500) {
            self::fail('La lista de zonas no es válida.');
        }
        $ids = [];
        $clean = [];
        foreach ($input as $row) {
            if (! is_array($row)) {
                self::fail('Hay una zona que no es válida.');
            }
            $id = self::id($row['id'] ?? null, $ids);
            $name = self::text($row['name'] ?? null, 'La zona necesita un nombre.');
            $rule = $row['rule'] ?? null;
            if (! in_array($rule, self::RULES, true)) {
                self::fail('Elige qué hace la zona '.$name.'.');
            }
            $until = null;
            if ($rule === 'schedule') {
                $until = (string) ($row['until'] ?? '');
                if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $until)) {
                    self::fail('Indica hasta qué hora se entrega en '.$name.'.');
                }
            }
            $clean[] = [
                'id' => $id,
                'name' => $name,
                'rule' => $rule,
                'price' => in_array($rule, self::PRICED, true) ? self::tariff($row['price'] ?? null, $name) : null,
                'until' => $until,
                'active' => (bool) ($row['active'] ?? false),
                'destination_id' => isset($row['destination_id']) ? (string) $row['destination_id'] : null,
                'driver_pay' => self::optionalPrice($row['driver_pay'] ?? null, 'el repartidor en '.$name),
                'coords' => self::shape($row['coords'] ?? null, $name, $known[$id] ?? null),
            ];
        }

        return $clean;
    }

    /** Una zona de precio fijo unida a un destino cobra lo mismo que su ficha. */
    private static function checkLinks(array $config): void
    {
        $destinations = array_column($config['destinations'], null, 'id');
        $linked = [];
        foreach ($config['zones'] as $zone) {
            $id = $zone['destination_id'];
            if ($id === null) {
                continue;
            }
            $destination = $destinations[$id] ?? null;
            if (! $destination) {
                self::fail('La zona '.$zone['name'].' está unida a un destino que no existe.');
            }
            if (isset($linked[$id])) {
                self::fail($destination['name'].' ya tiene una zona.');
            }
            $linked[$id] = true;
            if ($zone['active'] && $destination['archived']) {
                self::fail('Desactiva la zona '.$zone['name'].' antes de archivar su destino.');
            }
            if ($zone['rule'] === 'fixed' && $zone['price'] !== $destination['price']) {
                self::fail('El precio de la zona '.$zone['name'].' y el del tabulador tienen que ser iguales.');
            }
        }
    }

    private static function shape(mixed $input, string $name, mixed $known): array
    {
        if (! is_array($input) || count($input) > 600) {
            self::fail('El dibujo de '.$name.' no es válido.');
        }
        $coords = array_map(fn ($point) => self::point($point, $name), array_values($input));
        if ($known !== null && $coords == $known) {
            return $known;
        }
        if (count($coords) < 3) {
            self::fail('La zona '.$name.' necesita al menos tres esquinas.');
        }
        if (count(array_unique(array_map(fn ($point) => implode(',', $point), $coords))) !== count($coords)) {
            self::fail('La zona '.$name.' tiene dos esquinas en el mismo punto.');
        }
        if (self::crosses($coords)) {
            self::fail('Los lados de la zona '.$name.' se cruzan. Mueve una esquina.');
        }

        return $coords;
    }

    private static function crosses(array $p): bool
    {
        $side = fn ($a, $b, $c) => ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);
        $between = fn ($a, $b, $c) => min($a[0], $b[0]) <= $c[0] && $c[0] <= max($a[0], $b[0])
            && min($a[1], $b[1]) <= $c[1] && $c[1] <= max($a[1], $b[1]);
        $n = count($p);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if ($j === $i + 1 || ($i === 0 && $j === $n - 1)) {
                    continue;
                }
                [$a, $b, $c, $d] = [$p[$i], $p[$i + 1], $p[$j], $p[($j + 1) % $n]];
                $s1 = $side($a, $b, $c) <=> 0;
                $s2 = $side($a, $b, $d) <=> 0;
                $s3 = $side($c, $d, $a) <=> 0;
                $s4 = $side($c, $d, $b) <=> 0;
                if (($s1 * $s2 < 0 && $s3 * $s4 < 0)
                    || ($s1 === 0 && $between($a, $b, $c)) || ($s2 === 0 && $between($a, $b, $d))
                    || ($s3 === 0 && $between($c, $d, $a)) || ($s4 === 0 && $between($c, $d, $b))) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function point(mixed $point, string $name): array
    {
        if (! is_array($point) || ! is_numeric($point[0] ?? null) || ! is_numeric($point[1] ?? null)) {
            self::fail('La ubicación de '.$name.' no es válida.');
        }
        $lng = round((float) $point[0], 7);
        $lat = round((float) $point[1], 7);
        if ($lng < -74 || $lng > -59 || $lat < 0 || $lat > 13) {
            self::fail('La ubicación de '.$name.' queda fuera de Venezuela.');
        }

        return [$lng, $lat];
    }

    private static function optionalPrice(mixed $value, string $what): ?float
    {
        return $value === null || $value === '' ? null : self::price($value, $what);
    }

    /** Lo que paga el cliente: Xetux solo tiene productos de delivery en dólares enteros. */
    private static function tariff(mixed $value, string $what): float
    {
        $price = self::price($value, $what);
        if (floor($price) !== $price) {
            self::fail('El precio de '.$what.' tiene que ir sin centavos: Xetux solo cobra deliverys en dólares enteros.');
        }

        return $price;
    }

    private static function price(mixed $value, string $what): float
    {
        if ((! is_int($value) && ! is_float($value) && ! is_string($value)) || ! is_numeric($value)) {
            self::fail('Falta el precio de '.$what.'.');
        }
        $number = (float) $value;
        if ($number < 0 || $number > self::MAX_PRICE) {
            self::fail('El precio de '.$what.' tiene que estar entre 0 y '.self::MAX_PRICE.'.');
        }
        if (abs($number - round($number, 2)) > 1e-9) {
            self::fail('El precio de '.$what.' lleva como máximo dos decimales.');
        }

        return round($number, 2);
    }

    private static function text(mixed $value, string $message): string
    {
        $text = is_string($value) ? trim($value) : '';
        if ($text === '' || mb_strlen($text) > 120) {
            self::fail($text === '' ? $message : 'El nombre es demasiado largo.');
        }

        return $text;
    }

    /** @param  array<string, bool>  $seen */
    private static function id(mixed $value, array &$seen): string
    {
        $id = is_string($value) ? $value : '';
        if (! preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id) || isset($seen[$id])) {
            self::fail('Hay un registro repetido o sin identificador.');
        }
        $seen[$id] = true;

        return $id;
    }

    private static function fail(string $message): never
    {
        throw new InvalidArgumentException($message);
    }
}
