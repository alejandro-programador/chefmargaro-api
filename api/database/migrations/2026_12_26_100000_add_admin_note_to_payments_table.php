<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nota interna que la verificadora le deja a un pago. El cliente no la ve.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'admin_note')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->text('admin_note')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'admin_note')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('admin_note');
            });
        }
    }
};
