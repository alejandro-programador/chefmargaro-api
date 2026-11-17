<?php

namespace Tests\Unit;

use App\Services\XetuxCatalogueService;
use App\Services\XetuxOrderService;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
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

    public function test_fuji_sauce_uses_combo_promotion_id_125(): void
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

    public function test_special_roll_protein_is_sent_even_when_the_mapping_points_at_the_roll_product(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        (new \ReflectionProperty(XetuxOrderService::class, 'catalogNameMap'))->setValue($service, [
            'VEGETARIANO' => '10 ROLLS ESPECIALES',
            'SOLO ATUN' => '10 ROLLS ESPECIALES',
        ]);
        $roll = ['id' => 42, 'name' => '10 ROLLS ESPECIALES', 'sku' => 'XPRO2509000004', 'combo' => false];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 46,
            'name' => 'Pequeñin 10 Rolls',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [[
                'textura' => 'FRIOS',
                'roll' => '10 ROLLS ESPECIALES',
                'roll_product_id' => 42,
                'proteina' => 'VEGETARIANO',
                'complemento' => 'SOLO PLATANO',
            ]],
        ], [], [
            'productsById' => [
                46 => ['id' => 46, 'name' => 'COMBO PEQUENIN 10 ROLSS', 'sku' => 'XPROM2509000004', 'combo' => true],
                42 => $roll,
            ],
            'additionalsByName' => [
                'FRIOS' => ['id' => '1', 'name' => 'FRIOS', 'sku' => 'XMOD2509000001'],
                'VEGETARIANO' => ['id' => '12', 'name' => 'VEGETARIANO', 'sku' => 'XMOD2509000012'],
                'SOLO PLATANO' => ['id' => '9', 'name' => 'SOLO PLATANO', 'sku' => 'XMOD2509000009'],
            ],
            'categoryByAdditionalId' => [
                '1' => ['id' => 1, 'name' => 'TEXTURA'],
                '12' => ['id' => 2, 'name' => 'PROTEINA ROLLS ESPECIALES'],
                '9' => ['id' => 3, 'name' => 'COMPLEMENTOS'],
            ],
            'promotions' => [
                46 => [
                    'rolls' => [$roll],
                    'sauces' => [],
                    'drinks' => [],
                    'toppings' => [],
                ],
            ],
        ]);

        $this->assertSame(
            ['FRIOS', 'VEGETARIANO', 'SOLO PLATANO'],
            collect($line['products'][0]['additionals'])->pluck('name')->all()
        );
        $this->assertSame(12, $line['products'][0]['additionals'][1]['id']);
        $this->assertSame('PROTEINA ROLLS ESPECIALES', $line['products'][0]['additionals'][1]['categoryName']);
    }

    public function test_vegetarian_special_roll_sends_aguacate_y_platano_instead_of_combinado(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = ['id' => 42, 'name' => '10 ROLLS ESPECIALES', 'sku' => 'XPRO2509000004', 'combo' => false];
        $context = [
            'productsById' => [
                46 => ['id' => 46, 'name' => 'COMBO PEQUENIN 10 ROLSS', 'sku' => 'XPROM2509000004', 'combo' => true],
                42 => $roll,
            ],
            'additionalsByName' => [
                'FRIOS' => ['id' => '1', 'name' => 'FRIOS', 'sku' => 'XMOD2509000001'],
                'VEGETARIANO' => ['id' => '12', 'name' => 'VEGETARIANO', 'sku' => 'XMOD2509000012'],
                'COMBINADO' => ['id' => '14', 'name' => 'COMBINADO', 'sku' => 'XMOD2509000014'],
                'AGUACATE Y PLATANO' => ['id' => '2031', 'name' => 'AGUACATE Y PLATANO', 'sku' => 'XMOD2611000039'],
            ],
            'categoryByAdditionalId' => [
                '1' => ['id' => 1, 'name' => 'TEXTURA'],
                '12' => ['id' => 2, 'name' => 'PROTEINA ROLLS ESPECIALES'],
                '14' => ['id' => 1, 'name' => 'TEXTURA'],
                '2031' => ['id' => 3, 'name' => 'COMPLEMENTOS'],
            ],
            'promotions' => [
                46 => [
                    'rolls' => [$roll],
                    'sauces' => [],
                    'drinks' => [],
                    'toppings' => [],
                ],
            ],
        ];

        foreach (['AGUACATE Y PLATANO', 'COMBINADO'] as $complemento) {
            $line = $service->mapComboBodyLine([
                'xetux_product_id' => 46,
                'name' => 'Pequeñin 10 Rolls',
                'quantity' => 1,
                'unit_price' => 7,
                'combinaciones' => [[
                    'textura' => 'FRIOS',
                    'roll' => '10 ROLLS ESPECIALES',
                    'roll_product_id' => 42,
                    'proteina' => 'VEGETARIANO',
                    'complemento' => $complemento,
                ]],
            ], [], $context);

            $additionals = collect($line['products'][0]['additionals']);
            $this->assertSame(['FRIOS', 'VEGETARIANO', 'AGUACATE Y PLATANO'], $additionals->pluck('name')->all());
            $aguacate = $additionals->firstWhere('name', 'AGUACATE Y PLATANO');
            $this->assertSame(2031, $aguacate['id']);
            $this->assertSame('XMOD2611000039', $aguacate['code']);
            $this->assertNull($additionals->firstWhere('id', 14));
        }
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
        $this->assertSame('TOPPING CAMARON CRUNCH PICK UP 80 GRAMOS', $products->where('id', 87)->first()['product']['name']);
        $this->assertSame(3, $products->where('id', 54)->first()['quantity']);
        $this->assertStringContainsString('Sin sésamo.', $products->first()['notes']);
        $this->assertStringContainsString('Sin sésamo.', $products->where('id', 87)->first()['notes']);
        $this->assertStringContainsString('Con queso crema.', $line['notes']);
        $this->assertStringContainsString('Con cebollín.', $line['notes']);
    }

    public function test_per_combination_topping_flags_replace_the_old_radio_labels(): void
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
                ['textura' => 'FRIOS', 'roll' => '10 ROLL CAMARON - CANGREJO', 'roll_product_id' => 39, 'topping_crunch' => true, 'topping_ensalada' => false],
                ['textura' => 'TEMPURIZADOS', 'roll' => '10 ROLL CAMARON - CANGREJO', 'roll_product_id' => 39, 'topping_crunch' => true, 'topping_ensalada' => true],
                ['textura' => 'FRIOS', 'roll' => '10 ROLL CAMARON - CANGREJO', 'roll_product_id' => 39, 'topping_crunch' => false, 'topping_ensalada' => true],
            ],
        ], [], [
            'productsById' => [
                47 => ['id' => 47, 'name' => 'COMBO FULL 50 ROLLS', 'sku' => 'XPROM', 'combo' => true],
                39 => ['id' => 39, 'name' => '10 ROLL CAMARON - CANGREJO', 'sku' => 'XPRO', 'combo' => false],
            ],
            'additionalsByName' => [
                'FRIOS' => ['id' => '1', 'name' => 'FRIOS', 'sku' => 'XMOD'],
                'TEMPURIZADOS' => ['id' => '2', 'name' => 'TEMPURIZADOS', 'sku' => 'XMOD2'],
            ],
            'categoryByAdditionalId' => [
                '1' => ['id' => 1, 'name' => 'TEXTURA'],
                '2' => ['id' => 1, 'name' => 'TEXTURA'],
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
        $this->assertSame(2, $products->where('id', 54)->first()['quantity']);
        $this->assertStringContainsString('topping crunch', $line['notes']);
        $this->assertStringContainsString('topping ensalada', $line['notes']);
    }

    public function test_sesame_remove_is_only_attached_to_cold_rolls(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = [
            'id' => 42,
            'name' => '10 ROLLS ESPECIALES',
            'sku' => 'XPRO2509000004',
            'combo' => false,
        ];
        $context = $this->removableContext($roll, null, []);
        $context['removables'] = [
            ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
            ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
        ];
        $context['additionalsByName']['TEMPURIZADOS'] = ['id' => '2', 'name' => 'TEMPURIZADOS', 'sku' => 'XMOD2'];
        $context['categoryByAdditionalId']['2'] = ['id' => 1, 'name' => 'TEXTURA'];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 46,
            'name' => 'Combo',
            'quantity' => 1,
            'unit_price' => 10,
            'combinaciones' => [
                ['textura' => 'TEMPURIZADOS', 'roll' => '10 ROLLS ESPECIALES', 'roll_product_id' => 42, 'proteina' => 'SOLO ATUN', 'complemento' => 'SOLO PLATANO'],
                ['textura' => 'FRIOS', 'roll' => '10 ROLLS ESPECIALES', 'roll_product_id' => 42, 'proteina' => 'SOLO ATUN', 'complemento' => 'SOLO PLATANO'],
            ],
            'rollsConSesamo' => false,
            'rollsConQuesoCrema' => false,
            'rollsConCebollin' => true,
        ], [], $context);

        $tempura = $line['products'][0];
        $frios = $line['products'][1];
        $this->assertSame([
            ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
        ], $tempura['remove']);
        $this->assertStringNotContainsString('sésamo', $tempura['notes']);
        $this->assertSame([
            ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
            ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
        ], $frios['remove']);
        $this->assertStringContainsString('Sin sésamo.', $frios['notes']);
    }

    public function test_shrimp_ration_stays_free_because_the_mix_combo_already_includes_it(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $ration = [
            'id' => 52,
            'name' => 'RACION 250GR CAMARONES',
            'description' => 'RACION 250GR CAMARONES',
            'sku' => 'XPRO2509000008',
            'combo' => false,
            'net_price' => 0,
        ];
        $priced = [
            'id' => 24,
            'name' => 'RACION DE CAMARON 300GR',
            'description' => 'RACION DE CAMARON 300GR',
            'sku' => 'XPROD200034',
            'combo' => false,
            'net_price' => 6.03,
        ];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 51,
            'name' => 'Combo Mix 40 Rolls',
            'quantity' => 1,
            'unit_price' => 24.14,
            'combinaciones' => [],
        ], [], [
            'productsById' => [51 => ['id' => 51, 'name' => 'COMBO MIX', 'sku' => 'XPROM', 'combo' => true], 24 => $priced, 52 => $ration],
            'additionalsByName' => [],
            'categoryByAdditionalId' => [],
            'promotions' => [
                51 => [
                    'rolls' => [],
                    'sauces' => [],
                    'drinks' => [],
                    'toppings' => [$ration],
                ],
            ],
        ]);

        $sent = collect($line['products'])->firstWhere('id', 52);
        $this->assertNotNull($sent);
        $this->assertEquals(0, $sent['price']);
        $this->assertSame('XPRO2509000008', $sent['product']['code']);
        $this->assertSame('RACION 250GR CAMARONES', $sent['product']['name']);
    }

    public function test_guarniciones_and_recargado_rations_are_included_at_price_zero(): void
    {
        config([
            'xetux.api_key' => 'test-key',
            'xetux.catalogue_url' => 'https://xetux.test/catalog',
        ]);
        Http::fake([
            'xetux.test/*' => Http::response([
                'success' => true,
                'data' => [
                    'products' => [
                        ['id' => '127', 'name' => 'COMBO FAMILIAR', 'sku' => 'XPROM-FAM', 'priceNet' => '18.97', 'combo' => true],
                        ['id' => '130', 'name' => 'COMBO RECARGADO', 'sku' => 'XPROM-REC', 'priceNet' => '30', 'combo' => true],
                        ['id' => '100', 'name' => 'COLESLAW FAMILIAR 250 G', 'description' => 'COLESLAW FAMILIAR 250 G', 'sku' => 'XPRO2605000105', 'priceNet' => '0', 'combo' => false],
                        ['id' => '101', 'name' => 'RACION PAPAS FRITAS 300 GR', 'description' => 'PAPAS FRITAS FAMILIAR', 'sku' => 'XPRO2605000107', 'priceNet' => '0', 'combo' => false],
                        ['id' => '131', 'name' => 'CAMARONES RECARGADO 300G', 'description' => 'CAMARONES RECARGADO 300G', 'sku' => 'XPRO2610000163', 'priceNet' => '0', 'combo' => false],
                        ['id' => '132', 'name' => 'ENSALADA DINAMITA R 300G', 'description' => 'ENSALADA DINAMITA R 300G', 'sku' => 'XPRO2610000165', 'priceNet' => '0', 'combo' => false],
                    ],
                    'familyPromotions' => [
                        ['parentProductId' => '127', 'familyPromotionId' => '18', 'name' => 'GUARNICIONES'],
                        ['parentProductId' => '130', 'familyPromotionId' => '33', 'name' => 'RACIONES.'],
                    ],
                    'productPromotions' => [
                        ['parentProductId' => '127', 'familyPromotionId' => '18', 'productId' => '100'],
                        ['parentProductId' => '127', 'familyPromotionId' => '18', 'productId' => '101'],
                        ['parentProductId' => '130', 'familyPromotionId' => '33', 'productId' => '131'],
                        ['parentProductId' => '130', 'familyPromotionId' => '33', 'productId' => '132'],
                    ],
                ],
            ]),
        ]);

        $service = new XetuxOrderService(new XetuxCatalogueService);
        $context = (new ReflectionMethod(XetuxOrderService::class, 'promotionContext'))->invoke($service);

        $familiar = $service->mapComboBodyLine([
            'xetux_product_id' => 127,
            'name' => 'Combo Familiar',
            'quantity' => 1,
            'unit_price' => 22,
            'combinaciones' => [],
        ], [], $context);
        $familiarCodes = collect($familiar['products'])->map(fn ($line) => $line['product']['code'])->all();
        $this->assertEqualsCanonicalizing(['XPRO2605000105', 'XPRO2605000107'], $familiarCodes);
        foreach ($familiar['products'] as $productLine) {
            $this->assertEquals(0, $productLine['price']);
        }

        $recargado = $service->mapComboBodyLine([
            'xetux_product_id' => 130,
            'name' => 'Combo Recargado',
            'quantity' => 1,
            'unit_price' => 35,
            'combinaciones' => [],
        ], [], $context);
        $recargadoCodes = collect($recargado['products'])->map(fn ($line) => $line['product']['code'])->all();
        $this->assertEqualsCanonicalizing(['XPRO2610000163', 'XPRO2610000165'], $recargadoCodes);
        foreach ($recargado['products'] as $productLine) {
            $this->assertEquals(0, $productLine['price']);
        }
    }

    public function test_roll_without_sesamo_or_cream_cheese_sends_remove_under_additionals(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = [
            'id' => 42,
            'name' => '10 ROLLS ESPECIALES',
            'sku' => 'XPRO2509000004',
            'combo' => false,
        ];
        $sauce = [
            'id' => 123,
            'name' => 'SOYA',
            'sku' => 'XPRO2607000137',
            'combo' => false,
        ];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 46,
            'name' => 'COMBO PEQUENIN 10 ROLSS',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [[
                'textura' => 'FRIOS',
                'roll' => '10 ROLLS ESPECIALES',
                'roll_product_id' => 42,
                'proteina' => 'SOLO ATUN',
                'complemento' => 'SOLO PLATANO',
            ]],
            'included_sauces' => [[
                'product_name' => 'SOYA',
                'quantity' => 1,
                'xetux_product_id' => 123,
            ]],
            'rollsConSesamo' => '0',
            'rollsConQuesoCremaCebollin' => '0',
        ], [], $this->removableContext($roll, $sauce, [
            42 => [
                ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
                ['id' => 134, 'name' => 'QUESO CREMA', 'code' => 'XMAT2512000081'],
                ['id' => 135, 'name' => 'CEBOLLIN', 'code' => 'XMAT2512000082'],
                ['id' => 136, 'name' => 'WASABI', 'code' => 'XMAT2512000083'],
            ],
        ]));

        $rollLine = $line['products'][0];
        $this->assertSame(['FRIOS', 'SOLO ATUN', 'SOLO PLATANO'], collect($rollLine['additionals'])->pluck('name')->all());
        $this->assertSame([
            ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
            ['id' => 134, 'name' => 'QUESO CREMA', 'code' => 'XMAT2512000081'],
            ['id' => 135, 'name' => 'CEBOLLIN', 'code' => 'XMAT2512000082'],
        ], $rollLine['remove']);
        $this->assertArrayNotHasKey('remove', $line['products'][1]);
    }

    public function test_roll_without_only_cream_cheese_or_only_chives_sends_that_removable(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = [
            'id' => 42,
            'name' => '10 ROLLS ESPECIALES',
            'sku' => 'XPRO2509000004',
            'combo' => false,
        ];
        $context = $this->removableContext($roll, null, [
            42 => [
                ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
                ['id' => 218, 'name' => 'CEBOLLIN (CORTADO)', 'code' => 'XMAT2602000214'],
                ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
            ],
        ]);
        $base = [
            'xetux_product_id' => 46,
            'name' => 'COMBO PEQUENIN 10 ROLSS',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [[
                'textura' => 'FRIOS',
                'roll' => '10 ROLLS ESPECIALES',
                'roll_product_id' => 42,
            ]],
            'rollsConSesamo' => true,
        ];

        $withoutCream = $service->mapComboBodyLine(array_merge($base, [
            'rollsConQuesoCrema' => false,
            'rollsConCebollin' => true,
        ]), [], $context);
        $withoutChives = $service->mapComboBodyLine(array_merge($base, [
            'rollsConQuesoCrema' => true,
            'rollsConCebollin' => false,
        ]), [], $context);

        $this->assertSame([
            ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
        ], $withoutCream['products'][0]['remove']);
        $this->assertSame([
            ['id' => 218, 'name' => 'CEBOLLIN (CORTADO)', 'code' => 'XMAT2602000214'],
        ], $withoutChives['products'][0]['remove']);
    }

    public function test_sesamo_remove_comes_from_the_catalog_list_even_if_it_is_not_linked_to_the_roll(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = [
            'id' => 42,
            'name' => '10 ROLLS ESPECIALES',
            'sku' => 'XPRO2509000004',
            'combo' => false,
        ];
        $context = $this->removableContext($roll, null, [
            42 => [
                ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
                ['id' => 218, 'name' => 'CEBOLLIN (CORTADO)', 'code' => 'XMAT2602000214'],
            ],
            24 => [
                ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
            ],
        ]);
        $context['removables'] = [
            ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
            ['id' => 203, 'name' => 'ADEREZO E', 'code' => 'XSUB2512000032'],
            ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
            ['id' => 218, 'name' => 'CEBOLLIN (CORTADO)', 'code' => 'XMAT2602000214'],
        ];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 46,
            'name' => 'COMBO PEQUENIN 10 ROLSS',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [[
                'textura' => 'FRIOS',
                'roll' => '10 ROLLS ESPECIALES',
                'roll_product_id' => 42,
                'proteina' => 'SOLO ATUN',
                'complemento' => 'SOLO PLATANO',
            ]],
            'rollsConSesamo' => false,
            'rollsConQuesoCrema' => false,
            'rollsConCebollin' => true,
        ], [], $context);

        $this->assertSame([
            ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
            ['id' => 94, 'name' => 'QUESO CREMA', 'code' => 'XMAT2511000014'],
        ], $line['products'][0]['remove']);
        $this->assertSame(
            ['additionals', 'remove'],
            array_values(array_filter(
                array_keys($line['products'][0]),
                fn ($key) => in_array($key, ['additionals', 'remove'], true)
            ))
        );
    }

    public function test_roll_with_sesamo_and_cream_cheese_omits_remove(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = [
            'id' => 42,
            'name' => '10 ROLLS ESPECIALES',
            'sku' => 'XPRO2509000004',
            'combo' => false,
        ];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 46,
            'name' => 'COMBO PEQUENIN 10 ROLSS',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [[
                'textura' => 'FRIOS',
                'roll' => '10 ROLLS ESPECIALES',
                'roll_product_id' => 42,
                'proteina' => 'SOLO ATUN',
                'complemento' => 'SOLO PLATANO',
            ]],
            'rollsConSesamo' => true,
            'rollsConQuesoCremaCebollin' => true,
        ], [], $this->removableContext($roll, null, [
            42 => [
                ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
                ['id' => 134, 'name' => 'QUESO CREMA', 'code' => 'XMAT2512000081'],
                ['id' => 135, 'name' => 'CEBOLLIN', 'code' => 'XMAT2512000082'],
            ],
        ]));

        $this->assertArrayNotHasKey('remove', $line['products'][0]);
    }

    public function test_remove_uses_combo_removables_when_the_roll_has_none(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $roll = [
            'id' => 42,
            'name' => '10 ROLLS ESPECIALES',
            'sku' => 'XPRO2509000004',
            'combo' => false,
        ];

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 46,
            'name' => 'COMBO PEQUENIN 10 ROLSS',
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [[
                'textura' => 'FRIOS',
                'roll' => '10 ROLLS ESPECIALES',
                'roll_product_id' => 42,
            ]],
            'rollsConSesamo' => false,
            'rollsConQuesoCremaCebollin' => true,
        ], [], $this->removableContext($roll, null, [
            46 => [
                ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
                ['id' => 135, 'name' => 'CEBOLLIN', 'code' => 'XMAT2512000082'],
            ],
        ]));

        $this->assertSame([
            ['id' => 133, 'name' => 'SESAMO', 'code' => 'XMAT2512000080'],
        ], $line['products'][0]['remove']);
    }

    public function test_chef_recommendation_sends_one_mixtos_line_with_piece_quantity(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $mixtos = ['id' => 61, 'name' => 'MIXTOS', 'sku' => 'XPRO2509000024', 'combo' => false];
        $rows = [];
        for ($i = 0; $i < 5; $i++) {
            $rows[] = [
                'textura' => 'COMBINADO',
                'roll' => 'MIXTOS',
                'complemento' => 'CON TODO',
            ];
        }

        $line = $service->mapComboBodyLine([
            'xetux_product_id' => 47,
            'name' => 'Combo Full 50 Rolls',
            'quantity' => 1,
            'unit_price' => 34,
            'combinaciones' => $rows,
        ], [], [
            'productsById' => [
                47 => ['id' => 47, 'name' => 'COMBO FULL 50 ROLLS', 'sku' => 'XPROM2509000005', 'combo' => true],
                61 => $mixtos,
            ],
            'additionalsByName' => [
                'COMBINADO' => ['id' => '14', 'name' => 'COMBINADO', 'sku' => 'XMOD14'],
                'CON TODO' => ['id' => '8', 'name' => 'CON TODO', 'sku' => 'XMOD8'],
            ],
            'categoryByAdditionalId' => [
                '14' => ['id' => 1, 'name' => 'TEXTURA'],
                '8' => ['id' => 3, 'name' => 'COMPLEMENTOS'],
            ],
            'promotions' => [
                47 => ['rolls' => [$mixtos], 'sauces' => [], 'drinks' => [], 'toppings' => []],
            ],
        ]);

        $mixtosLines = collect($line['products'])->where('product.code', 'XPRO2509000024')->values();
        $this->assertCount(1, $mixtosLines);
        $this->assertSame(5, $mixtosLines[0]['quantity']);
        $this->assertSame(['COMBINADO', 'CON TODO'], collect($mixtosLines[0]['additionals'])->pluck('name')->all());
    }

    public function test_combo_mix_and_panas_use_pos_item_ids(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);

        $mix = $service->mapComboBodyLine([
            'xetux_product_id' => 51,
            'name' => 'Combo Mix 40 Rolls',
            'quantity' => 1,
            'unit_price' => 28,
            'combinaciones' => [],
        ], [], [
            'productsById' => [
                51 => ['id' => 51, 'name' => 'COMBO MIX 40 ROLLS', 'sku' => 'XPROM2509000008', 'combo' => true],
            ],
            'additionalsByName' => [],
            'categoryByAdditionalId' => [],
            'promotions' => [51 => ['rolls' => [], 'sauces' => [], 'drinks' => [], 'toppings' => []]],
        ]);
        $panas = $service->mapComboBodyLine([
            'xetux_product_id' => 44,
            'name' => 'Combo Panas 40 Rolls',
            'quantity' => 1,
            'unit_price' => 22,
            'combinaciones' => [],
        ], [], [
            'productsById' => [
                44 => ['id' => 44, 'name' => 'COMBO PANAS 4O ROLLS', 'sku' => 'XPROM2509000002', 'combo' => true],
            ],
            'additionalsByName' => [],
            'categoryByAdditionalId' => [],
            'promotions' => [44 => ['rolls' => [], 'sauces' => [], 'drinks' => [], 'toppings' => []]],
        ]);

        $this->assertSame(76, $mix['id']);
        $this->assertSame('XPROM2509000008', $mix['product']['code']);
        $this->assertSame('COMBO MIX 40 ROLLS', $mix['product']['name']);
        $this->assertSame(67, $panas['id']);
        $this->assertSame('XPROM2509000002', $panas['product']['code']);
        $this->assertSame('COMBO PANAS 4O ROLLS', $panas['product']['name']);
    }

    /**
     * @param  array<string, mixed>  $roll
     * @param  array<string, mixed>|null  $sauce
     * @param  array<int, array<int, array<string, mixed>>>  $removablesByProductId
     * @return array<string, mixed>
     */
    private function removableContext(array $roll, ?array $sauce, array $removablesByProductId): array
    {
        $products = [
            46 => ['id' => 46, 'name' => 'COMBO PEQUENIN 10 ROLSS', 'sku' => 'XPROM2509000004', 'combo' => true],
            42 => $roll,
        ];
        if ($sauce !== null) {
            $products[(int) $sauce['id']] = $sauce;
        }

        return [
            'productsById' => $products,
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
                    'sauces' => $sauce ? [$sauce] : [],
                    'drinks' => [],
                    'toppings' => [],
                ],
            ],
            'removablesByProductId' => $removablesByProductId,
        ];
    }

    public function test_round_delivery_fee_uses_the_matching_catalog_product(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $products = [
            ['id' => '63', 'name' => 'DELIVERY 1', 'description' => 'DELIVERY 1', 'sku' => 'XPRO2509000027', 'priceNet' => '0.0'],
            ['id' => '32', 'name' => 'DELIVERY 1', 'description' => 'DELIVERY 1', 'sku' => 'XPROD200042', 'priceNet' => '0.86206897'],
            ['id' => '34', 'name' => 'DELIVERY 3', 'description' => 'DELIVERY 3', 'sku' => 'XPROD200044', 'priceNet' => '2.5862069'],
            ['id' => '136', 'name' => 'DELIVERY 8', 'description' => 'DELIVERY 1', 'sku' => 'XPRO2611000153', 'priceNet' => '6.89655172'],
            ['id' => '143', 'name' => 'DELIVERY 15', 'description' => 'DELIVERY 1', 'sku' => 'XPRO2611000171', 'priceNet' => '12.93103448'],
        ];

        $three = $service->deliveryBodyLine(3, $products);
        $this->assertSame(34, $three['id']);
        $this->assertSame('DELIVERY 3', $three['product']['name']);
        $this->assertSame('XPROD200044', $three['product']['code']);

        $one = $service->deliveryBodyLine(1, $products);
        $this->assertSame(32, $one['id']);
        $this->assertSame('XPROD200042', $one['product']['code']);

        $eight = $service->deliveryBodyLine(8, $products);
        $this->assertSame(136, $eight['id']);
        $this->assertSame('DELIVERY 8', $eight['product']['name']);

        $fifteen = $service->deliveryBodyLine(15.0, $products);
        $this->assertSame(143, $fifteen['id']);
        $this->assertSame('DELIVERY 15', $fifteen['product']['name']);

        $this->assertNull($service->deliveryBodyLine(0, $products));
        $this->assertNull($service->deliveryBodyLine(16, $products));
        $this->assertNull($service->deliveryDollarAmount(3.4));
    }
}
