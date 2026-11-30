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

    public function getClientes()
    {
        if (strlen($this->search) < 2) return collect();
        $s = trim($this->search);
        $digits = preg_replace('/\D/', '', $s);
        $query = Cliente::query()->where(function ($q) use ($s, $digits) {
            $q->where('nome', 'like', '%' . $s . '%');
            if ($digits !== '') {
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

        return $query
            ->orderByRaw("CASE WHEN nome LIKE ? THEN 0 WHEN nome LIKE ? THEN 1 ELSE 2 END", [$s . '%', '%' . $s . '%'])
            ->limit(10)
            ->get();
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

        // Se já existe (mesma unidade ou legado global), reaproveita em vez de estourar unique
        $existente = Cliente::where('telefone', $telefone)
            ->when($barbeariaId, fn($q) => $q->where('barbearia_id', $barbeariaId))
            ->first()
            ?? Cliente::where('telefone', $telefone)->first();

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
                'telefone' => $telefone,
                'data_nascimento' => $this->data_nascimento ?: null,
                'barbearia_id' => $barbeariaId,
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $existente = Cliente::where('telefone', $telefone)->first();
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
