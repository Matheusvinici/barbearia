<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cliente_plano', function (Blueprint $table) {
            if (!Schema::hasColumn('cliente_plano', 'valor_total')) {
                $table->decimal('valor_total', 10, 2)->nullable()->after('valor_pago');
            }
        });
        // Preenche vínculos antigos com o valor do plano contratado
        \DB::statement('UPDATE cliente_plano cp JOIN planos p ON p.id = cp.plano_id SET cp.valor_total = p.valor WHERE cp.valor_total IS NULL');
    }

    public function down(): void
    {
        Schema::table('cliente_plano', function (Blueprint $table) {
            if (Schema::hasColumn('cliente_plano', 'valor_total')) {
                $table->dropColumn('valor_total');
            }
        });
    }
};
