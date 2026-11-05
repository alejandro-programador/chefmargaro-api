<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xetux_product_mappings')) {
            return;
        }

        Schema::create('xetux_product_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('logical_key', 120);
            $table->string('xetux_product_name', 160);
            $table->string('label', 160)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['type', 'logical_key']);
        });

        $now = now();
        $rows = [];
        $push = function (string $type, string $key, string $xetuxName, int $order, ?string $label = null) use (&$rows, $now) {
            $rows[] = [
                'type' => $type,
                'logical_key' => $key,
                'xetux_product_name' => $xetuxName,
                'label' => $label ?? $key,
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        };

        foreach (['SOYA', 'ANGUILA', 'FUJI'] as $index => $name) {
            $push('sauce', $name, $name, $index + 1);
        }

        $proteins = [
            'SOLO ATUN',
            'SOLO POLLO',
            'VEGETARIANO',
            'SOLO CAMARON',
            'SOLO CANGREJO',
            'SOLO ATUN CANGREJO',
            '10 ROLL CAMARON - CANGREJO',
            '10 ROLL POLLO CRISPY Y DINAMITA',
            '10 ROLL PASTA DE CANGREJO - CAMARON',
            '10 ROLLS CAMARON-DINAMITA',
            '10 ROLLS ESPECIALES',
            'MIXTOS',
            'CON TODO',
            'SOLO AGUACATE',
            'SOLO PLATANO',
            'SOLO PROTEINA',
        ];
        foreach ($proteins as $index => $name) {
            $push('roll_protein', $name, $name, $index + 1);
        }

        $push('roll_category', 'texturas', 'TEXTURA', 1, 'Texturas');
        $push('roll_category', 'proteinas', 'PROTEINA ROLLS ESPECIALES', 2, 'Proteínas');
        $push('roll_category', 'complementos', 'COMPLEMENTOS', 3, 'Complementos');

        DB::table('xetux_product_mappings')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('xetux_product_mappings');
    }
};
