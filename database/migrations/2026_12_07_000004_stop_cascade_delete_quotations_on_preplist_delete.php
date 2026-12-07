<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stop cascade-deleting quotations when a prep list is deleted, so
     * quotations can survive as orphaned records after their prep list is gone.
     */
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropForeign(['preplist_id']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
        }

        Schema::table('quotations', function (Blueprint $table) {
            // Re-add the foreign key constraint without cascade; the column already exists.
            $table->foreign('preplist_id')->references('id')->on('preplists')
                ->onDelete('cascade');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
        }
    }
};
