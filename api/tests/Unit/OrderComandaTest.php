<?php

namespace Tests\Unit;

use App\Models\Combo;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\OrderComanda;
use Tests\TestCase;

class OrderComandaTest extends TestCase
{
    public function test_comanda_lists_rolls_sauces_drink_preferences_and_the_customer_comment(): void
    {
        $combo = new Combo(['name' => 'Combo Panas 40 Rolls']);
        $item = new OrderItem(['quantity' => 1, 'combinaciones' => [
            ['textura' => 'COMBINADO', 'roll' => '10 ROLL CAMARON', 'complemento' => 'CON TODO'],
            ['kind' => 'sauce', 'proteina' => 'SOYA', 'quantity' => 2],
            ['kind' => 'drink', 'proteina' => 'COCA COLA 1.5 L'],
            ['kind' => 'roll_preferences', 'rollsConSesamo' => '1', 'rollsConQuesoCrema' => '0', 'rollsConCebollin' => '1'],
        ]]);
        $item->setRelation('combo', $combo);
        $order = new Order(['notes' => 'Sin aderezo']);
        $order->setRelation('orderItems', collect([$item]));

        $text = OrderComanda::text($order);

        $this->assertStringContainsString('1 x Combo Panas 40 Rolls', $text);
        $this->assertStringContainsString('1. COMBINADO, 10 ROLL CAMARON, CON TODO', $text);
        $this->assertStringContainsString('Salsa: SOYA x2', $text);
        $this->assertStringContainsString('Bebida: COCA COLA 1.5 L', $text);
        $this->assertStringContainsString('Sésamo: Sí', $text);
        $this->assertStringContainsString('Queso crema: No', $text);
        $this->assertStringContainsString('Cebollín: Sí', $text);
        $this->assertStringContainsString('Comentario del cliente: Sin aderezo', $text);
    }
}
