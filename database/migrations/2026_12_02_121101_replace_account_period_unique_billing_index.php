<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('billings', 'billings_account_period_unique', 'unique')) {
            Schema::table('billings', function (Blueprint $table) {
                $table->dropUnique('billings_account_period_unique');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasIndex('billings', 'billings_account_period_unique')) {
            $hasDuplicatePeriods = DB::table('billings')
                ->whereNotNull('account_id')
                ->whereNotNull('billing_period')
                ->select('account_id', 'billing_period')
                ->groupBy('account_id', 'billing_period')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if ($hasDuplicatePeriods) {
                throw new \RuntimeException(
                    'Cannot restore billings_account_period_unique while duplicate account-period bills exist. '
                    . 'Resolve these records before rolling back the migration.'
                );
            }

            Schema::table('billings', function (Blueprint $table) {
                $table->unique(
                    ['account_id', 'billing_period'],
                    'billings_account_period_unique'
                );
            });
        }
    }
};
