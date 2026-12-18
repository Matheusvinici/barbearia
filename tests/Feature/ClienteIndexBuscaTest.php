<?php

namespace Tests\Feature;

use App\Models\Barbearia;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ClienteIndexBuscaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_index_sem_paginacao_exibe_todos_e_busca_filtra(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'cliente-index@test.com'],
            ['name' => 'Cliente Index', 'password' => bcrypt('123456')]
        );
        $this->actingAs($user);

        $barbearia = Barbearia::create([
            'nome' => 'Cliente Index Barbearia',
            'slug' => 'cliente-index-' . uniqid(),
            'owner_id' => $user->id,
            'ativo' => true,
        ]);

        $letters = '';
        for ($i = 0; $i < 6; $i++) {
            $letters .= chr(random_int(97, 122));
        }

        // 17 clientes: com a paginação antiga (15/página) só 15 apareceriam
        $nomes = [];
        for ($i = 1; $i <= 17; $i++) {
            $nome = 'ZzLista' . $letters . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $nomes[] = $nome;
            do {
                $tel = '879' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            } while (Cliente::where('telefone', $tel)->exists());
            Cliente::create([
                'nome' => $nome,
                'telefone' => $tel,
                'barbearia_id' => $barbearia->id,
            ]);
        }

        // Legado online (site/bot antigo) com barbearia_id NULL: aparece na lista
        do {
            $telLegado = '879' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (Cliente::where('telefone', $telLegado)->exists());
        $legado = Cliente::create([
            'nome' => 'ZzLegado' . $letters . ' Online',
            'telefone' => $telLegado,
            'barbearia_id' => null,
        ]);

        $url = route('tenant.admin.clientes.index', $barbearia->slug);

        $response = $this->get($url);
        $response->assertSuccessful();
        foreach ($nomes as $nome) {
            $response->assertSee($nome);
        }
        $response->assertSee($legado->nome);
        $response->assertDontSee('pagination-c');

        $response = $this->get($url . '?busca=' . $nomes[6]);
        $response->assertSuccessful();
        $response->assertSee($nomes[6]);
        $response->assertDontSee($nomes[7]);
        $response->assertSee('name="busca"', false);

        // Busca pelo legado encontra, e a ficha dele abre no tenant
        $response = $this->get($url . '?busca=' . $legado->nome);
        $response->assertSuccessful();
        $response->assertSee($legado->nome);

        $this->get(route('tenant.admin.clientes.show', [$barbearia->slug, 'cliente' => $legado->id]))
            ->assertSuccessful();
    }
}
