<?php

namespace Database\Seeders;

use App\Models\Barbearia;
use App\Models\Servico;
use Illuminate\Database\Seeder;

class ServicosGuararapesSeeder extends Seeder
{
    /**
     * Restaura o catálogo de serviços da Santa Barba - Guararapes
     * com base no banco local (14 serviços que a matriz enxergava:
     * 3 próprios + 11 da filial Atrás da Banca).
     *
     * Idempotente: usa updateOrCreate por (barbearia_id + nome),
     * pode rodar no servidor sem duplicar.
     *
     * Uso no servidor:
     *   php artisan db:seed --class=ServicosGuararapesSeeder
     */
    public function run(): void
    {
        $barbearia = Barbearia::where('slug', 'santa-barba-guararapes')->first();

        if (! $barbearia) {
            $this->command->error('Barbearia santa-barba-guararapes não encontrada. Nada foi feito.');
            return;
        }

        $servicos = [
            // Próprios da Guararapes (os 3 que já aparecem no servidor)
            ['nome' => 'LIMPEZA  DE PELE', 'descricao' => 'aplicação gel esfoliante, aplicação mascara carvao ativo', 'preco' => 35.00, 'duracao_minutos' => 30, 'ativo' => true],
            ['nome' => 'CORTE+BARBA', 'descricao' => null, 'preco' => 50.00, 'duracao_minutos' => 45, 'ativo' => true],
            ['nome' => 'CORTE + BARBA+ SOBRANCELHA', 'descricao' => null, 'preco' => 59.99, 'duracao_minutos' => 50, 'ativo' => true],

            // Vinham da filial Atrás da Banca (sumiram da visão ao desativar as outras barbearias)
            ['nome' => 'CORTE MAQUINA', 'descricao' => 'MAQUINA GERAL + LIMPEZA PEZINHO', 'preco' => 30.00, 'duracao_minutos' => 30, 'ativo' => true],
            ['nome' => 'CORTE: DEGRADÊ NAVALHADO', 'descricao' => 'CORTE MAQ.+ TESOURA + LIMPEZA NAVALHA', 'preco' => 35.00, 'duracao_minutos' => 40, 'ativo' => true],
            ['nome' => 'BARBA SIMPLES', 'descricao' => 'FEITO SOMENTE COM 1 PENTE', 'preco' => 20.00, 'duracao_minutos' => 20, 'ativo' => true],
            ['nome' => 'BARBA PREMUIM', 'descricao' => 'BARBA COM DEGRADÊ', 'preco' => 25.00, 'duracao_minutos' => 30, 'ativo' => true],
            ['nome' => 'LIMPEZA PEZINHO', 'descricao' => 'LIMPEZA EXTERNA DO PEZINHO', 'preco' => 15.00, 'duracao_minutos' => 30, 'ativo' => true],
            ['nome' => 'LIMPEZA SOBRANCELHA', 'descricao' => 'LIMPEZA EXTERNA DA SOBRANCELHA', 'preco' => 12.00, 'duracao_minutos' => 10, 'ativo' => true],
            ['nome' => 'HUIDRATAÇÃO CABELO', 'descricao' => 'LAVAGEM E HIDRATAÇÃO', 'preco' => 30.00, 'duracao_minutos' => 30, 'ativo' => true],
            ['nome' => 'COMBO SB', 'descricao' => 'CORTE DIVERSOS + BARBA + LIMPEZA PEZINHO+  SOBRANCELHA', 'preco' => 55.00, 'duracao_minutos' => 55, 'ativo' => true],
            ['nome' => 'CORTE + LIMPEZA SOBRANCELHA', 'descricao' => null, 'preco' => 42.00, 'duracao_minutos' => 30, 'ativo' => true],
            ['nome' => 'BARBA + SOBRANCELHA', 'descricao' => null, 'preco' => 32.00, 'duracao_minutos' => 30, 'ativo' => true],
            ['nome' => 'RELAXAMENTO CAPILAR', 'descricao' => 'APLICAÇÃO DE QUIMICA', 'preco' => 50.00, 'duracao_minutos' => 20, 'ativo' => true],
        ];

        foreach ($servicos as $dados) {
            Servico::updateOrCreate(
                [
                    'barbearia_id' => $barbearia->id,
                    'nome' => $dados['nome'],
                ],
                [
                    'descricao' => $dados['descricao'],
                    'preco' => $dados['preco'],
                    'duracao_minutos' => $dados['duracao_minutos'],
                    'ativo' => $dados['ativo'],
                ]
            );
        }

        $this->command->info('Catálogo da Guararapes restaurado: '.count($servicos).' serviços garantidos em barbearia_id='.$barbearia->id);
    }
}
