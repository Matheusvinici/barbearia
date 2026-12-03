<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cliente_plano', function (Blueprint $table) {
            if (!Schema::hasColumn('cliente_plano', 'debito_transferido')) {
                $table->decimal('debito_transferido', 10, 2)->default(0)->after('bonus_quotas');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cliente_plano', function (Blueprint $table) {
            if (Schema::hasColumn('cliente_plano', 'debito_transferido')) {
                $table->dropColumn('debito_transferido');
            }
        });
    }
};
