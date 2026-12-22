<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Services\XetuxOrderService;
use Illuminate\Support\Carbon;
use ReflectionMethod;
use Tests\TestCase;

class XetuxOrderIdTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_xetux_order_id_stays_inside_signed_int_range(): void
    {
        Carbon::setTestNow('2026-09-30 14:00:00');

        $id = $this->xetuxOrderId(14);

        $this->assertSame(609300014, $id);
        $this->assertLessThan(2147483648, $id);
        $this->assertGreaterThan(0, $id);
    }

    public function test_xetux_order_id_stays_in_range_on_the_latest_calendar_day(): void
    {
        Carbon::setTestNow('2039-12-31 23:59:59');

        $id = $this->xetuxOrderId(99999);

        $this->assertSame(912319999, $id);
        $this->assertLessThan(2147483648, $id);
    }

    public function test_order_keeps_tax_inclusive_total_and_sends_empty_notes(): void
    {
        config(['xetux.api_key' => null]);

        $order = new Order(['total_amount' => 7]);
        $order->order_id = 14;
        $customer = new Customer(['name' => 'Ana Perez', 'email' => 'ana@example.com']);
        $customer->customer_id = 3;

        $payload = app(XetuxOrderService::class)->buildPayload($order, $customer, [[
            'type' => 'combo',
            'combo_id' => 9,
            'name' => 'Combo Pequeñin',
            'xetux_product_id' => 46,
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [],
            'rollsConQuesoCremaCebollin' => false,
            'rollsConSesamo' => false,
        ]]);

        $sent = $payload['orders'][0];
        $this->assertEquals(7, $sent['subtotal']);
        $this->assertEquals(0, $sent['tax']);
        $this->assertEquals(7, $sent['total']);
        $this->assertSame('', $sent['notes']);
        $this->assertSame('', $sent['body'][0]['notes']);
    }

    public function test_notes_are_empty_with_checkbox_values_sent_as_strings(): void
    {
        config(['xetux.api_key' => null]);

        $order = new Order(['total_amount' => 8]);
        $order->order_id = 15;
        $customer = new Customer(['name' => 'Ana Perez', 'email' => 'ana@example.com']);
        $customer->customer_id = 3;

        $with = app(XetuxOrderService::class)->buildPayload($order, $customer, [[
            'type' => 'combo',
            'name' => 'Combo Individual',
            'xetux_product_id' => 48,
            'quantity' => 1,
            'unit_price' => 8,
            'combinaciones' => [],
            'rollsConQuesoCremaCebollin' => '1',
            'rollsConSesamo' => '1',
        ]]);
        $without = app(XetuxOrderService::class)->buildPayload($order, $customer, [[
            'type' => 'combo',
            'name' => 'Combo Individual',
            'xetux_product_id' => 48,
            'quantity' => 1,
            'unit_price' => 8,
            'combinaciones' => [],
            'rollsConQuesoCremaCebollin' => '0',
            'rollsConSesamo' => '0',
        ]]);

        $this->assertSame('', $with['orders'][0]['notes']);
        $this->assertSame('', $without['orders'][0]['notes']);
    }

    public function test_notes_are_empty_with_separate_queso_and_cebollin(): void
    {
        config(['xetux.api_key' => null]);

        $order = new Order(['total_amount' => 34]);
        $order->order_id = 16;
        $customer = new Customer(['name' => 'Ana Perez', 'email' => 'ana@example.com']);
        $customer->customer_id = 3;

        $payload = app(XetuxOrderService::class)->buildPayload($order, $customer, [[
            'type' => 'combo',
            'name' => 'Combo Full',
            'xetux_product_id' => 49,
            'quantity' => 1,
            'unit_price' => 34,
            'combinaciones' => [],
            'rollsConSesamo' => false,
            'rollsConQuesoCrema' => false,
            'rollsConCebollin' => false,
        ]]);

        $this->assertSame('', $payload['orders'][0]['notes']);
        $this->assertSame('', $payload['orders'][0]['body'][0]['notes']);
    }

    private function xetuxOrderId(int $localOrderId): int
    {
        $service = app(XetuxOrderService::class);
        $method = new ReflectionMethod($service, 'generateXetuxOrderId');
        $method->setAccessible(true);

        return $method->invoke($service, $localOrderId);
    }

    public function test_customer_comment_goes_in_the_order_header_notes_only(): void
    {
        config(['xetux.api_key' => null]);

        $order = new Order(['total_amount' => 7, 'notes' => 'Sin aderezo en la ración de camarones']);
        $order->order_id = 17;
        $customer = new Customer(['name' => 'Ana Perez', 'email' => 'ana@example.com']);
        $customer->customer_id = 3;

        $payload = app(XetuxOrderService::class)->buildPayload($order, $customer, [[
            'type' => 'combo',
            'combo_id' => 9,
            'name' => 'Combo Pequeñin',
            'xetux_product_id' => 46,
            'quantity' => 1,
            'unit_price' => 7,
            'combinaciones' => [],
            'rollsConQuesoCremaCebollin' => false,
            'rollsConSesamo' => false,
        ]], ['delivery_address' => 'Calle 1', 'reference_point' => 'Frente al parque']);

        $this->assertSame('Sin aderezo en la ración de camarones', $payload['orders'][0]['notes']);
        $this->assertSame('', $payload['orders'][0]['body'][0]['notes']);
    }
}
