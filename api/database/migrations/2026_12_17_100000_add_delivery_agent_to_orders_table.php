<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repartidor asignado (lo elige el verificador en RayoFlow). La ruta de asignación también crea
 * estas columnas si faltan, porque el deploy no corre migraciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'delivery_agent_uid')) {
                $table->string('delivery_agent_uid', 191)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_agent_name')) {
                $table->string('delivery_agent_name', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            foreach (['delivery_agent_uid', 'delivery_agent_name'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
