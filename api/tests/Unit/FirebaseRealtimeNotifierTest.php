<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Payment;
use App\Services\FirebaseRealtimeNotifier;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseRealtimeNotifierTest extends TestCase
{
    public function test_posts_payment_event_to_firebase_rtdb(): void
    {
        config([
            'services.firebase.enabled' => true,
            'services.firebase.database_url' => 'https://chef-margaro-e-c-default-rtdb.firebaseio.com',
            'services.firebase.auth_token' => '',
        ]);

        Http::fake([
            'https://chef-margaro-e-c-default-rtdb.firebaseio.com/*' => Http::response(['name' => '-testKey'], 200),
        ]);

        $payment = new Payment([
            'order_id' => 99,
            'payment_status' => 'pending',
        ]);
        $payment->payment_id = 1234;

        FirebaseRealtimeNotifier::notifyNewPayment($payment);

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://chef-margaro-e-c-default-rtdb.firebaseio.com/payments.json') {
                return false;
            }
            $data = $request->data();

            return (int) ($data['payment_id'] ?? 0) === 1234
                && (int) ($data['order_id'] ?? 0) === 99
                && isset($data['created_at']);
        });
    }

    public function test_posts_order_event_to_the_orders_node(): void
    {
        config([
            'services.firebase.enabled' => true,
            'services.firebase.database_url' => 'https://chef-margaro-e-c-default-rtdb.firebaseio.com',
            'services.firebase.auth_token' => '',
        ]);
        Http::fake(['*' => Http::response(['name' => '-k'], 200)]);

        $order = new Order();
        $order->order_id = 471;
        FirebaseRealtimeNotifier::notifyOrderChanged($order);

        Http::assertSent(fn ($request) => $request->url() === 'https://chef-margaro-e-c-default-rtdb.firebaseio.com/orders.json'
            && (int) ($request->data()['order_id'] ?? 0) === 471);
    }

    public function test_skips_when_disabled(): void
    {
        config(['services.firebase.enabled' => false]);
        Http::fake();

        $payment = new Payment(['order_id' => 1]);
        $payment->payment_id = 1;
        FirebaseRealtimeNotifier::notifyNewPayment($payment);

        Http::assertNothingSent();
    }
}
