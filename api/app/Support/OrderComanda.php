<?php

namespace App\Support;

use App\Models\Order;

/**
 * Comanda completa del pedido en texto: productos, rolls, salsas, bebidas y preferencias.
 * Es lo que el verificador necesita ver en RayoFlow (misma lógica que el detalle del admin).
 */
class OrderComanda
{
    public static function text(Order $order): string
    {
        $blocks = [];
        foreach ($order->orderItems as $item) {
            $blocks[] = self::itemText($item);
        }

        $text = implode("\n\n", array_filter($blocks));
        $comment = trim((string) $order->notes);
        if ($comment !== '') {
            $text .= ($text !== '' ? "\n\n" : '').'Comentario del cliente: '.$comment;
        }

        return $text;
    }

    private static function itemText($item): string
    {
        $combinaciones = is_array($item->combinaciones) ? $item->combinaciones : [];
        $snapshot = null;
        foreach ($combinaciones as $row) {
            if (is_array($row) && ($row['kind'] ?? null) === 'whatsapp_item') {
                $snapshot = $row;
                break;
            }
        }
        $source = ! empty($snapshot['combinaciones']) && is_array($snapshot['combinaciones'])
            ? $snapshot['combinaciones']
            : $combinaciones;

        $name = $item->product?->name ?? $item->combo?->name ?? $item->extra?->title ?? ($snapshot['product_name'] ?? 'Item');
        $lines = [(int) ($item->quantity ?? 1).' x '.trim((string) $name)];

        if (! empty($snapshot['bebida'])) {
            $lines[] = '  Bebida: '.$snapshot['bebida'];
        }
        if (! empty($snapshot['topping'])) {
            $lines[] = '  Topping: '.$snapshot['topping'];
        }

        foreach ($source as $row) {
            if (is_array($row) && ($row['kind'] ?? null) === 'flavor' && ! empty($row['product_name'])) {
                $lines[] = '  Sabor: '.$row['product_name'];
            }
        }

        $pieces = [];
        foreach ($source as $row) {
            if (is_array($row) && ($row['kind'] ?? null) === 'accompaniment' && (int) ($row['quantity'] ?? 0) > 0) {
                $pieces[] = ($row['product_name'] ?? '').' x'.(int) $row['quantity'];
            }
        }
        if ($pieces) {
            $lines[] = '  '.implode(', ', $pieces);
        }

        $n = 0;
        foreach ($source as $row) {
            $line = self::combinationLine($row);
            if ($line !== '') {
                $lines[] = '  '.(++$n).'. '.$line;
            }
        }

        foreach (self::preferenceLines($source) as $line) {
            $lines[] = '  '.$line;
        }

        return implode("\n", $lines);
    }

    private static function flag($value): bool
    {
        $text = strtolower(trim((string) $value));

        return in_array($text, ['1', 'true', 'si', 'sí'], true);
    }

    private static function answer(array $row, string $key): ?string
    {
        if (! array_key_exists($key, $row) || $row[$key] === null || $row[$key] === '') {
            return null;
        }

        return self::flag($row[$key]) ? 'Sí' : 'No';
    }

    /** @return list<string> */
    private static function preferenceLines(array $source): array
    {
        $row = null;
        foreach ($source as $combi) {
            if (is_array($combi) && ($combi['kind'] ?? null) === 'roll_preferences') {
                $row = $combi;
                break;
            }
        }
        if (! $row) {
            return [];
        }

        $lines = [];
        if ($v = self::answer($row, 'rollsConSesamo')) {
            $lines[] = 'Sésamo: '.$v;
        }
        $combined = self::answer($row, 'rollsConQuesoCremaCebollin');
        $queso = self::answer($row, 'rollsConQuesoCrema') ?? $combined;
        $cebollin = self::answer($row, 'rollsConCebollin') ?? $combined;
        if ($queso) {
            $lines[] = 'Queso crema: '.$queso;
        }
        if ($cebollin) {
            $lines[] = 'Cebollín: '.$cebollin;
        }

        return $lines;
    }

    private static function combinationLine($combi): string
    {
        if (! is_array($combi)) {
            return '';
        }
        $kind = $combi['kind'] ?? '';
        if (in_array($kind, ['roll_preferences', 'flavor', 'accompaniment', 'whatsapp_item'], true)) {
            return '';
        }
        if ($kind === 'sauce') {
            $name = trim((string) ($combi['proteina'] ?? $combi['product_name'] ?? ''));
            if ($name === '') {
                return '';
            }
            $qty = (int) ($combi['quantity'] ?? 0) ?: ltrim((string) ($combi['complemento'] ?? ''), 'xX');

            return $qty ? "Salsa: $name x$qty" : "Salsa: $name";
        }
        if ($kind === 'drink') {
            $name = trim((string) ($combi['proteina'] ?? $combi['product_name'] ?? ''));

            return $name !== '' ? "Bebida: $name" : '';
        }

        $roll = trim((string) ($combi['roll'] ?? ''));
        $especial = str_contains(strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $roll) ?: $roll), 'ESPECIAL');
        $parts = [$combi['textura'] ?? '', $roll, $especial ? ($combi['proteina'] ?? '') : '', $combi['complemento'] ?? ''];
        if (trim((string) ($combi['topping'] ?? '')) !== '') {
            $parts[] = 'Topping: '.trim((string) $combi['topping']);
        }
        if (self::flag($combi['topping_crunch'] ?? null)) {
            $parts[] = 'Topping crunch';
        }
        if (self::flag($combi['topping_ensalada'] ?? null)) {
            $parts[] = 'Topping ensalada dinamita';
        }

        return implode(', ', array_filter(array_map(fn ($v) => trim((string) $v), $parts), fn ($v) => $v !== ''));
    }
}
