<?php

namespace Tests\Feature;

use App\Models\Extra;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\XetuxOrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class WasabiGingerExtraTest extends TestCase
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
            $table->timestamps();
        });

        Http::fake([
            'xetux.test/*' => Http::response($this->catalogue()),
        ]);
    }

    public function test_one_of_each_is_nested_under_the_paid_extra(): void
    {
        $extra = $this->extra();
        $service = app(XetuxOrderService::class);
        $lines = $service->resolveCartLines([[
            'type' => 'extra',
            'extra_id' => $extra->extra_id,
            'name' => 'Wasabi y Jengibre',
            'quantity' => 1,
            'unit_price' => 1,
            'accompaniments' => [
                ['product_name' => 'Wasabi', 'quantity' => 1, 'xetux_product_id' => 133],
                ['product_name' => 'Jengibre', 'quantity' => 1, 'xetux_product_id' => 134],
            ],
        ]]);

        $this->assertSame(88, $lines[0]['xetux_product_id']);
        $this->assertSame('Wasabi y Jengibre', $lines[0]['name']);
        $this->assertSame('WASABI', $lines[0]['accompaniments'][0]['product_name']);
        $this->assertSame(1, $lines[0]['accompaniments'][0]['quantity']);

        $body = $this->body($service, $lines);
        $this->assertCount(2, $body);
        $this->assertSame(133, $body[0]['id']);
        $this->assertSame(1, $body[0]['quantity']);
        $this->assertSame('XPRO2610000173', $body[0]['product']['code']);
        $this->assertSame('WASABI', $body[0]['product']['name']);
        $this->assertSame(134, $body[1]['id']);
        $this->assertSame('XPRO2610000175', $body[1]['product']['code']);
        $this->assertSame('JENGIBRE', $body[1]['product']['name']);
        $charged = round(
            ((float) $body[0]['price'] * (int) $body[0]['quantity'])
            + ((float) $body[1]['price'] * (int) $body[1]['quantity']),
            2
        );
        $this->assertEqualsWithDelta((float) $lines[0]['unit_price'], $charged, 0.02);
        $this->assertNotSame(88, $body[0]['id']);
    }

    public function test_two_wasabi_packs_multiply_the_pieces(): void
    {
        $extra = $this->extra();
        $service = app(XetuxOrderService::class);
        $lines = $service->resolveCartLines([[
            'type' => 'extra',
            'extra_id' => $extra->extra_id,
            'quantity' => 2,
            'unit_price' => 1,
            'accompaniments' => [
                ['quantity' => 2, 'xetux_product_id' => 133],
                ['quantity' => 0, 'xetux_product_id' => 134],
            ],
        ]]);

        $body = $this->body($service, $lines);
        $this->assertCount(1, $body);
        $this->assertSame(133, $body[0]['id']);
        $this->assertSame(4, $body[0]['quantity']);
        $this->assertSame('XPRO2610000173', $body[0]['product']['code']);
        $this->assertSame('WASABI x4', $body[0]['notes']);
    }

    public function test_payment_accept_uses_the_combination_stored_on_the_order(): void
    {
        $extra = $this->extra();
        $item = new OrderItem([
            'extra_id' => $extra->extra_id,
            'quantity' => 1,
            'combinaciones' => [[
                'kind' => 'accompaniment',
                'product_name' => 'JENGIBRE',
                'quantity' => 2,
                'xetux_product_id' => 134,
                'xetux_item_id' => 134,
                'sku' => 'XPRO2610000175',
            ]],
        ]);
        $item->setRelation('extra', $extra);
        $order = new Order;
        $order->setRelation('orderItems', collect([$item]));

        $service = app(XetuxOrderService::class);
        $stored = (new ReflectionMethod(XetuxOrderService::class, 'cartLinesFromOrderItems'))
            ->invoke($service, $order);
        $body = $this->body($service, $service->resolveCartLines($stored));

        $this->assertSame(134, $body[0]['id']);
        $this->assertSame(2, $body[0]['quantity']);
        $this->assertSame('JENGIBRE', $body[0]['product']['name']);
        $this->assertSame('XPRO2610000175', $body[0]['product']['code']);
    }

    public function test_a_combination_that_is_not_two_pieces_is_rejected(): void
    {
        $extra = $this->extra();
        $this->expectException(RuntimeException::class);

        app(XetuxOrderService::class)->resolveCartLines([[
            'type' => 'extra',
            'extra_id' => $extra->extra_id,
            'quantity' => 1,
            'unit_price' => 1,
            'accompaniments' => [
                ['quantity' => 1, 'xetux_product_id' => 133],
            ],
        ]]);
    }

    protected function extra(): Extra
    {
        return Extra::create([
            'title' => 'Wasabi y Jengibre',
            'price_eur' => 1,
            'xetux_product_id' => 88,
            'xetux_item_id' => 88,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function body(XetuxOrderService $service, array $lines): array
    {
        $context = (new ReflectionMethod(XetuxOrderService::class, 'promotionContext'))->invoke($service);

        return (new ReflectionMethod(XetuxOrderService::class, 'buildBodyLines'))
            ->invoke($service, $lines, $context);
    }

    /**
     * @return array<string, mixed>
     */
    protected function catalogue(): array
    {
        return [
            'success' => true,
            'data' => [
                'products' => [
                    [
                        'id' => '88',
                        'name' => 'WASABI Y GENGIBRE',
                        'description' => 'WASABI Y GENGIBRE',
                        'sku' => 'XPROD200088',
                        'priceNet' => '0.86206897',
                        'combo' => false,
                    ],
                    [
                        'id' => '133',
                        'name' => 'WASABI',
                        'description' => 'WASABI',
                        'sku' => 'XPRO2610000173',
                        'familyId' => '1033',
                        'priceNet' => '0.0',
                        'combo' => false,
                        'comboOnly' => true,
                    ],
                    [
                        'id' => '134',
                        'name' => 'JENGIBRE',
                        'description' => 'JENGIBRE',
                        'sku' => 'XPRO2610000175',
                        'familyId' => '1033',
                        'priceNet' => '0.0',
                        'combo' => false,
                        'comboOnly' => true,
                    ],
                ],
            ],
        ];
    }
}
