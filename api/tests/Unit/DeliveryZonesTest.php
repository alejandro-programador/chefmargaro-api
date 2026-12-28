<?php

namespace Tests\Unit;

use App\Support\Delivery\DeliveryActions;
use App\Support\Delivery\DeliveryConfig;
use App\Support\Delivery\DeliveryQuote;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Casos de aceptación de la guía de Valencia (páginas 8, 10, 15, 16 y 26). */
class DeliveryZonesTest extends TestCase
{
    private const NOON = 720;

    private const MORRO = [
        [-67.963488, 10.2159992], [-67.956964, 10.2165553], [-67.9571353, 10.2214538],
        [-67.9634001, 10.2209943], [-67.9633137, 10.2200199], [-67.9633137, 10.2194868],
    ];

    public function test_radius_is_the_base_price(): void
    {
        $this->assertQuote('available', 4.0, $this->quote($this->config(), 10.218810, -67.961156));
    }

    public function test_fixed_zone_wins_inside_and_not_outside(): void
    {
        $config = $this->config([$this->zone(['price' => 2.0, 'coords' => self::MORRO])]);

        $this->assertQuote('available', 2.0, $this->quote($config, 10.218810, -67.961156));
        $this->assertQuote('available', 4.0, $this->quote($config, 10.218810, -67.956656));
        $config['zones'][0]['active'] = false;
        $this->assertQuote('available', 4.0, $this->quote($config, 10.218810, -67.961156));
    }

    public function test_fixed_zone_can_be_more_expensive_than_the_radius(): void
    {
        $config = $this->config([$this->zone(['price' => 9.0, 'coords' => self::MORRO])]);

        $this->assertQuote('available', 9.0, $this->quote($config, 10.218810, -67.961156));
    }

    public function test_border_belongs_to_the_zone_and_two_fixed_zones_need_a_person(): void
    {
        $zone = $this->zone(['price' => 2.0, 'coords' => self::MORRO]);
        $config = $this->config([$zone]);
        $this->assertQuote('available', 2.0, $this->quote($config, 10.219750, -67.9633137));

        $config['zones'][] = ['id' => 'b', 'name' => 'Otra'] + $zone;
        $this->assertQuote('evaluate', null, $this->quote($config, 10.219750, -67.9633137));

        $config['zones'][] = ['id' => 'c', 'name' => 'Roja', 'rule' => 'blocked'] + $zone;
        $this->assertQuote('blocked', null, $this->quote($config, 10.219750, -67.9633137));
    }

    public function test_exact_distances(): void
    {
        $config = $this->config();
        foreach ([[1, 1.0], [1.01, 2.0], [3, 2.0], [3.01, 4.0], [6, 4.0], [9, 6.0], [9.01, 8.0], [11.999, 8.0]] as [$km, $price]) {
            $this->assertQuote('available', $price, $this->quote($config, 10.258993 + rad2deg($km / 6371), -67.960158), $km.' km');
        }
        $this->assertQuote('evaluate', null, $this->quote($config, 10.258993 + rad2deg(12.00001 / 6371), -67.960158));
    }

    public function test_far_away_needs_a_person_even_with_a_fixed_zone(): void
    {
        $square = [[-68.07, 10.18], [-68.04, 10.18], [-68.04, 10.21], [-68.07, 10.21]];
        $config = $this->config([$this->zone(['price' => 7.0, 'coords' => $square])]);

        $this->assertQuote('evaluate', null, $this->quote($config, 10.192940, -68.058130));
        $config['zones'][0]['rule'] = 'blocked';
        $this->assertQuote('blocked', null, $this->quote($config, 10.192940, -68.058130));
    }

    public function test_another_city_is_out_of_range(): void
    {
        // Tocuyito, el destino más lejano del tabulador, se valora; Maracay ya es otra ciudad.
        $this->assertQuote('evaluate', null, $this->quote($this->config(), 10.258993 + rad2deg(22.5 / 6371), -67.960158));
        $this->assertQuote('blocked', null, $this->quote($this->config(), 10.262492, -67.58838));
    }

    public function test_schedule_surcharge_and_perimeter(): void
    {
        $schedule = $this->config([$this->zone(['rule' => 'schedule', 'until' => '20:30', 'coords' => self::MORRO])]);
        $this->assertQuote('available', 4.0, $this->quote($schedule, 10.218810, -67.961156, 20 * 60 + 29));
        $this->assertQuote('blocked', null, $this->quote($schedule, 10.218810, -67.961156, 20 * 60 + 30));

        $extra = $this->zone(['rule' => 'surcharge', 'price' => 1.0, 'coords' => self::MORRO]);
        $twice = $this->config([$extra, ['id' => 'b'] + $extra]);
        $this->assertQuote('available', 5.0, $this->quote($twice, 10.218810, -67.961156));

        $perimeter = $this->config([$this->zone(['rule' => 'perimeter', 'coords' => self::MORRO])]);
        $this->assertQuote('available', 4.0, $this->quote($perimeter, 10.218810, -67.961156));
        $this->assertQuote('evaluate', null, $this->quote($perimeter, 10.218810, -67.95));
    }

    public function test_seed_is_valid_for_every_branch(): void
    {
        $seed = $this->seed();
        $this->assertSame(['maracay', 'valencia', 'barquisimeto', 'caracas_florida', 'caracas_catia'], array_keys($seed));
        $this->assertCount(87, $seed['valencia']['destinations']);
        foreach ($seed as $config) {
            $this->assertSame([], DeliveryActions::required($config, DeliveryConfig::clean($config, $config)));
        }
    }

    public function test_wrong_data_is_rejected_with_a_reason(): void
    {
        $config = $this->config([$this->zone(['price' => 2.0, 'coords' => self::MORRO])]);
        $cases = [
            'se cruzan' => ['coords' => [[-67.96, 10.21], [-67.95, 10.22], [-67.95, 10.21], [-67.96, 10.22]]],
            'mismo punto' => ['coords' => [[-67.96, 10.21], [-67.95, 10.22], [-67.95, 10.22], [-67.94, 10.20]]],
            'tres esquinas' => ['coords' => [[-67.96, 10.21], [-67.95, 10.22]]],
            'fuera de Venezuela' => ['coords' => [[10.21, -67.96], [10.22, -67.95], [10.23, -67.95]]],
            'entre 0' => ['price' => -1],
            'dos decimales' => ['price' => 2.555],
            'sin centavos' => ['price' => 2.5],
            'Falta el precio' => ['price' => ''],
            'hasta qué hora' => ['rule' => 'schedule', 'until' => '25:00'],
            'qué hace' => ['rule' => 'gratis'],
            'no existe' => ['destination_id' => 'D999'],
        ];
        foreach ($cases as $message => $change) {
            $new = $config;
            $new['zones'][0] = $change + $new['zones'][0];
            $this->assertRejected($message, $new, $config);
        }

        $new = $config;
        $new['destinations'][] = ['id' => 'x', 'name' => 'el morro I', 'sector' => 'San Diego', 'price' => 3];
        $this->assertRejected('Ya existe', $new, $config);
    }

    public function test_linked_zone_and_destination_share_the_price(): void
    {
        $config = $this->config([$this->zone(['price' => 2.0, 'coords' => self::MORRO, 'destination_id' => 'D20'])]);
        $new = $config;
        $new['destinations'][0]['price'] = 3;
        $this->assertRejected('tienen que ser iguales', $new, $config);

        $new['zones'][0]['price'] = 3;
        $needs = DeliveryActions::required($config, DeliveryConfig::clean($new, $config));
        sort($needs);
        $this->assertSame(['change_rule', 'edit_price'], $needs);
    }

    public function test_every_change_asks_for_its_own_permission(): void
    {
        $config = $this->config([$this->zone(['price' => 2.0, 'coords' => self::MORRO])]);
        $changes = [
            'edit_radii' => function (&$c) { $c['radii'][2]['price'] = 5; },
            'edit_price' => function (&$c) { $c['destinations'][0]['price'] = 3; },
            'edit_destination' => function (&$c) { $c['destinations'][0]['name'] = 'Morro'; },
            'move_pin' => function (&$c) { $c['destinations'][0]['pt'] = [-67.9, 10.2]; },
            'archive_destination' => function (&$c) { $c['destinations'][0]['archived'] = true; },
            'create_destination' => function (&$c) { $c['destinations'][] = ['id' => 'n1', 'name' => 'Nuevo', 'sector' => 'San Diego', 'price' => 1]; },
            'edit_shape' => function (&$c) { $c['zones'][0]['coords'][0] = [-67.964, 10.2155]; },
            'change_rule' => function (&$c) { $c['zones'][0]['price'] = 3; },
            'toggle_zone' => function (&$c) { $c['zones'][0]['active'] = false; },
            'delete_zone' => function (&$c) { $c['zones'] = []; },
            'create_zone' => function (&$c) { $c['zones'][] = ['id' => 'z9', 'name' => 'Nueva', 'active' => false] + $c['zones'][0]; },
            'edit_driver_pay' => function (&$c) { $c['zones'][0]['driver_pay'] = 1; },
        ];
        foreach ($changes as $action => $change) {
            $new = $config;
            $change($new);
            $this->assertSame([$action], DeliveryActions::required($config, DeliveryConfig::clean($new, $config)), $action);
            $this->assertTrue(in_array($action, DeliveryActions::all(), true));
        }
    }

    public function test_hidden_data_is_not_shown_and_is_not_lost(): void
    {
        $config = $this->config([$this->zone(['price' => 2.0, 'driver_pay' => 1.5, 'coords' => self::MORRO])]);
        $actions = ['view_map', 'change_rule'];
        $seen = DeliveryActions::visible($config, $actions);
        $this->assertFalse(isset($seen['destinations']) || isset($seen['radii']) || array_key_exists('driver_pay', $seen['zones'][0]));

        $seen['zones'][0]['price'] = 3;
        $seen['origin'] = ['lat' => 1, 'lng' => -70];
        $saved = DeliveryConfig::clean(DeliveryActions::restoreHidden($seen, $config, $actions), $config);
        $this->assertSame(['change_rule'], DeliveryActions::required($config, $saved));
        $this->assertSame(1.5, $saved['zones'][0]['driver_pay']);
        $this->assertSame($config['origin'], $saved['origin']);
    }

    private function seed(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../../database/data/delivery-zones.json'), true);
    }

    private function config(array $zones = []): array
    {
        return [
            'zones' => $zones,
            'destinations' => [['id' => 'D20', 'name' => 'El Morro I', 'sector' => 'San Diego', 'price' => 2.0, 'pt' => [-67.961156, 10.21881], 'archived' => false, 'driver_pay' => null]],
        ] + $this->seed()['valencia'];
    }

    private function zone(array $data): array
    {
        return $data + ['id' => 'a', 'name' => 'Zona', 'rule' => 'fixed', 'price' => null, 'until' => null, 'active' => true, 'destination_id' => null, 'driver_pay' => null];
    }

    private function quote(array $config, float $lat, float $lng, int $minutes = self::NOON): array
    {
        return DeliveryQuote::resolve($config, $lat, $lng, $minutes);
    }

    private function assertQuote(string $status, ?float $price, array $quote, string $message = ''): void
    {
        $this->assertSame([$status, $price], [$quote['status'], $quote['price']], $message);
    }

    private function assertRejected(string $message, array $new, array $old): void
    {
        try {
            DeliveryConfig::clean($new, $old);
        } catch (InvalidArgumentException $e) {
            $this->assertTrue(str_contains($e->getMessage(), $message), $message.' / '.$e->getMessage());

            return;
        }
        $this->assertTrue(false, 'Debía rechazar: '.$message);
    }
}
