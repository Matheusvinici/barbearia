<?php

namespace Tests\Feature;

use App\Livewire\Admin\BuscarCliente;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Servico;
use App\Models\User;
use App\Services\AgendamentoBotService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ClienteDuplicadoBuscaTest extends TestCase
{
    use DatabaseTransactions;

    private function uniquePhone(): string
    {
        do {
            $tel = '879' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (Cliente::where('telefone', $tel)->exists() || Cliente::where('telefone', '55' . $tel)->exists());

        return $tel;
    }

    private function randomLetters(int $length = 6): string
    {
        $letters = '';
        for ($i = 0; $i < $length; $i++) {
            $letters .= chr(random_int(97, 122));
        }

        return $letters;
    }

    private function setupTenant(): array
    {
        $user = User::firstOrCreate(
            ['email' => 'dup-busca@test.com'],
            ['name' => 'Dup Busca', 'password' => bcrypt('123456')]
        );

        $barbearia = Barbearia::create([
            'nome' => 'Dup Busca Barbearia',
            'slug' => 'dup-busca-' . uniqid(),
            'owner_id' => $user->id,
            'ativo' => true,
        ]);

        return [$user, $barbearia];
    }

    private function buscarComponente(Barbearia $barbearia, string $search): BuscarCliente
    {
        $component = new BuscarCliente;
        $component->barbearia_id = $barbearia->id;
        $component->tenantIds = [$barbearia->id];
        $component->search = $search;

        return $component;
    }

    public function test_busca_nao_exibe_mesmo_cliente_duas_vezes_com_e_sem_55(): void
    {
        [$user, $barbearia] = $this->setupTenant();
        $this->actingAs($user);

        $tel = $this->uniquePhone();
        $suffix = $this->randomLetters();

        // Mesmo cliente 2x: com DDI 55 na unidade x sem DDI no legado NULL
        $daUnidade = Cliente::create([
            'nome' => 'ZzDupCliente' . $suffix . ' Silva',
            'telefone' => '55' . $tel,
            'barbearia_id' => $barbearia->id,
        ]);
        Cliente::create([
            'nome' => 'ZzDupCliente' . $suffix,
            'telefone' => $tel,
            'barbearia_id' => null,
        ]);

        // Busca por nome
        $resultados = $this->buscarComponente($barbearia, 'ZzDupCliente' . $suffix)->getClientes();
        $this->assertCount(1, $resultados, 'Busca por nome exibiu o mesmo cliente 2x');
        $this->assertSame($daUnidade->id, $resultados->first()->id, 'Deve preferir o registro da unidade');

        // Busca pelo telefone sem DDI encontra os dois registros, mas exibe um só
        $resultados = $this->buscarComponente($barbearia, $tel)->getClientes();
        $this->assertCount(1, $resultados, 'Busca por telefone exibiu o mesmo cliente 2x');
        $this->assertSame($daUnidade->id, $resultados->first()->id);
    }

    public function test_busca_mantem_pessoas_distintas_com_mesmo_telefone(): void
    {
        [$user, $barbearia] = $this->setupTenant();
        $this->actingAs($user);

        $tel = $this->uniquePhone();
        $suffix = $this->randomLetters();

        Cliente::create(['nome' => 'ZzPessoaUm' . $suffix, 'telefone' => $tel, 'barbearia_id' => $barbearia->id]);
        Cliente::create(['nome' => 'ZzPessoaDois' . $suffix, 'telefone' => $tel, 'barbearia_id' => null]);

        $resultados = $this->buscarComponente($barbearia, $tel)->getClientes();
        $this->assertCount(2, $resultados, 'Pessoas diferentes com mesmo telefone devem aparecer');
    }

    public function test_busca_por_nome_agrupa_nome_completo_repetido_com_telefones_diferentes(): void
    {
        [$user, $barbearia] = $this->setupTenant();
        $this->actingAs($user);

        $suffix = $this->randomLetters();
        $nome = 'ZzNomeCompleto' . $suffix . ' Silva';

        // Mesmo nome completo 2x, telefones diferentes (re-cadastros)
        $comAgendamentos = Cliente::create([
            'nome' => $nome,
            'telefone' => $this->uniquePhone(),
            'barbearia_id' => null,
        ]);
        $semAgendamentos = Cliente::create([
            'nome' => $nome,
            'telefone' => $this->uniquePhone(),
            'barbearia_id' => null,
            'data_nascimento' => '1990-01-01',
        ]);

        $barbeiro = Barbeiro::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Barbeiro Dup',
            'email' => 'dup' . uniqid() . '@test.com',
            'password' => bcrypt('123456'),
        ]);
        foreach (['10:00', '11:00'] as $hora) {
            Agendamento::create([
                'barbearia_id' => $barbearia->id,
                'barbeiro_id' => $barbeiro->id,
                'cliente_id' => $comAgendamentos->id,
                'data' => now()->format('Y-m-d'),
                'hora_inicio' => $hora,
                'hora_fim' => substr($hora, 0, 2) . ':30',
                'status' => 'pendente',
                'total' => 50,
            ]);
        }

        // Variação com sobrenome a mais também é o mesmo cliente na busca por nome
        Cliente::create([
            'nome' => $nome . ' Souza',
            'telefone' => $this->uniquePhone(),
            'barbearia_id' => null,
        ]);

        // Busca por nome: aparece 1x, o cadastro com mais agendamentos
        $resultados = $this->buscarComponente($barbearia, $nome)->getClientes();
        $this->assertCount(1, $resultados, 'Nome completo repetido deve aparecer 1x na busca por nome');
        $this->assertSame($comAgendamentos->id, $resultados->first()->id);

        // Busca pelo telefone do outro cadastro: ele continua encontrável
        $resultados = $this->buscarComponente($barbearia, $semAgendamentos->telefone)->getClientes();
        $this->assertContains($semAgendamentos->id, $resultados->pluck('id')->all());

        // Só primeiro nome igual (1 palavra) não agrupa: podem ser pessoas distintas
        $nomeUnico = 'ZzPrimeiro' . $suffix;
        Cliente::create(['nome' => $nomeUnico, 'telefone' => $this->uniquePhone(), 'barbearia_id' => $barbearia->id]);
        Cliente::create(['nome' => $nomeUnico, 'telefone' => $this->uniquePhone(), 'barbearia_id' => null]);
        $resultados = $this->buscarComponente($barbearia, $nomeUnico)->getClientes();
        $this->assertCount(2, $resultados, 'Primeiro nome igual não deve agrupar');
    }

    public function test_bot_cria_cliente_online_ja_na_barbearia(): void
    {
        [$user, $barbearia] = $this->setupTenant();
        $this->actingAs($user);

        $servico = Servico::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Corte Bot Teste',
            'preco' => 50,
            'duracao_minutos' => 30,
            'ativo' => true,
        ]);
        $barbeiro = Barbeiro::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Barbeiro Bot',
            'email' => 'bot' . uniqid() . '@test.com',
            'password' => bcrypt('123456'),
        ]);

        $tel = $this->uniquePhone();
        $service = new AgendamentoBotService;
        $agendamento = $service->criar([
            'servico_id' => $servico->id,
            'barbeiro_id' => $barbeiro->id,
            'data' => now()->format('Y-m-d'),
            'hora' => '10:00',
            'cliente_telefone' => '55' . $tel,
            'cliente_nome' => 'ZzOnline Bot',
            'whatsapp_id' => '55' . $tel,
        ]);

        $this->assertSame($barbearia->id, $agendamento->barbearia_id);
        $cliente = Cliente::find($agendamento->cliente_id);
        $this->assertNotNull($cliente);
        $this->assertSame($barbearia->id, $cliente->barbearia_id, 'Cliente do bot deve nascer na unidade');
        $this->assertSame($tel, $cliente->telefone);

        // Mesma pessoa reservando de novo, desta vez sem o DDI 55: reaproveita
        $outro = $service->criar([
            'servico_id' => $servico->id,
            'barbeiro_id' => $barbeiro->id,
            'data' => now()->format('Y-m-d'),
            'hora' => '11:00',
            'cliente_telefone' => $tel,
            'cliente_nome' => 'ZzOnline Bot',
        ]);
        $this->assertSame($cliente->id, $outro->cliente_id);
    }

    public function test_cadastrar_pelo_buscar_reaproveita_existente_com_outra_variacao_55(): void
    {
        [$user, $barbearia] = $this->setupTenant();
        $this->actingAs($user);

        $tel = $this->uniquePhone();
        $existente = Cliente::create([
            'nome' => 'ZzJaCadastrado Silva',
            'telefone' => '55' . $tel,
            'barbearia_id' => $barbearia->id,
        ]);

        Livewire::test(BuscarCliente::class, [
            'barbearia_id' => $barbearia->id,
            'tenantIds' => [$barbearia->id],
        ])
            ->set('nome', 'ZzJaCadastrado Silva')
            ->set('telefone', $tel) // sem DDI 55: é o mesmo número do cadastro existente
            ->call('create')
            ->assertSet('cliente_id', $existente->id);

        $this->assertSame(
            1,
            Cliente::whereIn('telefone', [$tel, '55' . $tel])->count(),
            'Não deve criar segundo cadastro do mesmo telefone'
        );
    }
}
