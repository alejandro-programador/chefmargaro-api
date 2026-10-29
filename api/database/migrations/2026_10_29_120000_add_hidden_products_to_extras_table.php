<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Productos de una familia de bebida que no se muestran en la web.
     */
    public function up(): void
    {
        if (Schema::hasColumn('extras', 'hidden_xetux_product_ids')) {
            return;
        }

        Schema::table('extras', function (Blueprint $table) {
            $table->json('hidden_xetux_product_ids')->nullable()->after('xetux_family_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('extras', 'hidden_xetux_product_ids')) {
            return;
        }

        Schema::table('extras', function (Blueprint $table) {
            $table->dropColumn('hidden_xetux_product_ids');
        });
    }
};
