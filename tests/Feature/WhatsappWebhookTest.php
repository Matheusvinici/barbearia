<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Servico;
use App\Models\WhatsappSessao;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WhatsappWebhookTest extends TestCase
{
    use DatabaseTransactions;

    private string $from = 'whatsapp:+5511999991234';
    private string $telefone = '5511999991234';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.twilio.verify_signature' => false]);
    }

    private function setupBase(): array
    {
        $barbearia = Barbearia::create([
            'nome' => 'Zap Test Barbearia',
            'slug' => 'zap-test-' . uniqid(),
        ]);

        $barbeiro = Barbeiro::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Barbeiro Zap',
            'telefone' => '11988887777',
            'email' => 'barb-zap' . uniqid() . '@test.com',
            'password' => bcrypt('123456'),
        ]);

        $servico = Servico::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Corte Zap ' . uniqid(),
            'preco' => 50,
            'duracao_minutos' => 30,
            'ativo' => true,
        ]);

        return compact('barbearia', 'barbeiro', 'servico');
    }

    private function zap(string $body): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('whatsapp.webhook'), [
            'From' => $this->from,
            'Body' => $body,
        ]);
    }

    public function test_fluxo_completo_cria_agendamento_e_confirma(): void
    {
        ['barbeiro' => $barbeiro, 'servico' => $servico] = $this->setupBase();

        // 1. início -> pede nome (cliente novo)
        $r = $this->zap('oi');
        $r->assertOk();
        $this->assertStringContainsString('nome completo', $r->getContent());

        // 2. nome -> lista barbeiros
        $r = $this->zap('Ze Teste');
        $r->assertOk();
        $this->assertStringContainsString($barbeiro->nome, $r->getContent());

        // 3. barbeiro -> dias (escolhe a posição do barbeiro de teste na lista)
        $sessao = WhatsappSessao::where('telefone', $this->telefone)->first();
        $posBarbeiro = collect($sessao->dado('barbeiros', []))->search(fn ($b) => (int) $b['id'] === (int) $barbeiro->id);
        $this->assertNotFalse($posBarbeiro, 'barbeiro de teste deveria estar na lista');
        $r = $this->zap((string) ($posBarbeiro + 1));
        $r->assertOk();

        // 4. dia -> horários (pega o primeiro dia listado na sessão)
        $sessao = WhatsappSessao::where('telefone', $this->telefone)->first();
        $this->assertNotNull($sessao);
        $this->assertSame('dia', $sessao->etapa);
        $r = $this->zap('1');
        $r->assertOk();

        // 5. hora -> serviços
        $sessao->refresh();
        $this->assertSame('hora', $sessao->etapa);
        $r = $this->zap('1');
        $r->assertOk();
        $this->assertStringContainsString($servico->nome, $r->getContent());

        // 6. serviço -> resumo p/ confirmação (posição do serviço de teste)
        $sessao->refresh();
        $posServico = collect($sessao->dado('servicos', []))->search(fn ($s) => (int) $s['id'] === (int) $servico->id);
        $this->assertNotFalse($posServico, 'servico de teste deveria estar na lista');
        $r = $this->zap((string) ($posServico + 1));
        $r->assertOk();
        $this->assertStringContainsString('Confirme seu agendamento', $r->getContent());

        // 7. SIM -> cria agendamento + confirmação no zap
        $r = $this->zap('SIM');
        $r->assertOk();
        $this->assertStringContainsString('Agendamento confirmado', $r->getContent());

        $ag = Agendamento::where('cliente_id', Cliente::where('telefone', $this->telefone)->first()->id)->first();
        $this->assertNotNull($ag, 'agendamento deveria ter sido criado');
        $this->assertSame('bot', $ag->origem);
        $this->assertSame('pendente', $ag->status);
        $this->assertSame('Ze Teste', $ag->cliente->nome);
        $this->assertNull(WhatsappSessao::where('telefone', $this->telefone)->first(), 'sessao deveria ser encerrada');

        // Cai no perfil de agendamentos (visível na listagem do dia)
        $this->assertSame($barbeiro->id, $ag->barbeiro_id);
        $this->assertSame($servico->id, $ag->servicos->first()->id);
    }

    public function test_sair_encerra_sessao(): void
    {
        $this->setupBase();
        $this->zap('oi')->assertOk();
        $this->assertNotNull(WhatsappSessao::where('telefone', $this->telefone)->first());

        $r = $this->zap('0');
        $r->assertOk();
        $this->assertStringContainsString('encerrado', $r->getContent());
        $this->assertNull(WhatsappSessao::where('telefone', $this->telefone)->first());
    }

    public function test_opcao_invalida_avisa(): void
    {
        $this->setupBase();
        $this->zap('oi');
        $this->zap('Ze Teste');
        $r = $this->zap('99');
        $r->assertOk();
        $this->assertStringContainsString('inválido', $r->getContent());
    }

    public function test_assinatura_invalida_bloqueia(): void
    {
        config([
            'services.twilio.verify_signature' => true,
            'services.twilio.token' => 'segredo-teste',
        ]);

        $r = $this->post(route('whatsapp.webhook'), [
            'From' => $this->from,
            'Body' => 'oi',
        ]);
        $r->assertForbidden();
    }
}
