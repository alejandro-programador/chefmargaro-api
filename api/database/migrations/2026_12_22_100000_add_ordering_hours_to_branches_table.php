<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horario de pedidos por sede: apertura, cierre, aviso previo, pausa manual y mensajes propios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (! Schema::hasColumn('branches', 'opens_at')) {
                $table->string('opens_at', 5)->nullable();
                $table->string('closes_at', 5)->nullable();
                $table->unsignedSmallInteger('warning_minutes')->default(60);
                $table->boolean('orders_paused')->default(false);
                $table->text('msg_closing_soon')->nullable();
                $table->text('msg_closed_checkout')->nullable();
                $table->text('msg_resting')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['opens_at', 'closes_at', 'warning_minutes', 'orders_paused', 'msg_closing_soon', 'msg_closed_checkout', 'msg_resting']);
        });
    }
};
