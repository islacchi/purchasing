<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_items', function (Blueprint $table) {
            $table->unsignedInteger('box_size')->nullable()->after('item_id');
            $table->boolean('box_size_overridden')->default(false)->after('box_size');
        });
    }

    public function down(): void
    {
        Schema::table('project_items', function (Blueprint $table) {
            $table->dropColumn(['box_size', 'box_size_overridden']);
        });
    }
};
