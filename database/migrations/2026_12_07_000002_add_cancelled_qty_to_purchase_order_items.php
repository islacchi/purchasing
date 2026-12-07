<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Track how much of a purchase order line was cancelled.
 *
 * Cancelling an order that was partly received must only cancel the
 * quantity that never arrived. The cancelled quantity is stored in the
 * same unit as receipts (base pieces for piece-tracked lines, plain line
 * units otherwise), so the outstanding quantity closes exactly without
 * rewriting the original order or losing the received stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedInteger('cancelled_qty')->default(0)->after('box_size');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('cancelled_qty');
        });
    }
};
