<?php

namespace Tests\Unit;

use App\Services\XetuxCatalogueService;
use App\Services\XetuxOrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class WhatsappSnapshotCartLineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('combos');
        Schema::dropIfExists('extras');

        Schema::create('combos', function (Blueprint $table) {
            $table->increments('combo_id');
            $table->string('name')->nullable();
            $table->decimal('price_eur', 8, 2)->nullable();
            $table->unsignedInteger('xetux_product_id')->nullable();
            $table->unsignedInteger('xetux_item_id')->nullable();
            $table->timestamps();
        });

        Schema::create('extras', function (Blueprint $table) {
            $table->increments('extra_id');
            $table->string('title')->nullable();
            $table->decimal('price_eur', 8, 2)->nullable();
            $table->unsignedInteger('xetux_product_id')->nullable();
            $table->unsignedInteger('xetux_item_id')->nullable();
            $table->timestamps();
        });
    }

    public function test_whatsapp_snapshot_with_xetux_id_builds_product_line_when_combo_missing(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $method = new ReflectionMethod(XetuxOrderService::class, 'cartLineFromWhatsappSnapshot');
        $method->setAccessible(true);

        $line = $method->invoke($service, [
            'kind' => 'whatsapp_item',
            'product_name' => 'COMBO PEQUENIN 10 ROLSS',
            'xetux_product_id' => 48,
            'xetux_item_id' => 48,
            'unit_price' => 7,
            'combinaciones' => [
                ['textura' => 'FRIOS', 'proteina' => 'SOLO ATUN', 'roll' => '10 ROLL CAMARON', 'complemento' => 'CON TODO'],
            ],
            'included_sauces' => [
                ['product_name' => 'SOYA', 'quantity' => 1],
                ['product_name' => 'FUJI', 'quantity' => 1, 'xetux_product_id' => 125],
            ],
            'bebida' => 'AGUA',
        ], 1);

        $this->assertSame('product', $line['type']);
        $this->assertSame(48, (int) $line['xetux_product_id']);
        $this->assertSame('COMBO PEQUENIN 10 ROLSS', $line['name']);
        $this->assertCount(2, $line['included_sauces']);
        $this->assertSame('AGUA', $line['included_drink']['product_name']);
    }

    public function test_whatsapp_snapshot_relinks_to_local_combo(): void
    {
        \App\Models\Combo::query()->create([
            'name' => 'COMBO PEQUENIN 10 ROLSS',
            'price_eur' => 7,
            'xetux_product_id' => 48,
            'xetux_item_id' => 48,
        ]);

        $service = new XetuxOrderService(new XetuxCatalogueService);
        $method = new ReflectionMethod(XetuxOrderService::class, 'cartLineFromWhatsappSnapshot');
        $method->setAccessible(true);

        $line = $method->invoke($service, [
            'kind' => 'whatsapp_item',
            'product_name' => 'COMBO PEQUENIN 10 ROLSS',
            'xetux_product_id' => 48,
            'unit_price' => 7,
            'combinaciones' => [
                ['textura' => 'FRIOS', 'proteina' => 'SOLO ATUN', 'complemento' => 'CON TODO'],
            ],
            'included_sauces' => [
                ['product_name' => 'SOYA', 'quantity' => 1],
            ],
        ], 1);

        $this->assertSame('combo', $line['type']);
        $this->assertSame(48, (int) $line['xetux_product_id']);
        $this->assertNotEmpty($line['combo_id']);
        $this->assertCount(1, $line['included_sauces']);
    }

    public function test_whatsapp_snapshot_without_xetux_id_is_skipped(): void
    {
        $service = new XetuxOrderService(new XetuxCatalogueService);
        $method = new ReflectionMethod(XetuxOrderService::class, 'cartLineFromWhatsappSnapshot');
        $method->setAccessible(true);

        $line = $method->invoke($service, [
            'kind' => 'whatsapp_item',
            'product_name' => 'Producto sin id',
            'unit_price' => 1,
        ], 1);

        $this->assertSame([], $line);
    }
}
