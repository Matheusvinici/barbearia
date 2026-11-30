<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Remove UNIQUE global de telefone para permitir mesmo telefone em barbearias diferentes.
        // A unicidade passa a ser validada na aplicação por (barbearia_id + telefone).
        try {
            DB::statement('ALTER TABLE `clientes` DROP INDEX `clientes_telefone_unique`');
        } catch (\Throwable $e) {
            // índice pode já ter outro nome em alguns ambientes
            try {
                Schema::table('clientes', function (Blueprint $table) {
                    $table->dropUnique(['telefone']);
                });
            } catch (\Throwable $e2) {}
        }

        Schema::table('clientes', function (Blueprint $table) {
            try {
                $table->index(['barbearia_id', 'telefone'], 'clientes_barbearia_telefone_idx');
            } catch (\Throwable $e) {}
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            try {
                $table->dropIndex('clientes_barbearia_telefone_idx');
            } catch (\Throwable $e) {}
        });
        // Não recria o unique global no rollback para evitar falha se já houver duplicados por barbearia
    }
};
