<?php

namespace Tests\Feature;

use App\Models\Extra;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\XetuxCatalogueService;
use App\Services\XetuxOrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class DrinkFamilyExtraTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'xetux.api_key' => 'test-key',
            'xetux.catalogue_url' => 'https://xetux.test/catalog',
        ]);

        Schema::dropIfExists('extras');
        Schema::create('extras', function (Blueprint $table) {
            $table->increments('extra_id');
            $table->string('title')->nullable();
            $table->decimal('price_eur', 10, 2)->default(0);
            $table->unsignedInteger('xetux_product_id')->nullable();
            $table->unsignedInteger('xetux_item_id')->nullable();
            $table->unsignedSmallInteger('xetux_family_id')->nullable();
            $table->json('hidden_xetux_product_ids')->nullable();
            $table->timestamps();
        });

        Http::fake([
            'xetux.test/*' => Http::response($this->catalogue()),
        ]);
    }

    public function test_admin_price_stays_when_a_flavor_is_cheaper(): void
    {
        $extra = Extra::create([
            'title' => 'Té',
            'price_eur' => 2,
            'xetux_family_id' => 4,
        ]);

        app(XetuxCatalogueService::class)->applyDisplayedPrices(collect([$extra]));
        $extra->refresh();

        $this->assertSame('2.00', (string) $extra->price_eur);
        $this->assertNotEmpty($extra->flavorOptions);
    }

    public function test_family_flavors_use_catalog_name_and_list_every_product(): void
    {
        $flavors = collect(app(XetuxCatalogueService::class)->flavorsForFamily(2));

        $this->assertSame(
            [1, 2, 65, 66, 90, 91],
            $flavors->pluck('product_id')->sort()->values()->all()
        );
        $expected = [
            1 => 'AGUA NEVADA 600 ML',
            2 => 'AGUA MINALBA 600ML',
            65 => 'AGUA GASIFICADA PARCHITA 355ML',
            66 => 'AGUA GASIFICADA PARCHITA 1.5L',
            90 => 'AGUA GASIFICADA MANZANA 355ML',
            91 => 'AGUA GASIFICADA MANZANA 1.5L',
        ];
        foreach ($expected as $productId => $name) {
            $this->assertSame($name, $flavors->firstWhere('product_id', $productId)['name']);
        }
        $this->assertSame(1.0, $flavors->firstWhere('product_id', 65)['price']);
        $this->assertSame(2.0, $flavors->firstWhere('product_id', 66)['price']);
        $this->assertSame(2.0, $flavors->firstWhere('product_id', 91)['price']);
        $this->assertFalse($flavors->contains(
            fn ($flavor) => str_contains($flavor['name'], 'XPROD') || str_contains($flavor['name'], 'XPBOD')
        ));
        $this->assertSame([], app(XetuxCatalogueService::class)->flavorsForFamily(99));
    }

    public function test_one_liter_sodas_follow_the_current_catalog_family(): void
    {
        $fromStoredFamily = collect(app(XetuxCatalogueService::class)->flavorsForFamily(31));
        $fromCatalogFamily = collect(app(XetuxCatalogueService::class)->flavorsForFamily(2033));

        $this->assertSame(
            $fromCatalogFamily->pluck('product_id')->sort()->values()->all(),
            $fromStoredFamily->pluck('product_id')->sort()->values()->all()
        );
        $this->assertSame(
            [93, 94, 95],
            $fromStoredFamily->pluck('product_id')->sort()->values()->all()
        );
        $this->assertSame('COCA-COLA 1L', $fromStoredFamily->firstWhere('product_id', 93)['name']);
        $this->assertSame('PEPSI 1L', $fromStoredFamily->firstWhere('product_id', 94)['name']);
        $this->assertSame(1.5, $fromStoredFamily->firstWhere('product_id', 94)['price']);

        $oneAndHalf = collect(app(XetuxCatalogueService::class)->flavorsForFamily(30));
        $this->assertSame([3], $oneAndHalf->pluck('product_id')->all());
        $this->assertSame('COCA COLA 1.5 L', $oneAndHalf->first()['name']);
    }

    public function test_checkout_line_keeps_selected_flavor_for_xetux(): void
    {
        $extra = Extra::create([
            'title' => 'Agua',
            'price_eur' => 0.86,
            'xetux_family_id' => 2,
        ]);

        $service = app(XetuxOrderService::class);
        $lines = $service->resolveCartLines([[
            'type' => 'extra',
            'extra_id' => $extra->extra_id,
            'name' => 'Agua',
            'quantity' => 2,
            'unit_price' => 0.86,
            'xetux_product_id' => 2,
        ]]);

        $this->assertSame(2, $lines[0]['xetux_product_id']);
        $this->assertSame(2, $lines[0]['xetux_item_id']);
        $this->assertSame('Agua — AGUA MINALBA 600ML', $lines[0]['name']);
        $this->assertSame('flavor', $lines[0]['flavor']['kind']);
        $this->assertSame(2, $lines[0]['flavor']['xetux_product_id']);

        $context = (new ReflectionMethod(XetuxOrderService::class, 'promotionContext'))->invoke($service);
        $body = (new ReflectionMethod(XetuxOrderService::class, 'buildBodyLines'))
            ->invoke($service, $lines, $context);

        $this->assertSame(2, $body[0]['product']['id']);
        $this->assertSame('AGUA MINALBA 600ML', $body[0]['product']['name']);
        $this->assertEqualsWithDelta(0.86206897, $body[0]['price'], 0.00000001);
    }

    public function test_hidden_family_product_stays_out_of_the_web_list_and_checkout(): void
    {
        $extra = Extra::create([
            'title' => 'Agua',
            'price_eur' => 1,
            'xetux_family_id' => 2,
            'hidden_xetux_product_ids' => [2],
        ]);

        app(XetuxCatalogueService::class)->applyDisplayedPrices(collect([$extra]));

        $visible = collect($extra->flavorOptions)->pluck('product_id')->all();
        $catalog = collect($extra->familyProductOptions);
        $this->assertNotContains(2, $visible);
        $this->assertContains(1, $visible);
        $this->assertTrue($catalog->contains(
            fn ($flavor) => (int) $flavor['product_id'] === 2 && $flavor['hidden'] === true
        ));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ya no está disponible');

        app(XetuxOrderService::class)->resolveCartLines([[
            'type' => 'extra',
            'extra_id' => $extra->extra_id,
            'name' => 'Agua',
            'quantity' => 1,
            'unit_price' => 1,
            'xetux_product_id' => 2,
        ]]);
    }

    public function test_flavor_from_another_family_is_rejected(): void
    {
        $extra = Extra::create([
            'title' => 'Agua',
            'price_eur' => 0.86,
            'xetux_family_id' => 2,
        ]);

        $this->expectException(RuntimeException::class);

        app(XetuxOrderService::class)->resolveCartLines([[
            'type' => 'extra',
            'extra_id' => $extra->extra_id,
            'name' => 'Agua',
            'quantity' => 1,
            'unit_price' => 1.72,
            'xetux_product_id' => 14,
        ]]);
    }

    public function test_payment_accept_payload_uses_flavor_stored_on_the_order(): void
    {
        $extra = Extra::create([
            'title' => 'Agua',
            'price_eur' => 0.86,
            'xetux_family_id' => 2,
        ]);

        $item = new OrderItem([
            'extra_id' => $extra->extra_id,
            'quantity' => 1,
            'combinaciones' => [[
                'kind' => 'flavor',
                'product_name' => 'AGUA MINALBA 600ML',
                'xetux_product_id' => 2,
                'xetux_item_id' => 2,
                'unit_price' => 0.86,
            ]],
        ]);
        $item->setRelation('extra', $extra);

        $order = new Order;
        $order->setRelation('orderItems', collect([$item]));

        $service = app(XetuxOrderService::class);
        $stored = (new ReflectionMethod(XetuxOrderService::class, 'cartLinesFromOrderItems'))
            ->invoke($service, $order);
        $lines = $service->resolveCartLines($stored);
        $context = (new ReflectionMethod(XetuxOrderService::class, 'promotionContext'))->invoke($service);
        $body = (new ReflectionMethod(XetuxOrderService::class, 'buildBodyLines'))
            ->invoke($service, $lines, $context);

        $this->assertSame(2, $body[0]['id']);
        $this->assertSame('AGUA MINALBA 600ML', $body[0]['product']['name']);
        $this->assertSame('XPROD200002', $body[0]['product']['code']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function catalogue(): array
    {
        return [
            'success' => true,
            'data' => [
                'families' => [
                    ['id' => '2', 'name' => 'Aguas', 'familyTree' => 'Bebidas/Aguas'],
                    ['id' => '4', 'name' => 'Te', 'familyTree' => 'Bebidas/Te'],
                ],
                'products' => [
                    [
                        'id' => '1',
                        'name' => 'AGUA NEVADA 600 ML',
                        'description' => 'AGUA NEVADA 600 ML',
                        'sku' => 'XPROD200001',
                        'familyId' => '2',
                        'priceNet' => '0.86206897',
                    ],
                    [
                        'id' => '65',
                        'name' => 'AGUA GASIFICADA PARCHITA 355ML',
                        'description' => 'AGUA NEVADA 600 ML',
                        'sku' => 'XPBOD2603000006',
                        'familyId' => '2',
                        'priceNet' => '0.86206897',
                    ],
                    [
                        'id' => '2',
                        'name' => 'AGUA MINALBA 600ML',
                        'description' => 'AGUA MINALBA 600ML',
                        'sku' => 'XPROD200002',
                        'familyId' => '2',
                        'priceNet' => '0.86206897',
                    ],
                    [
                        'id' => '66',
                        'name' => 'AGUA GASIFICADA PARCHITA 1.5L',
                        'description' => 'AGUA NEVADA 600 ML',
                        'sku' => 'XPBOD2603000008',
                        'familyId' => '2',
                        'priceNet' => '1.72413793',
                    ],
                    [
                        'id' => '90',
                        'name' => 'AGUA GASIFICADA MANZANA 355ML',
                        'description' => 'AGUA NEVADA 600 ML',
                        'sku' => 'XPBOD2604000012',
                        'familyId' => '2',
                        'priceNet' => '0.86206897',
                    ],
                    [
                        'id' => '91',
                        'name' => 'AGUA GASIFICADA MANZANA 1.5L',
                        'description' => 'AGUA NEVADA 600 ML',
                        'sku' => 'XPBOD2604000014',
                        'familyId' => '2',
                        'priceNet' => '1.72413793',
                    ],
                    [
                        'id' => '14',
                        'name' => 'LIPTON DURAZNO 500ML',
                        'description' => 'LIPTON DURAZNO 500ML',
                        'sku' => 'XPROD200014',
                        'familyId' => '4',
                        'priceNet' => '1.72413793',
                    ],
                    [
                        'id' => '3',
                        'name' => 'COCA COLA 1.5 L',
                        'description' => 'COCA COLA 1.5 L',
                        'sku' => 'XPROD200003',
                        'familyId' => '30',
                        'priceNet' => '1.72413793',
                    ],
                    [
                        'id' => '93',
                        'name' => 'COCA-COLA 1L',
                        'description' => 'COCA COLA 1.5 L',
                        'sku' => 'XPBOD2604000016',
                        'familyId' => '30',
                        'priceNet' => '1.29310345',
                    ],
                    [
                        'id' => '94',
                        'name' => 'PEPSI 1L',
                        'description' => 'COCA COLA 1.5 L',
                        'sku' => 'XPBOD2604000018',
                        'familyId' => '2033',
                        'priceNet' => '1.29310345',
                    ],
                    [
                        'id' => '95',
                        'name' => 'CHINOTTO 1L',
                        'description' => 'COCA COLA 1.5 L',
                        'sku' => 'XPBOD2604000020',
                        'familyId' => '2033',
                        'priceNet' => '1.29310345',
                    ],
                ],
            ],
        ];
    }
}
