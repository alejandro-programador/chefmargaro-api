<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pago en efectivo: vuelto (USD) que la sede le entrega al delivery para el cliente. Tiene que cuadrar en caja.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'change_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->decimal('change_amount', 10, 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'change_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('change_amount');
            });
        }
    }
};
