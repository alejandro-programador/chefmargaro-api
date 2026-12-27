<?php

namespace App\Support\Delivery;

/**
 * Permisos del módulo de zonas. Cada uno se da por separado, a una persona y en una sede.
 */
final class DeliveryActions
{
    public const GROUPS = [
        'Consultar' => [
            'view_map' => 'Ver el mapa y las zonas',
            'view_catalog' => 'Ver el tabulador',
            'view_radii' => 'Ver los radios',
            'simulate' => 'Simular direcciones',
        ],
        'Valoraciones' => [
            'view_requests' => 'Ver las solicitudes',
            'receive_alerts' => 'Recibir avisos',
            'take_request' => 'Tomar solicitudes',
            'send_offer' => 'Enviar un precio especial',
            'refer_request' => 'Derivar al encargado',
            'view_history' => 'Ver el historial',
        ],
        'Excepciones' => [
            'decline_coverage' => 'Marcar una solicitud sin cobertura',
            'offer_free' => 'Ofrecer un envío gratis',
        ],
        'Tabulador y radios' => [
            'create_destination' => 'Crear destinos',
            'edit_destination' => 'Editar nombre y sector',
            'edit_price' => 'Cambiar precios del tabulador',
            'move_pin' => 'Cambiar la ubicación guardada',
            'archive_destination' => 'Archivar y restaurar destinos',
            'edit_radii' => 'Cambiar los precios por radio',
        ],
        'Zonas y cobertura' => [
            'create_zone' => 'Crear zonas',
            'edit_shape' => 'Editar los límites',
            'change_rule' => 'Cambiar la regla o el precio de una zona',
            'toggle_zone' => 'Activar y desactivar zonas',
            'delete_zone' => 'Eliminar zonas',
        ],
        'Datos y publicación' => [
            'import' => 'Importar configuración',
            'export' => 'Exportar configuración y tabulador',
            'publish' => 'Publicar cambios',
            'restore' => 'Restaurar versiones',
            'view_driver_pay' => 'Ver el pago al repartidor',
            'edit_driver_pay' => 'Editar el pago al repartidor',
        ],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_values(array_map('array_keys', self::GROUPS)));
    }

    public static function label(string $action): string
    {
        foreach (self::GROUPS as $actions) {
            if (isset($actions[$action])) {
                return $actions[$action];
            }
        }

        return $action;
    }

    /**
     * Permisos que hacen falta para pasar de una configuración a otra.
     *
     * @return list<string>
     */
    public static function required(array $old, array $new): array
    {
        $needs = [];
        $flag = function (string $action, bool $changed) use (&$needs) {
            if ($changed) {
                $needs[$action] = true;
            }
        };

        $flag('edit_radii', $old['radii'] != $new['radii']);

        $before = array_column($old['destinations'], null, 'id');
        $after = array_column($new['destinations'], null, 'id');
        // Un destino no se borra: se archiva. Si desaparece de la lista, exige ese permiso.
        $flag('archive_destination', array_diff_key($before, $after) !== []);
        foreach ($after as $id => $item) {
            $was = $before[$id] ?? null;
            if (! $was) {
                $flag('create_destination', true);
                $flag('edit_driver_pay', $item['driver_pay'] !== null);

                continue;
            }
            $flag('edit_destination', [$was['name'], $was['sector']] !== [$item['name'], $item['sector']]);
            $flag('edit_price', $was['price'] != $item['price']);
            $flag('move_pin', $was['pt'] != $item['pt']);
            $flag('archive_destination', $was['archived'] !== $item['archived']);
            $flag('edit_driver_pay', $was['driver_pay'] !== $item['driver_pay']);
        }

        $before = array_column($old['zones'], null, 'id');
        $after = array_column($new['zones'], null, 'id');
        $flag('delete_zone', array_diff_key($before, $after) !== []);
        foreach ($after as $id => $zone) {
            $was = $before[$id] ?? null;
            if (! $was) {
                $flag('create_zone', true);
                $flag('toggle_zone', $zone['active']);
                $flag('edit_driver_pay', $zone['driver_pay'] !== null);

                continue;
            }
            $flag('edit_shape', $was['coords'] != $zone['coords']);
            $flag('change_rule', [$was['name'], $was['rule'], $was['until'], $was['destination_id']] !== [$zone['name'], $zone['rule'], $zone['until'], $zone['destination_id']]
                || $was['price'] !== $zone['price']);
            $flag('toggle_zone', $was['active'] !== $zone['active']);
            $flag('edit_driver_pay', $was['driver_pay'] !== $zone['driver_pay']);
        }

        return array_keys($needs);
    }

    /**
     * Quita lo que la persona no puede ver.
     *
     * @param  list<string>  $actions
     */
    public static function visible(array $config, array $actions): array
    {
        $can = fn (string $action) => in_array($action, $actions, true);
        if (! $can('view_driver_pay')) {
            foreach (['zones', 'destinations'] as $list) {
                foreach ($config[$list] as $index => $item) {
                    unset($config[$list][$index]['driver_pay']);
                }
            }
        }
        if (! $can('view_map')) {
            unset($config['zones']);
        }
        if (! $can('view_catalog')) {
            unset($config['destinations']);
        }
        if (! $can('view_radii')) {
            unset($config['radii']);
        }

        return $config;
    }

    /**
     * Lo que la persona no ve se conserva tal como estaba, aunque el navegador no lo mande.
     *
     * @param  list<string>  $actions
     */
    public static function restoreHidden(array $incoming, array $current, array $actions): array
    {
        $can = fn (string $action) => in_array($action, $actions, true);
        foreach (['zones' => 'view_map', 'destinations' => 'view_catalog', 'radii' => 'view_radii'] as $section => $view) {
            if (! $can($view)) {
                $incoming[$section] = $current[$section];
            }
        }
        if (! $can('view_driver_pay')) {
            foreach (['zones', 'destinations'] as $list) {
                $known = is_array($incoming[$list] ?? null) ? array_column($current[$list], 'driver_pay', 'id') : [];
                foreach ($incoming[$list] ?? [] as $index => $item) {
                    if (is_array($item)) {
                        $incoming[$list][$index]['driver_pay'] = $known[$item['id'] ?? ''] ?? null;
                    }
                }
            }
        }
        // El punto de la sede y los límites de la valoración no se editan desde el panel.
        $incoming['origin'] = $current['origin'];
        $incoming['evaluate_from_km'] = $current['evaluate_from_km'];
        $incoming['max_km'] = $current['max_km'];

        return $incoming;
    }
}
