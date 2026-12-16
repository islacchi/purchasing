<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Brand is an optional descriptor of a project line (it is not part of
     * matching or fulfilment). Blank means "not stated".
     */
    public function up(): void
    {
        Schema::table('project_items', function (Blueprint $table) {
            $table->string('brand')->nullable()->after('item_id');
        });
    }

    public function down(): void
    {
        Schema::table('project_items', function (Blueprint $table) {
            $table->dropColumn('brand');
        });
    }
};
