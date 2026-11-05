<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Las URLs de Firebase Storage superan los 255 caracteres de un VARCHAR.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE `payments` MODIFY `proof_image_url` TEXT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `payments` MODIFY `proof_image_url` VARCHAR(255) NULL');
    }
};
