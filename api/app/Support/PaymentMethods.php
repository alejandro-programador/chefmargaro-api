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

    /** @return list<string> */
    public static function all(): array
    {
        return [self::CASH, self::BANK_TRANSFER, self::MOBILE_PAYMENT, self::BINANCE];
    }
}
