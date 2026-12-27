<?php

namespace App\Support\Delivery;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tablas del módulo. El despliegue no corre migraciones: se crean la primera vez que se usan. */
final class DeliveryTables
{
    private static bool $ready = false;

    public static function ensure(): void
    {
        if (self::$ready) {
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

        self::$ready = true;
    }
}
