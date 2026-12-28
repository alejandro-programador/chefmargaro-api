<?php

namespace Tests\Unit;

use App\Services\XetuxCatalogueService;
use App\Services\XetuxOrderService;
use Tests\TestCase;

class XetuxIncludedSelectionsTest extends TestCase
{
    public function test_merge_appends_sauces_and_drink_for_the_admin_order_view(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);

        $rows = $service->mergeIncludedSelections(
            [
                ['textura' => 'COMBINADO', 'proteina' => 'SOLO ATUN', 'complemento' => 'CON TODO'],
            ],
            [
                ['product_name' => 'SOYA', 'quantity' => 2, 'xetux_product_id' => 141],
                ['product_name' => 'ANGUILA', 'quantity' => 0, 'xetux_product_id' => 142],
            ],
            ['product_name' => 'COCA COLA 1.5 L', 'quantity' => 1, 'xetux_product_id' => 3]
        );

        $this->assertSame('COMBINADO', $rows[0]['textura']);
        $this->assertSame('Salsa', $rows[1]['textura']);
        $this->assertSame('SOYA', $rows[1]['proteina']);
        $this->assertSame('x2', $rows[1]['complemento']);
        $this->assertSame('Bebida', $rows[2]['textura']);
        $this->assertSame('COCA COLA 1.5 L', $rows[2]['proteina']);
        $this->assertCount(3, $rows);
    }

    public function test_combo_body_nests_roll_modifiers_and_sauce_products(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = ['id' => 42, 'name' => '10 ROLLS ESPECIALES', 'sku' => 'XPRO2509000004', 'combo' => false];
        $soya = ['id' => 123, 'name' => 'SOYA', 'sku' => 'XPRO2607000137', 'combo' => false];
        $anguila = ['id' => 124, 'name' => 'ANGUILA', 'sku' => 'XPRO2607000139', 'combo' => false];
        $combo = ['id' => 46, 'name' => 'COMBO PEQUENIN 10 ROLSS', 'sku' => 'XPROM2509000004', 'combo' => true];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 46,
            'name' => 'Pequeñin 10 Rolls',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [[
                'textura' => 'FRIOS',
                'proteina' => 'SOLO ATUN',
                'complemento' => 'SOLO PLATANO',
            ]],
            'included_sauces' => [
                ['product_name' => 'SOYA', 'quantity' => 1, 'xetux_product_id' => 141],
                ['product_name' => 'ANGUILA', 'quantity' => 1, 'xetux_product_id' => 142],
            ],
        ], [], [
            'productsById' => [46 => $combo, 42 => $roll, 123 => $soya, 124 => $anguila],
            'additionalsByName' => [
                'FRIOS' => ['id' => '1', 'name' => 'FRIOS', 'sku' => 'XMOD2509000001'],
                'SOLO ATUN' => ['id' => '3', 'name' => 'SOLO ATUN', 'sku' => 'XMOD2509000005'],
                'SOLO PLATANO' => ['id' => '9', 'name' => 'SOLO PLATANO', 'sku' => 'XMOD2509000009'],
            ],
            'categoryByAdditionalId' => [
                '1' => ['id' => 1, 'name' => 'TEXTURA'],
                '3' => ['id' => 2, 'name' => 'PROTEINA ROLLS ESPECIALES'],
                '9' => ['id' => 3, 'name' => 'COMPLEMENTOS'],
            ],
            'promotions' => [
                46 => [
                    'rolls' => [$roll],
                    'sauces' => [$soya, $anguila],
                    'drinks' => [],
                    'toppings' => [],
                ],
            ],
        ]);

        $this->assertTrue($line['product']['promo']);
        $this->assertSame('XPROM2509000004', $line['product']['code']);
        $this->assertSame('COMBO PEQUENIN 10 ROLSS', $line['product']['name']);
        $this->assertArrayNotHasKey('additionals', $line);
        $this->assertSame(42, $line['products'][0]['id']);
        $this->assertSame('FRIOS', $line['products'][0]['additionals'][0]['name']);
        $this->assertSame('TEXTURA', $line['products'][0]['additionals'][0]['categoryName']);
        $this->assertSame(123, $line['products'][1]['id']);
        $this->assertSame(124, $line['products'][2]['id']);
        $this->assertArrayNotHasKey('additionals', $line['products'][1]);
    }

    public function test_fuji_sauce_always_uses_id_125_with_its_own_sku(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $soya = ['id' => 123, 'name' => 'SOYA', 'sku' => 'XPRO2607000137', 'combo' => false];
        $anguila = ['id' => 124, 'name' => 'ANGUILA', 'sku' => 'XPRO2607000139', 'combo' => false];
        $fuji = ['id' => 125, 'name' => 'SOYA', 'sku' => 'XPRO2607000141', 'combo' => false];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 47,
            'name' => 'Combo Full 50 Rolls',
            'quantity' => 1,
            'unit_price' => 34,
            'combinaciones' => [],
            'included_sauces' => [
                ['product_name' => 'FUJI', 'quantity' => 1, 'xetux_product_id' => 143],
            ],
        ], [], [
            'productsById' => [
                47 => ['id' => 47, 'name' => 'COMBO FULL 50 ROLLS', 'sku' => 'XPROM2509000005', 'combo' => true],
            ],
            'additionalsByName' => [],
            'categoryByAdditionalId' => [],
            'promotions' => [
                47 => [
                    'rolls' => [],
                    'sauces' => [$soya, $anguila, $fuji],
                    'drinks' => [],
                    'toppings' => [],
                ],
            ],
        ]);

        $this->assertSame(125, $line['products'][0]['id']);
        $this->assertSame('FUJI', $line['products'][0]['product']['name']);
        $this->assertSame('XPRO2607000141', $line['products'][0]['product']['code']);
    }

    public function test_sauces_with_old_ids_use_the_catalogue_sku_and_missing_groups_do_not_fail(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 48,
            'name' => 'Pequeñin 10 Rolls',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [],
            'included_sauces' => [
                ['product_name' => 'SOYA', 'quantity' => 1, 'xetux_product_id' => 123],
                ['product_name' => 'ANGUILA', 'quantity' => 1, 'xetux_product_id' => 124],
                ['product_name' => 'FUJI', 'quantity' => 1, 'xetux_product_id' => 125],
            ],
            'included_drink' => ['product_name' => 'PEPSI 1.5L', 'quantity' => 1, 'xetux_product_id' => 8],
        ], [], [
            'productsById' => [
                48 => ['id' => 48, 'name' => 'COMBO PEQUENIN 10 ROLSS', 'sku' => 'XPROM2509000004', 'combo' => true],
                8 => ['id' => 8, 'name' => 'PEPSI 1.5L', 'sku' => 'XPROD200008', 'combo' => false],
                123 => ['id' => 123, 'name' => 'FANTA NARANJA 1L', 'sku' => 'XPBOD2605000030', 'combo' => false],
                124 => ['id' => 124, 'name' => 'CAFE EXPRESSO', 'sku' => 'XPRO2605000111', 'combo' => false],
                125 => ['id' => 125, 'name' => 'CAFE EXPRESSO', 'sku' => 'XPRO2605000113', 'combo' => false],
                144 => ['id' => 144, 'name' => 'SOYA', 'sku' => 'XPRO2607000137', 'combo' => false],
                145 => ['id' => 145, 'name' => 'ANGUILA', 'sku' => 'XPRO2607000139', 'combo' => false],
                146 => ['id' => 146, 'name' => 'SOYA', 'sku' => 'XPRO2607000141', 'combo' => false],
            ],
            'additionalsByName' => [],
            'categoryByAdditionalId' => [],
            // Sin 'sauces' ni 'drinks', como llega de Xetux cuando la promoción no los trae.
            'promotions' => [48 => ['rolls' => []]],
        ]);

        $products = collect($line['products']);
        $this->assertSame([144, 145, 125, 8], $products->pluck('id')->all());
        $this->assertSame(['SOYA', 'ANGUILA', 'FUJI', 'PEPSI 1.5L'], $products->pluck('product.name')->all());
        $this->assertSame('XPRO2607000141', $products[2]['product']['code']);
    }

    public function test_removed_ingredients_travel_in_remove(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = ['id' => 41, 'name' => '10 ROLL CAMARON - CANGREJO', 'sku' => 'XPRO2509000001', 'combo' => false];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 48,
            'name' => 'Pequeñin 10 Rolls',
            'quantity' => 1,
            'unit_price' => 6.03448276,
            'combinaciones' => [['textura' => 'FRIOS', 'roll' => $roll['name'], 'roll_product_id' => 41]],
            'rollsConSesamo' => false,
            'rollsConQuesoCrema' => false,
            'rollsConCebollin' => true,
        ], [], [
            'productsById' => [41 => $roll],
            'promotions' => [48 => ['rolls' => [$roll]]],
            'removables' => [
                ['id' => 1, 'name' => 'SIN SESAMO', 'code' => 'R1'],
                ['id' => 2, 'name' => 'SIN QUESO CREMA', 'code' => 'R2'],
                ['id' => 3, 'name' => 'SIN CEBOLLIN', 'code' => 'R3'],
            ],
        ]);

        $this->assertSame([1, 2], array_column($line['products'][0]['remove'], 'id'));
        $this->assertSame(6.03448276, $line['price']);
    }

    public function test_selected_roll_is_sent_and_protein_only_on_especiales(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $camarones = ['id' => 39, 'name' => '10 ROLL CAMARON - CANGREJO', 'sku' => 'XPRO2509000001', 'combo' => false];
        $especiales = ['id' => 42, 'name' => '10 ROLLS ESPECIALES', 'sku' => 'XPRO2509000004', 'combo' => false];
        $combo = ['id' => 45, 'name' => 'COMBITO 20 ROLLS', 'sku' => 'XPROM2509000003', 'combo' => true];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 45,
            'name' => 'Combito 20 Rolls',
            'quantity' => 1,
            'unit_price' => 11,
            'combinaciones' => [
                [
                    'textura' => 'FRIOS',
                    'roll' => '10 ROLL CAMARON - CANGREJO',
                    'roll_product_id' => 39,
                    'proteina' => '',
                    'complemento' => 'CON TODO',
                ],
                [
                    'textura' => 'COMBINADO',
                    'roll' => '10 ROLLS ESPECIALES',
                    'roll_product_id' => 42,
                    'proteina' => 'SOLO ATUN',
                    'complemento' => 'SOLO AGUACATE',
                ],
            ],
        ], [], [
            'productsById' => [45 => $combo, 39 => $camarones, 42 => $especiales],
            'additionalsByName' => [
                'FRIOS' => ['id' => '1', 'name' => 'FRIOS', 'sku' => 'XMOD2509000001'],
                'COMBINADO' => ['id' => '14', 'name' => 'COMBINADO', 'sku' => 'XMOD2509000014'],
                'SOLO ATUN' => ['id' => '3', 'name' => 'SOLO ATUN', 'sku' => 'XMOD2509000005'],
                'CON TODO' => ['id' => '8', 'name' => 'CON TODO', 'sku' => 'XMOD2509000010'],
                'SOLO AGUACATE' => ['id' => '7', 'name' => 'SOLO AGUACATE', 'sku' => 'XMOD2509000008'],
            ],
            'categoryByAdditionalId' => [
                '1' => ['id' => 1, 'name' => 'TEXTURA'],
                '14' => ['id' => 1, 'name' => 'TEXTURA'],
                '3' => ['id' => 2, 'name' => 'PROTEINA ROLLS ESPECIALES'],
                '8' => ['id' => 3, 'name' => 'COMPLEMENTOS'],
                '7' => ['id' => 3, 'name' => 'COMPLEMENTOS'],
            ],
            'promotions' => [
                45 => [
                    'rolls' => [$camarones, $especiales],
                    'sauces' => [],
                    'drinks' => [],
                    'toppings' => [],
                ],
            ],
        ]);

        $this->assertSame(39, $line['products'][0]['id']);
        $this->assertSame('10 ROLL CAMARON - CANGREJO', $line['products'][0]['product']['name']);
        $this->assertSame(
            ['FRIOS', 'CON TODO'],
            collect($line['products'][0]['additionals'])->pluck('name')->all()
        );

        $this->assertSame(42, $line['products'][1]['id']);
        $this->assertSame('10 ROLLS ESPECIALES', $line['products'][1]['product']['name']);
        $this->assertSame(
            ['COMBINADO', 'SOLO ATUN', 'SOLO AGUACATE'],
            collect($line['products'][1]['additionals'])->pluck('name')->all()
        );
        $this->assertSame('PROTEINA ROLLS ESPECIALES', $line['products'][1]['additionals'][1]['categoryName']);
        $this->assertStringContainsString('10 ROLL CAMARON - CANGREJO', $line['notes']);
        $this->assertStringContainsString('SOLO ATUN', $line['notes']);
    }

    public function test_combo_topping_choice_is_sent_as_catalog_products(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $crunch = [
            'id' => 87,
            'name' => 'TOPPING DINAMITA 60 GR',
            'description' => 'TOPPING CAMARON CRUNCH PICK UP 80 GRAMOS',
            'sku' => 'XPRO2604000089',
            'combo' => false,
            'net_price' => 0,
        ];
        $dinamita = [
            'id' => 54,
            'name' => 'TOPPING DINAMITA 59 GR',
            'description' => 'TOPPING DINAMITA 59 GR',
            'sku' => 'XPRO2509000012',
            'combo' => false,
            'net_price' => 0,
        ];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 47,
            'name' => 'Combo Full 50 Rolls',
            'quantity' => 1,
            'unit_price' => 29.31,
            'combinaciones' => [
                ['textura' => 'FRIOS', 'roll' => '10 ROLL CAMARON - CANGREJO', 'roll_product_id' => 39],
                ['textura' => 'FRIOS', 'roll' => '10 ROLL CAMARON - CANGREJO', 'roll_product_id' => 39],
                ['textura' => 'Topping', 'proteina' => '20 rolls con topping crunch y 30 con ensalada dinamita', 'complemento' => '—'],
            ],
            'rollsConSesamo' => '0',
            'rollsConQuesoCremaCebollin' => '1',
        ], [], [
            'productsById' => [
                47 => ['id' => 47, 'name' => 'COMBO FULL 50 ROLLS', 'sku' => 'XPROM', 'combo' => true],
                39 => ['id' => 39, 'name' => '10 ROLL CAMARON - CANGREJO', 'sku' => 'XPRO', 'combo' => false],
            ],
            'additionalsByName' => [
                'FRIOS' => ['id' => '1', 'name' => 'FRIOS', 'sku' => 'XMOD'],
            ],
            'categoryByAdditionalId' => [
                '1' => ['id' => 1, 'name' => 'TEXTURA'],
            ],
            'promotions' => [
                47 => [
                    'rolls' => [['id' => 39, 'name' => '10 ROLL CAMARON - CANGREJO', 'sku' => 'XPRO', 'combo' => false]],
                    'sauces' => [],
                    'drinks' => [],
                    'toppings' => [$crunch, $dinamita],
                ],
            ],
        ]);

        $products = collect($line['products']);
        $this->assertSame(2, $products->where('id', 87)->first()['quantity']);
        $this->assertSame(3, $products->where('id', 54)->first()['quantity']);
        $this->assertStringContainsString('Sin sésamo.', $products->first()['notes']);
        $this->assertStringContainsString('Con cebollín y queso crema.', $line['notes']);
    }

    public function test_family_combo_sends_its_sides_so_xetux_does_not_flag_it_incomplete(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $coleslaw = ['id' => 119, 'name' => 'COLESLAW FAMILIAR 250 G', 'sku' => 'XPRO1', 'combo' => false];
        $papas = ['id' => 120, 'name' => 'RACION PAPAS FRITAS 300 GR', 'sku' => 'XPRO2', 'combo' => false];
        $coca = ['id' => 3, 'name' => 'COCA COLA 1.5 L', 'sku' => 'XPRO3', 'combo' => false];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 150,
            'name' => 'Combo Familiar',
            'quantity' => 2,
            'unit_price' => 18.97,
            'combinaciones' => [],
            'included_drink' => ['product_name' => 'COCA COLA 1.5 L', 'quantity' => 1, 'xetux_product_id' => 3],
        ], [], [
            'productsById' => [
                150 => ['id' => 150, 'name' => 'COMBO FAMILIAR', 'sku' => 'XPROM1', 'combo' => true],
            ],
            'additionalsByName' => [],
            'categoryByAdditionalId' => [],
            'promotions' => [150 => ['sides' => [$coleslaw, $papas], 'drinks' => [$coca]]],
        ]);

        $ids = collect($line['products'])->pluck('id')->all();
        $this->assertContains(119, $ids);
        $this->assertContains(120, $ids);
        $this->assertContains(3, $ids);
        $this->assertSame(2, collect($line['products'])->firstWhere('id', 119)['quantity']);
    }

    public function test_combo_roll_toppings_are_sent_as_sauce_level_products(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $crunchFirst = [
            'id' => 104,
            'name' => 'TOPPING DINAMITA 60 GR',
            'sku' => 'XPRO2604000089',
            'combo' => false,
            'net_price' => 0,
        ];
        $crunchDuplicate = [
            'id' => 999,
            'name' => 'TOPPING CRUNCH DUPLICADO',
            'sku' => 'XPRO2604000089',
            'combo' => false,
            'net_price' => 0,
        ];
        $ensaladaFirst = [
            'id' => 60,
            'name' => 'TOPPING DINAMITA 59 GR',
            'sku' => 'XPRO2509000012',
            'combo' => false,
            'net_price' => 0,
        ];
        $ensaladaDuplicate = [
            'id' => 998,
            'name' => 'TOPPING DINAMITA DUPLICADO',
            'sku' => 'XPRO2509000012',
            'combo' => false,
            'net_price' => 0,
        ];
        $soya = ['id' => 144, 'name' => 'SOYA', 'sku' => 'XPRO2607000137', 'combo' => false];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 87,
            'name' => 'Combo Pareja 20 Rolls',
            'quantity' => 1,
            'unit_price' => 12.07,
            'combinaciones' => [
                [
                    'textura' => 'TEMPURIZADOS',
                    'roll' => '10 ROLL POLLO CRISPY Y DINAMITA',
                    'roll_product_id' => 42,
                    'complemento' => 'SOLO PLATANO',
                    'topping_crunch' => true,
                    'topping_ensalada' => false,
                ],
                [
                    'textura' => 'FRIOS',
                    'roll' => '10 ROLL POLLO CRISPY Y DINAMITA',
                    'roll_product_id' => 42,
                    'complemento' => 'SOLO PLATANO',
                    'topping_crunch' => false,
                    'topping_ensalada' => true,
                ],
            ],
            'included_sauces' => [
                ['product_name' => 'SOYA', 'quantity' => 1, 'xetux_product_id' => 144],
            ],
        ], [], [
            'productsById' => [
                87 => ['id' => 87, 'name' => 'COMBO PAREJA 20 ROLLS', 'sku' => 'XPROM2603000011', 'combo' => true],
                42 => ['id' => 42, 'name' => '10 ROLL POLLO CRISPY Y DINAMITA', 'sku' => 'XPRO2509000002', 'combo' => false],
                104 => $crunchFirst,
                999 => $crunchDuplicate,
                60 => $ensaladaFirst,
                998 => $ensaladaDuplicate,
                144 => $soya,
            ],
            'additionalsByName' => [
                'TEMPURIZADOS' => ['id' => '2', 'name' => 'TEMPURIZADOS', 'sku' => 'XMOD2509000002'],
                'FRIOS' => ['id' => '1', 'name' => 'FRIOS', 'sku' => 'XMOD2509000001'],
                'SOLO PLATANO' => ['id' => '9', 'name' => 'SOLO PLATANO', 'sku' => 'XMOD2509000009'],
            ],
            'categoryByAdditionalId' => [
                '1' => ['id' => 1, 'name' => 'TEXTURA'],
                '2' => ['id' => 1, 'name' => 'TEXTURA'],
                '9' => ['id' => 3, 'name' => 'COMPLEMENTOS'],
            ],
            'promotions' => [
                87 => [
                    'rolls' => [['id' => 42, 'name' => '10 ROLL POLLO CRISPY Y DINAMITA', 'sku' => 'XPRO2509000002', 'combo' => false]],
                    'sauces' => [$soya],
                    'drinks' => [],
                    'toppings' => [],
                ],
            ],
        ]);

        $products = collect($line['products']);
        $crunch = $products->firstWhere('id', 104);
        $ensalada = $products->firstWhere('id', 60);
        $sauce = $products->firstWhere('id', 144);

        $this->assertNotNull($crunch);
        $this->assertSame('XPRO2604000089', $crunch['product']['code']);
        $this->assertSame(1, $crunch['quantity']);
        $this->assertSame(0.0, $crunch['price']);
        $this->assertFalse($crunch['product']['promo']);
        $this->assertNull($products->firstWhere('id', 999));

        $this->assertNotNull($ensalada);
        $this->assertSame('TOPPING DINAMITA 59 GR', $ensalada['product']['name']);
        $this->assertSame('XPRO2509000012', $ensalada['product']['code']);
        $this->assertSame(1, $ensalada['quantity']);
        $this->assertSame(0.0, $ensalada['price']);
        $this->assertNull($products->firstWhere('id', 998));

        $this->assertNotNull($sauce);
        $this->assertArrayNotHasKey('additionals', $crunch);
        $this->assertSame(['TEMPURIZADOS', 'SOLO PLATANO'], collect($products->first()['additionals'])->pluck('name')->all());
    }

    public function test_delivery_amounts_without_their_own_product_are_added_up_from_the_catalogue(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $catalogue = [['id' => 71, 'name' => 'DELIVERY 1', 'sku' => 'VIEJO', 'priceNet' => 0]];
        foreach (range(1, 7) as $value) {
            $catalogue[] = ['id' => 33 + $value, 'name' => 'DELIVERY '.$value, 'sku' => 'D'.$value, 'priceNet' => $value / 1.16];
        }
        $lines = fn (float $cost, array $products) => array_map(
            fn (array $line) => [$line['quantity'], $line['product']['name'], $line['id']],
            $service->deliveryBodyLines($cost, $products)
        );

        $this->assertSame([[1, 'DELIVERY 1', 34]], $lines(1, $catalogue));
        $this->assertSame([[1, 'DELIVERY 7', 40]], $lines(7, $catalogue));
        $this->assertSame([[1, 'DELIVERY 7', 40], [1, 'DELIVERY 1', 34]], $lines(8, $catalogue));
        $this->assertSame([[1, 'DELIVERY 7', 40], [1, 'DELIVERY 3', 36]], $lines(10, $catalogue));
        $this->assertSame([[2, 'DELIVERY 7', 40], [1, 'DELIVERY 6', 39]], $lines(20, $catalogue));
        foreach (range(1, 60) as $cost) {
            $total = array_sum(array_map(fn (array $line) => $line['quantity'] * $line['price'] * 1.16, $service->deliveryBodyLines($cost, $catalogue)));
            $this->assertEqualsWithDelta($cost, $total, 0.01);
        }

        // El día que creen el producto exacto se usa ese.
        $catalogue[] = ['id' => 200, 'name' => 'DELIVERY 10', 'sku' => 'D10', 'priceNet' => 8.62068966];
        $this->assertSame([[1, 'DELIVERY 10', 200]], $lines(10, $catalogue));

        foreach ([[7.5, $catalogue], [10, []], [10, [['id' => 40, 'name' => 'DELIVERY 7', 'priceNet' => 6.03]]]] as [$cost, $products]) {
            try {
                $service->deliveryBodyLines($cost, $products);
                $this->fail('Tenía que avisar que no se puede cobrar.');
            } catch (\RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
}
