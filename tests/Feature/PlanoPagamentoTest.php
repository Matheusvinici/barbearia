<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\CaixaMovimentacao;
use App\Models\Cliente;
use App\Models\ClientePlano;
use App\Models\Plano;
use App\Models\PlanoServicoQuota;
use App\Models\Servico;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PlanoPagamentoTest extends TestCase
{
    use DatabaseTransactions;

    private function setupBase(): array
    {
        $user = User::firstOrCreate(
            ['email' => 'pagto@test.com'],
            ['name' => 'Pagto Test', 'password' => bcrypt('123456')]
        );

        $barbearia = Barbearia::create([
            'nome' => 'Pagto Test Barbearia',
            'slug' => 'pagto-test-' . uniqid(),
            'owner_id' => $user->id,
        ]);

        $servico = Servico::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Corte Pagto ' . uniqid(),
            'preco' => 50,
            'duracao_minutos' => 30,
            'ativo' => true,
        ]);

        $plano = Plano::create([
            'nome' => 'Plano Pagto ' . uniqid(),
            'valor' => 100,
            'ativo' => true,
        ]);
        PlanoServicoQuota::create(['plano_id' => $plano->id, 'servico_id' => $servico->id, 'quantidade' => 4]);

        $barbeiro = Barbeiro::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Barbeiro Pagto',
            'email' => 'barb-pagto' . uniqid() . '@test.com',
            'password' => bcrypt('123456'),
        ]);

        $cliente = Cliente::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Cliente Pagto',
            'telefone' => '1199999' . random_int(1000, 9999),
        ]);

        return compact('user', 'barbearia', 'servico', 'plano', 'barbeiro', 'cliente');
    }

    public function test_pagar_parcial_e_quitar_com_caixa(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'plano' => $plano, 'cliente' => $cliente] = $this->setupBase();
        $this->actingAs($user);

        $vinculo = ClientePlano::create([
            'barbearia_id' => $barbearia->id,
            'cliente_id' => $cliente->id,
            'plano_id' => $plano->id,
            'data_inicio' => now()->subDays(2)->format('Y-m-d'),
            'data_fim' => now()->addDays(28)->format('Y-m-d'),
            'vencimento' => now()->addDays(28)->format('Y-m-d'),
            'valor_total' => 100,
            'valor_pago' => 0,
            'pago' => false,
            'ativo' => true,
        ]);

        // Parcial 40
        $this->post(route('tenant.admin.clientes-planos.pagar', [$barbearia->slug, $vinculo]), [
            'valor' => 40, 'forma_pagamento' => 'Pix',
        ])->assertRedirect();
        $vinculo->refresh();
        $this->assertEquals(40, (float) $vinculo->valor_pago);
        $this->assertFalse((bool) $vinculo->pago);
        $this->assertEquals(40, (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $vinculo->id)->sum('valor'));

        // Quita com 60
        $this->post(route('tenant.admin.clientes-planos.pagar', [$barbearia->slug, $vinculo]), [
            'valor' => 60, 'forma_pagamento' => 'Dinheiro',
        ])->assertRedirect();
        $vinculo->refresh();
        $this->assertEquals(100, (float) $vinculo->valor_pago);
        $this->assertTrue((bool) $vinculo->pago);
        $this->assertNotNull($vinculo->pago_em);
        $this->assertEquals(100, (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $vinculo->id)->sum('valor'));
    }

    public function test_abate_no_realizar_contabiliza_no_caixa(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'servico' => $servico, 'plano' => $plano, 'barbeiro' => $barbeiro, 'cliente' => $cliente] = $this->setupBase();
        $this->actingAs($user);

        // Plano com débito parcial (60/100), válido e com cota
        $vinculo = ClientePlano::create([
            'barbearia_id' => $barbearia->id,
            'cliente_id' => $cliente->id,
            'plano_id' => $plano->id,
            'data_inicio' => now()->subDays(2)->format('Y-m-d'),
            'data_fim' => now()->addDays(28)->format('Y-m-d'),
            'vencimento' => now()->addDays(28)->format('Y-m-d'),
            'valor_total' => 100,
            'valor_pago' => 60,
            'pago' => true,
            'pago_em' => now()->subDays(2),
            'ativo' => true,
        ]);

        $ag = Agendamento::create([
            'barbearia_id' => $barbearia->id,
            'barbeiro_id' => $barbeiro->id,
            'cliente_id' => $cliente->id,
            'cliente_plano_id' => $vinculo->id,
            'data' => now()->format('Y-m-d'),
            'hora_inicio' => '10:00',
            'hora_fim' => '10:30',
            'status' => 'pendente',
            'total' => 50,
            'usar_plano' => true,
        ]);
        $ag->servicos()->attach($servico->id, ['preco_praticado' => 50]);

        $this->put(route('tenant.admin.agendamentos.realizar', [$barbearia->slug, $ag]), [
            'forma_pagamento' => 'Pix',
            'usar_plano' => 1,
            'cliente_plano_id' => $vinculo->id,
            'valor_abate' => 30,
        ])->assertRedirect();

        $vinculo->refresh();
        $this->assertEquals(90, (float) $vinculo->valor_pago);
        // Abate de 30 lançado no caixa com origem no plano
        $this->assertEquals(30, (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $vinculo->id)->sum('valor'));
        // Dentro da cota: serviço em si não gera cobrança
        $this->assertEquals(0, (float) CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->sum('valor'));
        // Cota foi consumida
        $this->assertSame(1, \App\Models\ClientePlanoUso::where('agendamento_id', $ag->id)->count());
    }
}
