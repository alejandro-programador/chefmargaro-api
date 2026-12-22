<?php

namespace App\Support;

use App\Models\Branch;
use Carbon\CarbonInterface;

/**
 * Estado de pedidos de una sede según su horario y la pausa manual.
 * Hora de Venezuela; el reloj del cliente no cuenta.
 */
class BranchSchedule
{
    public const OPEN = 'open';

    public const CLOSING_SOON = 'closing_soon';

    public const CLOSED = 'closed';

    public const PAUSED = 'paused';

    public const DEFAULT_CLOSING_SOON = '⏰ ¡Nos queda {minutos}! Cerramos cocina a las {cierre}. Pide tus rolls antes de esa hora para que alcancemos a prepararte tu pedido.';

    public const DEFAULT_CLOSED_CHECKOUT = 'Nuestro proceso de pedidos cerró a las {cierre}, pero puedes ir armando tu carrito para mañana. ¡Te esperamos con el sushi bien fresco! 🥢';

    public const DEFAULT_RESTING = 'En este momento nuestra cocina está descansando, así que los pedidos están pausados; Los pedidos se reactivarán en nuestro próximo horario de atención.';

    /**
     * @return array{state: string, can_order: bool, opens_at: ?string, closes_at: ?string, minutes_left: ?int, messages: array{closing_soon: string, closed_checkout: string, resting: string}}
     */
    public static function status(Branch $branch, ?CarbonInterface $now = null): array
    {
        $now ??= now((string) config('app.business_timezone', 'America/Caracas'));
        $now = $now->copy()->setTimezone((string) config('app.business_timezone', 'America/Caracas'));

        $opens = self::minutes($branch->opens_at);
        $closes = self::minutes($branch->closes_at);
        $current = $now->hour * 60 + $now->minute;
        $minutesLeft = null;

        if ($branch->orders_paused) {
            $state = self::PAUSED;
        } elseif ($opens === null || $closes === null || $opens === $closes) {
            $state = self::OPEN;
        } else {
            // Si el cierre es menor que la apertura, el horario cruza la medianoche.
            $inside = $opens < $closes
                ? ($current >= $opens && $current < $closes)
                : ($current >= $opens || $current < $closes);

            if (! $inside) {
                $state = self::CLOSED;
            } else {
                $minutesLeft = ($closes - $current + 1440) % 1440;
                $warning = (int) $branch->warning_minutes;
                $state = $warning > 0 && $minutesLeft <= $warning ? self::CLOSING_SOON : self::OPEN;
            }
        }

        $closing = self::label($branch->closes_at);
        $replace = fn (string $text) => str_replace(
            ['{cierre}', '{apertura}', '{minutos}'],
            [$closing, self::label($branch->opens_at), self::duration($minutesLeft)],
            $text
        );
        $pick = fn (?string $custom, string $default) => $replace(trim((string) $custom) !== '' ? trim((string) $custom) : $default);

        return [
            'state' => $state,
            'can_order' => in_array($state, [self::OPEN, self::CLOSING_SOON], true),
            'opens_at' => $branch->opens_at,
            'closes_at' => $branch->closes_at,
            'minutes_left' => $minutesLeft,
            'messages' => [
                'closing_soon' => $pick($branch->msg_closing_soon, self::DEFAULT_CLOSING_SOON),
                // En pausa manual no se habla de una hora de cierre.
                'closed_checkout' => $state === self::PAUSED
                    ? $pick($branch->msg_resting, self::DEFAULT_RESTING)
                    : $pick($branch->msg_closed_checkout, self::DEFAULT_CLOSED_CHECKOUT),
                'resting' => $pick($branch->msg_resting, self::DEFAULT_RESTING),
            ],
        ];
    }

    private static function minutes(?string $time): ?int
    {
        if (! is_string($time) || ! preg_match('/^(\d{1,2}):(\d{2})/', $time, $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    /** 22:00 → "10:00 p. m." */
    private static function label(?string $time): string
    {
        $minutes = self::minutes($time);
        if ($minutes === null) {
            return '';
        }
        $hour = intdiv($minutes, 60);
        $suffix = $hour >= 12 ? 'p. m.' : 'a. m.';
        $hour12 = $hour % 12 === 0 ? 12 : $hour % 12;

        return sprintf('%d:%02d %s', $hour12, $minutes % 60, $suffix);
    }

    private static function duration(?int $minutes): string
    {
        if ($minutes === null) {
            return '';
        }
        if ($minutes >= 60 && $minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);

            return $hours === 1 ? '1 hora' : $hours.' horas';
        }

        return max(1, $minutes).' min';
    }
}
