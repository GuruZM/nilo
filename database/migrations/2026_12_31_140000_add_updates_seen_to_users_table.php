<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            /** The number of the newest entry in config/whats_new.php the user has been shown. */
            $table->unsignedInteger('updates_seen')->default(0);
        });

        /**
         * Entry 1 is the tax change, which went live just before this column
         * with a dialog of its own. An owner whose company already has a
         * choice was told by that dialog, or by the company form, so they
         * are not told again.
         */
        DB::table('users')
            ->whereIn('id', DB::table('company_user')
                ->join('companies', 'companies.id', '=', 'company_user.company_id')
                ->where('company_user.is_owner', true)
                ->where('company_user.status', 'active')
                ->whereNotNull('companies.tax_registration')
                ->select('company_user.user_id'))
            ->update(['updates_seen' => 1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('updates_seen');
        });
    }
};
