<?php

namespace Tests\Feature;

use App\Models\CaixaMovimentacao;
use App\Models\ClientePlano;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UncheckPagoTest extends TestCase
{
    use DatabaseTransactions;

    private function putUpdate($v, array $extra = [])
    {
        $user = User::where('email', 'admin@admin.com')->first() ?? User::first();
        $this->actingAs($user);

        return $this->put(route('admin.clientes-planos.update', $v), array_merge([
            'plano_id' => $v->plano_id,
            'data_inicio' => $v->data_inicio->format('Y-m-d'),
            'valor_pago' => $v->valor_pago,
        ], $extra));
    }

    public function test_desmarcar_pago_na_edicao(): void
    {
        $v = ClientePlano::where('pago', true)->where('ativo', true)->first();
        $this->assertNotNull($v, 'sem vinculo pago ativo');

        $this->putUpdate($v)->assertRedirect(); // 'pago' ausente = checkbox desmarcado
        $v->refresh();
        $this->assertFalse((bool) $v->pago, 'desmarcar pago deveria salvar pago=false');
        $this->assertNull($v->pago_em);
    }

    public function test_aumentar_valor_na_edicao_lanca_so_diferenca_no_caixa(): void
    {
        $user = User::where('email', 'admin@admin.com')->first() ?? User::first();
        $this->actingAs($user);

        // Vínculo próprio com margem (200 contratado, 60 pagos) para não esbarrar no teto
        $base = ClientePlano::where('ativo', true)->first();
        $this->assertNotNull($base);
        $v = ClientePlano::create([
            'barbearia_id' => $base->barbearia_id,
            'cliente_id' => $base->cliente_id,
            'plano_id' => $base->plano_id,
            'data_inicio' => now()->subDays(2)->format('Y-m-d'),
            'data_fim' => now()->addDays(28)->format('Y-m-d'),
            'valor_total' => 200,
            'valor_pago' => 60,
            'pago' => false,
            'ativo' => true,
        ]);

        $antes = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $v->id)->sum('valor');

        $this->putUpdate($v, ['pago' => 1, 'valor_pago' => 70])->assertRedirect();
        $v->refresh();
        $this->assertEquals(70, (float) $v->valor_pago);

        $depois = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $v->id)->sum('valor');
        $this->assertEqualsWithDelta(10, $depois - $antes, 0.01, 'edicao deveria lancar so a diferenca no caixa');
    }

    public function test_editar_acima_do_total_e_bloqueado(): void
    {
        $v = ClientePlano::where('pago', true)->where('ativo', true)->first();
        $this->assertNotNull($v, 'sem vinculo pago ativo');

        $total = (float) ($v->valor_total ?? $v->plano->valor ?? 0);
        $this->putUpdate($v, ['pago' => 1, 'valor_pago' => $total + 50]);
        $v->refresh();
        $this->assertEqualsWithDelta($total, (float) $v->valor_pago, 0.01, 'valor acima do total nao deveria ser salvo');
    }

    public function test_resalvar_sem_mudanca_nao_duplica_caixa(): void
    {
        $v = ClientePlano::where('pago', true)->where('ativo', true)->first();
        $this->assertNotNull($v, 'sem vinculo pago ativo');

        $antes = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $v->id)->sum('valor');

        $this->putUpdate($v, ['pago' => 1])->assertRedirect();

        $depois = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $v->id)->sum('valor');
        $this->assertEqualsWithDelta($antes, $depois, 0.01, 'resalvar sem mudanca nao deveria lancar caixa de novo');
    }
}
