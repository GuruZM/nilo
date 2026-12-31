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
             * Off for every company that already exists. Turning it on makes a
             * tax rate mandatory on their documents, and only the company
             * knows whether it is registered.
             */
            $table->boolean('vat_registered')->default(false)->after('tpin');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('vat_registered');
        });
    }
};
