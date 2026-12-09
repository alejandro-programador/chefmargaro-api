<?php

namespace App\Support;

class OrderStatus
{
    public const PENDING_PAYMENT = 'pending_payment';

    public const PAYMENT_VERIFIED = 'payment_verified';

    public const CONFIRMED = 'confirmed';

    public const PREPARING = 'preparing';

    public const PREPARED = 'prepared';

    public const DISPATCHED = 'dispatched';

    public const DELIVERED = 'delivered';

    public const READY_FOR_PICKUP = 'ready_for_pickup';

    public const PICKED_UP = 'picked_up';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::PENDING_PAYMENT,
            self::PAYMENT_VERIFIED,
            self::CONFIRMED,
            self::PREPARING,
            self::PREPARED,
            self::DISPATCHED,
            self::DELIVERED,
            self::READY_FOR_PICKUP,
            self::PICKED_UP,
            self::COMPLETED,
            self::CANCELLED,
        ];
    }

    /**
     * Estados que el admin puede asignar según el tipo de entrega.
     *
     * @return list<array{value: string, admin_label: string, customer_label: string}>
     */
    public static function adminOptionsFor(string $deliveryType): array
    {
        $type = strtolower(trim($deliveryType));

        if ($type === 'delivery') {
            return [
                [
                    'value' => self::CONFIRMED,
                    'admin_label' => '✅ Confirmar pedido',
                    'customer_label' => '✅ Pedido confirmado',
                ],
                [
                    'value' => self::PREPARING,
                    'admin_label' => '👨‍🍳 Iniciar preparación',
                    'customer_label' => '👨‍🍳 En preparación',
                ],
                [
                    'value' => self::PREPARED,
                    'admin_label' => '📦 Marcar como preparado',
                    'customer_label' => '📦 Esperando al repartidor',
                ],
                [
                    'value' => self::DISPATCHED,
                    'admin_label' => '🛵 Despachar pedido',
                    'customer_label' => '🛵 Pedido en camino',
                ],
                [
                    'value' => self::DELIVERED,
                    'admin_label' => '🏁 Marcar como entregado',
                    'customer_label' => '🍣 Pedido entregado',
                ],
            ];
        }

        return [
            [
                'value' => self::CONFIRMED,
                'admin_label' => '✅ Confirmar pedido',
                'customer_label' => '✅ Pedido confirmado',
            ],
            [
                'value' => self::PREPARING,
                'admin_label' => '👨‍🍳 Iniciar preparación',
                'customer_label' => '👨‍🍳 En preparación',
            ],
            [
                'value' => self::READY_FOR_PICKUP,
                'admin_label' => '🛍️ Listo para retirar',
                'customer_label' => '🛍️ Listo para retirar',
            ],
            [
                'value' => self::PICKED_UP,
                'admin_label' => '🏁 Marcar como retirado',
                'customer_label' => '🍣 Pedido retirado',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedValuesFor(string $deliveryType): array
    {
        $fulfillment = array_column(self::adminOptionsFor($deliveryType), 'value');

        return array_values(array_unique(array_merge(
            [
                self::PENDING_PAYMENT,
                self::PAYMENT_VERIFIED,
                self::COMPLETED,
                self::CANCELLED,
            ],
            $fulfillment
        )));
    }

    public static function isAllowedFor(string $status, string $deliveryType): bool
    {
        return in_array($status, self::allowedValuesFor($deliveryType), true);
    }

    public static function customerLabel(?string $status, ?string $deliveryType = null): string
    {
        $status = strtolower((string) $status);
        $type = strtolower(trim((string) $deliveryType));

        foreach (self::adminOptionsFor($type === 'delivery' ? 'delivery' : 'pickup') as $option) {
            if ($option['value'] === $status) {
                return $option['customer_label'];
            }
        }

        // Si el status es de delivery pero la orden ahora es pickup (o viceversa), buscar en el otro flujo.
        $otherType = $type === 'delivery' ? 'pickup' : 'delivery';
        foreach (self::adminOptionsFor($otherType) as $option) {
            if ($option['value'] === $status) {
                return $option['customer_label'];
            }
        }

        return match ($status) {
            self::PENDING_PAYMENT, 'pending' => 'Pendiente de pago',
            self::PAYMENT_VERIFIED => 'Pago verificado',
            self::COMPLETED => 'Completado',
            self::CANCELLED => 'Cancelado',
            default => $status !== '' ? $status : 'Desconocido',
        };
    }

    public static function adminLabel(?string $status, ?string $deliveryType = null): string
    {
        $status = strtolower((string) $status);
        $type = strtolower(trim((string) $deliveryType));

        foreach (self::adminOptionsFor($type === 'delivery' ? 'delivery' : 'pickup') as $option) {
            if ($option['value'] === $status) {
                return $option['admin_label'];
            }
        }

        $otherType = $type === 'delivery' ? 'pickup' : 'delivery';
        foreach (self::adminOptionsFor($otherType) as $option) {
            if ($option['value'] === $status) {
                return $option['admin_label'];
            }
        }

        return match ($status) {
            self::PENDING_PAYMENT, 'pending' => 'Pendiente de pago',
            self::PAYMENT_VERIFIED => 'Pago verificado',
            self::COMPLETED => 'Completado',
            self::CANCELLED => 'Cancelado',
            default => $status !== '' ? $status : 'Desconocido',
        };
    }
}
