<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->cascadeOnDelete();
            $table->string('entity_type', 30); // customer, supplier, bank_account
            $table->unsignedBigInteger('entity_id');
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->timestamps();

            $table->unique(['fiscal_year_id', 'entity_type', 'entity_id'], 'year_opening_unique');
            $table->index(['entity_type', 'entity_id'], 'year_opening_entity_index');
            $table->index('fiscal_year_id', 'year_opening_year_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('year_opening_balances');
    }
};
