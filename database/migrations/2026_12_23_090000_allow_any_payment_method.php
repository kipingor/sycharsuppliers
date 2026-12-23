<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The column only accepted M-Pesa, Bank Transfer and Cash, so saving a card, cheque or Airtel payment failed.
     * meter_id is already optional on MySQL; this makes SQLite (local and tests) match.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('method', 50)->change();
            $table->unsignedBigInteger('meter_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Not reversible: going back would drop the method of card, cheque and Airtel payments.
    }
};
