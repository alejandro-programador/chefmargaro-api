<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dirección y punto del mapa de un pedido delivery (enlace de Google Maps en RayoFlow).
 * El checkout también crea estas columnas si faltan, porque el deploy no corre migraciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'delivery_address')) {
                $table->string('delivery_address', 500)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_reference')) {
                $table->string('delivery_reference', 500)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_latitude')) {
                $table->decimal('delivery_latitude', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_longitude')) {
                $table->decimal('delivery_longitude', 10, 7)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            foreach (['delivery_address', 'delivery_reference', 'delivery_latitude', 'delivery_longitude'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
