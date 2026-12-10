<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The header bell and the notify:deadlines command both filter projects
     * by delivery_due_date, so keep that lookup indexed as projects grow.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->index('delivery_due_date', 'projects_delivery_due_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex('projects_delivery_due_date_index');
        });
    }
};
