<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        Schema::table('billings', function (Blueprint $table) {
            $table->enum('status', [
                'pending',
                'paid',
                'overdue',
                'partially_paid',
                'voided',
                'written_off',
            ])->default('pending')->change();
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->enum('type', [
                'previous_resident_debt',
                'billing_error',
                'goodwill',
                'other',
                'bad_debt_writeoff',
            ])->default('previous_resident_debt')->change();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        if (DB::table('billings')->where('status', 'written_off')->exists()
            || DB::table('credit_notes')->where('type', 'bad_debt_writeoff')->exists()) {
            throw new \RuntimeException(
                'Cannot remove write-off values while written-off bills or bad-debt credit notes exist. '
                . 'Resolve these records before rolling back the migration.'
            );
        }

        Schema::table('billings', function (Blueprint $table) {
            $table->enum('status', [
                'pending',
                'paid',
                'overdue',
                'partially_paid',
                'voided',
            ])->default('pending')->change();
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->enum('type', [
                'previous_resident_debt',
                'billing_error',
                'goodwill',
                'other',
            ])->default('previous_resident_debt')->change();
        });
    }
};
