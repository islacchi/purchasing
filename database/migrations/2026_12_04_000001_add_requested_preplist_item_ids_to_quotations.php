<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            // The prep list items this RFQ asked the supplier to quote. Null
            // means the quotation predates per-item RFQ selection; those
            // quotations fall back to the whole prep list.
            $table->json('requested_preplist_item_ids')->nullable()->after('rfq_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn('requested_preplist_item_ids');
        });
    }
};
