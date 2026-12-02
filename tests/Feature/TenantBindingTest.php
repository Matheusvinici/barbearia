<?php

namespace Tests\Feature;

use App\Models\Barbearia;
use App\Models\Servico;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TenantBindingTest extends TestCase
{
    use DatabaseTransactions;

    private function setupTenant(): array
    {
        $user = User::firstOrCreate(
            ['email' => 'tenant-binding@test.com'],
            ['name' => 'Tenant Binding', 'password' => bcrypt('123456')]
        );

        $barbearia = Barbearia::create([
            'nome' => 'Binding Barbearia',
            'slug' => 'binding-' . uniqid(),
            'owner_id' => $user->id,
            'ativo' => true,
        ]);

        $servico = Servico::create([
            'barbearia_id' => $barbearia->id,
            'nome' => 'Corte Teste',
            'preco' => 50,
            'duracao_minutos' => 30,
            'ativo' => true,
        ]);

        return [$user, $barbearia, $servico];
    }

    public function test_tenant_servico_edit_nao_da_type_error(): void
    {
        [$user, $barbearia, $servico] = $this->setupTenant();

        $response = $this->actingAs($user)->get("/{$barbearia->slug}/admin/servicos/{$servico->id}/edit");

        $response->assertStatus(200);
        $response->assertSee('Corte Teste');
    }

    public function test_tenant_servico_update_funciona(): void
    {
        [$user, $barbearia, $servico] = $this->setupTenant();

        $response = $this->actingAs($user)->put("/{$barbearia->slug}/admin/servicos/{$servico->id}", [
            'nome' => 'Corte Atualizado',
            'preco' => 60,
            'duracao_minutos' => 40,
        ]);

        $response->assertRedirect();
        $this->assertEquals('Corte Atualizado', $servico->fresh()->nome);
    }

    public function test_legacy_servico_edit_continua_funcionando(): void
    {
        [$user, $barbearia, $servico] = $this->setupTenant();

        $response = $this->actingAs($user)->get("/admin/servicos/{$servico->id}/edit");

        $response->assertStatus(200);
    }
}
