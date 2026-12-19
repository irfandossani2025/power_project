<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->restrictOnDelete();
            $table->unique('invoice_item_id', 'stock_movements_invoice_item_unique');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropUnique('stock_movements_invoice_item_unique');
            $table->dropConstrainedForeignId('invoice_item_id');
        });
    }
};
