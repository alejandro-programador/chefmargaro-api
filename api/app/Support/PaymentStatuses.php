<?php

namespace App\Support;

/**
 * Estados de un pago.
 *
 * Efectivo va en dos pasos: el verificador pre-aprueba con la foto del billete
 * (el pedido sigue a cocina) y aprueba cuando el efectivo llega a la sede.
 * Punto de venta va igual: se pre-aprueba y se aprueba cuando el cliente paga en caja.
 */
class PaymentStatuses
{
    public const PENDING = 'pending';
    public const PRE_APPROVED = 'pre_approved';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';
    public const REFUNDED = 'refunded';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::PENDING, self::PRE_APPROVED, self::COMPLETED, self::FAILED, self::REFUNDED];
    }

    /** El pedido ya puede seguir: la pre-aprobación cuenta igual que la aprobación. */
    public static function releasesOrder(?string $status): bool
    {
        return in_array($status, [self::PRE_APPROVED, self::COMPLETED], true);
    }

    /**
     * Mensaje de error si el cambio no está permitido; null si se puede.
     * Solo un pago pendiente en efectivo o por punto de venta puede pre-aprobarse.
     */
    public static function transitionError(?string $from, string $to, ?string $method): ?string
    {
        if ($to !== self::PRE_APPROVED || $from === self::PRE_APPROVED) {
            return null;
        }
        if (! PaymentMethods::collectedAtBranch($method)) {
            return 'Solo los pagos en efectivo o por punto de venta pueden quedar pre-aprobados.';
        }
        if ($from !== self::PENDING) {
            return 'Solo un pago pendiente puede pre-aprobarse.';
        }

        return null;
    }
}
