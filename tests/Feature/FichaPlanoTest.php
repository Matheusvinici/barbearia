<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\CaixaMovimentacao;
use App\Models\Cliente;
use App\Models\ClientePlano;
use App\Models\ClientePlanoUso;
use App\Models\Plano;
use App\Models\PlanoServicoQuota;
use App\Models\Servico;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class FichaPlanoTest extends TestCase
{
    use DatabaseTransactions;

    private function setupBase(): array
    {
        $user = User::firstOrCreate(
            ['email' => 'ficha@test.com'],
            ['name' => 'Ficha Test', 'password' => bcrypt('123456')]
        );

        $barbearia = Barbearia::create([
            'nome' => 'Ficha Test Barbearia',
            'slug' => 'ficha-test-' . uniqid(),
            'owner_id' => $user->id,
        ]);

        $servico = Servico::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Corte Ficha ' . uniqid(),
            'preco' => 50,
            'duracao_minutos' => 30,
            'ativo' => true,
        ]);

        $plano = Plano::create([
            'nome' => 'Plano Ficha ' . uniqid(),
            'valor' => 200,
            'ativo' => true,
        ]);
        PlanoServicoQuota::create(['plano_id' => $plano->id, 'servico_id' => $servico->id, 'quantidade' => 4]);

        $barbeiro = Barbeiro::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Barbeiro Ficha',
            'email' => 'barb-ficha' . uniqid() . '@test.com',
            'password' => bcrypt('123456'),
        ]);

        $cliente = Cliente::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Cliente Ficha',
            'telefone' => '1199999' . random_int(1000, 9999),
        ]);

        $vinculo = ClientePlano::create([
            'barbearia_id' => $barbearia->id,
            'cliente_id' => $cliente->id,
            'plano_id' => $plano->id,
            'data_inicio' => now()->subDays(2)->format('Y-m-d'),
            'data_fim' => now()->addDays(28)->format('Y-m-d'),
            'vencimento' => now()->addDays(28)->format('Y-m-d'),
            'valor_total' => 200,
            'valor_pago' => 0,
            'pago' => false,
            'ativo' => true,
        ]);

        return compact('user', 'barbearia', 'servico', 'plano', 'barbeiro', 'cliente', 'vinculo');
    }

    public function test_ficha_renderiza(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        $this->get(route('tenant.admin.clientes-planos.ficha', [$barbearia->slug, $vinculo]))->assertSuccessful();
        $this->get(route('admin.clientes-planos.ficha', $vinculo))->assertSuccessful();
    }

    public function test_realizar_atendimento_usando_cota_com_abate(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'servico' => $servico, 'barbeiro' => $barbeiro, 'cliente' => $cliente, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        // Quita o plano primeiro para a cota valer
        $vinculo->update(['valor_pago' => 200, 'pago' => true, 'pago_em' => now()]);

        $ag = Agendamento::create([
            'barbearia_id' => $barbearia->id,
            'barbeiro_id' => $barbeiro->id,
            'cliente_id' => $cliente->id,
            'data' => now()->format('Y-m-d'),
            'hora_inicio' => '10:00',
            'hora_fim' => '10:30',
            'status' => 'pendente',
            'total' => 50,
        ]);
        $ag->servicos()->attach($servico->id, ['preco_praticado' => 50]);

        // Marca como pago de novo? Não: usa cota + abate 30 (plano já quitado, abate limitado ao pendente=0)
        $r = $this->post(route('tenant.admin.clientes-planos.realizar-atendimento', [$barbearia->slug, $vinculo]), [
            'agendamento_id' => $ag->id,
            'usar_cota' => 1,
            'valor_pago' => 0,
            'forma_pagamento' => 'Pix',
        ]);
        $r->assertRedirect();

        $this->assertSame('realizado', $ag->fresh()->status);
        $this->assertSame(1, ClientePlanoUso::where('agendamento_id', $ag->id)->count());
        // Dentro da cota e sem abate: nada no caixa com origem no agendamento
        $this->assertEquals(0, (float) CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->sum('valor'));
    }

    public function test_confirmar_recebimento_quita_e_lanca_caixa(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        // Simula o caso Gustavo: valor registrado mas flag desligada e sem caixa
        $vinculo->update(['valor_pago' => 200, 'pago' => false, 'pago_em' => null]);
        $this->assertEquals(0, (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $vinculo->id)->sum('valor'));

        $r = $this->post(route('tenant.admin.clientes-planos.pagar', [$barbearia->slug, $vinculo]), [
            'confirmar' => 1,
        ]);
        $r->assertRedirect();

        $vinculo->refresh();
        $this->assertTrue((bool) $vinculo->pago);
        $this->assertEquals(200, (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $vinculo->id)->sum('valor'));
    }

    public function test_renovar_transfere_debito_anterior_para_novo_total(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        // Vínculo antigo com débito de 140 (200 - 60)
        $vinculo->update(['valor_total' => 200, 'valor_pago' => 60, 'pago' => false]);

        $r = $this->post(route('tenant.admin.clientes-planos.renew', [$barbearia->slug, $vinculo]), [
            'plano_id' => $vinculo->plano_id,
            'data_inicio' => now()->format('Y-m-d'),
            'vencimento' => now()->addDays(30)->format('Y-m-d'),
            'transferir_debito' => 1,
        ]);
        $r->assertRedirect();

        $novo = ClientePlano::where('renovado_de_id', $vinculo->id)->first();
        $this->assertNotNull($novo);
        $this->assertEquals(340, (float) $novo->valor_total);
        $this->assertEquals(140, (float) $novo->debito_transferido);
        $this->assertFalse((bool) $vinculo->fresh()->ativo);
        // Previsão (ativos da barbearia do teste) agora conta o novo total com o débito transferido
        $prev = ClientePlano::where('ativo', true)->where('barbearia_id', $barbearia->id)->get()->sum(fn ($c) => max(0, (float) ($c->valor_total ?? $c->plano->valor ?? 0) - (float) $c->valor_pago));
        $this->assertEqualsWithDelta(340, $prev, 0.01);
    }

    public function test_renovar_sem_transferir_nao_soma_debito(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        $vinculo->update(['valor_total' => 200, 'valor_pago' => 60, 'pago' => false]);

        $r = $this->post(route('tenant.admin.clientes-planos.renew', [$barbearia->slug, $vinculo]), [
            'plano_id' => $vinculo->plano_id,
            'data_inicio' => now()->format('Y-m-d'),
            'vencimento' => now()->addDays(30)->format('Y-m-d'),
            'transferir_debito' => 0,
        ]);
        $r->assertRedirect();

        $novo = ClientePlano::where('renovado_de_id', $vinculo->id)->first();
        $this->assertNotNull($novo);
        $this->assertEquals(200, (float) $novo->valor_total);
        $this->assertEquals(0, (float) $novo->debito_transferido);
    }

    public function test_pagar_acima_do_debito_e_bloqueado(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        $vinculo->update(['valor_total' => 200, 'valor_pago' => 60, 'pago' => false]);

        $r = $this->post(route('tenant.admin.clientes-planos.pagar', [$barbearia->slug, $vinculo]), [
            'valor' => 150, 'forma_pagamento' => 'Pix',
        ]);
        $r->assertSessionHasErrors('valor');
        $vinculo->refresh();
        $this->assertEquals(60, (float) $vinculo->valor_pago);
    }

    public function test_renovar_com_parcial_mantem_parcial_e_resta(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        // Antigo com parcial: 60/200 (falta 140 que será transferida)
        $vinculo->update(['valor_total' => 200, 'valor_pago' => 60, 'pago' => false]);

        $r = $this->post(route('tenant.admin.clientes-planos.renew', [$barbearia->slug, $vinculo]), [
            'plano_id' => $vinculo->plano_id,
            'data_inicio' => now()->format('Y-m-d'),
            'vencimento' => now()->addDays(30)->format('Y-m-d'),
            'valor_pago' => 50,
            'forma_pagamento' => 'Pix',
            'pago' => 1,
            'transferir_debito' => 1,
        ]);
        $r->assertRedirect();

        $novo = ClientePlano::where('renovado_de_id', $vinculo->id)->first();
        $this->assertNotNull($novo);
        // Novo total = 200 (plano) + 140 (débito) = 340; pago 50; resta 290
        $this->assertEquals(340, (float) $novo->valor_total);
        $this->assertEquals(50, (float) $novo->valor_pago);
        $this->assertEqualsWithDelta(290, (float) $novo->valor_total - (float) $novo->valor_pago, 0.01);
        // Caixa recebeu só os 50
        $this->assertEquals(50, (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $novo->id)->sum('valor'));
    }

    public function test_renovar_devendo_soma_valor_e_cota(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'servico' => $servico, 'barbeiro' => $barbeiro, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        // Antigo: 200 contratado, 60 pagos (deve 140), com 2 cotas restantes de 4
        $vinculo->update(['valor_total' => 200, 'valor_pago' => 60, 'pago' => false]);
        $ag = Agendamento::create([
            'barbearia_id' => $barbearia->id,
            'barbeiro_id' => $barbeiro->id,
            'cliente_id' => $vinculo->cliente_id,
            'cliente_plano_id' => $vinculo->id,
            'data' => now()->format('Y-m-d'),
            'hora_inicio' => '10:00',
            'hora_fim' => '10:30',
            'status' => 'realizado',
            'total' => 50,
            'usar_plano' => true,
        ]);
        $ag->servicos()->attach($servico->id, ['preco_praticado' => 50]);
        \App\Models\ClientePlanoUso::create([
            'cliente_plano_id' => $vinculo->id,
            'agendamento_id' => $ag->id,
            'servico_id' => $servico->id,
            'usado_em' => now(),
        ]);
        \App\Models\ClientePlanoUso::create([
            'cliente_plano_id' => $vinculo->id,
            'agendamento_id' => $ag->id,
            'servico_id' => $servico->id,
            'usado_em' => now(),
        ]);

        $r = $this->post(route('tenant.admin.clientes-planos.renew', [$barbearia->slug, $vinculo]), [
            'plano_id' => $vinculo->plano_id,
            'data_inicio' => now()->format('Y-m-d'),
            'vencimento' => now()->addDays(30)->format('Y-m-d'),
            'transferir_debito' => 1,
            'somar_cotas' => 1,
        ]);
        $r->assertRedirect();

        $novo = ClientePlano::where('renovado_de_id', $vinculo->id)->first();
        $this->assertNotNull($novo);
        // Valor: 200 (plano) + 140 (débito) = 340
        $this->assertEquals(340, (float) $novo->valor_total);
        $this->assertEquals(140, (float) $novo->debito_transferido);
        // Cotas: 4 base + 2 restantes = 6
        $this->assertEquals(6, (int) $novo->total_contratada);
        $this->assertEquals(2, array_sum($novo->getBonusQuotasArray()));
        $this->assertEqualsWithDelta(340, (float) $novo->valor_total - (float) $novo->valor_pago, 0.01);
    }

    public function test_renovar_sem_pago_nao_carrega_valor(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'vinculo' => $vinculo] = $this->setupBase();
        $this->actingAs($user);

        $r = $this->post(route('tenant.admin.clientes-planos.renew', [$barbearia->slug, $vinculo]), [
            'plano_id' => $vinculo->plano_id,
            'data_inicio' => now()->format('Y-m-d'),
            'vencimento' => now()->addDays(30)->format('Y-m-d'),
            'valor_pago' => 200,
            'forma_pagamento' => 'Pix',
            'transferir_debito' => 0,
            // 'pago' ausente = não marcado
        ]);
        $r->assertRedirect();

        $novo = ClientePlano::where('renovado_de_id', $vinculo->id)->first();
        $this->assertNotNull($novo);
        $this->assertEquals(0, (float) $novo->valor_pago);
        $this->assertFalse((bool) $novo->pago);
    }
}
