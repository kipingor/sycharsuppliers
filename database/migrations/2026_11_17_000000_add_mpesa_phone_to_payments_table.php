<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('payments', 'mpesa_phone')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('mpesa_phone', 20)->nullable()->after('reference');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'mpesa_phone')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('mpesa_phone');
            });
        }
    }
};
