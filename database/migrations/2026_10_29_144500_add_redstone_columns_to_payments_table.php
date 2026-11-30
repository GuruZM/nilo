<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Redstone payments share the DPO columns — `company_ref`, `gateway_status`,
     * `gateway_response`, the `charged_*` quartet, `paid_at`, `verified_at` —
     * and add two of their own. `redstone_reference` is Redstone's own key for
     * the payment (`PY_RD_…`), which every status check and webhook is matched
     * on, so like the DPO token it must never name two payments.
     *
     * `failure_reason` holds the plain-language explanation shown on the status
     * page when a prompt fails. DPO's equivalent lives inside gateway_response,
     * which is hidden from the subscriber, so it is pulled out into a column
     * that can be shown.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('redstone_reference', 64)->nullable()->after('dpo_transaction_token');
            $table->string('failure_reason')->nullable()->after('gateway_status');

            $table->unique('redstone_reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['redstone_reference']);
            $table->dropColumn(['redstone_reference', 'failure_reason']);
        });
    }
};
