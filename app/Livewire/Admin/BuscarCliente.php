<?php

namespace App\Livewire\Admin;

use App\Models\Cliente;
use Livewire\Component;

class BuscarCliente extends Component
{
    public $search = '';
    public $cliente_id;
    public $clienteNome = '';
    public $clienteTemNascimento = true;
    public $nascimentoAtualizar = '';
    public $nome = '';
    public $telefone = '';
    public $data_nascimento = '';
    public $creating = false;
    public $barbearia_id = null;
    public $tenantIds = [];

    public function mount($cliente_id = null, $barbearia_id = null, $tenantIds = null)
    {
        // Preserve tenant context for subsequent Livewire updates (route('barbearia') not available on /livewire/update)
        if ($barbearia_id) {
            $this->barbearia_id = $barbearia_id;
        } else {
            $this->barbearia_id = request()->route('barbearia')?->id;
        }
        if ($tenantIds) {
            $this->tenantIds = $tenantIds;
        } elseif (request()->route('barbearia')) {
            $this->tenantIds = request()->route('barbearia')->tenantTreeIds();
        }

        if ($cliente_id) {
            $this->cliente_id = $cliente_id;
            $c = Cliente::find($cliente_id);
            if ($c) $this->search = $c->nome . ' - ' . $c->telefone;
        } elseif (old('cliente_id')) {
            $this->cliente_id = old('cliente_id');
            $c = Cliente::find($this->cliente_id);
            if ($c) $this->search = $c->nome . ' - ' . $c->telefone;
        }
    }

    public function updatedSearch()
    {
        $this->cliente_id = null;
        $this->creating = false;
        $this->nome = '';
        $this->telefone = '';
        $this->data_nascimento = '';
        $this->clienteNome = '';
        $this->clienteTemNascimento = true;
        $this->nascimentoAtualizar = '';
        $this->dispatch('cliente-limpo');
    }

    public function updatedClienteId($value)
    {
        if (empty($value)) {
            $this->clienteNome = '';
            $this->clienteTemNascimento = true;
            $this->nascimentoAtualizar = '';
            $this->dispatch('cliente-limpo');
        }
    }

    public function limparSelecao()
    {
        $this->cliente_id = null;
        $this->search = '';
        $this->clienteNome = '';
        $this->clienteTemNascimento = true;
        $this->nascimentoAtualizar = '';
        $this->dispatch('cliente-limpo');
    }

    public function select($id)
    {
        $this->cliente_id = $id;
        $c = Cliente::find($id);
        $this->search = $c?->nome . ' - ' . $c?->telefone;
        $this->clienteNome = $c?->nome ?? '';
        $this->clienteTemNascimento = !empty($c?->data_nascimento);
        $this->nascimentoAtualizar = '';
        $this->dispatch('cliente-selecionado', clienteId: (int) $id, temNascimento: (bool) $this->clienteTemNascimento, nome: (string) ($c?->nome ?? ''));
    }

    public function salvarNascimento()
    {
        $this->validate(['nascimentoAtualizar' => 'required|date|before_or_equal:today']);
        $c = Cliente::find($this->cliente_id);
        if (!$c) return;
        if (empty($c->data_nascimento)) {
            $c->update(['data_nascimento' => $this->nascimentoAtualizar]);
        }
        $this->clienteTemNascimento = true;
        $this->nascimentoAtualizar = '';
        $this->dispatch('cliente-selecionado', clienteId: (int) $c->id, temNascimento: true, nome: (string) $c->nome);
    }

    public function startCreate()
    {
        $this->creating = true;
        $this->cliente_id = null;
    }

    public function cancelCreate()
    {
        $this->creating = false;
        $this->nome = '';
        $this->telefone = '';
        $this->data_nascimento = '';
    }

    /**
     * Telefone só com dígitos, sem o DDI 55 (ex.: "5587988316365" e
     * "87988316365" são o mesmo número, mas eram tratados como clientes
     * diferentes e apareciam 2x na busca).
     */
    public static function phoneKey(?string $telefone): string
    {
        $digits = preg_replace('/\D/', '', (string) $telefone);
        while (strlen($digits) > 11 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        return $digits;
    }

    /** @return string[] telefone como digitado, com e sem o DDI 55 */
    public static function phoneVariants(?string $telefone): array
    {
        $digits = preg_replace('/\D/', '', (string) $telefone);
        if ($digits === '') {
            return [];
        }
        $base = self::phoneKey($digits);
        return array_values(array_unique([$digits, $base, '55' . $base]));
    }

    private static function nameKey(?string $nome): string
    {
        $name = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $nome)));
        if (function_exists('iconv')) {
            $transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT', $name);
            if ($transliterated !== false) {
                $name = $transliterated;
            }
        }
        return trim($name);
    }

    /**
     * Mesmo cliente exibido 2x: mesmo telefone normalizado e nome igual
     * ou um nome contido no outro (ex.: "Wilson" x "Wilson Pereira daSilva").
     * Telefones compartilhados por pessoas diferentes (nomes distintos)
     * não são agrupados.
     */
    private static function isSameClient(Cliente $a, Cliente $b): bool
    {
        $phoneA = self::phoneKey($a->telefone);
        if ($phoneA === '' || $phoneA !== self::phoneKey($b->telefone)) {
            return false;
        }
        $nameA = self::nameKey($a->nome);
        $nameB = self::nameKey($b->nome);
        if ($nameA === $nameB) {
            return true;
        }
        $shorter = strlen($nameA) <= strlen($nameB) ? $nameA : $nameB;
        $longer = $shorter === $nameA ? $nameB : $nameA;
        return strlen($shorter) >= 4 && str_starts_with($longer, $shorter);
    }

    /**
     * Mesmo nome completo (2+ palavras), mesmo com telefones diferentes:
     * re-cadastros do mesmo cliente (ex.: "Matheus Vinicius" x4, cada um com
     * um telefone) ou variação com sobrenome a mais ("Matheus Vinicius" x
     * "Matheus Vinicius Vidal"). Só primeiro nome igual não agrupa — é comum
     * a pessoas distintas ("Marcos", "Vinicius").
     * Usado apenas na busca por nome: buscando pelo telefone específico,
     * cada cadastro continua encontrável.
     */
    private static function isSameFullName(Cliente $a, Cliente $b): bool
    {
        $nameA = self::nameKey($a->nome);
        $nameB = self::nameKey($b->nome);
        if ($nameA === '' || !str_contains($nameA, ' ') || !str_contains($nameB, ' ')) {
            return false;
        }
        if ($nameA === $nameB) {
            return true;
        }
        $shorter = strlen($nameA) <= strlen($nameB) ? $nameA : $nameB;
        $longer = $shorter === $nameA ? $nameB : $nameA;
        return str_starts_with($longer, $shorter . ' ');
    }

    /**
     * Registro preferido entre duplicados:
     * unidade do tenant > qualquer unidade > legado NULL,
     * depois mais agendamentos, nascimento e e-mail preenchidos.
     */
    private static function sameClientScore(Cliente $c, array $tenantIds): int
    {
        $score = 0;
        if ($c->barbearia_id) {
            $score += in_array((int) $c->barbearia_id, array_map('intval', $tenantIds), true) ? 10000 : 5000;
        }
        $score += (int) ($c->agendamentos_count ?? 0) * 10;
        if (!empty($c->data_nascimento)) {
            $score += 5;
        }
        if (!empty($c->email)) {
            $score += 3;
        }
        return $score;
    }

    public function getClientes()
    {
        if (strlen($this->search) < 2) return collect();
        $s = trim($this->search);
        $digits = preg_replace('/\D/', '', $s);
        // Só busca por telefone se o termo for telefônico (ou tiver 9+ dígitos):
        // nome com números ("Maria 123") não deve extrair os dígitos e
        // casar com telefones de clientes sem relação.
        $buscaTelefone = $digits !== ''
            && (preg_match('/^\+?[\d\s()\-]+$/', $s) === 1 || strlen($digits) >= 9);
        $query = Cliente::query()->where(function ($q) use ($s, $digits, $buscaTelefone) {
            $q->where('nome', 'like', '%' . $s . '%');
            if ($buscaTelefone) {
                $q->orWhere('telefone', 'like', '%' . $digits . '%');
            }
        });

        // Tenant filter: inclui legado com barbearia_id NULL + unidades da árvore
        // (antes filtrava só whereIn, então cliente antigo com NULL nunca aparecia e dava duplicado ao criar)
        if (!empty($this->tenantIds)) {
            $ids = array_values(array_filter($this->tenantIds));
            $query->where(function ($q) use ($ids) {
                $q->whereNull('barbearia_id');
                if (!empty($ids)) $q->orWhereIn('barbearia_id', $ids);
            });
        } elseif ($this->barbearia_id) {
            $query->where(function ($q) {
                $q->whereNull('barbearia_id')
                  ->orWhere('barbearia_id', $this->barbearia_id);
            });
        }

        $resultados = $query
            ->withCount('agendamentos')
            ->orderByRaw("CASE WHEN nome LIKE ? THEN 0 WHEN nome LIKE ? THEN 1 ELSE 2 END", [$s . '%', '%' . $s . '%'])
            ->limit(20)
            ->get();

        // Mesmo cliente cadastrado mais de 1x aparecia duplicado na lista:
        // - telefone igual (com/sem DDI 55) e nome igual/contido, ou
        // - na busca por nome, mesmo nome completo (qualquer telefone).
        // Mantém só o registro preferido; nenhum registro é apagado/alterado.
        $buscaPorNome = !$buscaTelefone;
        $deduped = collect();
        foreach ($resultados as $cliente) {
            $duplicateIndex = $deduped->search(fn (Cliente $kept) => self::isSameClient($kept, $cliente)
                || ($buscaPorNome && self::isSameFullName($kept, $cliente)));
            if ($duplicateIndex === false) {
                $deduped->push($cliente);
                continue;
            }
            $kept = $deduped[$duplicateIndex];
            if (self::sameClientScore($cliente, $this->tenantIds) > self::sameClientScore($kept, $this->tenantIds)) {
                $deduped[$duplicateIndex] = $cliente;
            }
        }

        return $deduped->take(10)->values();
    }

    public function create()
    {
        $this->validate([
            'nome' => 'required|min:3',
            'telefone' => 'required|min:10',
            'data_nascimento' => 'nullable|date',
        ]);

        $telefone = preg_replace('/\D/', '', $this->telefone);
        $barbeariaId = $this->barbearia_id ?? request()->route('barbearia')?->id ?? null;

        // Se já existe (mesma unidade ou legado global), reaproveita em vez de estourar unique.
        // Variantes com/sem DDI 55: "5587..." x "87..." é o mesmo número.
        $variants = self::phoneVariants($telefone);
        $existente = Cliente::whereIn('telefone', $variants)
            ->when($barbeariaId, fn($q) => $q->where('barbearia_id', $barbeariaId))
            ->first()
            ?? Cliente::whereIn('telefone', $variants)->first();

        if ($existente) {
            if ($this->data_nascimento && empty($existente->data_nascimento)) {
                try { $existente->update(['data_nascimento' => $this->data_nascimento]); } catch (\Throwable $e) {}
            }
            $this->select($existente->id);
            $this->creating = false;
            $this->dispatch('cliente-criado', id: $existente->id);
            $this->dispatch('cliente-selecionado', clienteId: $existente->id);
            return;
        }

        try {
            $cliente = Cliente::create([
                'nome' => trim($this->nome),
                // Grava sem DDI 55 para não gerar duplicado do mesmo número
                'telefone' => self::phoneKey($telefone) ?: $telefone,
                'data_nascimento' => $this->data_nascimento ?: null,
                'barbearia_id' => $barbeariaId,
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $existente = Cliente::whereIn('telefone', $variants)->first();
            if (!$existente) throw $e;
            $cliente = $existente;
        }

        $this->select($cliente->id);
        $this->creating = false;
        $this->dispatch('cliente-criado', id: $cliente->id);
        $this->dispatch('cliente-selecionado', clienteId: $cliente->id);
    }

    public function render()
    {
        return view('livewire.admin.buscar-cliente', [
            'resultados' => $this->getClientes(),
        ]);
    }
}
