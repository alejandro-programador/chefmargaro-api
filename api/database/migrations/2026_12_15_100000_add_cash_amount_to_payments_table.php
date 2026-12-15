<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pago en efectivo: monto que el cliente dice que entrega ("40$", "1.500 Bs."), para el vuelto del delivery.
 * No reemplaza el total del pedido. El checkout también crea la columna si falta, porque el deploy no corre migraciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'cash_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('cash_amount', 40)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'cash_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('cash_amount');
            });
        }
    }
};
