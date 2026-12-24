<?php

namespace Tests\Unit;

use App\Support\PaymentMethods;
use App\Support\PaymentStatuses;
use PHPUnit\Framework\TestCase;

class PaymentStatusesTest extends TestCase
{
    public function test_cash_and_point_of_sale_can_be_pre_approved(): void
    {
        $this->assertNull(PaymentStatuses::transitionError('pending', 'pre_approved', 'cash'));
        $this->assertNull(PaymentStatuses::transitionError('pending', 'pre_approved', 'point_of_sale'));
        $this->assertNull(PaymentStatuses::transitionError('pre_approved', 'completed', 'point_of_sale'));
    }

    public function test_other_methods_cannot_be_pre_approved(): void
    {
        foreach (['mobile_payment', 'bank_transfer', 'binance'] as $method) {
            $this->assertNotNull(PaymentStatuses::transitionError('pending', 'pre_approved', $method));
        }
        $this->assertNotNull(PaymentStatuses::transitionError('failed', 'pre_approved', 'point_of_sale'));
    }

    public function test_point_of_sale_does_not_accept_a_proof(): void
    {
        $this->assertContains('point_of_sale', PaymentMethods::all());
        $this->assertNotContains('point_of_sale', PaymentMethods::withProof());
    }
}
