<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_account_id')->constrained('accounts');
            $table->foreignId('to_account_id')->constrained('accounts');
            $table->date('handover_date');
            // Null when an old change of owner was repaired without a reading.
            $table->foreignId('meter_reading_id')->nullable()->constrained('meter_readings')->nullOnDelete();
            // Period whose bill must include the previous holder's last usage; null when nothing is left to bill.
            $table->string('final_billing_period', 7)->nullable();
            $table->foreignId('final_billing_id')->nullable()->constrained('billings')->nullOnDelete();
            // Debt the new holder agreed to take over, added to their next bill.
            $table->decimal('transferred_amount', 12, 2)->default(0);
            $table->foreignId('transferred_billing_id')->nullable()->constrained('billings')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Account name changes staff have dealt with, as a repair or a spelling fix.
        Schema::create('reviewed_name_changes', function (Blueprint $table) {
            $table->unsignedBigInteger('audit_id')->primary();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviewed_name_changes');
        Schema::dropIfExists('meter_handovers');
    }
};
