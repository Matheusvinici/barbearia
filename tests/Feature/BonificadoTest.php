<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\CaixaMovimentacao;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BonificadoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_realizar_bonificado_nao_lanca_no_caixa(): void
    {
        $user = User::where('email', 'admin@admin.com')->first() ?? User::first();
        $this->actingAs($user);

        $ag = Agendamento::whereIn('status', ['pendente', 'confirmado'])->first();
        $this->assertNotNull($ag, 'precisa de um agendamento pendente/confirmado na base local');

        $antes = CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->count();

        $slug = $ag->barbearia?->slug;
        $url = $slug
            ? route('tenant.admin.agendamentos.realizar', [$slug, $ag->id])
            : route('admin.agendamentos.realizar', $ag->id);

        $r = $this->put($url, [
            'forma_pagamento' => 'Bonificado',
            'bonificado' => 1,
        ]);
        if ($r->status() >= 500) {
            fwrite(STDERR, "\n[BONIFICADO] " . $r->status() . ' ' . optional($r->exception)->getMessage() . "\n");
        }
        $r->assertRedirect();

        $ag->refresh();
        $this->assertEquals('realizado', $ag->status);
        $this->assertTrue((bool) $ag->bonificado);
        $this->assertEquals('Bonificado', $ag->forma_pagamento);
        $this->assertEquals(0, (float) $ag->total);

        $depois = CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->count();
        $this->assertEquals($antes, $depois, 'bonificado nao pode lancar no caixa');
    }
}
