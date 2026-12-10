<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The activity-log viewer filters by module, user or action and always
     * orders by created_at. Composite indexes let each filter use the index
     * instead of scanning the whole trail.
     */
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->index(['module', 'created_at'], 'activity_logs_module_created_at_index');
            $table->index(['user_name', 'created_at'], 'activity_logs_user_name_created_at_index');
            $table->index(['action', 'created_at'], 'activity_logs_action_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex('activity_logs_module_created_at_index');
            $table->dropIndex('activity_logs_user_name_created_at_index');
            $table->dropIndex('activity_logs_action_created_at_index');
        });
    }
};
