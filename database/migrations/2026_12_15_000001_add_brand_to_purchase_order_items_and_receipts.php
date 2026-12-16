<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Brand is part of the procurement record: the brand ordered on the PO
     * line (from the quotation, or entered for a local purchase) and the
     * brand actually received/bought on each receipt.
     */
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->string('brand')->nullable()->after('item_id');
        });

        Schema::table('purchase_order_receipts', function (Blueprint $table) {
            $table->string('brand')->nullable()->after('received_qty');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('brand');
        });

        Schema::table('purchase_order_receipts', function (Blueprint $table) {
            $table->dropColumn('brand');
        });
    }
};
