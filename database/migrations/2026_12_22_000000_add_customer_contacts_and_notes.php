<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) { $table->text('notes')->nullable(); });
        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('name', 191);
            $table->string('email', 191)->nullable();
            $table->string('phone', 32)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'customer_id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
        Schema::table('customers', function (Blueprint $table) { $table->dropColumn('notes'); });
    }
};
