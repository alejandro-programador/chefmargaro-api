<?php

namespace App\Support;

/**
 * Métodos de pago que aceptan el checkout (web y chatbot) y el reenvío de comprobante.
 * Binance se cobra en USDT con el mismo número del total (1 Ref = 1 USDT).
 */
class PaymentMethods
{
    public const CASH = 'cash';
    public const BANK_TRANSFER = 'bank_transfer';
    public const MOBILE_PAYMENT = 'mobile_payment';
    public const BINANCE = 'binance';
    /** Tarjeta en el punto de venta de la sede, al retirar. Solo pickup y sin comprobante. */
    public const POINT_OF_SALE = 'point_of_sale';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::CASH, self::BANK_TRANSFER, self::MOBILE_PAYMENT, self::BINANCE, self::POINT_OF_SALE];
    }

    /** @return list<string> Métodos en los que el cliente manda una foto o captura. */
    public static function withProof(): array
    {
        return [self::CASH, self::BANK_TRANSFER, self::MOBILE_PAYMENT, self::BINANCE];
    }

    /** El dinero se recibe en la sede: se pre-aprueba primero y se confirma al cobrar. */
    public static function collectedAtBranch(?string $method): bool
    {
        return in_array($method, [self::CASH, self::POINT_OF_SALE], true);
    }
}
