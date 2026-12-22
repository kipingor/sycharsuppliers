<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phone numbers and emails staff have checked, so the contact check stops flagging them.
        Schema::create('confirmed_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('value')->unique();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // A fake contact can only be removed if a resident is allowed to have none.
        Schema::table('residents', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('phone')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('residents')->whereNull('email')->orWhereNull('phone')->exists()) {
            throw new RuntimeException('Cannot require contacts while some residents have no email or phone.');
        }

        Schema::table('residents', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
            $table->string('phone')->nullable(false)->change();
        });

        Schema::dropIfExists('confirmed_contacts');
    }
};
