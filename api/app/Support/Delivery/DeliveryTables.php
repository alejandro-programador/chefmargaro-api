<?php

namespace App\Support\Delivery;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tablas del módulo. El despliegue no corre migraciones: se crean la primera vez que se usan. */
final class DeliveryTables
{
    private static bool $ready = false;

    /** Solo para pruebas: cada una estrena su base de datos. */
    public static function forget(): void
    {
        self::$ready = false;
    }

    public static function ensure(): void
    {
        // La última tabla en crearse dice si están todas: una sola consulta en cada petición.
        if (self::$ready || Schema::hasTable('delivery_requests')) {
            self::$ready = true;

            return;
        }

        if (! Schema::hasTable('panel_tokens')) {
            Schema::create('panel_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->char('token_hash', 64)->unique();
                $table->dateTime('expires_at');
                $table->dateTime('created_at');
            });
        }
        if (! Schema::hasTable('delivery_configs')) {
            Schema::create('delivery_configs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('branch_id');
                // 0 es el borrador; de 1 en adelante, las versiones publicadas.
                $table->unsignedInteger('version');
                $table->unsignedInteger('revision')->default(1);
                $table->longText('config');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name', 150)->nullable();
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
                $table->unique(['branch_id', 'version']);
            });
        }
        if (! Schema::hasTable('delivery_permissions')) {
            Schema::create('delivery_permissions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('branch_id');
                $table->text('actions');
                $table->dateTime('updated_at');
                $table->unique(['user_id', 'branch_id']);
            });
        }
        if (! Schema::hasTable('delivery_logs')) {
            Schema::create('delivery_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('branch_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name', 150)->nullable();
                $table->string('action', 40);
                $table->longText('detail')->nullable();
                $table->dateTime('created_at');
                $table->index(['branch_id', 'id']);
            });
        }

        if (! Schema::hasTable('delivery_requests')) {
            Schema::create('delivery_requests', function (Blueprint $table) {
                $table->id();
                // El comprador consulta con el token; el número VL-001 es solo para hablar de la solicitud.
                $table->char('token', 48)->unique();
                $table->string('cart_key', 64)->index();
                $table->unsignedBigInteger('branch_id');
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->decimal('distance_km', 6, 2);
                $table->string('reason', 40);
                $table->string('reference', 500)->nullable();
                $table->string('customer_name', 150)->nullable();
                $table->string('customer_phone', 50)->nullable();
                $table->decimal('subtotal', 10, 2)->nullable();
                $table->string('status', 20);
                $table->boolean('referred')->default(false);
                $table->decimal('price', 8, 2)->nullable();
                $table->unsignedBigInteger('assigned_to')->nullable();
                $table->string('assigned_name', 150)->nullable();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->dateTime('taken_at')->nullable();
                $table->dateTime('offered_at')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->dateTime('closed_at')->nullable();
                $table->dateTime('created_at');
                $table->index(['branch_id', 'status']);
            });
        }

        self::$ready = true;
    }
}
