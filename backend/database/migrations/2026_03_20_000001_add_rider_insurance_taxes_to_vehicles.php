<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('rider_details')->nullable()->after('transmission');
            // TiDB cannot place a column after one added in the same statement.
            $table->decimal('insurance_fee', 10, 2)->nullable();
            $table->decimal('taxes_fee', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['rider_details', 'insurance_fee', 'taxes_fee']);
        });
    }
};
