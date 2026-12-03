<?php

namespace Tests\Feature;

use App\Models\CaixaMovimentacao;
use App\Models\ClientePlano;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EditPendenteTest extends TestCase
{
    use DatabaseTransactions;

    public function test_editar_pendente_marcando_pago_movimenta_caixa(): void
    {
        $user = User::where('email', 'admin@admin.com')->first() ?? User::first();
        $this->actingAs($user);

        // Simula vínculo pendente (como novo vínculo sem pagamento)
        $base = ClientePlano::where('ativo', true)->first();
        $this->assertNotNull($base);
        $pend = ClientePlano::create([
            'barbearia_id' => $base->barbearia_id,
            'cliente_id' => $base->cliente_id,
            'plano_id' => $base->plano_id,
            'data_inicio' => now()->format('Y-m-d'),
            'data_fim' => now()->addDays(30)->format('Y-m-d'),
            'vencimento' => now()->addDays(30)->format('Y-m-d'),
            'valor_total' => 100,
            'valor_pago' => 0,
            'pago' => false,
            'ativo' => true,
        ]);

        $antes = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $pend->id)->sum('valor');

        $r = $this->put(route('admin.clientes-planos.update', $pend), [
            'plano_id' => $pend->plano_id,
            'data_inicio' => $pend->data_inicio->format('Y-m-d'),
            'valor_pago' => 100,
            'forma_pagamento' => 'Pix',
            'pago' => 1,
            'ativo' => 1,
        ]);
        if ($r->status() >= 500) {
            fwrite(STDERR, "\n[EDIT-PENDENTE] " . $r->status() . ' ' . optional($r->exception)->getMessage() . "\n");
        }
        $r->assertRedirect();
        $pend->refresh();
        fwrite(STDERR, "\n[EDIT-PENDENTE] pago=" . var_export((bool) $pend->pago, true) . ' valor_pago=' . $pend->valor_pago . "\n");
        $this->assertTrue((bool) $pend->pago);

        $depois = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $pend->id)->sum('valor');
        fwrite(STDERR, '[EDIT-PENDENTE] caixa antes=' . $antes . ' depois=' . $depois . "\n");
        $this->assertEqualsWithDelta(100, $depois - $antes, 0.01, 'marcar pago na edicao deveria movimentar o caixa');
    }
}
