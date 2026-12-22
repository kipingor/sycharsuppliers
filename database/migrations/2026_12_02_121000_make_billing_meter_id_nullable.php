<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('billings', 'meter_id')) {
            return;
        }

        Schema::table('billings', function (Blueprint $table) {
            $table->foreignId('meter_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('billings', 'meter_id')) {
            return;
        }

        if (DB::table('billings')->whereNull('meter_id')->exists()) {
            throw new \RuntimeException(
                'Cannot make billings.meter_id required while account-level bills have no meter.'
            );
        }

        Schema::table('billings', function (Blueprint $table) {
            $table->foreignId('meter_id')->nullable(false)->change();
        });
    }
};
