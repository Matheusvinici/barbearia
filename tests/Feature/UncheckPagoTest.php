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
        $v = ClientePlano::where('pago', true)->where('ativo', true)->first();
        $this->assertNotNull($v, 'sem vinculo pago ativo');

        $antes = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $v->id)->sum('valor');
        $novoValor = round((float) $v->valor_pago + 10, 2);

        $this->putUpdate($v, ['pago' => 1, 'valor_pago' => $novoValor])->assertRedirect();
        $v->refresh();
        $this->assertEquals($novoValor, (float) $v->valor_pago);

        $depois = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $v->id)->sum('valor');
        $this->assertEqualsWithDelta(10, $depois - $antes, 0.01, 'edicao deveria lancar so a diferenca no caixa');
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
