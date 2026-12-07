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
        // Records where a receipt was delegated. A single delivery against a
        // line shared by several projects used to be split proportionally and
        // silently; this table stores the project items the receiving user
        // chose for each receipt so the stock bump is explicit and auditable.
        Schema::create('purchase_order_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_receipt_id')
                ->constrained('purchase_order_receipts', 'id', 'po_receipt_alloc_receipt_fk')
                ->cascadeOnDelete();
            $table->foreignId('project_item_id')
                ->constrained('project_items', 'id', 'po_receipt_alloc_project_item_fk')
                ->cascadeOnDelete();
            $table->integer('qty');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_receipt_allocations');
    }
};
