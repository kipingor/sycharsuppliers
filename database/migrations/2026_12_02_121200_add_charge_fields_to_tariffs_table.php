<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('tariffs')) {
            return;
        }

        Schema::table('tariffs', function (Blueprint $table) {
            if (!Schema::hasColumn('tariffs', 'fixed_charge')) {
                $table->decimal('fixed_charge', 10, 2)->default(0);
            }

            if (!Schema::hasColumn('tariffs', 'tax_rate')) {
                $table->decimal('tax_rate', 5, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('tariffs')) {
            return;
        }

        Schema::table('tariffs', function (Blueprint $table) {
            $columns = [];

            if (Schema::hasColumn('tariffs', 'tax_rate')) {
                $columns[] = 'tax_rate';
            }

            if (Schema::hasColumn('tariffs', 'fixed_charge')) {
                $columns[] = 'fixed_charge';
            }

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
