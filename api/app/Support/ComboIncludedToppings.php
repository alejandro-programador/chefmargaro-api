<?php

namespace App\Support;

/**
 * Toppings incluidos en cada grupo de 10 rolls.
 * Van en el JSON de Xetux como productos del combo, al mismo nivel que las salsas.
 */
class ComboIncludedToppings
{
    public const CRUNCH_SKU = 'XPRO2604000089';

    public const ENSALADA_SKU = 'XPRO2509000012';

    /**
     * @param  array<int, mixed>  $combinaciones
     */
    public static function hasChoice(array $combinaciones): bool
    {
        foreach ($combinaciones as $row) {
            if (! is_array($row) || self::skipRow($row)) {
                continue;
            }
            if (self::flag($row['topping_crunch'] ?? null) || self::flag($row['topping_ensalada'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $comboLine
     * @param  array<int, array<string, mixed>>  $products
     * @return array<int, array{product: array<string, mixed>, quantity: int, price: float}>
     */
    public static function selections(array $comboLine, array $products): array
    {
        $crunchQty = 0;
        $ensaladaQty = 0;

        foreach ($comboLine['combinaciones'] ?? [] as $row) {
            if (! is_array($row) || self::skipRow($row)) {
                continue;
            }
            if (self::flag($row['topping_crunch'] ?? null)) {
                $crunchQty++;
            }
            if (self::flag($row['topping_ensalada'] ?? null)) {
                $ensaladaQty++;
            }
        }

        $selections = [];
        if ($crunchQty > 0) {
            $product = self::firstBySku($products, self::CRUNCH_SKU);
            if ($product !== null) {
                $selections[] = ['product' => $product, 'quantity' => $crunchQty, 'price' => 0.0];
            }
        }
        if ($ensaladaQty > 0) {
            $product = self::firstBySku($products, self::ENSALADA_SKU);
            if ($product !== null) {
                $selections[] = ['product' => $product, 'quantity' => $ensaladaQty, 'price' => 0.0];
            }
        }

        return $selections;
    }

    /**
     * El catálogo puede repetir el mismo SKU. Se usa la primera aparición.
     *
     * @param  array<int, array<string, mixed>>  $products
     * @return array<string, mixed>|null
     */
    public static function firstBySku(array $products, string $sku): ?array
    {
        $wanted = strtoupper(trim($sku));
        if ($wanted === '') {
            return null;
        }

        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }
            if (strtoupper(trim((string) ($product['sku'] ?? ''))) === $wanted) {
                return $product;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected static function skipRow(array $row): bool
    {
        $kind = (string) ($row['kind'] ?? '');
        if (in_array($kind, ['sauce', 'drink', 'roll_preferences'], true)) {
            return true;
        }

        $textura = strtoupper(trim((string) ($row['textura'] ?? '')));

        return $textura === 'TOPPING';
    }

    protected static function flag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'si', 'sí', 'yes'], true);
    }
}
