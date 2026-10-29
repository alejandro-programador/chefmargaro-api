<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extras que se ofrecen dentro de otro extra (y se muestran en la web).
     */
    public function up(): void
    {
        if (Schema::hasTable('extra_extra')) {
            return;
        }

        Schema::create('extra_extra', function (Blueprint $table) {
            $table->unsignedInteger('parent_extra_id');
            $table->unsignedInteger('child_extra_id');
            $table->integer('sort_order')->default(0);

            $table->primary(['parent_extra_id', 'child_extra_id']);
            $table->index('child_extra_id');
        });

        Schema::table('extra_extra', function (Blueprint $table) {
            $table->foreign('parent_extra_id')
                ->references('extra_id')
                ->on('extras')
                ->cascadeOnDelete();
            $table->foreign('child_extra_id')
                ->references('extra_id')
                ->on('extras')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extra_extra');
    }
};
