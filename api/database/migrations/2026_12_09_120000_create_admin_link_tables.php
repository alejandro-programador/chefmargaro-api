<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tablas que el panel admin y la web ya usan:
     * - extra_extra: extras que se ofrecen dentro de otro extra.
     * - extra_hidden_products: productos de una familia de bebida que no se muestran en la web.
     * - contact_messages: formulario Contáctanos de la web.
     * - xetux_product_mappings: pantalla Configuración Xetux del admin.
     *
     * Estructura igual a la de producción (extra_extra, contact_messages y
     * xetux_product_mappings ya existían allí). Sin claves foráneas en las nuevas porque
     * el tipo de extras.extra_id no es el mismo en todas las bases; la limpieza al borrar
     * un extra la hace ExtraController.
     * El mismo SQL está en database/sql/2026_12_09_admin_link_tables.sql para correrlo a mano.
     */
    public function up(): void
    {
        if (! Schema::hasTable('extra_extra')) {
            Schema::create('extra_extra', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_extra_id');
                $table->unsignedBigInteger('child_extra_id');
                $table->integer('sort_order')->default(0);

                $table->primary(['parent_extra_id', 'child_extra_id']);
                $table->index('child_extra_id');
            });
        }

        if (! Schema::hasTable('extra_hidden_products')) {
            Schema::create('extra_hidden_products', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedBigInteger('extra_id');
                $table->unsignedInteger('xetux_product_id');
                $table->timestamps();

                $table->unique(['extra_id', 'xetux_product_id']);
            });
        }

        if (! Schema::hasTable('contact_messages')) {
            Schema::create('contact_messages', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 100);
                $table->string('email', 150);
                $table->text('message');
                $table->timestamps();

                $table->index('created_at');
            });
        }

        if (! Schema::hasTable('xetux_product_mappings')) {
            Schema::create('xetux_product_mappings', function (Blueprint $table) {
                $table->increments('id');
                $table->string('type', 30);
                $table->string('logical_key', 100);
                $table->string('xetux_product_name', 150);
                $table->string('label', 100)->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['type', 'logical_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xetux_product_mappings');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('extra_hidden_products');
        Schema::dropIfExists('extra_extra');
    }
};
