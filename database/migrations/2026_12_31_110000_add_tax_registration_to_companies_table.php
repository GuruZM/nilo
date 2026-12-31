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
        Schema::table('companies', function (Blueprint $table) {
            /**
             * Null for every company that already exists, because only the
             * company knows which it is. It is asked before the next new
             * invoice or quotation; documents already saved are not touched.
             */
            $table->string('tax_registration', 10)->nullable()->after('tpin');

            /** Only a VAT registered company has one. */
            $table->decimal('vat_rate', 5, 2)->nullable()->after('tax_registration');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['tax_registration', 'vat_rate']);
        });
    }
};
