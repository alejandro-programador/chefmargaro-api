<?php

namespace App\Services;

use App\Models\Combo;
use App\Models\Customer;
use App\Models\Extra;
use App\Models\Order;
use App\Models\XetuxProductMapping;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class XetuxOrderService
{
    public function __construct(
        protected XetuxCatalogueService $catalogue
    ) {}

    /**
     * Nombres del catálogo según la pantalla de mapeos. Vacío si la tabla aún no existe.
     *
     * @var array<string, string>|null
     */
    protected ?array $catalogNameMap = null;

    /**
     * @param  array<int, array<string, mixed>>  $cartLines
     * @return array<string, mixed>
     */
    public function buildPayload(
        Order $order,
        Customer $customer,
        array $cartLines,
        array $checkoutMeta = []
    ): array {
        $xetuxOrderId = $this->generateXetuxOrderId($order->order_id);
        $tracking = $this->generateTrackingCode();
        $createdAt = now()->getTimestampMs();
        $body = $this->buildBodyLines($cartLines, $this->promotionContext());
        $deliveryType = strtolower((string) ($checkoutMeta['delivery_type'] ?? $order->delivery_type ?? 'pickup'));
        $isPickup = $deliveryType !== 'delivery';
        if (! $isPickup) {
            $body = $this->appendDeliveryCharge($body, (float) ($checkoutMeta['shipping_cost'] ?? 0));
        }
        $subtotal = round(collect($body)->sum(function ($line) {
            return round((float) ($line['price'] ?? 0) * max(1, (int) ($line['quantity'] ?? 1)), 2);
        }), 2);
        $tax = 0.0;
        $total = $subtotal;

        $nameParts = preg_split('/\s+/', trim($customer->name), 2);
        $firstName = $nameParts[0] ?? 'Cliente';
        $lastName = $nameParts[1] ?? '.';

        $notes = trim((string) ($checkoutMeta['notes'] ?? $order->notes ?? ''));
        if ($checkoutMeta['delivery_address'] ?? null) {
            $notes = trim($notes."\nEntrega: ".$checkoutMeta['delivery_address']);
        }
        if ($checkoutMeta['reference_point'] ?? null) {
            $notes = trim($notes."\nReferencia: ".$checkoutMeta['reference_point']);
        }
        $notes = $this->appendRollPreferenceNotes($notes, $cartLines);

        $cedula = preg_replace('/\D+/', '', (string) ($checkoutMeta['cedula'] ?? $order->customer_cedula ?? '')) ?? '';
        $phone = trim((string) ($checkoutMeta['phone'] ?? ''));
        if ($phone === '') {
            $phone = trim((string) ($order->customer_phone ?? ''));
        }

        return $this->blankNotes([
            'keyXpos' => (string) config('xetux.key_xpos'),
            'keyXpedidos' => $this->keyXpedidos(),
            'xposOrderNumber' => (string) config('xetux.xpos_order_number', '1'),
            'orders' => [
                [
                    'id' => $xetuxOrderId,
                    'systemTypeId' => (int) config('xetux.system_type_id', 1),
                    'trackingNumber' => $tracking,
                    'trackingShort' => $tracking,
                    'notes' => $notes !== '' ? $notes : 'Pedido ecommerce Chef Margaro',
                    'payformId' => (int) config('xetux.payform_id', 1),
                    'pickupTypeId' => $isPickup ? 2 : 1,
                    'pickupTypeName' => $isPickup ? 'Pickup' : 'Delivery',
                    'createdAt' => $createdAt,
                    'client' => [
                        'id' => (int) ($customer->customer_id + 3000000),
                        'docType' => 'V',
                        'document' => $cedula,
                        'firstName' => $firstName,
                        'lastName' => $lastName,
                        'email' => $customer->email,
                        'phone' => $phone,
                        'addressStreet' => (string) ($checkoutMeta['delivery_address'] ?? ''),
                        'addressHome' => (string) ($checkoutMeta['reference_point'] ?? ''),
                    ],
                    'subtotal' => $subtotal,
                    'tax' => $tax,
                    'total' => $total,
                    'totalAlternative' => $total,
                    'totalDiscount' => 0.0,
                    'tip' => 0.0,
                    'shippingCost' => 0.0,
                    'body' => $body,
                    'paid' => false,
                    'billed' => false,
                ],
            ],
            'ordersCount' => 1,
            'dateSynch' => (int) now()->format('YmdHis'),
        ]);
    }

    /**
     * Xetux recibe la misma estructura, con cada notes vacío.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function blankNotes(array $node): array
    {
        if (array_key_exists('notes', $node)) {
            $node['notes'] = '';
        }
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = $this->blankNotes($value);
            }
        }

        return $node;
    }

    /**
     * Lee XETUX_KEY_XPEDIDOS del .env en cada envío.
     * La caché de config no se toca y no debe volver a imponer la clave anterior.
     */
    public function keyXpedidos(): string
    {
        $fromFile = $this->envFileValue('XETUX_KEY_XPEDIDOS');
        if (is_string($fromFile) && $fromFile !== '') {
            return $fromFile;
        }

        if (app()->environment('testing')) {
            $fromConfig = config('xetux.key_xpedidos');

            return is_string($fromConfig) ? $fromConfig : '';
        }

        throw new RuntimeException('XETUX_KEY_XPEDIDOS no está configurada en el servidor.');
    }

    public function envFileValue(string $name, ?string $path = null): ?string
    {
        $path ??= base_path('.env');
        if (! is_readable($path)) {
            return null;
        }

        $contents = file_get_contents($path);
        if (! is_string($contents) || $contents === '') {
            return null;
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        foreach (preg_split("/\r\n|\n|\r/", $contents) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }
            if (! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            if (trim($key) !== $name) {
                continue;
            }

            return $this->unquoteEnvValue(trim($value));
        }

        return null;
    }

    private function unquoteEnvValue(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $quote = $value[0];
        if (($quote === '"' || $quote === "'") && str_ends_with($value, $quote) && strlen($value) >= 2) {
            return substr($value, 1, -1);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function send(array $payload): array
    {
        $response = Http::timeout(45)
            ->acceptJson()
            ->post(config('xetux.send_url'), $payload);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Xetux rechazó el pedido (HTTP '.$response->status().'): '.$response->body()
            );
        }

        $json = $response->json();

        return is_array($json) ? $json : ['raw' => $response->body()];
    }

    /**
     * El mapa devuelve un entero de 1 a 15. Ese número es el producto DELIVERY N del catálogo.
     *
     * @param  array<int, array<string, mixed>>  $body
     * @return array<int, array<string, mixed>>
     */
    protected function appendDeliveryCharge(array $body, float $shippingCost): array
    {
        $amount = $this->deliveryDollarAmount($shippingCost);
        if ($amount === null) {
            return $body;
        }

        $line = $this->deliveryBodyLine($shippingCost);
        if ($line === null) {
            throw new RuntimeException('No está el producto DELIVERY '.$amount.' en el catálogo de Xetux.');
        }

        $body[] = $line;

        return $body;
    }

    public function deliveryDollarAmount(float $shippingCost): ?int
    {
        if ($shippingCost <= 0) {
            return null;
        }

        $amount = (int) round($shippingCost);
        if ($amount < 1 || $amount > 15 || abs($shippingCost - $amount) > 0.05) {
            return null;
        }

        return $amount;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $products
     * @return array<string, mixed>|null
     */
    public function deliveryBodyLine(float $shippingCost, ?array $products = null): ?array
    {
        $amount = $this->deliveryDollarAmount($shippingCost);
        if ($amount === null) {
            return null;
        }

        $product = $this->matchDeliveryCatalogProduct($amount, $products ?? $this->rawCatalogProducts());
        if ($product === null) {
            return null;
        }

        $id = (int) ($product['id'] ?? 0);
        if ($id <= 0) {
            return null;
        }

        return [
            'id' => $id,
            'product' => [
                'id' => $id,
                'name' => 'DELIVERY '.$amount,
                'code' => (string) ($product['sku'] ?? ''),
                'promo' => false,
            ],
            'notes' => 'DELIVERY '.$amount,
            'quantity' => 1,
            'price' => round((float) ($product['priceNet'] ?? 0), 8),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array<string, mixed>|null
     */
    protected function matchDeliveryCatalogProduct(int $amount, array $products): ?array
    {
        $wanted = 'DELIVERY '.$amount;
        $rate = (float) config('xetux.catalog_price_tax_rate', 0.16);
        $best = null;
        $bestDistance = null;

        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }
            if ($this->normalizeLabel((string) ($product['name'] ?? '')) !== $wanted) {
                continue;
            }
            $net = (float) ($product['priceNet'] ?? 0);
            if ($net <= 0) {
                continue;
            }
            $distance = abs(round($net * (1 + $rate), 2) - $amount);
            if ($best === null || $bestDistance === null || $distance < $bestDistance) {
                $best = $product;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function rawCatalogProducts(): array
    {
        try {
            $catalogue = $this->catalogue->fetchCatalogue();
        } catch (RuntimeException) {
            return [];
        }

        $products = $catalogue['data']['products'] ?? $catalogue['products'] ?? null;

        return is_array($products) ? $products : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $cartLines
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    protected function buildBodyLines(array $cartLines, array $context): array
    {
        $lines = collect($cartLines);
        $combos = $lines->where('type', 'combo')->values();
        $extras = $lines->where('type', 'extra')->values();
        $products = $lines->where('type', 'product')->values();
        $body = [];

        foreach ($combos as $comboLine) {
            $comboId = (int) ($comboLine['combo_id'] ?? 0);
            $xetuxProductId = (int) ($comboLine['xetux_product_id'] ?? 0);
            if ($xetuxProductId <= 0) {
                throw new RuntimeException("El combo #{$comboId} no tiene producto Xetux vinculado.");
            }

            $comboExtras = $extras->filter(function ($extra) use ($comboId) {
                $parent = $extra['parent_combo_id'] ?? null;
                if ($parent !== null && (int) $parent === $comboId) {
                    return true;
                }
                $cartKey = (string) ($extra['cart_key'] ?? '');

                return str_starts_with($cartKey, "extra-combo-{$comboId}-");
            })->all();

            $body[] = $this->mapComboBodyLine($comboLine, $comboExtras, $context);
        }

        foreach ($extras as $extraLine) {
            $parent = $extraLine['parent_combo_id'] ?? null;
            $cartKey = (string) ($extraLine['cart_key'] ?? '');
            $attachedToCombo = $parent !== null || preg_match('/^extra-combo-\d+-/', $cartKey);
            if ($attachedToCombo) {
                continue;
            }

            foreach ($this->extraOrderLines($extraLine, $context) as $extraBody) {
                $body[] = $this->ensureLineNotes($extraBody);
            }
        }

        foreach ($products as $productLine) {
            $xetuxProductId = (int) ($productLine['xetux_product_id'] ?? $productLine['product_id'] ?? 0);
            if ($xetuxProductId <= 0) {
                continue;
            }
            $product = $this->resolveCatalogProduct($xetuxProductId, (string) ($productLine['name'] ?? 'Producto'), $context);
            $line = $this->nestedCatalogProduct(
                $product,
                (int) ($productLine['quantity'] ?? 1),
                $this->netPriceInsteadOfTaxed((int) ($product['id'] ?? $xetuxProductId), (float) ($productLine['unit_price'] ?? 0))
            );
            $orderedName = trim((string) ($productLine['name'] ?? ''));
            $comboNotes = $this->combinacionesToNotes(is_array($productLine['combinaciones'] ?? null) ? $productLine['combinaciones'] : []);
            $notes = trim($orderedName.' '.$comboNotes);
            if ($notes !== '') {
                $line['notes'] = $notes;
            }
            $body[] = $this->ensureLineNotes($line);
        }

        if ($body === []) {
            throw new RuntimeException('No hay líneas válidas con ID Xetux para enviar el pedido.');
        }

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapAdditionalLine(array $extraLine): array
    {
        $xetuxId = (int) ($extraLine['xetux_product_id'] ?? $extraLine['xetux_item_id'] ?? 0);

        return [
            'id' => $xetuxId,
            'name' => (string) ($extraLine['name'] ?? 'Extra'),
            'quantity' => (float) ($extraLine['quantity'] ?? 1),
            'price' => round((float) ($extraLine['unit_price'] ?? 0), 2),
            'taxValue' => 0.0,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $combinaciones
     */
    protected function combinacionesToNotes(array $combinaciones): string
    {
        $parts = [];
        foreach ($combinaciones as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $kind = (string) ($row['kind'] ?? '');
            if ($kind === 'roll_preferences') {
                continue;
            }
            if ($kind === 'sauce') {
                $name = trim((string) ($row['proteina'] ?? $row['product_name'] ?? ''));
                $qty = max(1, (int) ($row['quantity'] ?? 1));
                if ($name !== '') {
                    $parts[] = "Salsa: {$name} x{$qty}";
                }
                continue;
            }
            if ($kind === 'drink') {
                $name = trim((string) ($row['proteina'] ?? $row['product_name'] ?? ''));
                if ($name !== '') {
                    $parts[] = "Bebida: {$name}";
                }
                continue;
            }

            $t = trim((string) ($row['textura'] ?? ''));
            $roll = trim((string) ($row['roll'] ?? ''));
            $p = trim((string) ($row['proteina'] ?? ''));
            $c = trim((string) ($row['complemento'] ?? ''));
            $includeProtein = $roll === '' || $this->isEspecialesRollName($roll);
            $toppings = [];
            if ($this->preferenceBool($row, 'topping_crunch') === true) {
                $toppings[] = 'topping crunch';
            }
            if ($this->preferenceBool($row, 'topping_ensalada') === true) {
                $toppings[] = 'topping ensalada';
            }
            $bits = array_values(array_filter(
                [$t, $roll, $includeProtein ? $p : '', $c, $toppings !== [] ? implode(' + ', $toppings) : ''],
                fn ($value) => $value !== ''
            ));
            if ($bits !== []) {
                $parts[] = 'Comb '.($index + 1).': '.implode(' / ', $bits);
            }
        }

        return implode(' | ', $parts);
    }

    /**
     * Salsas y bebida incluidas del combo, como adicionales de precio 0.
     *
     * @param  array<string, mixed>  $comboLine
     * @return array<int, array<string, mixed>>
     */
    protected function mapIncludedSelectionAdditionals(array $comboLine): array
    {
        $additionals = [];

        foreach ($comboLine['included_sauces'] ?? [] as $sauce) {
            if (! is_array($sauce)) {
                continue;
            }
            $mapped = $this->mapIncludedSelection($sauce, 'Salsa');
            if ($mapped !== null) {
                $additionals[] = $mapped;
            }
        }

        $drink = $comboLine['included_drink'] ?? null;
        if (is_array($drink)) {
            $mapped = $this->mapIncludedSelection($drink, 'Bebida');
            if ($mapped !== null) {
                $additionals[] = $mapped;
            }
        }

        return $additionals;
    }

    /**
     * @param  array<string, mixed>  $selection
     * @return array<string, mixed>|null
     */
    protected function mapIncludedSelection(array $selection, string $fallbackName): ?array
    {
        $qty = (int) ($selection['quantity'] ?? 1);
        if ($qty <= 0) {
            return null;
        }

        $xetuxId = (int) ($selection['xetux_product_id'] ?? $selection['xetux_item_id'] ?? 0);
        if ($xetuxId <= 0) {
            return null;
        }

        $name = trim((string) ($selection['product_name'] ?? $selection['name'] ?? ''));

        return [
            'id' => $xetuxId,
            'name' => $name !== '' ? $name : $fallbackName,
            'quantity' => (float) $qty,
            'price' => 0.0,
            'taxValue' => 0.0,
        ];
    }

    /**
     * Deja salsas y bebida dentro de combinaciones para que el panel admin las muestre.
     *
     * @param  array<int, mixed>  $combinaciones
     * @param  array<int, mixed>  $sauces
     * @param  array<string, mixed>|null  $drink
     * @return array<int, array<string, mixed>>
     */
    public function mergeIncludedSelections(array $combinaciones, array $sauces, ?array $drink): array
    {
        $rows = [];
        foreach ($combinaciones as $row) {
            if (! is_array($row)) {
                continue;
            }
            $kind = (string) ($row['kind'] ?? '');
            if ($kind === 'sauce' || $kind === 'drink' || $kind === 'roll_preferences') {
                continue;
            }
            $rows[] = $row;
        }

        foreach ($sauces as $sauce) {
            if (! is_array($sauce)) {
                continue;
            }
            $qty = (int) ($sauce['quantity'] ?? 0);
            $name = trim((string) ($sauce['product_name'] ?? $sauce['name'] ?? ''));
            if ($qty <= 0 || $name === '') {
                continue;
            }
            $rows[] = [
                'textura' => 'Salsa',
                'proteina' => $name,
                'complemento' => 'x'.$qty,
                'kind' => 'sauce',
                'quantity' => $qty,
                'xetux_product_id' => (int) ($sauce['xetux_product_id'] ?? 0) ?: null,
                'xetux_item_id' => (int) ($sauce['xetux_item_id'] ?? 0) ?: null,
            ];
        }

        if (is_array($drink)) {
            $name = trim((string) ($drink['product_name'] ?? $drink['name'] ?? ''));
            $qty = (int) ($drink['quantity'] ?? 1);
            if ($name !== '' && $qty > 0) {
                $rows[] = [
                    'textura' => 'Bebida',
                    'proteina' => $name,
                    'complemento' => 'Incluida',
                    'kind' => 'drink',
                    'quantity' => $qty,
                    'xetux_product_id' => (int) ($drink['xetux_product_id'] ?? 0) ?: null,
                    'xetux_item_id' => (int) ($drink['xetux_item_id'] ?? 0) ?: null,
                ];
            }
        }

        return $rows;
    }

    /**
     * Combo Xetux: el promo envuelve productos. Cada combinación es la pieza
     * de 10 rolls elegida, con textura y complemento. 10 ROLLS ESPECIALES
     * además lleva el adicional de proteína (SOLO ATUN, SOLO POLLO, etc.).
     * Salsas y bebida van como productos hermanos, no como adicionales.
     *
     * @param  array<string, mixed>  $comboLine
     * @param  array<int, array<string, mixed>>  $comboExtras
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function mapComboBodyLine(array $comboLine, array $comboExtras, array $context): array
    {
        $xetuxProductId = (int) ($comboLine['xetux_product_id'] ?? 0);
        $comboProduct = $this->resolveCatalogProduct(
            $xetuxProductId,
            (string) ($comboLine['name'] ?? 'Combo'),
            $context
        );
        $comboProduct['combo'] = true;

        $groups = $context['promotions'][$xetuxProductId] ?? [
            'rolls' => [],
            'sauces' => [],
            'drinks' => [],
            'toppings' => [],
        ];

        $preferenceNotes = implode(' ', $this->rollPreferencePhrases($comboLine));
        $sharedNotes = $this->comboHasColdRolls($comboLine)
            ? $preferenceNotes
            : $this->withoutSesamePhrase($preferenceNotes);
        $comboQty = max(1, (int) ($comboLine['quantity'] ?? 1));
        $nested = [];
        $chefRoll = null;
        $chefRow = null;
        $chefCount = 0;
        foreach ($comboLine['combinaciones'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $kind = (string) ($row['kind'] ?? '');
            if ($kind === 'sauce' || $kind === 'drink' || $kind === 'roll_preferences') {
                continue;
            }
            if ($this->normalizeLabel((string) ($row['textura'] ?? '')) === 'TOPPING') {
                continue;
            }

            $roll = $this->selectRollProduct($groups['rolls'], $row, $context);
            if (! $roll) {
                continue;
            }
            if ($this->isChefRecommendationRow($row) && $this->isMixtosRollProduct($roll)) {
                $chefRoll = $roll;
                $chefRow = $row;
                $chefCount++;

                continue;
            }
            $line = $this->nestedCatalogProduct($roll, $comboQty, 0);
            $rowNotes = $this->isColdTexture((string) ($row['textura'] ?? ''))
                ? $preferenceNotes
                : $this->withoutSesamePhrase($preferenceNotes);
            if ($rowNotes !== '') {
                $line['notes'] = $rowNotes;
            }
            $additionals = [];
            $modifierFields = ['textura', 'complemento'];
            if ($this->combinationUsesProteinAdditional($roll, $row)) {
                array_splice($modifierFields, 1, 0, ['proteina']);
            }
            foreach ($modifierFields as $field) {
                $value = (string) ($row[$field] ?? '');
                if ($field === 'complemento') {
                    $value = $this->complementoEnviadoAXetux($value);
                }
                $additional = $this->modifierAdditional($value, $context);
                if ($additional) {
                    $additionals[] = $additional;
                }
            }
            if ($additionals !== []) {
                $line['additionals'] = $additionals;
            }
            $remove = $this->rollRemoves(
                $comboLine,
                (int) ($roll['id'] ?? 0),
                (int) ($comboProduct['id'] ?? 0),
                $context,
                $row
            );
            if ($remove !== []) {
                $line['remove'] = $remove;
            }
            $nested[] = $line;
        }

        if ($chefCount > 0 && is_array($chefRoll) && is_array($chefRow)) {
            array_unshift($nested, $this->chefMixtosLine($chefRoll, $chefRow, $chefCount * $comboQty, $comboLine, (int) ($comboProduct['id'] ?? 0), $context, $preferenceNotes));
        }

        foreach ($this->toppingSelections($comboLine, $groups['toppings'] ?? []) as $selection) {
            $toppingLine = $this->nestedCatalogProduct(
                $selection['product'],
                $selection['quantity'] * $comboQty,
                round((float) ($selection['product']['net_price'] ?? 0), 2)
            );
            if ($sharedNotes !== '') {
                $toppingLine['notes'] = $sharedNotes;
            }
            $nested[] = $toppingLine;
        }

        foreach ($this->shrimpRationSelections($groups['toppings'] ?? [], $context) as $selection) {
            $rationLine = $this->nestedCatalogProduct(
                $selection['product'],
                $selection['quantity'] * $comboQty,
                $selection['price']
            );
            if ($sharedNotes !== '') {
                $rationLine['notes'] = $sharedNotes;
            }
            $nested[] = $rationLine;
        }

        foreach ($comboLine['included_sauces'] ?? [] as $sauce) {
            if (! is_array($sauce)) {
                continue;
            }
            $qty = (int) ($sauce['quantity'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $product = $this->matchSauceProduct($groups['sauces'], (string) ($sauce['product_name'] ?? $sauce['name'] ?? ''))
                ?? $this->resolveCatalogProduct((int) ($sauce['xetux_product_id'] ?? 0), (string) ($sauce['product_name'] ?? 'Salsa'), $context);
            if ((int) ($product['id'] ?? 0) <= 0) {
                continue;
            }
            $sauceLine = $this->nestedCatalogProduct($product, $qty, 0);
            if ($sharedNotes !== '') {
                $sauceLine['notes'] = $sharedNotes;
            }
            $nested[] = $sauceLine;
        }

        $drink = $comboLine['included_drink'] ?? null;
        if (is_array($drink) && (int) ($drink['quantity'] ?? 1) > 0) {
            $product = $this->matchNamedProduct($groups['drinks'], (string) ($drink['product_name'] ?? $drink['name'] ?? ''))
                ?? $this->resolveCatalogProduct((int) ($drink['xetux_product_id'] ?? 0), (string) ($drink['product_name'] ?? 'Bebida'), $context);
            if ((int) ($product['id'] ?? 0) > 0) {
                $drinkLine = $this->nestedCatalogProduct($product, 1, 0);
                if ($sharedNotes !== '') {
                    $drinkLine['notes'] = $sharedNotes;
                }
                $nested[] = $drinkLine;
            }
        }

        foreach ($comboExtras as $extraLine) {
            foreach ($this->extraOrderLines($extraLine, $context, true) as $extraBody) {
                $nested[] = $extraBody;
            }
        }

        $nested = $this->appendFixedSideLines($nested, $comboLine, $groups, $context);

        $gatewayId = (int) ($comboProduct['id'] ?? $xetuxProductId);
        $sendId = $this->posItemIdForCombo($comboProduct, $xetuxProductId);
        $notes = $this->comboLineNotes($comboLine);
        if (trim($notes) === '') {
            $notes = trim((string) ($comboLine['name'] ?? $comboProduct['name'] ?? ''));
        }

        return $this->ensureLineNotes([
            'id' => $sendId,
            'product' => [
                'id' => $sendId,
                'name' => (string) $comboProduct['name'],
                'code' => (string) ($comboProduct['sku'] ?? ''),
                'promo' => true,
            ],
            'notes' => $notes,
            'quantity' => (int) ($comboLine['quantity'] ?? 1),
            'price' => $this->comboPriceForXetux($comboLine, $gatewayId),
            'products' => $nested,
        ]);
    }

    /**
     * Recomendación del chef: una sola línea MIXTOS, con la cantidad de piezas de 10 rolls.
     *
     * @param  array<string, mixed>  $row
     */
    protected function isChefRecommendationRow(array $row): bool
    {
        $roll = $this->normalizeLabel((string) ($row['roll'] ?? ''));
        $textura = $this->normalizeLabel((string) ($row['textura'] ?? ''));
        $complemento = $this->normalizeLabel((string) ($row['complemento'] ?? ''));

        return ($roll === 'MIXTOS' || str_contains($roll, 'MIXTO'))
            && str_contains($textura, 'COMBINADO')
            && str_contains($complemento, 'CON TODO');
    }

    /**
     * @param  array<string, mixed>  $roll
     */
    protected function isMixtosRollProduct(array $roll): bool
    {
        if ((string) ($roll['sku'] ?? '') === 'XPRO2509000024') {
            return true;
        }

        return str_contains($this->normalizeLabel((string) ($roll['name'] ?? '')), 'MIXTO');
    }

    /**
     * @param  array<string, mixed>  $roll
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $comboLine
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function chefMixtosLine(array $roll, array $row, int $quantity, array $comboLine, int $comboProductId, array $context, string $preferenceNotes): array
    {
        $line = $this->nestedCatalogProduct($roll, $quantity, 0);
        $rowNotes = $this->isColdTexture((string) ($row['textura'] ?? ''))
            ? $preferenceNotes
            : $this->withoutSesamePhrase($preferenceNotes);
        if ($rowNotes !== '') {
            $line['notes'] = $rowNotes;
        }
        $additionals = [];
        foreach (['textura', 'complemento'] as $field) {
            $value = (string) ($row[$field] ?? '');
            if ($field === 'complemento') {
                $value = $this->complementoEnviadoAXetux($value);
            }
            $additional = $this->modifierAdditional($value, $context);
            if ($additional) {
                $additionals[] = $additional;
            }
        }
        if ($additionals !== []) {
            $line['additionals'] = $additionals;
        }
        $remove = $this->rollRemoves($comboLine, (int) ($roll['id'] ?? 0), $comboProductId, $context, $row);
        if ($remove !== []) {
            $line['remove'] = $remove;
        }

        return $line;
    }

    /**
     * El POS de Xetux resuelve el id del pedido como itemId, no como el id del gateway.
     *
     * @param  array<string, mixed>  $comboProduct
     */
    protected function posItemIdForCombo(array $comboProduct, int $gatewayId): int
    {
        $sku = (string) ($comboProduct['sku'] ?? '');
        $bySku = config('xetux.pos_item_id_by_sku', []);
        if ($sku !== '' && isset($bySku[$sku])) {
            return (int) $bySku[$sku];
        }

        $byId = config('xetux.pos_item_id_by_gateway_id', []);
        if ($gatewayId > 0 && isset($byId[$gatewayId])) {
            return (int) $byId[$gatewayId];
        }

        $productId = (int) ($comboProduct['id'] ?? 0);

        return $productId > 0 ? $productId : $gatewayId;
    }

    /**
     * @param  array<string, mixed>  $comboLine
     */
    protected function comboLineNotes(array $comboLine): string
    {
        $notes = $this->combinacionesToNotes($comboLine['combinaciones'] ?? []);
        $extra = $this->rollPreferencePhrases($comboLine);
        if (! $this->comboHasColdRolls($comboLine)) {
            $extra = array_values(array_filter(
                $extra,
                fn ($phrase) => ! str_contains($this->normalizeLabel((string) $phrase), 'SESAMO')
            ));
        }
        if ($extra === []) {
            return $notes;
        }

        return trim(implode(' | ', $extra).' | '.$notes, ' |');
    }

    /**
     * Avisos de cocina: con o sin sésamo, y con o sin cebollín y queso crema.
     * El checkout manda estos flags como "1"/"0"; un string no vacío es truthy en PHP.
     *
     * @param  array<string, mixed>  $comboLine
     * @return array<int, string>
     */
    protected function rollPreferencePhrases(array $comboLine): array
    {
        $extra = [];
        $sesamo = $this->preferenceBool($comboLine, 'rollsConSesamo');
        if ($sesamo !== null) {
            $extra[] = $sesamo ? 'Con sésamo.' : 'Sin sésamo.';
        }
        [$queso, $cebollin] = $this->creamAndChivePreferences($comboLine);
        if ($queso !== null) {
            $extra[] = $queso ? 'Con queso crema.' : 'Sin queso crema.';
        }
        if ($cebollin !== null) {
            $extra[] = $cebollin ? 'Con cebollín.' : 'Sin cebollín.';
        }

        return $extra;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    protected function preferenceBool(array $line, string $key): ?bool
    {
        if (! array_key_exists($key, $line) || $line[$key] === null || $line[$key] === '') {
            return null;
        }

        $value = $line[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        $text = strtolower(trim((string) $value));
        if (in_array($text, ['1', 'true', 'si', 'sí', 'yes'], true)) {
            return true;
        }
        if (in_array($text, ['0', 'false', 'no'], true)) {
            return false;
        }

        return null;
    }

    protected function isColdTexture(string $textura): bool
    {
        return str_contains($this->normalizeLabel($textura), 'FRIO');
    }

    /**
     * @param  array<string, mixed>  $comboLine
     */
    protected function comboHasColdRolls(array $comboLine): bool
    {
        foreach ($comboLine['combinaciones'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ($this->isColdTexture((string) ($row['textura'] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    protected function withoutSesamePhrase(string $notes): string
    {
        $parts = preg_split('/(?<=\.)\s+/', trim($notes)) ?: [];
        $kept = [];
        foreach ($parts as $part) {
            if ($part === '' || str_contains($this->normalizeLabel($part), 'SESAMO')) {
                continue;
            }
            $kept[] = $part;
        }

        return implode(' ', $kept);
    }

    /**
     * Queso crema y cebollín se eligen por separado.
     * Un pedido viejo con el flag combinado aplica el mismo valor a los dos.
     *
     * @param  array<string, mixed>  $comboLine
     * @return array{0: ?bool, 1: ?bool}
     */
    protected function creamAndChivePreferences(array $comboLine): array
    {
        $queso = $this->preferenceBool($comboLine, 'rollsConQuesoCrema');
        $cebollin = $this->preferenceBool($comboLine, 'rollsConCebollin');
        if ($queso === null && $cebollin === null) {
            $legacy = $this->preferenceBool($comboLine, 'rollsConQuesoCremaCebollin');
            if ($legacy !== null) {
                return [$legacy, $legacy];
            }
        }

        return [$queso, $cebollin];
    }

    /**
     * Aparato SIN de Xetux: si el combo va sin sésamo, sin queso crema o sin cebollín,
     * ese producto removible viaja en `remove` del roll, debajo de additionals.
     *
     * @param  array<string, mixed>  $comboLine
     * @param  array<string, mixed>  $context
     * @return array<int, array{id: int, name: string, code: string}>
     */
    protected function rollRemoves(array $comboLine, int $rollProductId, int $comboProductId, array $context, array $combination = []): array
    {
        $textura = (string) ($combination['textura'] ?? '');
        $sesameApplies = $textura === '' || $this->isColdTexture($textura);
        $withoutSesamo = $sesameApplies && $this->preferenceBool($comboLine, 'rollsConSesamo') === false;
        [$queso, $cebollin] = $this->creamAndChivePreferences($comboLine);
        $withoutQueso = $queso === false;
        $withoutCebollin = $cebollin === false;
        if (! $withoutSesamo && ! $withoutQueso && ! $withoutCebollin) {
            return [];
        }

        $candidates = is_array($context['removables'] ?? null) ? $context['removables'] : [];
        if ($candidates === []) {
            $linked = $context['removablesByProductId'] ?? [];
            if (! is_array($linked)) {
                $linked = [];
            }
            if (isset($linked[$rollProductId]) && is_array($linked[$rollProductId]) && $linked[$rollProductId] !== []) {
                $candidates = $linked[$rollProductId];
            } elseif (isset($linked[$comboProductId]) && is_array($linked[$comboProductId]) && $linked[$comboProductId] !== []) {
                $candidates = $linked[$comboProductId];
            } else {
                foreach ($linked as $items) {
                    if (! is_array($items)) {
                        continue;
                    }
                    foreach ($items as $item) {
                        $candidates[] = $item;
                    }
                }
            }
        }

        $remove = [];
        foreach ($candidates as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = $this->normalizeLabel((string) ($item['name'] ?? ''));
            $isSesamo = str_contains($name, 'SESAMO');
            $isQueso = str_contains($name, 'QUESO');
            $isCebollin = str_contains($name, 'CEBOLLIN');
            $matches = ($withoutSesamo && $isSesamo)
                || ($withoutQueso && $isQueso)
                || ($withoutCebollin && $isCebollin);
            if (! $matches) {
                continue;
            }
            $id = (int) ($item['id'] ?? 0);
            if ($id <= 0 || isset($remove[$id])) {
                continue;
            }
            $remove[$id] = [
                'id' => $id,
                'name' => (string) ($item['name'] ?? ''),
                'code' => (string) ($item['code'] ?? $item['sku'] ?? ''),
            ];
        }

        return array_values($remove);
    }

    /**
     * La sección Topping de la web elige crunch y/o ensalada dinamita.
     * Cada 10 rolls corresponden a un producto de la promoción TOPPING Y RACIONES.
     *
     * @param  array<string, mixed>  $comboLine
     * @param  array<int, array<string, mixed>>  $toppingProducts
     * @return array<int, array{product: array<string, mixed>, quantity: int}>
     */
    protected function toppingSelections(array $comboLine, array $toppingProducts): array
    {
        $label = '';
        $sawFlags = false;
        $crunchQty = 0;
        $ensaladaQty = 0;
        foreach ($comboLine['combinaciones'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ($this->normalizeLabel((string) ($row['textura'] ?? '')) === 'TOPPING') {
                $label = trim((string) ($row['proteina'] ?? $row['product_name'] ?? ''));
                continue;
            }
            if (array_key_exists('topping_crunch', $row) || array_key_exists('topping_ensalada', $row)) {
                $sawFlags = true;
            }
            if ($this->preferenceBool($row, 'topping_crunch') === true) {
                $crunchQty++;
            }
            if ($this->preferenceBool($row, 'topping_ensalada') === true) {
                $ensaladaQty++;
            }
        }
        if ($toppingProducts === []) {
            return [];
        }
        if ($sawFlags) {
            return $this->toppingSelectionsFromQuantities($toppingProducts, $crunchQty, $ensaladaQty);
        }
        if ($label === '') {
            return [];
        }

        $crunch = null;
        $dinamita = null;
        foreach ($toppingProducts as $product) {
            $description = $this->normalizeLabel((string) ($product['description'] ?? ''));
            $name = $this->normalizeLabel((string) ($product['name'] ?? ''));
            $text = trim($description.' '.$name);
            if ($text === '') {
                continue;
            }
            if (str_contains($text, 'CRUNCH')) {
                $crunch = $product;
                continue;
            }
            if (str_contains($text, 'POLLO')) {
                continue;
            }
            if (str_contains($description !== '' ? $description : $name, 'DINAMITA')) {
                $dinamita = $product;
            }
        }

        $normalized = $this->normalizeLabel($label);
        $pieces = $this->rollPieceCount($comboLine);
        $selections = [];

        if (str_contains($normalized, 'TODOS') && str_contains($normalized, 'CRUNCH') && $crunch) {
            $selections[] = ['product' => $crunch, 'quantity' => max(1, $pieces)];

            return $selections;
        }

        if (preg_match('/(\d+)\s+ROLLS?\s+CON\s+TOPPING\s+CRUNCH/', $normalized, $crunchMatch) && $crunch) {
            $selections[] = [
                'product' => $crunch,
                'quantity' => max(1, (int) round(((int) $crunchMatch[1]) / 10)),
            ];
        }
        if (preg_match('/(\d+)\s+(?:ROLLS?\s+)?CON\s+ENSALADA\s+DINAMITA/', $normalized, $dinamitaMatch) && $dinamita) {
            $selections[] = [
                'product' => $dinamita,
                'quantity' => max(1, (int) round(((int) $dinamitaMatch[1]) / 10)),
            ];
        }
        if ($selections === [] && str_contains($normalized, 'DINAMITA') && ! str_contains($normalized, 'CRUNCH') && $dinamita) {
            $selections[] = ['product' => $dinamita, 'quantity' => 1];
        }
        if ($selections === [] && str_contains($normalized, 'CRUNCH') && $crunch) {
            $selections[] = ['product' => $crunch, 'quantity' => 1];
        }

        return $selections;
    }

    /**
     * Cada combinación marcada suma una pieza de 10 rolls del producto de topping.
     *
     * @param  array<int, array<string, mixed>>  $toppingProducts
     * @return array<int, array{product: array<string, mixed>, quantity: int}>
     */
    protected function toppingSelectionsFromQuantities(array $toppingProducts, int $crunchQty, int $ensaladaQty): array
    {
        $crunch = null;
        $dinamita = null;
        foreach ($toppingProducts as $product) {
            if (! is_array($product)) {
                continue;
            }
            [$matchedCrunch, $matchedDinamita] = $this->classifyToppingProduct($product);
            if ($matchedCrunch) {
                $crunch = $product;
            }
            if ($matchedDinamita) {
                $dinamita = $product;
            }
        }

        $selections = [];
        if ($crunchQty > 0 && $crunch) {
            $selections[] = ['product' => $crunch, 'quantity' => $crunchQty];
        }
        if ($ensaladaQty > 0 && $dinamita) {
            $selections[] = ['product' => $dinamita, 'quantity' => $ensaladaQty];
        }

        return $selections;
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array{0: bool, 1: bool}
     */
    protected function classifyToppingProduct(array $product): array
    {
        $description = $this->normalizeLabel((string) ($product['description'] ?? ''));
        $name = $this->normalizeLabel((string) ($product['name'] ?? ''));
        $text = trim($description.' '.$name);
        if ($text === '' || str_contains($text, 'POLLO') || str_contains($text, 'RACION')) {
            return [false, false];
        }
        if (str_contains($text, 'CRUNCH')) {
            return [true, false];
        }
        if (str_contains($description !== '' ? $description : $name, 'DINAMITA')) {
            return [false, true];
        }

        return [false, false];
    }

    /**
     * La ración de camarones del combo ya va incluida en el precio.
     * Se envía la ración de la promoción (RACION 250GR CAMARONES) a precio 0.
     *
     * @param  array<int, array<string, mixed>>  $toppingProducts
     * @param  array<string, mixed>  $context
     * @return array<int, array{product: array<string, mixed>, quantity: int, price: float}>
     */
    protected function shrimpRationSelections(array $toppingProducts, array $context): array
    {
        $selections = [];
        foreach ($toppingProducts as $product) {
            if (! is_array($product) || ! $this->isShrimpRationLabel($product)) {
                continue;
            }
            $selections[] = [
                'product' => $product,
                'quantity' => 1,
                'price' => 0.0,
            ];
        }

        return $selections;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function isShrimpRationLabel(array $product): bool
    {
        $text = $this->normalizeLabel(trim(
            (string) ($product['description'] ?? '').' '.(string) ($product['name'] ?? '')
        ));

        return str_contains($text, 'RACION') && str_contains($text, 'CAMARON');
    }

    /**
     * @param  array<string, mixed>  $comboLine
     */
    protected function rollPieceCount(array $comboLine): int
    {
        $pieces = 0;
        foreach ($comboLine['combinaciones'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $kind = (string) ($row['kind'] ?? '');
            if (in_array($kind, ['sauce', 'drink', 'roll_preferences'], true)) {
                continue;
            }
            if ($this->normalizeLabel((string) ($row['textura'] ?? '')) === 'TOPPING') {
                continue;
            }
            $pieces++;
        }

        return max(1, $pieces);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cartLines
     */
    protected function appendRollPreferenceNotes(string $notes, array $cartLines): string
    {
        $chunks = [];
        foreach ($cartLines as $line) {
            if (($line['type'] ?? '') !== 'combo' || ! is_array($line)) {
                continue;
            }
            $phrases = $this->rollPreferencePhrases($line);
            if ($phrases === []) {
                continue;
            }
            $name = trim((string) ($line['name'] ?? 'Combo'));
            $chunks[] = ($name !== '' ? $name.': ' : '').implode(' ', $phrases);
        }

        if ($chunks === []) {
            return $notes;
        }

        return trim($notes."\n".implode("\n", $chunks));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rollProducts
     * @param  array<string, mixed>  $combination
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function selectRollProduct(array $rollProducts, array $combination, array $context = []): ?array
    {
        $rollSku = strtoupper(trim((string) ($combination['roll_sku'] ?? $combination['sku'] ?? '')));
        $rollName = trim((string) ($combination['roll'] ?? ''));
        $needle = $this->normalizeLabel($rollName);

        // Prioridad: SKU del catálogo (evita id gateway desfasado, ej. 42 vs 40).
        if ($rollSku !== '') {
            foreach ($rollProducts as $product) {
                if (strtoupper((string) ($product['sku'] ?? '')) === $rollSku) {
                    return $product;
                }
            }
            foreach ($context['productsById'] ?? [] as $product) {
                if (is_array($product) && strtoupper((string) ($product['sku'] ?? '')) === $rollSku) {
                    return $product;
                }
            }
        }

        $rollId = (int) ($combination['roll_product_id'] ?? 0);
        if ($rollId > 0) {
            foreach ($rollProducts as $product) {
                if ((int) ($product['id'] ?? 0) !== $rollId) {
                    continue;
                }
                // Si el id no coincide con el nombre pedido, seguir buscando por nombre/SKU.
                if ($needle === '' || $this->normalizeLabel((string) ($product['name'] ?? '')) === $needle
                    || str_contains($this->normalizeLabel((string) ($product['name'] ?? '')), $needle)
                    || str_contains($needle, $this->normalizeLabel((string) ($product['name'] ?? '')))) {
                    return $product;
                }
            }
            $fromCatalog = $context['productsById'][$rollId] ?? null;
            if (is_array($fromCatalog)) {
                $catalogName = $this->normalizeLabel((string) ($fromCatalog['name'] ?? ''));
                if ($needle === '' || $catalogName === $needle || str_contains($catalogName, $needle) || str_contains($needle, $catalogName)) {
                    return $fromCatalog;
                }
            }
        }

        if ($rollName !== '') {
            $matched = $this->matchNamedProduct($rollProducts, $rollName);
            if ($matched) {
                return $matched;
            }
            foreach ($context['productsById'] ?? [] as $product) {
                if (! is_array($product)) {
                    continue;
                }
                if ($this->normalizeLabel((string) ($product['name'] ?? '')) === $needle) {
                    return $product;
                }
            }
        }

        $protein = $this->normalizeLabel((string) ($combination['proteina'] ?? ''));
        if (str_contains($protein, 'MIXTO')) {
            $mixtos = $this->matchNamedProduct($rollProducts, 'MIXTOS');
            if ($mixtos) {
                return $mixtos;
            }
        }

        $especiales = $this->matchNamedProduct($rollProducts, 'ESPECIALES');
        if ($especiales) {
            return $especiales;
        }

        return $rollProducts[0] ?? null;
    }

    /**
     * La proteína (SOLO ATUN, SOLO POLLO, etc.) solo es un adicional de 10 ROLLS ESPECIALES.
     * Las otras piezas de 10 rolls se envían como producto, sin ese adicional.
     *
     * @param  array<string, mixed>  $roll
     * @param  array<string, mixed>  $row
     */
    protected function combinationUsesProteinAdditional(array $roll, array $row): bool
    {
        $rollName = trim((string) ($row['roll'] ?? ''));
        if ($rollName !== '' || (int) ($row['roll_product_id'] ?? 0) > 0) {
            $name = $rollName !== '' ? $rollName : (string) ($roll['name'] ?? '');

            return $this->isEspecialesRollName($name);
        }

        return trim((string) ($row['proteina'] ?? '')) !== '';
    }

    protected function isEspecialesRollName(string $name): bool
    {
        return str_contains($this->normalizeLabel($name), 'ESPECIAL');
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    /**
     * El complemento que antes se llamaba Combinado es el adicional
     * AGUACATE Y PLATANO (id 2031), no la textura COMBINADO (id 14).
     */
    protected function complementoEnviadoAXetux(string $name): string
    {
        if ($this->normalizeLabel($name) === 'COMBINADO') {
            return 'AGUACATE Y PLATANO';
        }

        return $name;
    }

    protected function modifierAdditional(string $name, array $context): ?array
    {
        // La proteína elegida (VEGETARIANO, SOLO ATUN, etc.) es un adicional de Xetux.
        // El mapeo de productos apunta esas claves al roll «10 ROLLS ESPECIALES»,
        // así que primero se busca el nombre tal cual lo eligió el cliente.
        $key = $this->normalizeLabel($name);
        if ($key === '') {
            return null;
        }
        $additional = $context['additionalsByName'][$key] ?? null;
        if (! is_array($additional)) {
            $mappedKey = $this->normalizeLabel($this->mappedCatalogName($name));
            if ($mappedKey !== '' && $mappedKey !== $key) {
                $additional = $context['additionalsByName'][$mappedKey] ?? null;
            }
        }
        if (! is_array($additional)) {
            return null;
        }
        $category = $context['categoryByAdditionalId'][(string) ($additional['id'] ?? '')] ?? null;

        return [
            'id' => (int) ($additional['id'] ?? 0),
            'name' => (string) ($additional['name'] ?? $name),
            'code' => (string) ($additional['sku'] ?? ''),
            'quantity' => 1,
            'price' => 0,
            'taxValue' => 0,
            'categoryId' => (int) ($category['id'] ?? 0),
            'categoryName' => (string) ($category['name'] ?? ''),
        ];
    }

    /**
     * FUJI está en la promoción del combo como producto 125.
     * El id 143 guardado en la app no es el que acepta Xetux.
     *
     * @param  array<int, array<string, mixed>>  $sauces
     * @return array<string, mixed>|null
     */
    protected function matchSauceProduct(array $sauces, string $name): ?array
    {
        $name = $this->mappedCatalogName($name);
        if ($this->normalizeLabel($name) === 'FUJI') {
            foreach ($sauces as $sauce) {
                if ((int) ($sauce['id'] ?? 0) === 125) {
                    $sauce['name'] = 'FUJI';
                    $sauce['description'] = 'FUJI';
                    $sauce['sku'] = 'XPRO2607000141';

                    return $sauce;
                }
            }

            // Si la promo no trae 125, igual forzar FUJI (nunca café u otro id reutilizado).
            return [
                'id' => 125,
                'name' => 'FUJI',
                'description' => 'FUJI',
                'sku' => 'XPRO2607000141',
                'combo' => false,
                'net_price' => 0,
            ];
        }

        if ($this->normalizeLabel($name) === 'SOYA') {
            foreach ($sauces as $sauce) {
                $sku = strtoupper((string) ($sauce['sku'] ?? ''));
                if ($sku === 'XPRO2607000137' || (int) ($sauce['id'] ?? 0) === 123) {
                    $sauce['name'] = 'SOYA';
                    $sauce['description'] = 'SOYA';
                    if ($sku === '') {
                        $sauce['sku'] = 'XPRO2607000137';
                    }

                    return $sauce;
                }
            }
        }

        return $this->matchNamedProduct($sauces, $name);
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array<string, mixed>|null
     */
    protected function matchNamedProduct(array $products, string $name): ?array
    {
        $needle = $this->normalizeLabel($this->mappedCatalogName($name));
        if ($needle === '') {
            return null;
        }
        $best = null;
        $bestScore = 0;
        foreach ($products as $product) {
            $label = $this->normalizeLabel((string) ($product['name'] ?? ''));
            if ($label === '') {
                continue;
            }
            $score = 0;
            if ($label === $needle) {
                $score = 100;
            } elseif (str_contains($label, $needle) || str_contains($needle, $label)) {
                $score = 50 + min(strlen($label), strlen($needle));
            }
            if ($score > $bestScore) {
                $best = $product;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function resolveCatalogProduct(int $id, string $fallbackName, array $context): array
    {
        $found = $context['productsById'][$id] ?? null;
        if (is_array($found)) {
            return $found;
        }

        return [
            'id' => $id,
            'name' => $fallbackName !== '' ? $fallbackName : 'Producto',
            'sku' => '',
            'combo' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    protected function nestedCatalogProduct(array $product, int $quantity, float $price): array
    {
        $id = (int) ($product['id'] ?? 0);
        $sku = (string) ($product['sku'] ?? '');
        $productName = trim((string) ($product['name'] ?? 'Producto'));
        $description = trim((string) ($product['description'] ?? ''));
        // Regla general: description del catálogo; si no, name.
        $name = $description !== '' ? $description : ($productName !== '' ? $productName : 'Producto');
        // FUJI: forzar nombre/código aunque el id 125 traiga description de café u otro ítem.
        if ($this->normalizeLabel($productName) === 'FUJI' || strtoupper($sku) === 'XPRO2607000141') {
            $name = 'FUJI';
            $sku = 'XPRO2607000141';
            if ($id <= 0) {
                $id = 125;
            }
        }

        return [
            'id' => $id,
            'product' => [
                'id' => $id,
                'name' => $name,
                'code' => $sku,
                'promo' => (bool) ($product['combo'] ?? false),
            ],
            'notes' => '',
            'quantity' => max(1, $quantity),
            'price' => $price,
        ];
    }

    /**
     * Xetux muestra notes en cocina. Si la línea no trae una indicación, usa el nombre pedido.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    protected function ensureLineNotes(array $line): array
    {
        // Notas internas de cocina; blankNotes() las vacía en el JSON wire a Xetux.
        $current = trim((string) ($line['notes'] ?? ''));
        if ($current === '') {
            $name = trim((string) ($line['product']['name'] ?? ''));
            $quantity = max(1, (int) ($line['quantity'] ?? 1));
            if ($name !== '') {
                $line['notes'] = $quantity > 1 ? $name.' x'.$quantity : $name;
            }
        }

        if (isset($line['products']) && is_array($line['products'])) {
            foreach ($line['products'] as $index => $child) {
                if (is_array($child)) {
                    $line['products'][$index] = $this->ensureLineNotes($child);
                }
            }
        }

        return $line;
    }

    /**
     * @return array<string, mixed>
     */
    protected function promotionContext(): array
    {
        $empty = [
            'productsById' => [],
            'additionalsByName' => [],
            'categoryByAdditionalId' => [],
            'promotions' => [],
            'removablesByProductId' => [],
            'removables' => [],
        ];

        try {
            $catalogue = $this->catalogue->fetchCatalogue();
        } catch (RuntimeException) {
            return $empty;
        }

        $data = $catalogue['data'] ?? null;
        if (! is_array($data) || ! isset($data['products'])) {
            $data = $catalogue;
        }
        if (! is_array($data)) {
            return $empty;
        }

        $productsById = [];
        foreach ($data['products'] ?? [] as $product) {
            if (! is_array($product)) {
                continue;
            }
            $id = (int) ($product['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $rawName = trim((string) ($product['name'] ?? ''));
            $rawDescription = trim((string) ($product['description'] ?? ''));
            // En Xetux el nombre repetido (TOPPING DINAMITA 60 GR) no identifica el producto.
            // La descripción es la del catálogo: crunch, ensalada dinamita o la ración.
            $label = $rawDescription !== '' ? $rawDescription : $rawName;
            $productsById[$id] = [
                'id' => $id,
                'name' => $label,
                'description' => $rawDescription !== '' ? $rawDescription : $rawName,
                'sku' => (string) ($product['sku'] ?? ''),
                'combo' => filter_var($product['combo'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'net_price' => round((float) ($product['priceNet'] ?? $product['priceNetSecondary'] ?? 0), 8),
            ];
        }

        $categoriesById = [];
        foreach ($data['categories'] ?? [] as $category) {
            if (! is_array($category)) {
                continue;
            }
            $categoriesById[(string) ($category['id'] ?? '')] = [
                'id' => (int) ($category['id'] ?? 0),
                'name' => (string) ($category['name'] ?? ''),
            ];
        }

        $additionalsByName = [];
        foreach ($data['additionals'] ?? [] as $additional) {
            if (! is_array($additional)) {
                continue;
            }
            $key = $this->normalizeLabel((string) ($additional['name'] ?? ''));
            if ($key !== '') {
                $additionalsByName[$key] = $additional;
            }
        }

        $categoryByAdditionalId = [];
        foreach ($data['additionalCategories'] ?? [] as $link) {
            if (! is_array($link)) {
                continue;
            }
            $optionId = (string) ($link['optionId'] ?? '');
            $category = $categoriesById[(string) ($link['groupId'] ?? '')] ?? null;
            if ($optionId !== '' && is_array($category)) {
                $categoryByAdditionalId[$optionId] = $category;
            }
        }

        $familyNames = [];
        foreach ($data['familyPromotions'] ?? [] as $family) {
            if (! is_array($family)) {
                continue;
            }
            $familyNames[(string) ($family['parentProductId'] ?? '').':'.(string) ($family['familyPromotionId'] ?? '')] = (string) ($family['name'] ?? '');
        }

        $promotions = [];
        foreach ($data['productPromotions'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $parentId = (int) ($row['parentProductId'] ?? 0);
            $product = $productsById[(int) ($row['productId'] ?? 0)] ?? null;
            if ($parentId <= 0 || ! is_array($product)) {
                continue;
            }
            $familyName = $this->normalizeLabel($familyNames[$parentId.':'.(string) ($row['familyPromotionId'] ?? '')] ?? '');
            $bucket = 'drinks';
            if (str_contains($familyName, 'ROLL')) {
                $bucket = 'rolls';
            } elseif (str_contains($familyName, 'SALSA')) {
                $bucket = 'sauces';
            } elseif (str_contains($familyName, 'GUARNIC')) {
                $bucket = 'sides';
            } elseif (str_contains($familyName, 'RACION') && ! str_contains($familyName, 'TOPPING')) {
                $bucket = 'sides';
            } elseif (str_contains($familyName, 'TOPPING') || str_contains($familyName, 'RACION')) {
                $bucket = 'toppings';
            }
            $promotions[$parentId][$bucket][] = $product;
        }

        $removableIndex = $this->catalogueRemovableIndex($catalogue, is_array($data) ? $data : []);

        return [
            'productsById' => $productsById,
            'additionalsByName' => $additionalsByName,
            'categoryByAdditionalId' => $categoryByAdditionalId,
            'promotions' => $promotions,
            'removablesByProductId' => $removableIndex['removablesByProductId'],
            'removables' => $removableIndex['removables'],
        ];
    }

    /**
     * @param  array<string, mixed>  $catalogue
     * @param  array<string, mixed>  $data
     * @return array{removablesByProductId: array<int, array<int, array{id: int, name: string, code: string}>>, removables: array<int, array{id: int, name: string, code: string}>}
     */
    protected function catalogueRemovableIndex(array $catalogue, array $data): array
    {
        $byId = [];
        $nested = is_array($catalogue['data'] ?? null) ? $catalogue['data'] : [];
        foreach ($data['removables'] ?? $nested['removables'] ?? $catalogue['removables'] ?? [] as $removable) {
            if (! is_array($removable)) {
                continue;
            }
            $id = (int) ($removable['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $byId[$id] = [
                'id' => $id,
                'name' => (string) ($removable['name'] ?? ''),
                'code' => (string) ($removable['sku'] ?? $removable['code'] ?? ''),
            ];
        }

        $byProduct = [];
        foreach ($catalogue['removibleIngredientList'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $productId = (int) ($row['productId'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            foreach ($row['ingredientList'] ?? [] as $ingredient) {
                if (! is_array($ingredient)) {
                    continue;
                }
                $id = (int) ($ingredient['ingredientId'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $known = $byId[$id] ?? null;
                $byProduct[$productId][] = [
                    'id' => $id,
                    'name' => (string) ($ingredient['ingredientName'] ?? $known['name'] ?? ''),
                    'code' => (string) ($ingredient['ingredientCode'] ?? $known['code'] ?? ''),
                ];
            }
        }

        return [
            'removablesByProductId' => $byProduct,
            'removables' => array_values($byId),
        ];
    }

    /**
     * Traduce la clave que manda la web al nombre configurado en Xetux.
     * Si no hay tabla o no hay fila, se usa el mismo texto.
     */
    protected function mappedCatalogName(string $name): string
    {
        $key = $this->normalizeLabel($name);
        if ($key === '') {
            return $name;
        }

        $mapped = $this->catalogNameMap()[$key] ?? null;

        return is_string($mapped) && trim($mapped) !== '' ? trim($mapped) : $name;
    }

    /**
     * @return array<string, string>
     */
    protected function catalogNameMap(): array
    {
        if ($this->catalogNameMap !== null) {
            return $this->catalogNameMap;
        }

        $this->catalogNameMap = [];

        try {
            if (! Schema::hasTable('xetux_product_mappings')) {
                return $this->catalogNameMap;
            }

            foreach (XetuxProductMapping::query()->get(['logical_key', 'xetux_product_name']) as $row) {
                $key = $this->normalizeLabel((string) $row->logical_key);
                $value = trim((string) $row->xetux_product_name);
                if ($key !== '' && $value !== '') {
                    $this->catalogNameMap[$key] = $value;
                }
            }
        } catch (\Throwable) {
            $this->catalogNameMap = [];
        }

        return $this->catalogNameMap;
    }

    protected function normalizeLabel(string $value): string
    {
        $value = strtoupper(trim($value));
        $value = strtr($value, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ü' => 'U',
            'á' => 'A', 'é' => 'E', 'í' => 'I', 'ó' => 'O', 'ú' => 'U', 'ñ' => 'N', 'ü' => 'U',
        ]);

        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', $value));
    }

    protected function generateXetuxOrderId(int $localOrderId): int
    {
        // Xetux guarda orders[].id como int de 32 bits: debe ser menor a 2147483648.
        // Un dígito de año + MMDD + 4 dígitos de la orden local cabe siempre en ese rango.
        $max = 2147483647;
        $sequence = abs($localOrderId) % 10000;
        $yearDigit = ((int) now()->format('y')) % 10;
        $id = (int) sprintf(
            '%d%02d%02d%04d',
            $yearDigit,
            (int) now()->format('n'),
            (int) now()->format('j'),
            $sequence
        );

        if ($id < 1 || $id > $max) {
            $id = (abs($localOrderId) % $max) ?: 1;
        }

        return $id;
    }

    protected function generateTrackingCode(): string
    {
        return 'A'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
    }

    /**
     * Resuelve líneas del carrito con IDs Xetux desde la BD.
     *
     * @param  array<int, array<string, mixed>>  $cartLines
     * @return array<int, array<string, mixed>>
     */
    public function resolveCartLines(array $cartLines): array
    {
        return collect($cartLines)->map(function ($line) {
            $type = $line['type'] ?? '';
            if ($type === 'combo' && ! empty($line['combo_id'])) {
                $combo = Combo::find((int) $line['combo_id']);
                if ($combo) {
                    $line['xetux_product_id'] = $combo->xetux_product_id;
                    $line['xetux_item_id'] = $combo->xetux_item_id;
                    if (is_string($combo->name) && $combo->name !== '') {
                        $line['name'] = $combo->name;
                    }
                    $line['unit_price'] = $this->comboPriceForXetux($line, (int) $combo->xetux_product_id);
                    $line['included_extras'] = $this->includedExtrasFromCombo($combo);
                }
                foreach (['rollsConSesamo', 'rollsConQuesoCrema', 'rollsConCebollin', 'rollsConQuesoCremaCebollin'] as $preferenceKey) {
                    $flag = $this->preferenceBool($line, $preferenceKey);
                    if ($flag === null) {
                        unset($line[$preferenceKey]);
                    } else {
                        $line[$preferenceKey] = $flag;
                    }
                }
                $line['combinaciones'] = $this->mergeIncludedSelections(
                    is_array($line['combinaciones'] ?? null) ? $line['combinaciones'] : [],
                    is_array($line['included_sauces'] ?? null) ? $line['included_sauces'] : [],
                    is_array($line['included_drink'] ?? null) ? $line['included_drink'] : null
                );
            }
            if ($type === 'extra' && ! empty($line['extra_id'])) {
                $extra = Extra::find((int) $line['extra_id']);
                if ($extra && $extra->isDrinkFamily()) {
                    $line = $this->applyDrinkFamilyLine($line, $extra);
                } elseif ($extra && $extra->isWasabiGingerPack()) {
                    $line = $this->applyWasabiGingerLine($line, $extra);
                } elseif ($extra && $extra->isCeviche()) {
                    $line = $this->applyCevicheLine($line, $extra);
                } elseif ($extra) {
                    $line['xetux_product_id'] = $extra->xetux_product_id;
                    $line['xetux_item_id'] = $extra->xetux_item_id;
                    $line['unit_price'] = $this->netPriceInsteadOfTaxed(
                        (int) $extra->xetux_product_id,
                        (float) ($line['unit_price'] ?? 0)
                    );
                }
            }

            return $line;
        })->all();
    }

    /**
     * Arma el mismo JSON de Xetux a partir de la orden ya guardada.
     *
     * @return array<string, mixed>
     */
    public function payloadForStoredOrder(Order $order): array
    {
        $order->loadMissing(['customer', 'orderItems.combo', 'orderItems.extra', 'orderItems.product']);

        $customer = $order->customer;
        if (! $customer) {
            $customer = new Customer([
                'name' => 'Cliente',
                'email' => '',
            ]);
            $customer->customer_id = 0;
        }

        $payload = $this->buildPayload(
            $order,
            $customer,
            $this->resolveCartLines($this->cartLinesFromOrderItems($order)),
            [
                'notes' => (string) ($order->notes ?? ''),
                'delivery_type' => (string) ($order->delivery_type ?? 'pickup'),
                'shipping_cost' => (float) ($order->shipping_cost ?? 0),
                'phone' => (string) ($order->customer_phone ?? ''),
                'cedula' => (string) ($order->customer_cedula ?? ''),
            ]
        );

        if ($order->xetux_order_id) {
            $payload['orders'][0]['id'] = (int) $order->xetux_order_id;
        }
        if (is_string($order->xetux_tracking_number) && $order->xetux_tracking_number !== '') {
            $payload['orders'][0]['trackingNumber'] = $order->xetux_tracking_number;
            $payload['orders'][0]['trackingShort'] = $order->xetux_tracking_number;
        }

        // Garantiza notes vacíos aunque se muten ids/tracking después de buildPayload.
        return $this->blankNotes($payload);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function cartLinesFromOrderItems(Order $order): array
    {
        $lines = [];

        foreach ($order->orderItems as $item) {
            if ($item->combo_id) {
                [$combinaciones, $sauces, $drink, $preferences] = $this->splitStoredCombinaciones($item->combinaciones);
                $combo = $item->combo;
                $comboLine = [
                    'type' => 'combo',
                    'combo_id' => (int) $item->combo_id,
                    'name' => $combo?->name,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) ($combo?->price_eur ?? 0),
                    'combinaciones' => $combinaciones,
                    'included_sauces' => $sauces,
                    'included_drink' => $drink,
                ];
                if (array_key_exists('rollsConSesamo', $preferences)) {
                    $comboLine['rollsConSesamo'] = $preferences['rollsConSesamo'];
                }
                foreach (['rollsConQuesoCrema', 'rollsConCebollin', 'rollsConQuesoCremaCebollin'] as $preferenceKey) {
                    if (array_key_exists($preferenceKey, $preferences)) {
                        $comboLine[$preferenceKey] = $preferences[$preferenceKey];
                    }
                }
                $lines[] = $comboLine;
                continue;
            }

            if ($item->extra_id) {
                $extra = $item->extra;
                $flavor = $this->storedExtraFlavor($item->combinaciones);
                $accompaniments = $this->storedAccompaniments($item->combinaciones);
                $extraLine = [
                    'type' => 'extra',
                    'extra_id' => (int) $item->extra_id,
                    'name' => ($flavor['product_name'] ?? '') !== ''
                        ? (string) $flavor['product_name']
                        : ($extra?->title ?? 'Extra'),
                    'quantity' => (int) $item->quantity,
                    'unit_price' => array_key_exists('unit_price', $flavor) && $flavor['unit_price'] !== null
                        ? (float) $flavor['unit_price']
                        : (float) ($extra?->price_eur ?? 0),
                    'xetux_product_id' => $flavor['xetux_product_id'] ?? $extra?->xetux_product_id,
                    'xetux_item_id' => $flavor['xetux_item_id'] ?? $extra?->xetux_item_id,
                ];
                if ($accompaniments !== []) {
                    $extraLine['accompaniments'] = $accompaniments;
                    $extraLine['name'] = $extra?->title ?? 'Wasabi y Jengibre';
                    $extraLine['unit_price'] = (float) ($extra?->price_eur ?? 0);
                    $extraLine['xetux_product_id'] = $extra?->xetux_product_id;
                    $extraLine['xetux_item_id'] = $extra?->xetux_item_id;
                }
                $modifier = $this->storedModifier($item->combinaciones);
                if ($modifier !== []) {
                    $extraLine['modifier'] = $modifier;
                    $extraLine['name'] = trim(($extra?->title ?? 'Ceviche').' — '.$modifier['name']);
                    $extraLine['unit_price'] = (float) ($extra?->price_eur ?? 0);
                }
                $lines[] = $extraLine;
                continue;
            }

            $snapshot = $this->storedWhatsappItem($item->combinaciones);
            if ($snapshot) {
                $linked = $this->cartLineFromWhatsappSnapshot($snapshot, (int) $item->quantity);
                if ($linked !== []) {
                    $lines[] = $linked;
                }
                continue;
            }

            if ($item->product_id) {
                $product = $item->product;
                $lines[] = [
                    'type' => 'product',
                    'product_id' => (int) $item->product_id,
                    'name' => $product?->name ?? 'Producto',
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) ($product?->price_eur ?? 0),
                ];
            }
        }

        return $lines;
    }

    /**
     * El sabor elegido queda en el pedido para el envío a Xetux al aceptar el pago.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    protected function applyDrinkFamilyLine(array $line, Extra $extra): array
    {
        $familyId = (int) $extra->xetux_family_id;
        $selectedId = (int) ($line['xetux_product_id'] ?? 0);
        $title = (string) ($extra->title ?: 'Bebida');

        if ($selectedId <= 0) {
            throw new RuntimeException('El extra «'.$title.'» necesita un sabor.');
        }

        $catalogueUnavailable = false;
        try {
            $flavor = $this->catalogue->findFamilyFlavor($familyId, $selectedId);
        } catch (RuntimeException) {
            $flavor = null;
            $catalogueUnavailable = true;
        }

        if (! $catalogueUnavailable && $flavor === null) {
            throw new RuntimeException('El sabor elegido no pertenece a «'.$title.'».');
        }

        if (in_array($selectedId, $extra->hiddenProductIds(), true)) {
            throw new RuntimeException('El sabor elegido ya no está disponible en «'.$title.'».');
        }

        if (is_array($flavor)) {
            $line['xetux_product_id'] = (int) $flavor['product_id'];
            $line['xetux_item_id'] = (int) $flavor['item_id'];
            $line['name'] = trim($title.' — '.$flavor['name']);
            $line['unit_price'] = $this->netPriceInsteadOfTaxed(
                (int) $flavor['product_id'],
                (float) ($flavor['price'] ?? $line['unit_price'] ?? 0)
            );
            if ((float) ($flavor['net_price'] ?? 0) > 0) {
                $line['unit_price'] = round((float) $flavor['net_price'], 8);
            }
        }

        $line['flavor'] = [
            'kind' => 'flavor',
            'product_name' => (string) ($flavor['name'] ?? $line['name'] ?? $title),
            'xetux_product_id' => (int) ($line['xetux_product_id'] ?? $selectedId),
            'xetux_item_id' => (int) ($line['xetux_item_id'] ?? 0) ?: null,
            'unit_price' => round((float) ($line['unit_price'] ?? 0), 8),
        ];

        return $line;
    }

    /**
     * @return array<string, mixed>
     */
    protected function storedWhatsappItem(mixed $stored): array
    {
        if (! is_array($stored) || $stored === []) {
            return [];
        }
        $isRow = isset($stored['kind']) || isset($stored['product_name']);
        $rows = $isRow ? [$stored] : array_values($stored);
        foreach ($rows as $row) {
            if (is_array($row) && (string) ($row['kind'] ?? '') === 'whatsapp_item') {
                return $row;
            }
        }

        return [];
    }

    /**
     * Reconstruye una línea de carrito desde un snapshot de WhatsApp.
     * Si el Xetux ID coincide con un combo/extra local, el preview arma el JSON completo.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    protected function cartLineFromWhatsappSnapshot(array $snapshot, int $quantity): array
    {
        $xetuxId = (int) ($snapshot['xetux_product_id'] ?? 0);
        $xetuxItemId = (int) ($snapshot['xetux_item_id'] ?? 0);
        $combinaciones = is_array($snapshot['combinaciones'] ?? null) ? $snapshot['combinaciones'] : [];
        $sauces = is_array($snapshot['included_sauces'] ?? null) ? $snapshot['included_sauces'] : [];
        $drink = is_array($snapshot['included_drink'] ?? null) ? $snapshot['included_drink'] : null;
        if ($drink === null && trim((string) ($snapshot['bebida'] ?? '')) !== '') {
            $drink = [
                'product_name' => (string) $snapshot['bebida'],
                'quantity' => 1,
            ];
        }
        if ($sauces === [] && $combinaciones !== []) {
            [$combinaciones, $sauces, $drinkFromRows] = $this->splitStoredCombinaciones($combinaciones);
            if ($drink === null) {
                $drink = $drinkFromRows;
            }
        }

        $combo = $this->findComboByXetuxIds($xetuxId, $xetuxItemId);
        if ($combo) {
            $line = [
                'type' => 'combo',
                'combo_id' => (int) $combo->combo_id,
                'name' => $combo->name ?: (string) ($snapshot['product_name'] ?? 'Combo'),
                'quantity' => max(1, $quantity),
                'unit_price' => (float) ($snapshot['unit_price'] ?? $combo->price_eur ?? 0),
                'xetux_product_id' => (int) ($combo->xetux_product_id ?: $xetuxId),
                'xetux_item_id' => (int) ($combo->xetux_item_id ?: $xetuxItemId) ?: null,
                'combinaciones' => $combinaciones,
                'included_sauces' => $sauces,
                'included_drink' => $drink,
            ];
            if (! empty($snapshot['topping'])) {
                $line['topping'] = (string) $snapshot['topping'];
            }

            return $line;
        }

        $extra = $this->findExtraByXetuxIds($xetuxId, $xetuxItemId);
        if ($extra) {
            return [
                'type' => 'extra',
                'extra_id' => (int) $extra->extra_id,
                'name' => (string) ($snapshot['product_name'] ?? $extra->title ?? 'Extra'),
                'quantity' => max(1, $quantity),
                'unit_price' => (float) ($snapshot['unit_price'] ?? $extra->price_eur ?? 0),
                'xetux_product_id' => (int) ($extra->xetux_product_id ?: $xetuxId),
                'xetux_item_id' => (int) ($extra->xetux_item_id ?: $xetuxItemId) ?: null,
            ];
        }

        if ($xetuxId <= 0 && $xetuxItemId <= 0) {
            return [];
        }

        $line = [
            'type' => 'product',
            'name' => (string) ($snapshot['product_name'] ?? 'Producto'),
            'quantity' => max(1, $quantity),
            'unit_price' => (float) ($snapshot['unit_price'] ?? 0),
            'xetux_product_id' => $xetuxId > 0 ? $xetuxId : $xetuxItemId,
            'xetux_item_id' => $xetuxItemId > 0 ? $xetuxItemId : null,
            'combinaciones' => $combinaciones,
        ];
        if ($sauces !== []) {
            $line['included_sauces'] = $sauces;
        }
        if ($drink !== null) {
            $line['included_drink'] = $drink;
        }
        if (! empty($snapshot['topping'])) {
            $line['topping'] = (string) $snapshot['topping'];
        }

        return $line;
    }

    protected function findComboByXetuxIds(int $xetuxId, int $xetuxItemId = 0): ?Combo
    {
        if ($xetuxId > 0) {
            $combo = Combo::query()->where('xetux_product_id', $xetuxId)->first()
                ?? Combo::query()->where('xetux_item_id', $xetuxId)->first();
            if ($combo) {
                return $combo;
            }
        }
        if ($xetuxItemId > 0 && $xetuxItemId !== $xetuxId) {
            return Combo::query()->where('xetux_product_id', $xetuxItemId)->first()
                ?? Combo::query()->where('xetux_item_id', $xetuxItemId)->first();
        }

        return null;
    }

    protected function findExtraByXetuxIds(int $xetuxId, int $xetuxItemId = 0): ?Extra
    {
        if ($xetuxId > 0) {
            $extra = Extra::query()->where('xetux_product_id', $xetuxId)->first()
                ?? Extra::query()->where('xetux_item_id', $xetuxId)->first();
            if ($extra) {
                return $extra;
            }
        }
        if ($xetuxItemId > 0 && $xetuxItemId !== $xetuxId) {
            return Extra::query()->where('xetux_product_id', $xetuxItemId)->first()
                ?? Extra::query()->where('xetux_item_id', $xetuxItemId)->first();
        }

        return null;
    }

    /**
     * @return array{product_name?: string, xetux_product_id?: int|null, xetux_item_id?: int|null, unit_price?: float|null}
     */
    protected function storedExtraFlavor(mixed $stored): array
    {
        if (! is_array($stored) || $stored === []) {
            return [];
        }

        $isRow = isset($stored['kind']) || isset($stored['xetux_product_id']);
        $rows = $isRow ? [$stored] : array_values($stored);

        foreach ($rows as $row) {
            if (! is_array($row) || (string) ($row['kind'] ?? '') !== 'flavor') {
                continue;
            }

            return [
                'product_name' => (string) ($row['product_name'] ?? ''),
                'xetux_product_id' => (int) ($row['xetux_product_id'] ?? 0) ?: null,
                'xetux_item_id' => (int) ($row['xetux_item_id'] ?? 0) ?: null,
                'unit_price' => array_key_exists('unit_price', $row) ? (float) $row['unit_price'] : null,
            ];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    protected function applyCevicheLine(array $line, Extra $extra): array
    {
        $chosen = $this->cevicheModifier($line['modifier'] ?? null);
        $title = (string) ($extra->title ?: 'Ceviche');
        if ($chosen === null) {
            throw new RuntimeException('El extra «'.$title.'» necesita con mango o con aguacate.');
        }

        $line['modifier'] = [
            'kind' => 'modifier',
            'id' => (int) $chosen['id'],
            'name' => (string) $chosen['name'],
            'sku' => (string) $chosen['sku'],
        ];
        $line['xetux_sku'] = (string) config('xetux.ceviche_sku', 'XPRO2609000161');
        $line['name'] = trim($title.' — '.$chosen['name']);

        return $line;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function cevicheModifier(mixed $modifier): ?array
    {
        if (! is_array($modifier)) {
            return null;
        }
        $wantedSku = strtoupper(trim((string) ($modifier['sku'] ?? '')));
        $wantedName = $this->normalizeLabel((string) ($modifier['name'] ?? $modifier['product_name'] ?? ''));
        foreach (config('xetux.ceviche_modifiers', []) as $option) {
            if (! is_array($option)) {
                continue;
            }
            $sku = strtoupper(trim((string) ($option['sku'] ?? '')));
            $name = $this->normalizeLabel((string) ($option['name'] ?? ''));
            if (($wantedSku !== '' && $sku === $wantedSku) || ($wantedName !== '' && $name === $wantedName)) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function storedModifier(mixed $stored): array
    {
        if (! is_array($stored) || $stored === []) {
            return [];
        }

        $isRow = isset($stored['kind']) || isset($stored['sku']);
        $rows = $isRow ? [$stored] : array_values($stored);
        foreach ($rows as $row) {
            if (! is_array($row) || (string) ($row['kind'] ?? '') !== 'modifier') {
                continue;
            }
            $option = $this->cevicheModifier($row);
            if ($option === null) {
                continue;
            }

            return [
                'kind' => 'modifier',
                'id' => (int) ($option['id'] ?? 0),
                'name' => (string) ($option['name'] ?? ''),
                'sku' => (string) ($option['sku'] ?? ''),
            ];
        }

        return [];
    }

    /**
     * Wasabi y Jengibre se cobra como el extra, y las piezas viajan anidadas a Xetux.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    protected function applyWasabiGingerLine(array $line, Extra $extra): array
    {
        $options = config('xetux.wasabi_ginger_options', []);
        $pieces = (int) config('xetux.wasabi_ginger_pieces', 2);
        $allowed = [];
        foreach ($options as $option) {
            if (! is_array($option)) {
                continue;
            }
            $id = (int) ($option['id'] ?? 0);
            if ($id > 0) {
                $allowed[$id] = $option;
            }
        }

        $title = (string) ($extra->title ?: 'Wasabi y Jengibre');
        $normalized = [];
        $sum = 0;
        foreach ($line['accompaniments'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (int) ($row['xetux_product_id'] ?? $row['xetux_item_id'] ?? 0);
            $qty = (int) ($row['quantity'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            if (! isset($allowed[$id])) {
                throw new RuntimeException('La combinación de «'.$title.'» solo puede ser wasabi o jengibre.');
            }
            if (! isset($normalized[$id])) {
                $normalized[$id] = [
                    'kind' => 'accompaniment',
                    'product_name' => (string) ($allowed[$id]['name'] ?? ''),
                    'quantity' => 0,
                    'xetux_product_id' => $id,
                    'xetux_item_id' => $id,
                    'sku' => (string) ($allowed[$id]['sku'] ?? ''),
                ];
            }
            $normalized[$id]['quantity'] += $qty;
            $sum += $qty;
        }

        if ($sum !== $pieces) {
            throw new RuntimeException('El extra «'.$title.'» debe incluir exactamente '.$pieces.' piezas entre wasabi y jengibre.');
        }

        $line['name'] = $title;
        $line['xetux_product_id'] = $extra->xetux_product_id;
        $line['xetux_item_id'] = $extra->xetux_item_id;
        $line['unit_price'] = $this->netPriceInsteadOfTaxed(
            (int) $extra->xetux_product_id,
            (float) ($line['unit_price'] ?? $extra->price_eur ?? 0)
        );
        $line['accompaniments'] = array_values($normalized);

        return $line;
    }

    /**
     * Líneas de un extra. Wasabi y jengibre salen como los productos elegidos
     * (SKU de cada pieza), no como el producto padre vinculado al extra.
     *
     * @param  array<string, mixed>  $extraLine
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    protected function extraOrderLines(array $extraLine, array $context, bool $nestedInCombo = false): array
    {
        $pieces = $extraLine['accompaniments'] ?? null;
        if (is_array($pieces) && $this->accompanimentPieces($pieces) !== []) {
            return array_map(
                fn (array $line) => $this->ensureLineNotes($line),
                $this->wasabiGingerOrderLines($extraLine, $context)
            );
        }

        $sku = trim((string) ($extraLine['xetux_sku'] ?? ''));
        $product = $sku !== '' ? $this->catalogProductBySku($sku, $context) : null;
        $xetuxProductId = (int) ($extraLine['xetux_product_id'] ?? 0);
        if (! is_array($product)) {
            if ($xetuxProductId <= 0 && $sku === '') {
                if ($nestedInCombo) {
                    return [];
                }
                throw new RuntimeException(
                    'El extra «'.($extraLine['name'] ?? '').'» no tiene producto Xetux vinculado.'
                );
            }
            $product = $sku !== ''
                ? [
                    'id' => $xetuxProductId,
                    'name' => (string) ($extraLine['name'] ?? 'Extra'),
                    'sku' => $sku,
                    'combo' => false,
                ]
                : $this->resolveCatalogProduct($xetuxProductId, (string) ($extraLine['name'] ?? 'Extra'), $context);
        }
        if ($sku !== '') {
            $product['sku'] = $sku;
        }
        $line = $this->nestedCatalogProduct(
            $product,
            (int) ($extraLine['quantity'] ?? 1),
            $this->netPriceInsteadOfTaxed((int) ($product['id'] ?? $xetuxProductId), (float) ($extraLine['unit_price'] ?? 0))
        );
        $modifier = $this->cevicheModifier($extraLine['modifier'] ?? null);
        if ($modifier !== null) {
            $additional = $this->modifierAdditional((string) $modifier['name'], $context) ?? [
                'id' => (int) $modifier['id'],
                'name' => (string) $modifier['name'],
                'code' => (string) $modifier['sku'],
                'quantity' => 1,
                'price' => 0,
                'taxValue' => 0,
                'categoryId' => 0,
                'categoryName' => '',
            ];
            $additional['code'] = (string) ($additional['code'] ?: $modifier['sku']);
            $line['additionals'] = [$additional];
        }
        $orderedName = trim((string) ($extraLine['name'] ?? ''));
        $quantity = max(1, (int) ($extraLine['quantity'] ?? 1));
        if ($orderedName !== '') {
            $line['notes'] = $quantity > 1 ? $orderedName.' x'.$quantity : $orderedName;
        }

        return [$this->ensureLineNotes($line)];
    }

    /**
     * @param  array<int, mixed>  $pieces
     * @return array<int, array<string, mixed>>
     */
    protected function accompanimentPieces(array $pieces): array
    {
        $rows = [];
        foreach ($pieces as $piece) {
            if (! is_array($piece) || (int) ($piece['quantity'] ?? 0) <= 0) {
                continue;
            }
            $rows[] = $piece;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $extraLine
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    protected function wasabiGingerOrderLines(array $extraLine, array $context): array
    {
        $options = [];
        foreach (config('xetux.wasabi_ginger_options', []) as $option) {
            if (! is_array($option)) {
                continue;
            }
            $id = (int) ($option['id'] ?? 0);
            if ($id > 0) {
                $options[$id] = $option;
            }
        }

        $packQty = max(1, (int) ($extraLine['quantity'] ?? 1));
        $prepared = [];
        $totalPieces = 0;
        foreach ($this->accompanimentPieces($extraLine['accompaniments'] ?? []) as $piece) {
            $id = (int) ($piece['xetux_product_id'] ?? $piece['xetux_item_id'] ?? 0);
            $option = $options[$id] ?? null;
            $sku = trim((string) ($piece['sku'] ?? ($option['sku'] ?? '')));
            $name = trim((string) ($piece['product_name'] ?? ($option['name'] ?? 'Pieza')));
            $product = $sku !== '' ? $this->catalogProductBySku($sku, $context) : null;
            if (! is_array($product)) {
                $product = $this->resolveCatalogProduct($id, $name, $context);
            }
            if ($sku !== '') {
                $product['sku'] = $sku;
            }
            if ($name !== '') {
                $product['name'] = $name;
                $product['description'] = $name;
            }
            $quantity = (int) ($piece['quantity'] ?? 0) * $packQty;
            $prepared[] = [$product, $quantity, $name];
            $totalPieces += $quantity;
        }

        if ($prepared === [] || $totalPieces <= 0) {
            throw new RuntimeException('El extra de wasabi y jengibre no tiene una combinación válida.');
        }

        $charge = round((float) ($extraLine['unit_price'] ?? 0) * $packQty, 8);
        $unit = round($charge / $totalPieces, 8);
        $lines = [];
        $allocated = 0.0;
        $last = count($prepared) - 1;
        foreach ($prepared as $index => [$product, $quantity, $name]) {
            $price = $index === $last
                ? round(($charge - $allocated) / max(1, $quantity), 8)
                : $unit;
            $allocated += round($price * $quantity, 8);
            $line = $this->nestedCatalogProduct($product, $quantity, $price);
            if ($name !== '') {
                $line['notes'] = $name.' x'.$quantity;
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function catalogProductBySku(string $sku, array $context): ?array
    {
        foreach ($context['productsById'] ?? [] as $product) {
            if (! is_array($product)) {
                continue;
            }
            if ((string) ($product['sku'] ?? '') === $sku) {
                return $product;
            }
        }

        return null;
    }

    /**
     * Guarniciones, raciones de la promoción y extras incluidos desde el panel.
     *
     * @param  array<int, array<string, mixed>>  $nested
     * @param  array<string, mixed>  $comboLine
     * @param  array<string, mixed>  $groups
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    protected function appendFixedSideLines(array $nested, array $comboLine, array $groups, array $context): array
    {
        $seen = [];
        foreach ($nested as $line) {
            $seen[(int) ($line['id'] ?? 0)] = true;
        }

        $pending = [];
        foreach ($groups['sides'] ?? [] as $product) {
            if (is_array($product)) {
                $pending[] = $product;
            }
        }
        foreach ($comboLine['included_extras'] ?? [] as $extra) {
            if (! is_array($extra)) {
                continue;
            }
            $product = $this->resolveCatalogProduct(
                (int) ($extra['xetux_product_id'] ?? 0),
                (string) ($extra['product_name'] ?? 'Extra'),
                $context
            );
            if ((int) ($product['id'] ?? 0) <= 0 || ! $this->includedExtraMatchesCatalog($extra, $product)) {
                continue;
            }
            $pending[] = $product;
        }

        $comboQty = max(1, (int) ($comboLine['quantity'] ?? 1));
        foreach ($pending as $product) {
            $id = (int) ($product['id'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $nested[] = $this->nestedCatalogProduct($product, $comboQty, 0);
        }

        return $nested;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function includedExtrasFromCombo(Combo $combo): array
    {
        $combo->loadMissing('includedGroups.products');
        $rows = [];
        foreach ($combo->includedGroups as $group) {
            if ((string) $group->type !== 'extra') {
                continue;
            }
            foreach ($group->products as $product) {
                $rows[] = [
                    'product_name' => (string) $product->product_name,
                    'quantity' => 1,
                    'xetux_product_id' => (int) $product->xetux_product_id,
                ];
            }
        }

        return $rows;
    }

    /**
     * Xetux reutiliza los ids. Si el producto actual del catálogo ya no es el que
     * se guardó en el combo, no se envía.
     *
     * @param  array<string, mixed>  $extra
     * @param  array<string, mixed>  $product
     */
    protected function includedExtraMatchesCatalog(array $extra, array $product): bool
    {
        $stored = $this->normalizeLabel((string) ($extra['product_name'] ?? ''));
        if ($stored === '') {
            return true;
        }

        foreach (['name', 'description'] as $field) {
            $label = $this->normalizeLabel((string) ($product[$field] ?? ''));
            if ($label === '') {
                continue;
            }
            if ($label === $stored || str_contains($label, $stored) || str_contains($stored, $label)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $parentLine
     * @param  array<string, mixed>  $extraLine
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function nestAccompaniments(array $parentLine, array $extraLine, array $context): array
    {
        $pieces = $extraLine['accompaniments'] ?? null;
        if (! is_array($pieces) || $pieces === []) {
            return $parentLine;
        }

        $packQty = max(1, (int) ($extraLine['quantity'] ?? 1));
        $nested = [];
        $notes = [];
        foreach ($pieces as $piece) {
            if (! is_array($piece)) {
                continue;
            }
            $perPack = (int) ($piece['quantity'] ?? 0);
            if ($perPack <= 0) {
                continue;
            }
            $id = (int) ($piece['xetux_product_id'] ?? 0);
            $product = $this->resolveCatalogProduct($id, (string) ($piece['product_name'] ?? 'Pieza'), $context);
            if ((string) ($product['sku'] ?? '') === '' && (string) ($piece['sku'] ?? '') !== '') {
                $product['sku'] = (string) $piece['sku'];
            }
            $total = $perPack * $packQty;
            $nested[] = $this->nestedCatalogProduct($product, $total, 0);
            $label = trim((string) ($piece['product_name'] ?? ''));
            if ($label !== '') {
                $notes[] = $label.' x'.$total;
            }
        }

        if ($nested === []) {
            return $parentLine;
        }

        $parentLine['products'] = $nested;
        $note = implode(' | ', $notes);
        $existing = trim((string) ($parentLine['notes'] ?? ''));
        if ($note !== '') {
            $parentLine['notes'] = $existing === '' ? $note : $existing.' | '.$note;
        }

        return $parentLine;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function storedAccompaniments(mixed $stored): array
    {
        if (! is_array($stored) || $stored === []) {
            return [];
        }

        $isRow = isset($stored['kind']) || isset($stored['xetux_product_id']);
        $rows = $isRow ? [$stored] : array_values($stored);
        $pieces = [];
        foreach ($rows as $row) {
            if (! is_array($row) || (string) ($row['kind'] ?? '') !== 'accompaniment') {
                continue;
            }
            $qty = (int) ($row['quantity'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $pieces[] = [
                'kind' => 'accompaniment',
                'product_name' => (string) ($row['product_name'] ?? ''),
                'quantity' => $qty,
                'xetux_product_id' => (int) ($row['xetux_product_id'] ?? 0) ?: null,
                'xetux_item_id' => (int) ($row['xetux_item_id'] ?? 0) ?: null,
                'sku' => (string) ($row['sku'] ?? ''),
            ];
        }

        return $pieces;
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<string, mixed>|null, 3: array<string, mixed>}
     */
    protected function splitStoredCombinaciones(mixed $stored): array
    {
        $rows = [];
        if (is_array($stored) && $stored !== []) {
            $isRow = isset($stored['textura']) || isset($stored['proteina']) || isset($stored['kind']);
            $rows = $isRow ? [$stored] : array_values($stored);
        }

        $combinaciones = [];
        $sauces = [];
        $drink = null;
        $preferences = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $kind = (string) ($row['kind'] ?? '');
            if ($kind === 'roll_preferences') {
                if (array_key_exists('rollsConSesamo', $row)) {
                    $preferences['rollsConSesamo'] = $row['rollsConSesamo'];
                }
                foreach (['rollsConQuesoCrema', 'rollsConCebollin', 'rollsConQuesoCremaCebollin'] as $preferenceKey) {
                    if (array_key_exists($preferenceKey, $row)) {
                        $preferences[$preferenceKey] = $row[$preferenceKey];
                    }
                }
                continue;
            }
            if ($kind === 'sauce') {
                $sauces[] = [
                    'product_name' => (string) ($row['proteina'] ?? $row['product_name'] ?? ''),
                    'quantity' => (int) ($row['quantity'] ?? 1),
                    'xetux_product_id' => $row['xetux_product_id'] ?? null,
                    'xetux_item_id' => $row['xetux_item_id'] ?? null,
                ];
                continue;
            }
            if ($kind === 'drink' && $drink === null) {
                $drink = [
                    'product_name' => (string) ($row['proteina'] ?? $row['product_name'] ?? ''),
                    'quantity' => 1,
                    'xetux_product_id' => $row['xetux_product_id'] ?? null,
                    'xetux_item_id' => $row['xetux_item_id'] ?? null,
                ];
                continue;
            }
            $combinaciones[] = $row;
        }

        return [$combinaciones, $sauces, $drink, $preferences];
    }

    protected function catalogNetPrice(int $productId): ?float
    {
        if ($productId <= 0) {
            return null;
        }

        try {
            return $this->catalogue->netPriceForProductId($productId);
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * El carrito trae el precio de la web (priceNet + IVA, a 2 decimales).
     * Si ese monto es el de venta, a Xetux sale priceNet, sin IVA.
     */
    protected function netPriceInsteadOfTaxed(int $productId, float $unitPrice): float
    {
        $net = $this->catalogNetPrice($productId);
        if ($net === null || $net <= 0) {
            return round($unitPrice, 2);
        }

        $sale = null;
        try {
            $sale = $this->catalogue->salePriceForProductId($productId);
        } catch (RuntimeException) {
            $sale = null;
        }

        if ($sale !== null && $sale > 0 && abs($unitPrice - $sale) <= 0.05) {
            return round($net, 8);
        }

        if ($unitPrice <= 0 || abs($unitPrice - $net) <= 0.05) {
            return round($net, 8);
        }

        return round($unitPrice, 2);
    }

    /**
     * A Xetux va el priceNet del catálogo. Ellos suman el IVA y muestran el precio del panel.
     * No usa el price_eur guardado, porque ese monto ya incluye el IVA.
     *
     * @param  array<string, mixed>  $comboLine
     */
    protected function comboPriceForXetux(array $comboLine, int $productId): float
    {
        $unitPrice = round((float) ($comboLine['unit_price'] ?? 0), 2);
        $net = $this->catalogNetPrice($productId);
        if ($net !== null && $net > 0) {
            return round($net, 8);
        }

        return $unitPrice;
    }
}
