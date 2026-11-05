<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class XetuxProductMappingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('xetux_product_mappings');
        Schema::create('xetux_product_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('logical_key', 120);
            $table->string('xetux_product_name', 160);
            $table->string('label', 160)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function test_index_returns_saved_mappings(): void
    {
        $this->postJson('/api/v1/xetux-product-mappings', [
            'type' => 'sauce',
            'logical_key' => 'SOYA',
            'xetux_product_name' => 'SOYA',
            'label' => 'Soya',
            'sort_order' => 1,
        ])->assertCreated();

        $response = $this->getJson('/api/v1/xetux-product-mappings?per_page=200');

        $response->assertOk();
        $response->assertJsonPath('data.0.logical_key', 'SOYA');
        $response->assertJsonPath('data.0.xetux_product_name', 'SOYA');
        $response->assertJsonPath('data.0.type', 'sauce');
    }
}
