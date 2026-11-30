<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Values for the custom columns a template adds to its items table
     * ({@see \App\Support\ItemColumns}), keyed by column key. Nullable because
     * most lines on most templates carry none.
     *
     * Only invoices and quotations get it: those are the documents whose
     * templates the builder edits.
     */
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->json('custom_fields')->nullable()->after('line_total');
        });

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->json('custom_fields')->nullable()->after('line_total');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('custom_fields');
        });

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->dropColumn('custom_fields');
        });
    }
};
