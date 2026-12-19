<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('invoices')->whereNotNull('quotation_id')
            ->select('quotation_id')->groupBy('quotation_id')->havingRaw('COUNT(*) > 1')->exists();

        if ($duplicates) {
            throw new RuntimeException('Duplicate invoices for a quotation must be reconciled before adding the uniqueness constraint.');
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique('quotation_id', 'invoices_quotation_unique');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_quotation_unique');
        });
    }
};
