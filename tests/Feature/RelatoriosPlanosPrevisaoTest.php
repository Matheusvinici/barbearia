<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\CaixaMovimentacao;
use App\Models\Cliente;
use App\Models\Servico;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RelatoriosPlanosPrevisaoTest extends TestCase
{
    use DatabaseTransactions;

    private function setupTenant(): array
    {
        $user = User::firstOrCreate(
            ['email' => 'relatorio@test.com'],
            ['name' => 'Relatorio Test', 'password' => bcrypt('123456')]
        );

        $barbearia = Barbearia::create([
            'nome' => 'Relatorio Test Barbearia',
            'slug' => 'relatorio-test-' . uniqid(),
            'owner_id' => $user->id,
        ]);

        $barbeiro = Barbeiro::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Barbeiro Rel',
            'email' => 'barb-rel' . uniqid() . '@test.com',
            'password' => bcrypt('123456'),
        ]);

        $cliente = Cliente::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Cliente Rel',
            'telefone' => '1199999' . random_int(1000, 9999),
        ]);

        $servico = Servico::firstOrCreate(
            ['nome' => 'Corte Rel ' . uniqid()],
            ['preco' => 50, 'duracao_minutos' => 30, 'ativo' => true, 'barbearia_id' => $barbearia->id]
        );

        return compact('user', 'barbearia', 'barbeiro', 'cliente', 'servico');
    }

    public function test_relatorios_planos_e_previsao_renderizam(): void
    {
        ['user' => $user, 'barbearia' => $barbearia] = $this->setupTenant();
        $this->actingAs($user);

        foreach ([
            ['admin.relatorios.planos', []],
            ['admin.relatorios.previsao', []],
            ['tenant.admin.relatorios.planos', [$barbearia->slug]],
            ['tenant.admin.relatorios.previsao', [$barbearia->slug]],
            ['admin.relatorios.index', []],
            ['admin.relatorios.servicos', []],
        ] as [$route, $params]) {
            $r = $this->get(route($route, $params));
            if ($r->status() >= 500) {
                fwrite(STDERR, "\n[$route] " . optional($r->exception)->getMessage() . ' @' . optional($r->exception)->getFile() . ':' . optional($r->exception)->getLine() . "\n");
            }
            $this->assertTrue($r->status() < 500, "$route retornou {$r->status()}");
            $r->assertSuccessful();
        }
    }

    public function test_cancelar_move_para_cancelados_sem_financeiro(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'barbeiro' => $barbeiro, 'cliente' => $cliente, 'servico' => $servico] = $this->setupTenant();
        $this->actingAs($user);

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

        $antes = CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->count();

        $r = $this->put(
            route('tenant.admin.agendamentos.cancelar', [$barbearia->slug, $ag]),
            [],
            ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']
        );
        $r->assertSuccessful();
        $r->assertJson(['success' => true]);

        $this->assertSame('cancelado', $ag->fresh()->status);
        $depois = CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->count();
        $this->assertSame($antes, $depois, 'cancelamento nao pode movimentar o financeiro');
    }

    public function test_cancelar_realizado_e_bloqueado(): void
    {
        ['user' => $user, 'barbearia' => $barbearia, 'barbeiro' => $barbeiro, 'cliente' => $cliente, 'servico' => $servico] = $this->setupTenant();
        $this->actingAs($user);

        $ag = Agendamento::create([
            'barbearia_id' => $barbearia->id,
            'barbeiro_id' => $barbeiro->id,
            'cliente_id' => $cliente->id,
            'data' => now()->format('Y-m-d'),
            'hora_inicio' => '11:00',
            'hora_fim' => '11:30',
            'status' => 'realizado',
            'total' => 50,
            'forma_pagamento' => 'Pix',
        ]);

        $r = $this->put(
            route('tenant.admin.agendamentos.cancelar', [$barbearia->slug, $ag]),
            [],
            ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']
        );
        $r->assertStatus(422);
        $this->assertSame('realizado', $ag->fresh()->status);
    }

    public function test_edit_agendamento_ainda_abre(): void
    {
        $user = User::where('email', 'admin@admin.com')->first() ?? User::first();
        $this->assertNotNull($user);
        $this->actingAs($user);

        $ag = Agendamento::find(355);
        $this->assertNotNull($ag);
        $slug = $ag->barbearia?->slug ?? Barbearia::first()->slug;

        $this->get(route('admin.agendamentos.edit', $ag))->assertSuccessful();
        $this->get(route('tenant.admin.agendamentos.edit', [$slug, $ag]))->assertSuccessful();
    }
}
