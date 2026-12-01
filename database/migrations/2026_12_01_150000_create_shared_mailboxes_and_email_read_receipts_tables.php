<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_mailboxes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('email_read_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_log_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->unique(['email_log_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_read_receipts');
        Schema::dropIfExists('shared_mailboxes');
    }
};
