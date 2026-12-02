<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            if (!Schema::hasColumn('agendamentos', 'desconto')) {
                $table->boolean('desconto')->default(false)->after('forma_pagamento');
            }
            if (!Schema::hasColumn('agendamentos', 'valor_desconto')) {
                $table->decimal('valor_desconto', 10, 2)->default(0)->after('desconto');
            }
            if (!Schema::hasColumn('agendamentos', 'total_original')) {
                $table->decimal('total_original', 10, 2)->nullable()->after('valor_desconto');
            }
        });
    }

    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            foreach (['total_original', 'valor_desconto', 'desconto'] as $col) {
                if (Schema::hasColumn('agendamentos', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
