<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Payment;
use App\Services\RayoflowNotifier;
use App\Support\PaymentStatusLink;
use Tests\TestCase;

class RayoflowOrderSyncTest extends TestCase
{
    public function test_maps_link_uses_the_map_point_and_falls_back_to_the_address(): void
    {
        $this->assertSame(
            'https://www.google.com/maps/search/?api=1&query=10.2%2C-68.1',
            RayoflowNotifier::mapsUrl('delivery', '10.2000000', '-68.1000000', 'Calle 1')
        );
        $this->assertSame(
            'https://www.google.com/maps/search/?api=1&query=Calle%201%2C%20Valencia',
            RayoflowNotifier::mapsUrl('Delivery', null, null, 'Calle 1, Valencia')
        );
        $this->assertNull(RayoflowNotifier::mapsUrl('pickup', 10.2, -68.1, 'Calle 1'));
        $this->assertNull(RayoflowNotifier::mapsUrl('delivery', null, null, '  '));
    }

    public function test_payment_state_is_the_latest_payment_or_the_order(): void
    {
        $order = new Order(['payment_status' => 'pending']);

        $this->assertSame('failed', RayoflowNotifier::paymentState($order, new Payment(['payment_status' => 'failed'])));
        $this->assertSame('pending', RayoflowNotifier::paymentState($order, null));
    }

    public function test_admin_link_opens_the_order_in_the_panel(): void
    {
        config(['services.rayoflow.admin_url' => 'https://theadmin.chefmargaro.com/']);
        $order = new Order();
        $order->order_id = 446;

        $this->assertSame('https://theadmin.chefmargaro.com/orders?pedido=446', RayoflowNotifier::adminOrderUrl($order));
    }

    public function test_payment_link_is_only_built_when_the_payment_has_a_token(): void
    {
        config([
            'app.public_url' => 'https://theweb.chefmargaro.com',
            'app.api_url' => 'https://webapi.chefmargaro.com/api/v1',
            'app.payment_status_page_path' => '/payment-status.html',
        ]);

        $this->assertNull(PaymentStatusLink::existing(new Payment(), 7));
        $this->assertNull(PaymentStatusLink::existing(null, 7));
        $this->assertSame(
            'https://theweb.chefmargaro.com/payment-status.html?token=abc&api_base=https%3A%2F%2Fwebapi.chefmargaro.com%2Fapi%2Fv1&amount=7',
            PaymentStatusLink::existing(new Payment(['status_view_token' => 'abc']), 7)
        );
    }
}
