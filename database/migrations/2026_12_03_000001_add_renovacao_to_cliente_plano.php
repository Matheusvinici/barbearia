<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cliente_plano', function (Blueprint $table) {
            if (!Schema::hasColumn('cliente_plano', 'bonus_quotas')) {
                $table->json('bonus_quotas')->nullable()->after('observacoes');
            }
            if (!Schema::hasColumn('cliente_plano', 'renovado_de_id')) {
                $table->foreignId('renovado_de_id')->nullable()->after('bonus_quotas')->constrained('cliente_plano')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('cliente_plano', function (Blueprint $table) {
            if (Schema::hasColumn('cliente_plano', 'renovado_de_id')) {
                $table->dropConstrainedForeignId('renovado_de_id');
            }
            if (Schema::hasColumn('cliente_plano', 'bonus_quotas')) {
                $table->dropColumn('bonus_quotas');
            }
        });
    }
};
