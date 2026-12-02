<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fiscal_periods', 'fiscal_year_id')) {
            Schema::table('fiscal_periods', function (Blueprint $table) {
                $table->foreignId('fiscal_year_id')
                    ->nullable()
                    ->after('end_date')
                    ->constrained('fiscal_years')
                    ->nullOnDelete();
            });

            Schema::table('fiscal_periods', function (Blueprint $table) {
                $table->index('fiscal_year_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('fiscal_periods', 'fiscal_year_id')) {
            Schema::table('fiscal_periods', function (Blueprint $table) {
                $table->dropConstrainedForeignId('fiscal_year_id');
            });
        }
    }
};
