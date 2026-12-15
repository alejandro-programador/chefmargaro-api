<?php

namespace App\Support;

use App\Models\Payment;
use Illuminate\Support\Str;

/**
 * Enlace público donde el cliente ve el estado de su pago y reenvía el comprobante.
 */
final class PaymentStatusLink
{
    /** Crea el token si el pago todavía no tiene uno. */
    public static function forPayment(Payment $payment, float $amount): string
    {
        if (! $payment->status_view_token) {
            do {
                $token = Str::random(48);
            } while (Payment::where('status_view_token', $token)->exists());
            $payment->update(['status_view_token' => $token]);
            $payment->refresh();
        }

        return self::url((string) $payment->status_view_token, $amount);
    }

    /** Solo arma el enlace: no escribe en la base de datos. */
    public static function existing(?Payment $payment, float $amount): ?string
    {
        $token = trim((string) ($payment?->status_view_token ?? ''));

        return $token === '' ? null : self::url($token, $amount);
    }

    public static function url(string $token, float $amount): string
    {
        $publicBase = config('app.public_url') ?: config('app.url');
        $apiBase = rtrim((string) config('app.api_url'), '/');
        $statusPagePath = '/'.ltrim((string) config('app.payment_status_page_path', '/payment-status.html'), '/');

        return rtrim((string) $publicBase, '/').$statusPagePath
            .'?token='.$token
            .'&api_base='.urlencode($apiBase)
            .'&amount='.urlencode((string) $amount);
    }
}
