<?php

use App\Support\Delivery\DeliveryTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DeliveryTables::ensure();
    }

    public function down(): void
    {
        foreach (['delivery_requests', 'delivery_logs', 'delivery_permissions', 'delivery_configs', 'panel_tokens'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
